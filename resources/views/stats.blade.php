<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>My stats | OzServer</title>
        @include('partials.icons')
        <meta name="robots" content="noindex">
        @include('partials.fonts')
        <style>
            /* The records page's look: the night band across the top, then the content. */
            :root {
                --night: #060A13; --ice: #EEF2FB; --ice-dim: #9AA6C2; --plugin: #5B8CFF;
                --bg: #F7F8FA; --fg: #0A0F1C; --text: #2A3246; --muted: #5A6377; --rule: #DCE0E8; --tint: #ECEFF4; --card: #FFFFFF;
                --accent: #2450E6; --bad: #B3261E; --good: #177245;
                --sans: "Geist", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
                --mono: "Geist Mono", ui-monospace, "Cascadia Mono", Consolas, monospace;
                --topbar: 64px; --measure: 1180px;
            }
            @media (prefers-color-scheme: dark) {
                :root { --bg: #0A0E18; --fg: #EEF2FB; --text: #C9D1E3; --muted: #96A1BA; --rule: #1E273A; --tint: #131B2C; --card: #0F1522; --accent: #86A6FF; --bad: #f87171; --good: #4ade80; color-scheme: dark; }
            }
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; background: var(--bg); color: var(--text); font: 400 16px/1.6 var(--sans); -webkit-font-smoothing: antialiased; }
            main { flex: 1; width: 100%; }
            a { color: inherit; }
            :focus-visible { outline: 2px solid var(--plugin); outline-offset: 3px; border-radius: 4px; }
            .wrap { width: 100%; max-width: var(--measure); margin: 0 auto; padding-left: max(24px, env(safe-area-inset-left, 0px)); padding-right: max(24px, env(safe-area-inset-right, 0px)); }

            .oz-topbar { position: sticky; top: 0; z-index: 10; background: var(--night); color: var(--ice); border-bottom: 1px solid rgba(150, 172, 225, .16); }
            .oz-topbar .wrap { display: flex; align-items: center; gap: 28px; height: var(--topbar); }
            .oz-brand { display: inline-flex; align-items: center; gap: 10px; font: 600 18px/1 var(--sans); letter-spacing: -.01em; text-decoration: none; white-space: nowrap; }
            .oz-brand svg { width: 24px; height: 24px; }
            .oz-links { display: flex; gap: 28px; margin-left: auto; font-size: 15px; }
            .oz-links a { color: var(--ice-dim); text-decoration: none; }
            .oz-links a:hover, .oz-links a[aria-current] { color: var(--ice); }
            .oz-intro { background: var(--night); color: var(--ice); }
            .oz-intro .wrap { padding-block: clamp(40px, 5vw, 64px); }
            .oz-intro h1 { margin: 0; font-size: clamp(34px, 4.4vw, 56px); line-height: 1.02; letter-spacing: -.035em; font-weight: 600; }
            .oz-intro p { margin: 18px 0 0; color: #C3CBDD; font-size: 18px; line-height: 1.5; max-width: 40em; }

            .filters { display: flex; flex-wrap: wrap; gap: 10px 22px; align-items: center; margin-top: 26px; }
            .chips { display: flex; flex-wrap: wrap; gap: 8px; }
            .chip { padding: 5px 13px; border-radius: 999px; border: 1px solid rgba(150, 172, 225, .28); color: var(--ice-dim); text-decoration: none; font-size: 14px; }
            .chip:hover { color: var(--ice); }
            .chip[aria-current] { background: var(--ice); color: var(--night); border-color: var(--ice); }
            .filters select { font: 500 14px var(--sans); padding: 5px 10px; border-radius: 8px; background: #111827; color: var(--ice); border: 1px solid rgba(150, 172, 225, .28); }

            h2 { margin: 44px 0 0; font-size: 22px; letter-spacing: -.02em; font-weight: 600; color: var(--fg); }
            .sub { margin: 4px 0 0; color: var(--muted); font-size: 15px; }
            .cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; margin-top: 16px; }
            .card { background: var(--card); border: 1px solid var(--rule); border-radius: 12px; padding: 14px 16px; }
            .card.now { border-color: var(--accent); }
            .card.total { background: var(--fg); color: var(--bg); border-color: var(--fg); }
            .card-label { font-size: 13.5px; color: var(--muted); font-weight: 500; }
            .card.total .card-label { color: inherit; opacity: .75; }
            .card-value { margin-top: 4px; font: 600 26px/1.1 var(--sans); letter-spacing: -.02em; color: var(--fg); font-variant-numeric: tabular-nums; }
            .card.total .card-value { color: inherit; }
            .card-value small { font-size: 15px; font-weight: 500; color: var(--muted); margin-left: 3px; }
            .card.total .card-value small { color: inherit; opacity: .75; }

            .bars { margin-top: 16px; display: grid; gap: 10px; max-width: 760px; }
            .bar { display: grid; grid-template-columns: 120px minmax(0, 1fr) 70px; gap: 14px; align-items: center; font-size: 15px; }
            .bar-name { font-weight: 500; color: var(--fg); }
            .bar-track { height: 10px; border-radius: 999px; background: var(--tint); overflow: hidden; }
            .bar-fill { height: 100%; background: var(--accent); border-radius: 999px; }
            .bar-hours { text-align: right; font-variant-numeric: tabular-nums; color: var(--muted); }

            .chart { margin-top: 16px; background: var(--card); border: 1px solid var(--rule); border-radius: 12px; padding: 30px 16px 10px; max-width: 900px; }
            .cols { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 2px; height: 170px; align-items: end; border-bottom: 1px solid var(--rule); }
            .col { position: relative; height: 100%; display: flex; align-items: flex-end; justify-content: center; outline-offset: -2px; }
            .col-bar { width: min(30px, 72%); height: var(--h); background: var(--accent); border-radius: 4px 4px 0 0; }
            .col:hover .col-bar, .col:focus-visible .col-bar { filter: brightness(1.12); }
            .col-label { position: absolute; bottom: calc(var(--h) + 4px); font: 600 12px var(--sans); color: var(--text); font-variant-numeric: tabular-nums; white-space: nowrap; }
            .tip { position: absolute; bottom: calc(var(--h) + 24px); left: 50%; transform: translateX(-50%); z-index: 2; background: var(--fg); color: var(--bg); padding: 5px 9px; border-radius: 6px; font-size: 12.5px; white-space: nowrap; opacity: 0; pointer-events: none; transition: opacity .12s; }
            .col:hover .tip, .col:focus-visible .tip { opacity: 1; }
            .months { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 2px; margin-top: 6px; font-size: 12px; color: var(--muted); text-align: center; }
            .months .now { color: var(--fg); font-weight: 600; }
            .card-value.small { font-size: 19px; }
            .card-value.mono { font-family: var(--mono); font-size: 17px; }
            .card-note { margin-top: 3px; font-size: 13px; color: var(--muted); }
            .table-wrap { margin-top: 16px; overflow-x: auto; border: 1px solid var(--rule); border-radius: 12px; background: var(--card); }
            table { width: 100%; border-collapse: collapse; font-size: 14.5px; }
            th, td { padding: 11px 14px; text-align: left; vertical-align: top; border-bottom: 1px solid var(--rule); }
            th { font-size: 12.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); font-weight: 600; white-space: nowrap; background: var(--tint); }
            tr:last-child td { border-bottom: 0; }
            td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
            th.num { text-align: right; }
            .when { white-space: nowrap; }
            .when small, .cs small, td.num small { display: block; color: var(--muted); font-size: 13px; }
            .cs-line { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
            .cs-name { font: 600 14.5px var(--mono); color: var(--fg); }
            .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600; letter-spacing: .02em; white-space: nowrap; }
            .badge.plugin { background: var(--accent); color: #fff; }
            .badge.div { border: 1px solid var(--rule); color: var(--muted); }
            .badge.online { background: var(--good); color: #fff; }
            .badge.event { background: var(--tint); color: var(--accent); text-decoration: none; border: 1px solid var(--rule); }
            .badge.event:hover { border-color: var(--accent); }
            .sectors { font: 500 13px/1.5 var(--mono); color: var(--muted); max-width: 260px; overflow-wrap: anywhere; }
            .note { margin: 24px 0 0; color: var(--muted); }
            .note.bad { color: var(--bad); }
            .legend { margin: 10px 0 0; color: var(--muted); font-size: 13.5px; }

            footer { margin-top: 56px; border-top: 1px solid var(--rule); padding-block: 34px; font-size: 14px; color: var(--muted); }
            footer .wrap { display: flex; flex-wrap: wrap; gap: 10px 28px; align-items: center; }
            .foot-brand { display: inline-flex; align-items: center; gap: 9px; color: var(--fg); }
            .foot-brand svg { width: 18px; height: 18px; flex: none; }
            footer a { text-decoration: none; }
            footer a:hover { color: var(--fg); }
            @media (max-width: 700px) {
                .oz-links { gap: 18px; }
                .bar { grid-template-columns: 96px minmax(0, 1fr) 60px; }
            }
        </style>
    </head>
    <body>
        @include('partials.flash')
        <header class="oz-topbar">
            <div class="wrap">
                <a class="oz-brand" href="/">@include('partials.mark')OzServer</a>
                <nav class="oz-links" aria-label="Site">
                    <a href="/live-map">Live map</a>
                    <a href="/records">Records</a>
                    <a href="/how-to">How-to Guide</a>
                    <a href="/my-stats" aria-current="page">My stats</a>
                    <a href="/auth/logout">Log out</a>
                </nav>
            </div>
        </header>
        @php
            $query = fn (array $change) => '/my-stats?'.http_build_query(array_filter(array_merge(['division' => $division, 'year' => $year], $change)));
            $maxFacility = max(array_merge([0.0], array_values($summary['facilities'])));
        @endphp
        <div class="oz-intro">
            <div class="wrap">
                <h1>My stats</h1>
                <p>Your controlling on the network as OzServer saw it, {{ $user->fullName('F') }}. Only you can see this page.</p>
                <form class="filters" method="get" action="/my-stats">
                    @if (count($divisions) > 1)
                        <div class="chips" aria-label="Division">
                            <a class="chip" href="{{ $query(['division' => null]) }}" @if ($division === null) aria-current="true" @endif>All</a>
                            @foreach ($divisions as $name)
                                <a class="chip" href="{{ $query(['division' => $name]) }}" @if ($division === $name) aria-current="true" @endif>{{ $name }}</a>
                            @endforeach
                        </div>
                    @endif
                    @if ($division)
                        <input type="hidden" name="division" value="{{ $division }}">
                    @endif
                    <label>
                        <select name="year" aria-label="Year" onchange="this.form.submit()">
                            @foreach ($years as $option)
                                <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                    <noscript><button type="submit">Show</button></noscript>
                </form>
            </div>
        </div>

        <main class="wrap">
            @if ($failed)
                <p class="note bad">Your stats could not be read right now. Reload the page to try again.</p>
            @endif

            <h2>Hours controlled</h2>
            <p class="sub">In UTC. {{ $summary['connections'] }} {{ Str::plural('connection', $summary['connections']) }} and {{ $summary['tags'] }} {{ Str::plural('tag', $summary['tags']) }} controlled in {{ $year }}.</p>
            <div class="cards">
                @foreach ($summary['periods'] as $period)
                    <div class="card @if ($period['current']) now @endif">
                        <div class="card-label">{{ $period['current'] ? 'This month' : 'Last month' }} · {{ $period['label'] }}</div>
                        <div class="card-value">{{ number_format($period['hours'], 1) }}<small>h</small></div>
                    </div>
                @endforeach
                @foreach ($summary['quarters'] as $quarter)
                    <div class="card @if ($quarter['current'] && $year === $now->year) now @endif">
                        <div class="card-label">{{ $quarter['label'] }} {{ $year }}</div>
                        <div class="card-value">{{ number_format($quarter['hours'], 1) }}<small>h</small></div>
                    </div>
                @endforeach
                <div class="card total">
                    <div class="card-label">Total {{ $year }}</div>
                    <div class="card-value">{{ number_format($summary['year'], 1) }}<small>h</small></div>
                </div>
            </div>

            @php $maxMonth = max(array_column($monthly, 'hours')); @endphp
            <h2>Month by month</h2>
            <p class="sub">Hours controlled each month of {{ $year }}.</p>
            <div class="chart" role="group" aria-label="Hours controlled each month of {{ $year }}">
                <div class="cols">
                    @foreach ($monthly as $index => $month)
                        @php $height = $maxMonth > 0 ? round($month['hours'] / $maxMonth * 100, 1) : 0; @endphp
                        <div class="col" tabindex="0" style="--h: {{ $height }}%" aria-label="{{ $month['month'] }}: {{ number_format($month['hours'], 1) }} hours">
                            @if ($month['hours'] > 0)
                                <span class="col-bar"></span>
                            @endif
                            @if ($maxMonth > 0 && $month['hours'] === $maxMonth)
                                <span class="col-label">{{ number_format($month['hours'], 1) }}h</span>
                            @endif
                            <span class="tip">{{ $month['month'] }} · {{ number_format($month['hours'], 1) }} h</span>
                        </div>
                    @endforeach
                </div>
                <div class="months" aria-hidden="true">
                    @foreach ($monthly as $index => $month)
                        <span @if ($year === $now->year && $index + 1 === $now->month) class="now" @endif>{{ $month['label'] }}</span>
                    @endforeach
                </div>
            </div>

            <h2>By position</h2>
            <p class="sub">Hours in {{ $year }} on each kind of position.</p>
            <div class="bars">
                @foreach ($summary['facilities'] as $name => $hours)
                    <div class="bar">
                        <span class="bar-name">{{ $name }}</span>
                        <span class="bar-track"><span class="bar-fill" style="width: {{ $maxFacility > 0 ? round($hours / $maxFacility * 100, 1) : 0 }}%"></span></span>
                        <span class="bar-hours">{{ number_format($hours, 1) }} h</span>
                    </div>
                @endforeach
            </div>

            <h2>Personal bests</h2>
            <p class="sub">Across every connection{{ $division ? " on {$division}" : '' }}.</p>
            <div class="cards">
                <div class="card">
                    <div class="card-label">Longest connection</div>
                    <div class="card-value small">{{ $records['longest'] ? \App\Support\SessionStats::duration((int) $records['longest']['minutes']) : '-' }}</div>
                    @if ($records['longest'])
                        <div class="card-note">{{ $records['longest']['callsign'] }} · {{ \Carbon\CarbonImmutable::parse($records['longest']['logon_at'])->utc()->format('j M Y') }}</div>
                    @endif
                </div>
                <div class="card">
                    <div class="card-label">Most tags in a connection</div>
                    <div class="card-value small">{{ $records['most_tags']['tags_controlled'] ?? 0 }}</div>
                    @if ($records['most_tags'])
                        <div class="card-note">{{ $records['most_tags']['callsign'] }} · {{ \Carbon\CarbonImmutable::parse($records['most_tags']['logon_at'])->utc()->format('j M Y') }}</div>
                    @endif
                </div>
                <div class="card">
                    <div class="card-label">Most tags at once</div>
                    <div class="card-value small">{{ $records['peak']['peak_tags'] ?? 0 }}</div>
                    @if ($records['peak'])
                        <div class="card-note">{{ $records['peak']['callsign'] }} · {{ \Carbon\CarbonImmutable::parse($records['peak']['logon_at'])->utc()->format('j M Y') }}</div>
                    @endif
                </div>
                <div class="card">
                    <div class="card-label">Most-worked position</div>
                    <div class="card-value mono">{{ $records['top_position']['callsign'] ?? '-' }}</div>
                    @if ($records['top_position'])
                        <div class="card-note">{{ number_format($records['top_position']['hours'], 1) }} h</div>
                    @endif
                </div>
                <div class="card @if ($records['streak'] > 0) now @endif">
                    <div class="card-label">Weekly streak</div>
                    <div class="card-value small">{{ $records['streak'] }} {{ Str::plural('week', $records['streak']) }}</div>
                    <div class="card-note">Best: {{ $records['best_streak'] }} {{ Str::plural('week', $records['best_streak']) }}</div>
                </div>
            </div>

            @if (count($events) > 0)
                <h2>Events</h2>
                <p class="sub">VATPAC events you controlled in: your time connected and the tags that became yours inside each event's hours.</p>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Date</th><th>Event</th><th class="num">Hours</th><th class="num">Tags</th><th>Callsigns</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($events as $event)
                                <tr>
                                    <td class="when">{{ $event['start']->format('D j M Y') }}</td>
                                    <td><a class="badge event" href="/records/{{ $event['slug'] ?? $event['id'] }}" title="Play back {{ $event['name'] }}">{{ $event['name'] }}</a></td>
                                    <td class="num">{{ number_format($event['hours'], 1) }}</td>
                                    <td class="num">{{ $event['tags'] }}</td>
                                    <td class="sectors">{{ implode(' ', $event['callsigns']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h2>Connections</h2>
            <p class="sub">Most recent first. A tag counts once it has been yours for a minute, and once per connection.</p>
            @if (count($sessions) === 0)
                <p class="note">No connections recorded{{ $division ? " on {$division}" : '' }} in {{ $year }} yet. Each connection appears here as you control.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Callsign</th>
                                <th class="num">Time</th>
                                <th class="num">Tags</th>
                                <th class="num">Peak</th>
                                <th class="num" title="Handed to another controller / handed to you">Handoffs</th>
                                <th>Busiest hour</th>
                                <th>Sectors</th>
                                <th>Event</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $session)
                                @php
                                    $logon = \Carbon\CarbonImmutable::parse($session['logon_at'])->utc();
                                    $sectors = $session['sectors'] ?? [];
                                    $rating = \App\Support\SessionStats::rating($session['rating'] ?? null);
                                @endphp
                                <tr>
                                    <td class="when">{{ $logon->format('D j M Y') }}<small>{{ $logon->format('H:i') }}z</small></td>
                                    <td class="cs">
                                        <span class="cs-line">
                                            <span class="cs-name">{{ $session['callsign'] }}</span>
                                            @if ($session['plugin'] ?? false)
                                                <span class="badge plugin" title="Connected with the OzServer plugin">OzServer</span>
                                            @endif
                                            @if ($session['division'] ?? null)
                                                <span class="badge div">{{ $session['division'] }}</span>
                                            @endif
                                        </span>
                                        <small>{{ $session['facility_type'] ?? '' }}{{ $rating ? " · {$rating}" : '' }}</small>
                                    </td>
                                    <td class="num">
                                        @if ($session['online'] ?? false)
                                            <span class="badge online">Online</span>
                                        @endif
                                        {{ \App\Support\SessionStats::duration((int) ($session['minutes'] ?? 0)) }}
                                    </td>
                                    <td class="num">{{ $session['tags_controlled'] ?? 0 }}</td>
                                    <td class="num">{{ $session['peak_tags'] ?? 0 }}</td>
                                    <td class="num" title="{{ $session['handoffs_out'] ?? 0 }} handed on, {{ $session['handoffs_in'] ?? 0 }} received">{{ $session['handoffs_out'] ?? 0 }} out<small>{{ $session['handoffs_in'] ?? 0 }} in</small></td>
                                    <td class="when">
                                        @if (! empty($session['busiest_hour']['tags']))
                                            {{ $session['busiest_hour']['tags'] }} {{ Str::plural('tag', $session['busiest_hour']['tags']) }}
                                            <small>{{ \Carbon\CarbonImmutable::parse($session['busiest_hour']['at'])->utc()->format('H:i') }}z</small>
                                        @else
                                            <span class="sub">-</span>
                                        @endif
                                    </td>
                                    <td class="sectors">
                                        {{ implode(' ', array_slice($sectors, 0, 10)) }}{{ count($sectors) > 10 ? ' +'.(count($sectors) - 10) : '' }}
                                    </td>
                                    <td>
                                        @foreach ($session['events'] ?? [] as $event)
                                            <a class="badge event" href="/records/{{ $event['slug'] ?? $event['id'] }}" title="Play back {{ $event['name'] }}">{{ $event['name'] }}</a>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="legend">Peak: the most tags held at once. Busiest hour: the clock hour in which most tags became yours.</p>
            @endif
        </main>

        <footer>
            <div class="wrap">
                <span class="foot-brand">
                    @include('partials.mark', ['ring' => 'currentColor', 'held' => 'var(--accent)'])
                    OzServer &mdash; &copy; Joshua Micallef | 2026{{ date('Y') > 2026 ? '-'.date('Y') : '' }}
                </span>
                <a href="/">Home</a>
                <a href="/live-map">Live map</a>
                <a href="/records">Records</a>
                @include('partials.ozsystems')
            </div>
        </footer>
    </body>
</html>
