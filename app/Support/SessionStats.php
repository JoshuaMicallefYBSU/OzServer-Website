<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The hours a controller's connections add up to, for /my-stats: by month, by calendar quarter, for
 * the year, and by kind of position. All in UTC, the network's own time. A connection that crosses
 * a boundary counts on each side for the time it spent there.
 */
class SessionStats
{
    /** The kinds of position, as the API names them (OzServer-API sessions.ts facilityType). */
    public const FACILITIES = ['DEL/GND/TWR', 'APP/DEP', 'ENR', 'FMP'];

    /** VATSIM's rating numbers. */
    public const RATINGS = [1 => 'OBS', 2 => 'S1', 3 => 'S2', 4 => 'S3', 5 => 'C1', 6 => 'C2', 7 => 'C3',
        8 => 'I1', 9 => 'I2', 10 => 'I3', 11 => 'SUP', 12 => 'ADM'];

    /**
     * @param  array<int, array<string, mixed>>  $sessions  as the API sends them
     * @return array{periods: array<int, array{label: string, hours: float, current: bool}>, quarters: array<int, array{label: string, hours: float, current: bool}>, year: float, facilities: array<string, float>, connections: int, tags: int}
     */
    public static function summary(array $sessions, int $year, CarbonImmutable $now): array
    {
        $thisMonth = $now->startOfMonth();
        $lastMonth = $thisMonth->subMonth();
        $yearStart = CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'UTC');
        $yearEnd = $yearStart->addYear();

        $quarters = [];
        for ($q = 1; $q <= 4; $q++) {
            $from = $yearStart->addMonths(($q - 1) * 3);
            $to = $from->addMonths(3);
            $quarters[] = [
                'label' => "Q{$q}",
                'hours' => self::hours($sessions, $from, $to),
                'current' => $now >= $from && $now < $to,
            ];
        }

        $facilities = array_fill_keys(self::FACILITIES, 0.0);
        foreach ($sessions as $session) {
            $type = $session['facility_type'] ?? 'Other';
            $facilities[$type] = ($facilities[$type] ?? 0.0) + self::minutesIn($session, $yearStart, $yearEnd) / 60;
        }
        if (($facilities['Other'] ?? 0.0) == 0.0) {
            unset($facilities['Other']);
        }

        $inYear = array_filter($sessions, fn (array $s) => self::minutesIn($s, $yearStart, $yearEnd) > 0);

