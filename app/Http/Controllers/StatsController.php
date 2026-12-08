<?php

namespace App\Http\Controllers;

use App\Support\SessionStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

// /my-stats: the signed-in controller's own connections, as the OzServer API recorded them
// (OzServer-API sessions.ts). Read for the CID they signed in with and no other, with a token only
// this server holds, so nobody can see anyone else's.
class StatsController extends Controller
{
    public function index(Request $request): View
    {
        $now = CarbonImmutable::now('UTC');
        [$sessions, $failed] = $this->sessions($request->user()->id);

        $divisions = collect($sessions)->pluck('division')->filter()->unique()->sort()->values()->all();
        $division = in_array($request->query('division'), $divisions, true) ? $request->query('division') : null;
        if ($division !== null) {
            $sessions = array_values(array_filter($sessions, fn (array $s) => $s['division'] === $division));
        }

        $years = collect($sessions)->map(fn (array $s) => CarbonImmutable::parse($s['logon_at'])->utc()->year)
            ->push($now->year)->unique()->sortDesc()->values()->all();
        $year = in_array((int) $request->query('year'), $years, true) ? (int) $request->query('year') : $now->year;

        $inYear = array_values(array_filter($sessions, fn (array $s) => SessionStats::minutesIn($s,
            CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'UTC'), CarbonImmutable::create($year + 1, 1, 1, 0, 0, 0, 'UTC')) > 0
            || CarbonImmutable::parse($s['logon_at'])->utc()->year === $year));

        return view('stats', [
            'user' => $request->user(),
            'failed' => $failed,
            'sessions' => $inYear,
            'summary' => SessionStats::summary($sessions, $year, $now),
            'monthly' => SessionStats::monthly($sessions, $year),
            // Across every year, as personal bests are.
            'records' => SessionStats::records($sessions, $now),
            'events' => SessionStats::events($sessions),
            'year' => $year,
            'years' => $years,
            'division' => $division,
            'divisions' => $divisions,
            'now' => $now,
        ]);
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: bool} the sessions, and whether reading them failed */
    private function sessions(int $cid): array
    {
        $token = config('services.ozserver_api.sessions_token') ?: config('services.ozserver_api.console_token');
        if (blank($token)) {
            return [[], true];
        }

        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)
                ->get(rtrim(config('services.ozserver_api.url'), '/').'/api/v1/controller-sessions', ['cid' => $cid]);
        } catch (ConnectionException $e) {
            report($e);

            return [[], true];
        }

        $sessions = $response->successful() ? $response->json() : null;
        if (! is_array($sessions)) {
            report(new \RuntimeException("Reading controller sessions failed: HTTP {$response->status()}"));

            return [[], true];
        }

        return [array_values(array_filter($sessions, fn ($s) => is_array($s) && isset($s['logon_at'], $s['last_seen_at'], $s['callsign']))), false];
    }
}
