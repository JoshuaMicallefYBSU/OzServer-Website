<?php

namespace App\Http\Controllers;

use App\Support\PageVisits;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

// The /console page, and the developer messages it sends to controllers' plugins.
//
// The password is checked here, on the server, and remembered in the session. Messages go to the
// OzServer API's /admin/messages routes with the API's CONSOLE_TOKEN, which only this server holds:
// putting text into every controller's vatSys has to be gated by something the browser cannot read.
// The log feed is read here too (GET /api/v1/client-logs), so the same password stands in front of
// it and the token it is read with stays on this server.
class ConsoleController extends Controller
{
    // Every developer message is signed this way.
    private const SENDER = 'OzServer Development Team';

    public function show(Request $request): View
    {
        abort_if(blank(config('services.ozserver_api.console_password')), 404);

        return view('console', [
            'unlocked' => $request->session()->get('console_unlocked') === true,
            'messagingEnabled' => filled(config('services.ozserver_api.console_token')),
        ]);
    }

    public function unlock(Request $request): JsonResponse
    {
        $expected = (string) config('services.ozserver_api.console_password');
        abort_if($expected === '', 404);

        // Anything but a string (password[]=...) is simply a wrong password.
        $given = $request->input('password');
        if (! is_string($given) || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Incorrect password.'], 401);
        }

        // A fresh session id for the unlocked session.
        $request->session()->regenerate();
        $request->session()->put('console_unlocked', true);

        return response()->json(['unlocked' => true]);
    }

    public function lock(Request $request): JsonResponse
    {
        $request->session()->forget('console_unlocked');

        return response()->json(['unlocked' => false]);
    }

    public function messages(Request $request): JsonResponse
    {
        $this->ensureUnlocked($request);

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/messages', [
            'days' => (int) $request->query('days', 7),
        ]));
    }

    public function send(Request $request): JsonResponse
    {
        $this->ensureUnlocked($request);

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

    // Controllers connected now, for the To checklist.
    public function clients(Request $request): JsonResponse
    {
        $this->ensureUnlocked($request);

        $server = (string) $request->query('server', 'all');
        abort_unless(in_array($server, ['all', 'live', 'sb1', 'sb2'], true), 422, 'Unknown server.');

        return $this->forward(fn (PendingRequest $api) => $api->get('/api/v1/admin/clients', ['server' => $server]));
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $this->ensureUnlocked($request);

        return $this->forward(fn (PendingRequest $api) => $api->post("/api/v1/admin/messages/{$id}/withdraw"));
    }

    // The forwarded plugin logs, for the feed. Read with the logs token, or the messages token where
    // there is none: the API takes either.
    public function logs(Request $request): JsonResponse
    {
        abort_unless($request->session()->get('console_unlocked') === true, 401, 'The console is locked.');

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
        abort_unless($request->session()->get('console_unlocked') === true, 401, 'The console is locked.');

        return response()->json(PageVisits::summary());
    }

    private function ensureUnlocked(Request $request): void
    {
        abort_unless($request->session()->get('console_unlocked') === true, 401, 'The console is locked.');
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