        return [
            'periods' => [
                ['label' => $thisMonth->format('F'), 'hours' => self::hours($sessions, $thisMonth, $thisMonth->addMonth()), 'current' => true],
                ['label' => $lastMonth->format('F'), 'hours' => self::hours($sessions, $lastMonth, $thisMonth), 'current' => false],
            ],
            'quarters' => $quarters,
            'year' => self::hours($sessions, $yearStart, $yearEnd),
            'facilities' => array_map(fn (float $hours) => round($hours, 1), $facilities),
            'connections' => count($inYear),
            'tags' => array_sum(array_map(fn (array $s) => (int) ($s['tags_controlled'] ?? 0), $inYear)),
        ];
    }

    /** @return array<int, array{label: string, month: string, hours: float}> hours in each month of the year */
    public static function monthly(array $sessions, int $year): array
    {
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $from = CarbonImmutable::create($year, $m, 1, 0, 0, 0, 'UTC');
            $months[] = ['label' => $from->format('M'), 'month' => $from->format('F Y'), 'hours' => self::hours($sessions, $from, $from->addMonth())];
        }

        return $months;
    }

    /**
     * Personal bests across every connection given: the longest, the most tags, the busiest moment,
     * the position worked most, and the run of weeks with at least one connection.
     *
     * @return array{longest: ?array, most_tags: ?array, peak: ?array, top_position: ?array{callsign: string, hours: float}, streak: int, best_streak: int}
     */
    public static function records(array $sessions, CarbonImmutable $now): array
    {
        $best = function (string $key) use ($sessions): ?array {
            $top = null;
            foreach ($sessions as $session) {
                if ((int) ($session[$key] ?? 0) > (int) ($top[$key] ?? 0)) {
                    $top = $session;
                }
            }

            return $top;
        };

        $byCallsign = [];
        foreach ($sessions as $session) {
            $byCallsign[$session['callsign']] = ($byCallsign[$session['callsign']] ?? 0) + (int) ($session['minutes'] ?? 0);
        }
        arsort($byCallsign);
        $topCallsign = array_key_first($byCallsign);

        // Each week a connection began in, by its Monday.
        $weeks = [];
        foreach ($sessions as $session) {
            $weeks[CarbonImmutable::parse($session['logon_at'])->utc()->startOfWeek()->getTimestamp()] = true;
        }
        ksort($weeks);
        $week = 7 * 86400;

        $bestStreak = 0;
        $run = 0;
        $previous = null;
        foreach (array_keys($weeks) as $start) {
            $run = $previous !== null && abs($start - $previous - $week) < 7200 ? $run + 1 : 1;
            $bestStreak = max($bestStreak, $run);
            $previous = $start;
        }

        // This week's streak, or last week's while this one has no connection yet.
        $cursor = $now->startOfWeek();
        if (! isset($weeks[$cursor->getTimestamp()])) {
            $cursor = $cursor->subWeek();
        }
        $streak = 0;
        while (isset($weeks[$cursor->getTimestamp()])) {
            $streak++;
            $cursor = $cursor->subWeek();
        }

        return [
            'longest' => $best('minutes'),
            'most_tags' => $best('tags_controlled'),
            'peak' => $best('peak_tags'),
            'top_position' => $topCallsign === null || $byCallsign[$topCallsign] === 0 ? null
                : ['callsign' => $topCallsign, 'hours' => round($byCallsign[$topCallsign] / 60, 1)],
            'streak' => $streak,
            'best_streak' => $bestStreak,
        ];
    }

    /**
     * The division's events these connections overlapped, newest first: the time spent connected
     * inside each event's window, the tags that became theirs in it, and the callsigns used.
     *
     * @return array<int, array{id: int, name: string, slug: ?string, start: CarbonImmutable, hours: float, tags: int, callsigns: array<int, string>}>
     */
    public static function events(array $sessions): array
    {
        $events = [];
        foreach ($sessions as $session) {
            foreach ($session['events'] ?? [] as $event) {
                if (! isset($event['id'], $event['start_time'], $event['end_time'])) {
                    continue;
                }
                $start = CarbonImmutable::parse($event['start_time'])->utc();
                $entry = $events[$event['id']] ?? ['id' => (int) $event['id'], 'name' => (string) ($event['name'] ?? ''),
                    'slug' => $event['slug'] ?? null, 'start' => $start, 'minutes' => 0.0, 'tags' => 0, 'callsigns' => []];
                $entry['minutes'] += self::minutesIn($session, $start, CarbonImmutable::parse($event['end_time'])->utc());
                $entry['tags'] += (int) ($event['tags'] ?? 0);
                if (! in_array($session['callsign'], $entry['callsigns'], true)) {
                    $entry['callsigns'][] = $session['callsign'];
                }
                $events[$event['id']] = $entry;
            }
        }

        usort($events, fn (array $a, array $b) => $b['start'] <=> $a['start']);

        return array_map(function (array $entry) {
            $entry['hours'] = round($entry['minutes'] / 60, 1);
            unset($entry['minutes']);

            return $entry;
        }, $events);
    }

    /** Minutes of a connection inside [from, to). */
    public static function minutesIn(array $session, CarbonImmutable $from, CarbonImmutable $to): float
    {
        $start = max(CarbonImmutable::parse($session['logon_at'])->getTimestamp(), $from->getTimestamp());
        $end = min(CarbonImmutable::parse($session['last_seen_at'])->getTimestamp(), $to->getTimestamp());

        return max(0, $end - $start) / 60;
    }

    /** "3h 05m", or "42m" under an hour. */
    public static function duration(int $minutes): string
    {
        return $minutes < 60 ? "{$minutes}m" : intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    public static function rating(?int $rating): ?string
    {
        return $rating === null ? null : (self::RATINGS[$rating] ?? null);
    }

    private static function hours(array $sessions, CarbonImmutable $from, CarbonImmutable $to): float
    {
        return round(array_sum(array_map(fn (array $s) => self::minutesIn($s, $from, $to), $sessions)) / 60, 1);
    }
}
