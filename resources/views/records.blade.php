<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Event records | OzServer</title>
        @include('partials.icons')
        <meta name="description" content="VATSIM events in Australia, New Zealand and Mexico recorded by OzServer: who controlled what, and where the traffic was, played back on a map.">
        @include('partials.fonts')
        <style>
            /* The how-to guide's page: the night band across the top, then the list. */
            :root {
                --night: #060A13; --ice: #EEF2FB; --ice-dim: #9AA6C2; --plugin: #5B8CFF;
                --bg: #F7F8FA; --fg: #0A0F1C; --text: #2A3246; --muted: #5A6377; --rule: #DCE0E8; --tint: #ECEFF4;
                --accent: #2450E6; --bad: #B3261E; --good: #177245;
                --sans: "Geist", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
                --mono: "Geist Mono", ui-monospace, "Cascadia Mono", Consolas, monospace;
                --topbar: 64px; --measure: 1180px;
            }
            @media (prefers-color-scheme: dark) {
                :root { --bg: #0A0E18; --fg: #EEF2FB; --text: #C9D1E3; --muted: #96A1BA; --rule: #1E273A; --tint: #131B2C; --accent: #86A6FF; --bad: #f87171; --good: #4ade80; color-scheme: dark; }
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
            .oz-intro p { margin: 18px 0 0; color: #C3CBDD; font-size: 18px; line-height: 1.5; max-width: 38em; }

            h2 { margin: 44px 0 0; font-size: 22px; letter-spacing: -.02em; font-weight: 600; color: var(--fg); }
            .ev { display: grid; grid-template-columns: 200px minmax(0, 1fr) auto; gap: 24px; align-items: center; padding: 18px 0; border-top: 1px solid var(--rule); text-decoration: none; }
            h2 + .ev { margin-top: 14px; }
            a.ev:hover .ev-name { color: var(--accent); }
            .ev img, .ev .ev-blank { display: block; width: 200px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 10px; background: var(--tint); }
            .ev-name { margin: 0; font-size: 19px; line-height: 1.25; letter-spacing: -.012em; font-weight: 600; color: var(--fg); overflow-wrap: anywhere; }
            .ev-when { margin: 4px 0 0; color: var(--muted); font-size: 15px; }
            .ev-ads { margin: 8px 0 0; font: 500 13px/1.5 var(--mono); color: var(--muted); overflow-wrap: anywhere; }
            .ev-state { font-size: 14.5px; font-weight: 500; white-space: nowrap; color: var(--muted); }
            .ev-state.watch { color: var(--accent); }
            .ev-state.rec { color: var(--bad); }
            .ev-seen { margin: 6px 0 0; font-size: 13.5px; font-weight: 500; color: var(--muted); }
            .ev-seen.yes { color: var(--good); }
            .oz-intro .oz-hint { margin-top: 10px; font-size: 15px; color: var(--ice-dim); }
            .oz-intro .oz-hint a { color: var(--ice); }
            .note { margin: 40px 0 0; color: var(--muted); }
            .ev-region { margin: 2px 0 0; font-size: 13.5px; font-weight: 500; color: var(--muted); }
            /* Which events are listed, and in what order. */
            .oz-filter { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin-top: 32px; }
            .oz-chips { display: flex; flex-wrap: wrap; gap: 6px; }
            .oz-chips button { font: 500 14px/1 var(--sans); padding: 8px 13px; border-radius: 999px; border: 1px solid var(--rule); background: none; color: var(--muted); cursor: pointer; }
            .oz-chips button:hover { color: var(--fg); }
            .oz-chips button[aria-pressed="true"] { background: var(--fg); border-color: var(--fg); color: var(--bg); }
            .oz-filter select { margin-left: auto; font: 500 14px/1 var(--sans); padding: 7px 10px; border-radius: 8px; border: 1px solid var(--rule); background: var(--bg); color: var(--text); }

            footer { margin-top: 56px; border-top: 1px solid var(--rule); padding-block: 34px; font-size: 14px; color: var(--muted); }
            footer .wrap { display: flex; flex-wrap: wrap; gap: 10px 28px; align-items: center; }
            .foot-brand { display: inline-flex; align-items: center; gap: 9px; color: var(--fg); }
            .foot-brand svg { width: 18px; height: 18px; flex: none; }
            footer a { text-decoration: none; }
            footer a:hover { color: var(--fg); }
            @media (max-width: 700px) {
                .oz-links { gap: 18px; }
                .ev { grid-template-columns: minmax(0, 1fr); gap: 10px; }
                .ev img { width: 100%; }
                .ev .ev-blank { display: none; }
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
                    <a href="/records" aria-current="page">Records</a>
                    <a href="/how-to">How-to Guide</a>
                    @if ($signedIn)
                        <a href="/my-stats">My stats</a>
                        <a href="/auth/logout">Log out</a>
                    @else
                        <a href="/auth/sso/login">Log in</a>
                    @endif
                </nav>
            </div>
        </header>
        <div class="oz-intro">
            <div class="wrap">
                <h1>Event records</h1>
                <p>Events in Australia, New Zealand and Mexico as OzServer saw them. Open one to play it back: who controlled which airspace, where the traffic was, and who it was with.</p>
                @unless ($signedIn)
                    <p class="oz-hint"><a href="/auth/sso/login">Log in</a> to see which events you have already watched.</p>
                @endunless
            </div>
        </div>

        <div class="wrap oz-filter">
            <div class="oz-chips" id="regions" role="group" aria-label="Region"></div>
            <select id="sort" aria-label="Order of past events">
                <option value="newest">Newest first</option>
                <option value="oldest">Oldest first</option>
            </select>
        </div>
        <main class="wrap" id="events" aria-live="polite"><p class="note">Loading events…</p></main>

        <footer>
            <div class="wrap">
                <span class="foot-brand">
                    @include('partials.mark', ['ring' => 'currentColor', 'held' => 'var(--accent)'])
                    OzServer &mdash; &copy; Joshua Micallef | 2026{{ date('Y') > 2026 ? '-'.date('Y') : '' }}
                </span>
                <a href="/">Home</a>
                <a href="/live-map">Live map</a>
                <a href="https://github.com/JoshuaMicallefYBSU/OzServer-Plugin">GitHub</a>
                @include('partials.ozsystems')
            </div>
        </footer>

        <script>
            const apiBaseUrl = @json(rtrim(config('services.ozserver_api.url'), '/'));
            const root = document.getElementById('events');
            // Signed in: the events this member has opened, by slug or VATSIM id, with when they first
            // did (App\Support\EventViews). Nobody else's openings are kept.
            const SIGNED_IN = @json($signedIn);
            const VIEWED = @json((object) $viewed);

            // Every name here comes from VATSIM's event list, so it goes in as text, never as markup.
            function el(tag, className, text) {
                const node = document.createElement(tag);
                if (className) node.className = className;
                if (text !== undefined) node.textContent = text;
                return node;
            }

            function when(event) {
                const from = new Date(event.start_time), to = new Date(event.end_time);
                const day = (d) => d.toLocaleDateString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
                const time = (d) => d.toISOString().slice(11, 16) + 'z';
                return day(from) === day(to) ? `${day(from)}, ${time(from)} to ${time(to)}` : `${day(from)} ${time(from)} to ${day(to)} ${time(to)}`;
            }

            const STATES = {
                recorded: ['Watch', 'watch'], recording: ['Recording now', 'rec'], upcoming: ['Not started', ''], missing: ['No recording', ''],
            };

            function row(event) {
                const watchable = event.frame_count > 0;
                const item = el(watchable ? 'a' : 'div', 'ev');
                if (watchable) item.href = `/records/${event.slug ?? event.id}`;
                if (event.banner) {
                    const img = el('img');
                    img.loading = 'lazy';
                    img.alt = '';
                    img.referrerPolicy = 'no-referrer';
                    img.addEventListener('error', () => img.replaceWith(el('span', 'ev-blank')));
                    img.src = event.banner;
                    item.append(img);
                } else {
                    item.append(el('span', 'ev-blank'));
                }
                const text = el('div');
                text.append(el('h3', 'ev-name', event.name), el('p', 'ev-when', when(event)));
                const regions = (event.regions ?? []).map((value) => REGIONS.find((r) => r.value === value)?.label ?? value);
                if (regions.length) text.append(el('p', 'ev-region', regions.join(' · ')));
                if (SIGNED_IN && watchable) {
                    const viewedAt = VIEWED[event.slug] ?? VIEWED[String(event.id)];
                    const date = viewedAt && new Date(viewedAt).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' });
                    text.append(el('p', viewedAt ? 'ev-seen yes' : 'ev-seen', viewedAt ? `Viewed ${date}` : 'Not viewed yet'));
                }
                if (event.airports.length) text.append(el('p', 'ev-ads', event.airports.slice(0, 12).join('  ') + (event.airports.length > 12 ? `  +${event.airports.length - 12}` : '')));
                const [label, className] = STATES[event.status] ?? ['', ''];
                item.append(text, el('span', `ev-state ${className}`, label));
                return item;
            }

            // The regions an event can be in (the API's /regions), each event naming its own from the
            // VATSIM divisions that organised it. Which one is shown, and the order of past events, are
            // kept in the address (?region=new-zealand&sort=oldest) so a filtered list can be shared,
            // and in this browser for next time.
            let REGIONS = [
                { value: 'australia', label: 'Australia' },
                { value: 'new-zealand', label: 'New Zealand' },
                { value: 'mexico', label: 'Mexico' },
            ];
            const params = new URLSearchParams(window.location.search);
            const stored = (key) => { try { return localStorage.getItem(key); } catch { return null; } };
            const filter = {
                region: params.get('region') ?? stored('oz-records-region') ?? '',
                sort: params.get('sort') ?? stored('oz-records-sort') ?? 'newest',
            };
            let events = null;

            function renderFilter() {
                const chips = [{ value: '', label: 'All regions' }, ...REGIONS].map((r) => {
                    const button = el('button', '', r.label);
                    button.type = 'button';
                    button.dataset.region = r.value;
                    button.setAttribute('aria-pressed', String(filter.region === r.value));
                    return button;
                });
                document.getElementById('regions').replaceChildren(...chips);
                document.getElementById('sort').value = filter.sort === 'oldest' ? 'oldest' : 'newest';
            }

            function saveFilter() {
                const url = new URL(window.location.href);
                for (const [key, value, fallback] of [['region', filter.region, ''], ['sort', filter.sort, 'newest']]) {
                    if (value === fallback) url.searchParams.delete(key); else url.searchParams.set(key, value);
                    try { localStorage.setItem(`oz-records-${key}`, value); } catch { /* private browsing */ }
                }
                history.replaceState(null, '', url);
            }

            document.getElementById('regions').addEventListener('click', (event) => {
                const button = event.target.closest('[data-region]');
                if (!button) return;
                filter.region = button.dataset.region;
                saveFilter();
                renderFilter();
                render();
            });
            document.getElementById('sort').addEventListener('change', (event) => {
                filter.sort = event.target.value;
                saveFilter();
                render();
            });

            function render() {
                if (!events) return;
                const label = REGIONS.find((r) => r.value === filter.region)?.label;
                const shown = filter.region ? events.filter((e) => (e.regions ?? []).includes(filter.region)) : events;
                const of = (...states) => shown.filter((e) => states.includes(e.status));
                const past = of('recorded', 'missing');
                const sections = [
                    ['On now', of('recording')],
                    ['Past events', filter.sort === 'oldest' ? past.reverse() : past],
                    ['Coming up', of('upcoming').reverse()],
                ].filter(([, list]) => list.length);
                root.replaceChildren(...sections.flatMap(([title, list]) => [el('h2', '', title), ...list.map(row)]));
                if (!sections.length) {
                    root.append(el('p', 'note', label
                        ? `No events in ${label} are listed yet. Each one is recorded as it happens and appears here.`
                        : 'No events are listed yet. Each one is recorded as it happens and appears here.'));
                }
            }

            async function load() {
                try {
                    const response = await fetch(apiBaseUrl + '/api/v1/records', { headers: { Accept: 'application/json' } });
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    events = await response.json();
                } catch (error) {
                    console.warn(error);
                    // A list already on the page stays there.
                    if (!root.querySelector('.ev')) root.replaceChildren(el('p', 'note', 'The list of events could not be read. Reload the page to try again.'));
                    return;
                }
                render();
            }

            renderFilter();
            fetch(apiBaseUrl + '/api/v1/regions', { headers: { Accept: 'application/json' } })
                .then((response) => response.ok ? response.json() : null)
                .then((regions) => {
                    if (!Array.isArray(regions) || !regions.length) return;
                    REGIONS = regions;
                    renderFilter();
                    render();
                })
                .catch(() => {});
            load();
            setInterval(load, 60000);
        </script>
    </body>
</html>
