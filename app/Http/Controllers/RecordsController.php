<?php

namespace App\Http\Controllers;

use App\Support\EventViews;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

// The /records list and each event's playback. A signed-in member's openings are remembered
// (App\Support\EventViews) so the list can show which events they have watched; nobody else's are.
class RecordsController extends Controller
{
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

        return view('map', ['review' => $event]);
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
