<?php

namespace App\Http\Controllers;

use App\Support\PageVisits;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

// The /console page, and the developer messages it sends to controllers' plugins.
//
// Each part needs an OzServer attribute, given to roles in OzSystems: "view console" to open it and
// read everything, "send console messages" to send and withdraw messages, "edit division info" to
// change division codes, and "view all event controllers" to list everyone who controlled during a
// stretch of time, by name (All controllers). Checked here, on the server, on every request - an attribute taken away in
// OzSystems closes that part at the next sync of the accounts. Messages go to the
// OzServer API's /admin/messages routes with the API's CONSOLE_TOKEN, which only this server holds:
// putting text into every controller's vatSys has to be gated by something the browser cannot read.
// The log feed is read here too (GET /api/v1/client-logs), so the token it is read with stays on this
// server as well.
class ConsoleController extends Controller
{
    // Every developer message is signed this way.
    private const SENDER = 'OzServer Development Team';

    public const VIEW = 'view console';

    public const SEND = 'send console messages';

    public const EDIT_DIVISIONS = 'edit division info';

    public const VIEW_EVENT_CONTROLLERS = 'view all event controllers';

    private const REFUSED = 'You do not have permission to access the OzServer console.';

    /** Reached signed in (the route's auth middleware); anyone who may not view it is sent to the homepage. */
    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->user()->can(self::VIEW)) {
            return redirect()->route('home')->with('error', self::REFUSED);
        }

        return view('console', [
            'messagingEnabled' => filled(config('services.ozserver_api.console_token')),
            'canSend' => $request->user()->can(self::SEND),
            'canEditDivisions' => $request->user()->can(self::EDIT_DIVISIONS),
            'canViewEventControllers' => $request->user()->can(self::VIEW_EVENT_CONTROLLERS),
        ]);
    }

    public function messages(Request $request): JsonResponse
    {
        $this->ensureMessaging($request, self::VIEW);

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/messages', [
            'days' => (int) $request->query('days', 7),
        ]));
    }

    public function send(Request $request): JsonResponse
    {
        $this->ensureMessaging($request, self::SEND);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
            'server' => ['nullable', 'in:all,live,sb1,sb2'],
            // Empty: everyone. Otherwise the connected controllers picked from the checklist.
            'callsigns' => ['nullable', 'array', 'max:100'],
            'callsigns.*' => ['string', 'max:32'],
            'allow_reply' => ['boolean'],
            // Only for a message to everyone; one to chosen controllers is theirs alone.
            'expires_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
        ]);

        return $this->forward(fn (PendingRequest $api) => $api->post('/api/v1/admin/messages', [
            'title' => (string) ($data['title'] ?? ''),
            'body' => $data['body'],
            'server' => $data['server'] ?? 'all',
            'callsigns' => array_values(array_filter($data['callsigns'] ?? [], 'filled')) ?: null,
            'allow_reply' => (bool) ($data['allow_reply'] ?? true),
            'expires_minutes' => (int) ($data['expires_minutes'] ?? 15),
            'sent_by' => self::SENDER,
        ]));
    }

    // Controllers connected now: the console's list of them, and the To checklist.
    public function clients(Request $request): JsonResponse
    {
        $this->ensureMessaging($request, self::VIEW);

        $server = (string) $request->query('server', 'all');
        abort_unless(in_array($server, ['all', 'live', 'sb1', 'sb2'], true), 422, 'Unknown server.');

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/clients', ['server' => $server]));
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $this->ensureMessaging($request, self::SEND);

        return $this->forward(fn (PendingRequest $api) => $api->post("/api/v1/admin/messages/{$id}/withdraw"));
    }

    // The forwarded plugin logs, for the feed. Read with the logs token, or the messages token where
    // there is none: the API takes either.
    public function logs(Request $request): JsonResponse
    {
        self::ensureAllowed($request, self::VIEW);

        // The same limits the API applies, so a bad value is answered here.
        $data = $request->validate([
            'since' => ['required', 'string', 'regex:/^\d{1,4}\s*(second|minute|hour|day)s?$/i'],
            'limit' => ['required', 'integer', 'min:1', 'max:5000'],
            // Left out: every server.
            'server' => ['nullable', 'in:live,sb1,sb2'],
        ]);

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/client-logs', array_filter([
            'since' => $data['since'],
            'limit' => (int) $data['limit'],
            'server' => $data['server'] ?? null,
        ], 'filled')), (string) (config('services.ozserver_api.client_logs_token') ?: config('services.ozserver_api.console_token')));
    }

    // How often the public pages are looked at (App\Support\PageVisits).
    public function visits(Request $request): JsonResponse
    {
        self::ensureAllowed($request, self::VIEW);

        return response()->json(PageVisits::summary());
    }

    // Signed out (or their OzSystems session ended): 401, which the open console answers by reloading,
    // and so signing in again. Signed in without the attribute: 403. Every part needs "view console"
    // as well as its own attribute, so nothing is done from a console its user could not open.
    private static function ensureAllowed(Request $request, string $attribute): void
    {
        abort_if($request->user() === null, 401, 'Signed out - sign in again.');
        abort_unless($request->user()->can(self::VIEW), 403, self::REFUSED);
        abort_unless($request->user()->can($attribute), 403, 'You do not have permission to do that in the OzServer console.');
    }

    // TAS: every tracked flight's TAS check, as the plugins report them (the API's routes/tas.ts).
    public function tas(Request $request): JsonResponse
    {
        $this->ensureConsoleToken($request, self::VIEW);

        $server = (string) $request->query('server', 'all');
        abort_unless(in_array($server, ['all', 'live', 'sb1', 'sb2'], true), 422, 'Unknown server.');

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/tas', ['server' => $server]));
    }

    // All controllers: everyone connected between two times, by name, with each of their connections
    // (the API's routes/event-controllers.ts). Names and CIDs together, so it has an attribute of its own.
    public function eventControllers(Request $request): JsonResponse
    {
        $this->ensureConsoleToken($request, self::VIEW_EVENT_CONTROLLERS);

        $range = $request->validate([
            'from' => ['required', 'string', 'max:40', 'date'],
            'to' => ['required', 'string', 'max:40', 'date'],
        ]);

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/event-controllers', [
            'from' => $range['from'],
            'to' => $range['to'],
        ]));
    }

    // Recent events, to pick a range from.
    public function eventControllerEvents(Request $request): JsonResponse
    {
        $this->ensureConsoleToken($request, self::VIEW_EVENT_CONTROLLERS);

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/event-controllers/events'));
    }

    // Divisions: each one's code, which its public stats are served under (api.ozserver.org/stats/{code}).
    public function divisions(Request $request): JsonResponse
    {
        $this->ensureConsoleToken($request, self::VIEW);

        $response = $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/divisions'));

        // Without "edit division info" the tab is read only, and no part of any key is shown.
        if (! $request->user()->can(self::EDIT_DIVISIONS) && $response->isSuccessful() && is_array($divisions = $response->getData())) {
            foreach ($divisions as $division) {
                foreach ($division->tokens ?? [] as $token) {
                    $token->prefix = '';
                }
            }
            $response->setData($divisions);
        }

        return $response;
    }

    // A key a division reads its controllers' own figures with (/stats/{code}/cid/{cid} and
    // /all-controllers). The answer carries the key itself, the only time it is sent.
    public function createDivisionToken(Request $request, string $region): JsonResponse
    {
        $this->ensureConsoleToken($request, self::EDIT_DIVISIONS);

        $data = $request->validate(['label' => ['required', 'string', 'max:80']]);

        return $this->forward(fn (PendingRequest $api) => $api->post('/api/v1/admin/divisions/'.rawurlencode($region).'/tokens', [
            'label' => $data['label'],
        ]));
    }

    public function revokeDivisionToken(Request $request, string $region, int $id): JsonResponse
    {
        $this->ensureConsoleToken($request, self::EDIT_DIVISIONS);

        return $this->forward(fn (PendingRequest $api) => $api->delete('/api/v1/admin/divisions/'.rawurlencode($region).'/tokens/'.$id));
    }

    public function updateDivision(Request $request, string $region): JsonResponse
    {
        $this->ensureConsoleToken($request, self::EDIT_DIVISIONS);

        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[A-Za-z0-9]{2,10}$/']]);

        return $this->forward(fn (PendingRequest $api) => $api->put('/api/v1/admin/divisions/'.rawurlencode($region), [
            'code' => strtoupper($data['code']),
        ]));
    }

    private function ensureConsoleToken(Request $request, string $attribute): void
    {
        self::ensureAllowed($request, $attribute);
        abort_if(blank(config('services.ozserver_api.console_token')), 503, 'The console token is not configured.');
    }

    private function ensureMessaging(Request $request, string $attribute): void
    {
        self::ensureAllowed($request, $attribute);
        abort_if(blank(config('services.ozserver_api.console_token')), 503, 'Developer messages are not configured.');
    }

    // Sends one call to the API and passes its answer back as it came: status and JSON body. The
    // token is the console's unless another is given; an empty one sends none.
    private function forward(callable $call, ?string $token = null): JsonResponse
    {
        $api = Http::baseUrl(rtrim((string) config('services.ozserver_api.url'), '/'))
            ->acceptJson()
            ->timeout(10);

        $token ??= (string) config('services.ozserver_api.console_token');
        if ($token !== '') {
            $api = $api->withToken($token);
        }

        try {
            $response = $call($api);
        } catch (ConnectionException $e) {
            return response()->json(['message' => 'Could not reach the OzServer API.'], 502);
        }

        // The API refusing this server's token is a fault here, not the visitor's: passed on as a
        // 401 it would read as a locked console, and the page would reload itself for ever.
        if (in_array($response->status(), [401, 403], true)) {
            return response()->json(['message' => 'The OzServer API refused the token this server holds - check the console configuration.'], 502);
        }

        // Decoded as objects, so an empty {} in the answer does not come back out as [].
        return response()->json($response->object() ?? (object) [], $response->status() === 204 ? 200 : $response->status());
    }
}
