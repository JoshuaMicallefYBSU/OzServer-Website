<?php

namespace App\Http\Controllers;

use App\Support\EventViews;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

// The /records list and each event's playback. A signed-in member's openings are remembered
// (App\Support\EventViews) so the list can show which events they have watched; nobody else's are.
//
// Those with the OzServer attribute "view all event controllers" (given to roles in OzSystems) also
// see, on each event, every controller who connected during it, by name, with each connection's
// times: read from the API's /admin/records/:id/controllers with the console token, which only
// this server holds, since names and CIDs together are not for everyone.
class RecordsController extends Controller
{
    public const VIEW_EVENT_CONTROLLERS = 'view all event controllers';

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('records', [
            'signedIn' => $user !== null,
            'viewed' => $user === null ? [] : $this->viewed($user->id),
        ]);
    }

    public function show(Request $request, string $event): View
    {
        if ($user = $request->user()) {
            try {
                EventViews::record($user->id, $event);
            } catch (Throwable $e) {
                // Never in the way of the playback itself
                report($e);
            }
        }

        return view('map', [
            'review' => $event,
            'canViewEventControllers' => $request->user()?->can(self::VIEW_EVENT_CONTROLLERS) ?? false,
        ]);
    }

    // Every controller connected during the event. Checked on every request: an attribute taken away
    // in OzSystems closes it at the next sync of the accounts.
    public function controllers(Request $request, string $event): JsonResponse
    {
        abort_if($request->user() === null, 401, 'Signed out - sign in again.');
        abort_unless($request->user()->can(self::VIEW_EVENT_CONTROLLERS), 403, 'You do not have permission to see every controller of an event.');
        $token = (string) config('services.ozserver_api.console_token');
        abort_if($token === '', 503, 'The console token is not configured.');

        try {
            $response = Http::baseUrl(rtrim((string) config('services.ozserver_api.url'), '/'))
                ->acceptJson()->timeout(15)->withToken($token)
                ->get('/api/v1/admin/records/'.rawurlencode($event).'/controllers');
        } catch (ConnectionException $e) {
            return response()->json(['message' => 'Could not reach the OzServer API.'], 502);
        }

        // The API refusing this server's token is a fault here, not the visitor's.
        if (in_array($response->status(), [401, 403], true)) {
            return response()->json(['message' => 'The OzServer API refused the token this server holds.'], 502);
        }

        return response()->json($response->json() ?? ['message' => 'The OzServer API sent nothing back.'], $response->json() === null ? 502 : $response->status());
    }

    /** @return array<string, string> */
    private function viewed(int $cid): array
    {
        try {
            return EventViews::of($cid);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }
}
