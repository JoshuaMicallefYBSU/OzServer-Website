{{-- The live map, and - with $review, an event's slug or VATSIM id - the same map playing back that event's
     recording (/records/{event}). --}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>OzServer | {{ isset($review) ? 'Event review' : 'Live Map' }}</title>
        @include('partials.icons')
        <meta name="mapbox-token" content="{{ config('services.mapbox.token') }}">
        <link href="https://api.mapbox.com/mapbox-gl-js/v3.9.0/mapbox-gl.css" rel="stylesheet">
        <script src="https://api.mapbox.com/mapbox-gl-js/v3.9.0/mapbox-gl.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/polygon-clipping@0.15.7/dist/polygon-clipping.umd.min.js"></script>
        @include('partials.fonts')
        <style>
            /* The homepage's night palette and type, on a working tool. */
            :root {
                --bg: rgba(8, 13, 24, 0.92);
                --line: rgba(150, 172, 225, 0.16);
                --text: #EEF2FB;
                --muted: #9AA6C2;
                --faint: #66728F;
                --accent: #7FA2FF;
                --warn: #fb923c;
                --bad: #f87171;
                --good: #4ade80;
                --mono: "Geist Mono", ui-monospace, "Cascadia Mono", Consolas, monospace;
                --sans: "Geist", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            }
            * { box-sizing: border-box; }
            html, body { margin: 0; height: 100%; background: #060A13; color: var(--text); font-family: var(--sans); font-size: 13.5px; -webkit-font-smoothing: antialiased; }
            #map { position: absolute; inset: 0; }
            button { font: inherit; color: inherit; }

            .oz-panel {
                position: absolute; z-index: 2; background: var(--bg);
                border: 1px solid var(--line); border-radius: 14px;
                backdrop-filter: blur(8px); box-shadow: 0 12px 34px rgba(0, 0, 0, 0.4);
            }

            /* ---------- top bar ---------- */
            .oz-topbar { top: 12px; left: 12px; right: 12px; height: 48px; display: flex; align-items: center; gap: 16px; padding: 0 14px; }
            .oz-brand { display: inline-flex; align-items: center; gap: 9px; font-weight: 600; font-size: 16px; letter-spacing: -0.01em; white-space: nowrap; color: var(--text); text-decoration: none; }
            .oz-brand svg { width: 22px; height: 22px; }
            .oz-brand span { color: var(--muted); font-weight: 400; }
            .oz-topbar select {
                background: #0E1626; color: var(--text); border: 1px solid rgba(255, 255, 255, 0.15);
                border-radius: 6px; padding: 4px 8px; font: inherit;
            }
            .oz-stats { display: flex; gap: 14px; flex: 1; overflow: hidden; }
            .oz-stat { display: flex; flex-direction: column; line-height: 1.1; white-space: nowrap; }
            .oz-stat b { font-size: 16px; font-weight: 500; font-variant-numeric: tabular-nums; }
            .oz-stat small { font-size: 11.5px; color: var(--muted); }
            .oz-stat.warn b { color: var(--warn); }
            .oz-btn {
                background: #0E1626; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 8px; padding: 6px 11px;
                cursor: pointer; white-space: nowrap; font-size: 12.5px;
            }
            .oz-btn:hover { border-color: rgba(255, 255, 255, 0.35); }
            .oz-btn.on { background: rgba(91, 140, 255, 0.15); border-color: rgba(91, 140, 255, 0.6); color: var(--accent); }
            /* Airspace region toggles: one per region (Australia, Mexico), each switching that whole
               airspace - sectors, aircraft, ATIS and its entries in the lists - on or off. */
            .oz-regions { display: flex; gap: 4px; }
            .oz-regions .oz-btn { color: var(--faint); }
            .oz-regions .oz-btn.on { color: var(--accent); }
            .oz-live { display: flex; align-items: center; gap: 6px; color: var(--muted); font-size: 11px; white-space: nowrap; }
            .oz-live i { width: 8px; height: 8px; border-radius: 50%; background: var(--faint); display: inline-block; }
            .oz-live.on i { background: var(--good); box-shadow: 0 0 0 3px rgba(74, 222, 128, 0.2); }

            /* ---------- sidebar ---------- */
            .oz-sidebar { top: 72px; left: 12px; bottom: 12px; width: 340px; display: flex; flex-direction: column; overflow: hidden; }
            .oz-tabs { display: flex; border-bottom: 1px solid var(--line); }
            .oz-tabs button {
                flex: 1; background: none; border: 0; padding: 11px 4px; cursor: pointer; color: var(--muted);
                font-size: 12.5px; font-weight: 500; border-bottom: 2px solid transparent;
            }
            .oz-tabs button.active { color: var(--text); border-bottom-color: var(--text); }
            .oz-tabs .oz-badge { margin-left: 4px; }
            .oz-tab-body { flex: 1; overflow-y: auto; padding: 8px; }
            .oz-tab-body[hidden] { display: none; }
            .oz-search {
                width: 100%; margin-bottom: 8px; background: #0E1626; border: 1px solid rgba(255, 255, 255, 0.12);
                color: var(--text); border-radius: 6px; padding: 6px 8px; font: inherit;
            }
            .oz-section-title { margin: 12px 4px 6px; font-size: 11.5px; color: var(--muted); }
            .oz-empty { color: var(--faint); padding: 8px 4px; }

            .oz-row {
                display: flex; align-items: center; gap: 8px; width: 100%; text-align: left;
                background: none; border: 1px solid transparent; border-radius: 8px; padding: 7px 8px; cursor: pointer;
            }
            .oz-row:hover { background: rgba(255, 255, 255, 0.04); }
            .oz-row.selected { background: rgba(91, 140, 255, 0.08); border-color: rgba(91, 140, 255, 0.35); }
            .oz-row .oz-main { flex: 1; min-width: 0; }
            .oz-row .oz-title { font-family: var(--mono); font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .oz-row .oz-sub { color: var(--muted); font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .oz-row .oz-right { color: var(--muted); font-family: var(--mono); font-size: 11px; text-align: right; white-space: nowrap; }

            .oz-swatch { width: 10px; height: 10px; border-radius: 3px; flex-shrink: 0; background: var(--c, var(--faint)); }
            .oz-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; background: var(--good); }
            .oz-dot.stale { background: var(--warn); }
            .oz-dot.off { background: var(--faint); }

            .oz-badge {
                display: inline-block; font-size: 10.5px; font-weight: 700;
                padding: 1px 5px; border-radius: 4px; background: rgba(255, 255, 255, 0.08); color: var(--muted); vertical-align: 1px;
            }
            .oz-badge[hidden] { display: none; }
            .oz-badge.flow { background: rgba(167, 139, 250, 0.18); color: #c4b5fd; }
            .oz-badge.warn { background: rgba(251, 146, 60, 0.18); color: var(--warn); }
            .oz-badge.bad { background: rgba(248, 113, 113, 0.18); color: var(--bad); }
            .oz-badge.good { background: rgba(74, 222, 128, 0.15); color: var(--good); }
            .oz-badge.accent { background: rgba(91, 140, 255, 0.15); color: var(--accent); }

            .oz-chip {
                display: inline-flex; align-items: center; gap: 5px; margin: 2px 3px 2px 0; padding: 2px 7px;
                border-radius: 999px; border: 1px solid color-mix(in srgb, var(--c, #64748b) 60%, transparent);
                background: color-mix(in srgb, var(--c, #64748b) 16%, transparent); cursor: pointer;
                font-family: var(--mono); font-size: 11px; white-space: nowrap;
            }
            .oz-chip:hover { background: color-mix(in srgb, var(--c, #64748b) 30%, transparent); }
            .oz-chip.plain { --c: #64748b; }
            .oz-chip.current { outline: 2px solid #fff; outline-offset: 1px; }

            /* ---------- detail panel ---------- */
            .oz-detail { top: 72px; right: 12px; width: 360px; max-height: calc(100% - 140px); overflow-y: auto; padding: 14px 16px 16px; }
            .oz-detail[hidden] { display: none; }
            .oz-detail-head { display: flex; align-items: flex-start; gap: 10px; }
            .oz-detail-head .oz-swatch { width: 14px; height: 14px; margin-top: 4px; }
            .oz-detail h2 { margin: 0; font-size: 18px; font-weight: 500; font-family: var(--mono); }
            .oz-detail .oz-kind { font-size: 11.5px; color: var(--muted); }
            .oz-close { margin-left: auto; background: none; border: 0; color: var(--muted); cursor: pointer; font-size: 18px; line-height: 1; }
            .oz-close:hover { color: var(--text); }
            .oz-kv { display: grid; grid-template-columns: 110px 1fr; gap: 4px 10px; margin-top: 12px; }
            .oz-kv dt { color: var(--muted); }
            .oz-kv dd { margin: 0; font-family: var(--mono); word-break: break-word; }
            .oz-block { margin-top: 14px; }
            .oz-block h4 { margin: 0 0 6px; font-size: 11.5px; color: var(--muted); font-weight: 600; }
            .oz-note-box { margin-top: 12px; padding: 8px 10px; border-radius: 8px; font-size: 12px; line-height: 1.4; }
            .oz-note-box.flow { background: rgba(167, 139, 250, 0.1); border: 1px solid rgba(167, 139, 250, 0.3); color: #ddd6fe; }
            .oz-note-box.warn { background: rgba(251, 146, 60, 0.08); border: 1px solid rgba(251, 146, 60, 0.3); color: #fed7aa; }
            .oz-route { font-family: var(--mono); font-size: 11px; color: var(--muted); word-break: break-word; }
            .oz-table { width: 100%; border-collapse: collapse; font-size: 12px; }
            .oz-table td { padding: 3px 4px; border-top: 1px solid var(--line); vertical-align: top; }
            .oz-table td:first-child { font-family: var(--mono); }
            .oz-table tr { cursor: pointer; }
            .oz-table.plain tr { cursor: default; }
            .oz-table th { text-align: left; font-weight: 500; color: var(--muted); padding: 3px 4px; }
            .oz-table tr:hover td { background: rgba(255, 255, 255, 0.03); }
            .oz-also { margin-top: 12px; padding-top: 10px; border-top: 1px dashed var(--line); color: var(--muted); font-size: 11px; }

            /* ---------- activity ---------- */
            .oz-feed-item { display: flex; gap: 8px; padding: 6px 4px; border-bottom: 1px solid var(--line); cursor: pointer; line-height: 1.35; }
            .oz-feed-item:hover { background: rgba(255, 255, 255, 0.03); }
            .oz-feed-item time { font-family: var(--mono); font-size: 11px; color: var(--faint); flex-shrink: 0; padding-top: 1px; }
            .oz-feed-item .oz-icon { flex-shrink: 0; width: 16px; text-align: center; }
            .oz-feed-item b { font-family: var(--mono); font-weight: 600; }

            /* ---------- layers ---------- */
            .oz-layers { border-top: 1px solid var(--line); padding: 8px 10px; display: flex; flex-wrap: wrap; gap: 4px 12px; }
            .oz-layers label { display: flex; align-items: center; gap: 5px; color: var(--muted); font-size: 11px; cursor: pointer; }
            .oz-legend { border-top: 1px solid var(--line); padding: 8px 10px; display: flex; flex-wrap: wrap; gap: 4px 12px; color: var(--faint); font-size: 11.5px; }
            .oz-legend span { display: inline-flex; align-items: center; gap: 5px; }
            .oz-legend .l-req { width: 14px; border-top: 2px dashed var(--warn); }
            .oz-legend .l-sel { width: 14px; border-top: 2px solid #fff; }
            .oz-legend .l-ho { width: 9px; height: 9px; border-radius: 50%; border: 2px solid var(--warn); }
            .oz-legend .l-box { width: 8px; height: 8px; border: 2px solid #94a3b8; }
            .oz-legend .l-tri { width: 0; height: 0; border-left: 5px solid transparent; border-right: 5px solid transparent; border-bottom: 10px solid var(--c); }

            .oz-filters { border-top: 1px solid var(--line); padding: 8px 10px 2px; }
            .oz-filter-row { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
            .oz-filter-row > span { width: 46px; font-size: 11.5px; color: var(--muted); }
            .oz-filter-row > div { display: flex; gap: 4px; flex-wrap: wrap; }
            .oz-toggle {
                padding: 2px 8px; border-radius: 999px; font-size: 11px; font-family: var(--mono); cursor: pointer;
                border: 1px solid rgba(255, 255, 255, 0.14); background: transparent; color: var(--faint);
            }
            .oz-toggle.on { background: rgba(91, 140, 255, 0.2); border-color: rgba(132, 168, 255, 0.55); color: var(--text); }
            .oz-filter-row[data-offline] .oz-toggle.on { background: rgba(71, 85, 105, 0.35); }

            /* Aerodrome counts: activated FDRs not yet departed, and completed ones. */
            .oz-ad {
                display: flex; align-items: center; gap: 5px; padding: 2px 6px; border-radius: 4px; cursor: pointer;
                background: rgba(15, 23, 42, 0.92); border: 1px solid rgba(255, 255, 255, 0.12);
                font-family: var(--mono); font-size: 11px; line-height: 1.2; white-space: nowrap;
            }
            .oz-ad b { color: #f1f5f9; }
            .oz-ad .up { color: #4ade80; }
            .oz-ad .down { color: #f87171; }
            .oz-ad.selected { border-color: #fff; }
            .oz-ad-popup { font-size: 12px; min-width: 240px; }
            .oz-ad-popup h3 { margin: 0 0 6px; font-size: 14px; font-family: var(--mono); }
            .oz-ad-popup h4 { margin: 8px 0 4px; font-size: 11.5px; color: var(--muted); }
            .oz-ad-popup table { width: 100%; border-collapse: collapse; }
            .oz-ad-popup td { padding: 2px 4px; border-top: 1px solid var(--line); font-family: var(--mono); font-size: 11px; white-space: nowrap; }
            .oz-ad-popup td:first-child { color: #f1f5f9; font-weight: 600; }
            .oz-ad-popup-wrap .mapboxgl-popup-content { max-height: 50vh; overflow-y: auto; }
            .oz-ad-popup tr { cursor: pointer; }
            .oz-ad-popup tr:hover td { background: rgba(255, 255, 255, 0.05); }

            /* ---------- markers ---------- */
            /* No position here: Mapbox positions markers absolutely, which also anchors the ::before/::after rings. */
            .oz-ac { cursor: pointer; transition: opacity 0.2s; }
            .oz-ac svg { display: block; filter: drop-shadow(0 0 2px rgba(0, 0, 0, 0.8)); }
            .oz-ac .oz-ac-label {
                position: absolute; left: 14px; top: -4px; font-family: var(--mono); font-size: 11.5px; white-space: nowrap;
                color: var(--c, #cbd5e1); text-shadow: 0 0 3px #000, 0 0 3px #000; pointer-events: none; display: none;
            }
            body.show-ac-labels .oz-ac .oz-ac-label { display: block; }
            .oz-ac.dim { opacity: 0.22; }
            .oz-ac.handover::after {
                content: ""; position: absolute; inset: -5px; border-radius: 50%; border: 2px solid var(--warn);
                animation: oz-pulse 1.2s ease-out infinite;
            }
            .oz-ac.selected::before {
                content: ""; position: absolute; inset: -7px; border-radius: 50%; border: 2px solid #fff;
            }
            @keyframes oz-pulse { from { opacity: 1; transform: scale(0.8); } to { opacity: 0; transform: scale(1.6); } }

            /* Dark red: the ATIS station is connected to the network right now. Light grey (.saved): the
               station has gone and this is the last ATIS the server still holds for the airport. */
            .oz-atis-marker {
                width: 22px; height: 22px; border-radius: 50%; background: #7f1d1d; border: 2px solid #b91c1c; color: #fee2e2;
                display: flex; align-items: center; justify-content: center; font-size: 11.5px; font-weight: 700; cursor: pointer;
            }
            .oz-atis-marker.saved { background: #cbd5e1; border-color: #94a3b8; color: #1e293b; }
            .oz-legend .l-atis { width: 9px; height: 9px; border-radius: 50%; background: #7f1d1d; border: 2px solid #b91c1c; }
            .oz-legend .l-atis.saved { background: #cbd5e1; border-color: #94a3b8; }

            .mapboxgl-popup-content { background: #0E1626; color: var(--text); border: 1px solid var(--line); border-radius: 8px; }
            .mapboxgl-popup-tip { display: none; }
            .mapboxgl-ctrl-bottom-left { left: 364px; }

            @media (max-width: 900px) {
                .oz-sidebar { width: calc(100% - 24px); top: auto; height: 42%; }
                .oz-detail { width: calc(100% - 24px); top: 72px; max-height: 45%; }
                .oz-stats .oz-stat:nth-child(n+3) { display: none; }
                .mapboxgl-ctrl-bottom-left { left: 0; }
            }
            /* ---------- embedded (?embed=1, as the /console shows it) ---------- */
            /* The map alone with its stats: the sidebar and detail panel are the console's job there, and
               the server comes from the URL. */
            .oz-embed .oz-sidebar, .oz-embed .oz-detail, .oz-embed #oz-server-select, .oz-embed #oz-routes-btn { display: none !important; }
            .oz-embed .oz-topbar { top: 8px; left: 8px; right: 8px; height: 38px; }

            /* ---------- event review (/records/{event}): the player in place of the live controls ---------- */
            /* A review is of sectors and flights: requests, activity and ATIS are the live map's. */
            .oz-review #oz-server-select, .oz-review #oz-live, .oz-review .oz-live-only { display: none !important; }
            .oz-review .oz-detail { max-height: calc(100% - 156px); }
            .oz-review .mapboxgl-ctrl-bottom-right, .oz-review .mapboxgl-ctrl-bottom-left { bottom: 76px; }
            .oz-review .oz-topbar .oz-btn { text-decoration: none; color: var(--text); }
            .oz-event { max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; }
            .oz-player { left: 364px; right: 12px; bottom: 12px; height: 60px; display: flex; align-items: center; gap: 12px; padding: 0 14px; }
            .oz-player #oz-play { width: 74px; }
            .oz-player input[type=range] { flex: 1; min-width: 60px; accent-color: var(--accent); margin: 0; }
            .oz-track { flex: 1; min-width: 60px; display: flex; flex-direction: column; gap: 5px; }
            /* Which part of the recording is the event itself, the rest being what led up to it and after. */
            .oz-track i { display: block; height: 3px; border-radius: 2px; margin: 0 8px; background: rgba(255, 255, 255, .12); }
            .oz-clock { font-family: var(--mono); font-size: 15px; line-height: 1.15; font-variant-numeric: tabular-nums; white-space: nowrap; min-width: 96px; }
            .oz-clock small { display: block; font-size: 11px; color: var(--muted); }
            .oz-player select { background: #0E1626; color: var(--text); border: 1px solid rgba(255, 255, 255, .15); border-radius: 6px; padding: 5px 6px; font: inherit; }
            .oz-message { top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 5; padding: 22px 26px; max-width: 420px; text-align: center; line-height: 1.5; }
            .oz-message[hidden] { display: none; }
            .oz-message a { color: var(--accent); }
            /* All ATC: every controller of the event, by name, with each connection's times. */
            .oz-evc-range { display: grid; grid-template-columns: 1fr 1fr auto; gap: 6px; align-items: end; margin-bottom: 6px; }
            .oz-evc-range label { display: grid; gap: 2px; color: var(--faint); font-size: 11px; }
            .oz-evc-range .oz-search { margin: 0; font-family: var(--mono); color-scheme: dark; }
            .oz-evc-range .oz-btn { padding: 6px 8px; }
            .oz-evc-summary { color: var(--muted); font-size: 11.5px; margin: 2px 4px 6px; }
            .oz-evc { padding: 7px 6px; border-bottom: 1px solid var(--line); }
            .oz-evc .top { display: flex; align-items: baseline; gap: 6px; }
            .oz-evc .nm { font-weight: 600; }
            .oz-evc .cid { color: var(--faint); font-size: 11px; }
            .oz-evc .dur { margin-left: auto; color: var(--muted); font-size: 11.5px; font-variant-numeric: tabular-nums; }
            .oz-evc .conn { display: flex; gap: 10px; width: 100%; background: none; border: 0; padding: 1px 0; color: var(--text); font: inherit; font-size: 12px; text-align: left; cursor: pointer; font-variant-numeric: tabular-nums; }
            .oz-evc .conn:hover { color: var(--accent); }
            .oz-evc .conn .cs { font-family: var(--mono); min-width: 104px; }
            .oz-evc .conn .now { color: var(--good); }
            @media (max-width: 900px) {
                .oz-player { left: 12px; bottom: calc(42% + 22px); gap: 8px; }
                .oz-review .oz-detail { max-height: 34%; }
                .oz-review .mapboxgl-ctrl-bottom-right, .oz-review .mapboxgl-ctrl-bottom-left { bottom: calc(42% + 86px); }
                .oz-clock small { display: none; }
            }
        </style>
    </head>
    <body @class(['oz-review' => isset($review)])>
        @include('partials.flash')
        <div id="map"></div>

        <header class="oz-panel oz-topbar">
            <a class="oz-brand" href="/" title="OzServer home">@include('partials.mark')OzServer <span>{{ isset($review) ? 'Event review' : 'Live map' }}</span></a>
            @isset($review)
                <a class="oz-btn" href="/records">All events</a>
                <span class="oz-event" id="oz-event"></span>
            @endisset
            <select id="oz-server-select" aria-label="Server"></select>
            <div class="oz-regions" id="oz-regions" role="group" aria-label="Airspace"></div>
            <div class="oz-stats" id="oz-stats"></div>
            <button type="button" class="oz-btn" id="oz-routes-btn" title="Draw every flight's route as vatSys parsed it">Show all routes</button>
            <div class="oz-live" id="oz-live" title="Live updates"><i></i><span>Connecting…</span></div>
        </header>

        <aside class="oz-panel oz-sidebar">
            <nav class="oz-tabs" id="oz-tabs">
                <button data-tab="controllers" class="active">ATC</button>
                <button data-tab="sectors">Sectors</button>
                <button class="oz-live-only" data-tab="requests">Requests<span class="oz-badge warn" id="oz-req-badge" hidden></span></button>
                <button data-tab="flights">Flights</button>
                @if (isset($review) && ($canViewEventControllers ?? false))
                    <button data-tab="allatc" title="Every controller connected during the event">All ATC</button>
                @endif
                <button class="oz-live-only" data-tab="activity">Activity<span class="oz-badge accent" id="oz-feed-badge" hidden></span></button>
            </nav>
            <div class="oz-tab-body" data-body="controllers" id="oz-controllers"></div>
            <div class="oz-tab-body" data-body="sectors" hidden>
                <input class="oz-search" id="oz-sector-search" placeholder="Filter sectors (name, callsign, owner)…">
                <div id="oz-sectors"></div>
            </div>
            <div class="oz-tab-body" data-body="requests" id="oz-requests" hidden></div>
            <div class="oz-tab-body" data-body="flights" hidden>
                <input class="oz-search" id="oz-flight-search" placeholder="Filter flights (callsign, type, airport, controller)…">
                <div id="oz-flights"></div>
            </div>
            <div class="oz-tab-body" data-body="activity" id="oz-activity" hidden></div>
            @if (isset($review) && ($canViewEventControllers ?? false))
                <div class="oz-tab-body" data-body="allatc" hidden>
                    <div class="oz-evc-range">
                        <label>Connected from (UTC)<input type="time" class="oz-search" id="evc-from"></label>
                        <label>to (UTC)<input type="time" class="oz-search" id="evc-to"></label>
                        <button type="button" class="oz-btn" id="evc-reset" title="The whole event">All</button>
                    </div>
                    <input class="oz-search" id="evc-search" placeholder="Filter (name, CID, callsign)…">
                    <div class="oz-evc-summary" id="evc-summary"></div>
                    <div id="evc-list"><div class="oz-empty">Loading…</div></div>
                </div>
            @endif

            <div class="oz-filters" id="oz-filters">
                <div class="oz-filter-row"><span>Online</span><div data-filter-group="online"></div></div>
                <div class="oz-filter-row"><span>Offline</span><div data-filter-group="offline"></div></div>
            </div>
            <div class="oz-layers" id="oz-layers">
                <label><input type="checkbox" data-layer="labels"> Sector labels</label>
                <label><input type="checkbox" data-layer="boundaryPoints"> Sector crossings</label>
                <label><input type="checkbox" data-layer="aircraft"> Aircraft</label>
                <label><input type="checkbox" data-layer="acLabels"> Callsigns</label>
                <label><input type="checkbox" data-layer="aerodromes"> Departures / completed</label>
                <label class="oz-live-only"><input type="checkbox" data-layer="requests"> Requests</label>
                <label class="oz-live-only"><input type="checkbox" data-layer="atis"> ATIS</label>
            </div>
            <div class="oz-legend">
                <span><i class="oz-swatch" style="--c:#5B8CFF"></i>Online</span>
                <span><i class="oz-swatch" style="--c:#A9C1FF"></i>Highlighted</span>
                <span><i class="l-sel"></i>Selected</span>
                <span class="oz-live-only"><i class="l-req"></i>Requested</span>
                <span><i class="oz-swatch" style="--c:#E6BE7C"></i>Held without the plugin</span>
                <span><i class="l-tri" style="--c:#16a34a"></i>Owned tag</span>
                <span><i class="l-tri" style="--c:#94a3b8"></i>No owner</span>
                <span><svg width="13" height="13" viewBox="-9 -9 18 18"><path d="M0-4C0-4 12-12 4 0C4 0 12 12 0 4C0 4-12 12-4 0C-4 0-12-12 0-4Z" fill="none" stroke="#94a3b8" stroke-width="2"/></svg>ADS-C</span>
                <span><i class="l-box"></i>Not coupled</span>
                <span class="oz-live-only"><i class="l-atis"></i>ATIS on air</span>
                <span class="oz-live-only"><i class="l-atis saved"></i>ATIS saved, station offline</span>
                <span><b style="color:#4ade80">▲</b>Awaiting departure</span>
                <span><b style="color:#f87171">▼</b>Completed</span>
                <span><i class="l-ho"></i>Handoff</span>
            </div>
        </aside>

        <section class="oz-panel oz-detail" id="oz-detail" hidden></section>

        @isset($review)
            <div class="oz-panel oz-player" id="oz-player" hidden>
                <button type="button" class="oz-btn" id="oz-play">Play</button>
                <div class="oz-clock"><span id="oz-time"></span><small id="oz-date"></small></div>
                <div class="oz-track"><input type="range" id="oz-scrub" step="1" aria-label="Time"><i id="oz-span"></i></div>
                <select id="oz-speed" aria-label="Playback speed">
                    @foreach ([1, 5, 10, 30, 60, 120, 240, 360] as $speed)
                        <option value="{{ $speed }}" @selected($speed === 120)>{{ $speed }}x</option>
                    @endforeach
                </select>
            </div>
            <div class="oz-panel oz-message" id="oz-message" role="status">Loading the recording…</div>
        @endisset

        <script>
            // ------------------------------------------------------------------------------------
            // OzServer Ops - a read-only picture of what the vatSys plugin is coordinating: who
            // holds which sectors, the requests between controllers, which controller each flight
            // is with. Nothing here can change anything; all of it
            // is acted on from vatSys.
            //
            // Data: /map/sector-shapes once (geometry), then /map/ops (ownership, controllers,
            // requests), /map/aircraft, /map/atis and /map/controllers - re-read on
            // the API's SSE signals, with a slow poll underneath in case the stream is unavailable.
            //
            // Airspace is grouped into regions (Australia - the Australia and Pacific datasets - and
            // Mexico), each switched on or off from the top bar. Every sector, aircraft and ATIS the
            // API serves names its region; a region switched off is left out of the map and of
            // every list and count.
            // ------------------------------------------------------------------------------------
            const apiBaseUrl = @json(rtrim(config('services.ozserver_api.url'), '/'));
            const POLL_INTERVAL_MS = 15000;
            // The most often each is read, however many signals arrive. Plugins report positions every
            // 5 seconds, so aircraft would not move any sooner for being read more often.
            const AIRCRAFT_INTERVAL_MS = 5000;
            const ROUTES_INTERVAL_MS = 30000;
            const FEED_LIMIT = 150;

            const DEFAULT_SERVERS = [
                { value: 'live', label: 'Live VATSIM' },
                { value: 'sb1', label: 'SweatBox 1' },
                { value: 'sb2', label: 'SweatBox 2' },
            ];
            // A fallback only, like DEFAULT_SERVERS: replaced from GET /api/v1/regions below.
            const DEFAULT_REGIONS = [
                { value: 'australia', label: 'Australia' },
                { value: 'mexico', label: 'Mexico' },
                { value: 'new-zealand', label: 'New Zealand' },
            ];
            // The event being played back, or null on the live map - see "event review" below.
            const REVIEW_ID = @json($review ?? null);
            const REVIEW = REVIEW_ID !== null;
            // The address names the event by its date and name (30nov26-milk-run-monday); its VATSIM
            // id works there too, and is replaced by that name once the event is read.
            let reviewMs = 0; // the moment being shown, epoch ms
            // The time this page is about: now, or the moment being played back.
            const nowMs = () => REVIEW ? reviewMs : Date.now();

            let currentServer = REVIEW ? 'live' : new URLSearchParams(window.location.search).get('server');
            // Embedded in the /console: the map and its stats only - see .oz-embed.
            const EMBEDDED = !REVIEW && new URLSearchParams(window.location.search).get('embed') === '1';
            if (EMBEDDED) document.body.classList.add('oz-embed');

            const TYPE_RANK = { FMP: 0, CTR: 1, FSS: 1, APP: 2, DEP: 2, TWR: 3, GND: 4, DEL: 4 };
            const UNSTAFFED_COLOUR = '#3A4866';
            const INFILL_COLOUR = '#5B8CFF'; // an online sector: the homepage chart's "On OzServer" blue
            const HIGHLIGHT_COLOUR = '#A9C1FF';
            const REQUEST_COLOUR = '#fb923c';
            // Airspace a controller works without the plugin (the API's external holdings): held,
            // so nobody on OzServer can claim it, but not through OzServer. The sand of the homepage chart.
            const EXTERNAL_COLOUR = '#E6BE7C';
            const TRACKED_COLOUR = '#16a34a';   // a tag someone owns
            const UNTRACKED_COLOUR = '#94a3b8'; // a tag coasting with no owner (kept current by its data authority)

            // The map's position filters: which kinds of sector are drawn, separately for online
            // (someone holds it) and offline. Categories follow the controller positions, not the
            // dataset's raw types.
            const CATEGORY_OF_TYPE = { DEL: 'ADC', GND: 'ADC', TWR: 'ADC', RMP: 'ADC', APP: 'APP', DEP: 'DEP', CTR: 'ENR', FSS: 'ENR', FMP: 'FMP' };
            const CATEGORIES = [
                { id: 'ADC', label: 'ADC', title: 'Aerodrome: DEL, GND, TWR, RMP' },
                { id: 'APP', label: 'APP', title: 'Approach' },
                { id: 'DEP', label: 'DEP', title: 'Departures' },
                { id: 'ENR', label: 'ENR', title: 'En route: CTR, FSS' },
                { id: 'FMP', label: 'FMP', title: 'Flow' },
            ];
            const categoryOf = (type) => CATEGORY_OF_TYPE[type] ?? 'ENR';

            // Saved in a cookie so a returning visitor gets the same map back.
            const PREFS_COOKIE = 'oz_ops_prefs';
            // vatSys inserts a point wherever a route enters an airspace volume (a ZPOINT, named "Z" +
            // the volume: ZMUN, ZMLTWR, ZYTCUZONE). The plugin marks each one (z) with the vatSys
            // sector that volume belongs to (s). They are never route waypoints: shown only with
            // "Sector crossings" on, in dark red, labelled with that sector's name.
            const BOUNDARY_COLOUR = '#991b1b';
            const BOUNDARY_LABEL_COLOUR = '#f87171';
            // A route from a plugin older than the z flag carries no marking at all; only then is
            // the name pattern used, and the volume name stands in for the sector it cannot know.
            const LEGACY_BOUNDARY = /^Z[A-Z]{3}$/;
            function routeCrossings(points) {
                const marked = points.some((p) => p.z === true);
                return points.map((p) => {
                    if (marked) return p.z === true ? { sector: p.s ?? null } : null;
                    return LEGACY_BOUNDARY.test(p.n ?? '') ? { sector: p.n.slice(1) } : null;
                });
            }
            const DEFAULT_PREFS = {
                layers: { labels: true, aircraft: true, aerodromes: true, acLabels: false, requests: true, atis: true, routes: false, boundaryPoints: false },
                online: { ADC: true, APP: true, DEP: true, ENR: true, FMP: true },
                offline: { ADC: false, APP: false, DEP: false, ENR: true, FMP: false },
                // Region -> shown. Only regions switched off are ever stored as false; one missing
                // (every region, the first time, and any region added later) is shown.
                regions: {},
            };
            function loadPrefs() {
                try {
                    const raw = document.cookie.split('; ').find((c) => c.startsWith(PREFS_COOKIE + '='));
                    const saved = raw ? JSON.parse(decodeURIComponent(raw.slice(PREFS_COOKIE.length + 1))) : {};
                    return {
                        layers: { ...DEFAULT_PREFS.layers, ...(saved.layers ?? {}) },
                        online: { ...DEFAULT_PREFS.online, ...(saved.online ?? {}) },
                        offline: { ...DEFAULT_PREFS.offline, ...(saved.offline ?? {}) },
                        regions: { ...DEFAULT_PREFS.regions, ...(saved.regions ?? {}) },
                    };
                } catch {
                    return structuredClone(DEFAULT_PREFS);
                }
            }
            function savePrefs() {
                const value = encodeURIComponent(JSON.stringify({ layers: state.layers, online: state.online, offline: state.offline, regions: state.regions }));
                document.cookie = `${PREFS_COOKIE}=${value}; max-age=${60 * 60 * 24 * 365}; path=/; SameSite=Lax`;
            }
            const prefs = loadPrefs();

            const state = {
                shapes: new Map(),          // sector name -> { name, full_name, type, callsign, frequency, responsible_sectors, bbox, drawn, rank }
                coveredBy: new Map(),       // sector name -> [parent sector names whose responsible_sectors include it]
                ops: null,                  // last /map/ops snapshot
                owners: new Map(),          // sector name -> ownership row
                external: new Map(),        // sector name -> { sector, callsign, cid } held without the plugin (/map/ops)
                controllers: new Map(),     // callsign -> controller (from /map/ops)
                flights: [],
                flightsByCallsign: new Map(),
                atis: [],
                vatsimControllers: [],
                selection: null,            // { kind: 'controller'|'sector'|'flight'|'request', id }
                layers: prefs.layers,
                online: prefs.online,
                offline: prefs.offline,
                regions: prefs.regions,
                // Embedded, the regions the console's filter shows (?regions=a,b, then its
                // messages; none for every region); null otherwise. See regionOn.
                only: EMBEDDED ? (new URLSearchParams(window.location.search).get('regions') || '').split(',').filter(Boolean) : null,
                regionList: DEFAULT_REGIONS,
                feed: [],
                unseenFeed: 0,
                activeTab: 'controllers',
                lastUpdate: null,
                streamOpen: false,
            };

            // ---------------- helpers ----------------

            // Everything shown here was typed into a vatSys client somewhere, so none of it goes
            // into markup unescaped.
            function esc(value) {
                return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            }

            // A stable colour per controller callsign, so the same person reads as the same colour
            // across the map, the lists and the activity feed. Golden-angle hue spacing keeps
            // neighbouring callsigns apart.
            const colourCache = new Map();
            function colourFor(callsign) {
                if (!callsign) return UNSTAFFED_COLOUR;
                if (colourCache.has(callsign)) return colourCache.get(callsign);
                let hash = 0;
                for (const ch of callsign.toUpperCase()) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
                const hue = Math.round((hash * 137.508) % 360);
                const colour = `hsl(${hue}, 78%, 60%)`;
                colourCache.set(callsign, colour);
                return colour;
            }

            function isFlow(callsign) { return !!callsign && /_FMP$/i.test(callsign); }
            // Held at all: through OzServer, or by a controller without the plugin.
            function isHeld(name) { return state.owners.has(name) || state.external.has(name); }
            function isHandover(stateValue) { return stateValue === 'STATE_HANDOVER' || stateValue === 'STATE_HANDOVER_FIRST'; }

            // Whether a region is switched on. Anything with no known region (a flight the API could
            // place in no sector or aerodrome) is shown whatever is switched off.
            //
            // Embedded in the /console, the console's region filter decides instead (state.only: the
            // regions to show, empty for all of them), so following it never changes what this
            // browser's own /live-map keeps switched on.
            function regionOn(region) {
                if (!region) return true;
                if (state.only) return state.only.length === 0 || state.only.includes(region);
                return state.regions[region] !== false;
            }
            function sectorOn(name) { return regionOn(state.shapes.get(name)?.region); }
            function flightOn(f) { return regionOn(f.region); }
            // A controller belongs to the region of their own position, or failing that of the first
            // sector they hold.
            function controllerOn(c) { return sectorOn(c.home_sector ?? c.sectors?.[0]); }
            function visibleFlights() { return state.flights.filter(flightOn); }
            function visibleRequests() { return (state.ops?.requests ?? []).filter((r) => sectorOn(r.sector)); }

            // A time a client sent that is not a time shows as "?": toISOString throws on one, and
            // that took the whole list or popup it was in with it.
            function isoTime(value) { const d = new Date(value); return Number.isNaN(d.getTime()) ? null : d.toISOString(); }
            function zulu(date) { const iso = isoTime(date); return iso ? iso.slice(11, 19) + 'z' : '?'; }
            function hhmm(iso) { if (!iso) return null; const time = isoTime(iso); return time ? time.slice(11, 16) + 'z' : '?'; }
            // A position that can be put on the map. Flight data is whatever a client pushed, and
            // Mapbox throws on a latitude past the poles.
            function onGlobe(lat, lon) {
                return Number.isFinite(lat) && Number.isFinite(lon) && Math.abs(lat) <= 90 && Math.abs(lon) <= 180;
            }
            function ago(iso) {
                if (!iso) return '';
                const s = Math.max(0, Math.round((nowMs() - new Date(iso).getTime()) / 1000));
                if (s < 60) return `${s}s`;
                if (s < 3600) return `${Math.floor(s / 60)}m`;
                return `${Math.floor(s / 3600)}h${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}`;
            }
            function freq(value) {
                if (value === null || value === undefined || value === '') return null;
                const n = Number(value);
                if (!Number.isFinite(n)) return String(value);
                // Seen as MHz (124.4), kHz (124400) or Hz (124400000) depending on the source.
                return (n >= 1e6 ? n / 1e6 : n >= 1e4 ? n / 1e3 : n).toFixed(3);
            }

            function controllerChip(callsign, extraClass = '') {
                if (!callsign) return '<span class="oz-chip plain">no owner</span>';
                return `<button class="oz-chip ${extraClass}" style="--c:${colourFor(callsign)}" data-select="controller:${esc(callsign)}">${esc(callsign)}</button>`;
            }
            function sectorChip(name, extraClass = '') {
                const owner = state.owners.get(name);
                const colour = owner ? colourFor(owner.callsign) : UNSTAFFED_COLOUR;
                return `<button class="oz-chip ${extraClass}" style="--c:${colour}" data-select="sector:${esc(name)}">${esc(name)}</button>`;
            }
            function flightChip(callsign) {
                const flight = state.flightsByCallsign.get(callsign);
                return `<button class="oz-chip" style="--c:${colourFor(flight?.controlling_callsign)}" data-select="flight:${esc(callsign)}">${esc(callsign)}</button>`;
            }
            function sectorList(names, currentName = null, limit = 60) {
                const sorted = [...names].sort();
                const shown = sorted.slice(0, limit).map((n) => sectorChip(n, n === currentName ? 'current' : '')).join('');
                return shown + (sorted.length > limit ? ` <span class="oz-badge">+${sorted.length - limit}</span>` : '');
            }

            function apiUrl(path) {
                const url = new URL(apiBaseUrl + path);
                if (currentServer) url.searchParams.set('server', currentServer);
                return url.toString();
            }
            async function getJson(path, scoped = true) {
                const response = await fetch(scoped ? apiUrl(path) : apiBaseUrl + path, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error(`${path}: HTTP ${response.status}`);
                return response.json();
            }

            // ---------------- map ----------------

            mapboxgl.accessToken = document.querySelector('meta[name="mapbox-token"]').content;
            const map = new mapboxgl.Map({
                container: 'map',
                style: 'mapbox://styles/mapbox/dark-v11',
                projection: 'mercator',
                center: [134, -27],
                zoom: 3.6,
                attributionControl: false,
                // Shift is ours: Shift+click picks up offline sectors (see onMapClick). Mapbox's
                // box zoom also starts on Shift+mousedown and swallows the click that follows, so
                // with it on, Shift+click never reached the map at all.
                boxZoom: false,
            });
            // North-up only: aircraft icons are rotated by heading in CSS rather than by the marker,
            // so their callsign labels stay level.
            map.dragRotate.disable();
            map.touchZoomRotate.disableRotation();
            map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'bottom-right');
            // Mapbox notices its container changing size by itself, but in Firefox not always after a
            // window is resized: the canvas then stretches to the new size while the markers (aircraft,
            // aerodromes, ATIS) are still placed for the old one, and drift off where they belong. Told
            // here as well, once a frame at most.
            let resizeQueued = false;
            const resizeMap = () => {
                if (resizeQueued) return;
                resizeQueued = true;
                requestAnimationFrame(() => { resizeQueued = false; map.resize(); });
            };
            window.addEventListener('resize', resizeMap);
            window.visualViewport?.addEventListener('resize', resizeMap);
            if ('ResizeObserver' in window) new ResizeObserver(resizeMap).observe(document.getElementById('map'));
            map.addControl(new mapboxgl.AttributionControl({ compact: true }), 'bottom-left');
            // Layer/style validation problems are reported here rather than thrown.
            map.on('error', (event) => console.warn('map', event.error?.message ?? event.error));

            const aircraftMarkers = new Map(); // callsign -> { marker, el }
            const atisMarkers = new Map();     // icao -> marker

            // Oceanic sectors crossing the antimeridian would otherwise draw straight across the map.
            function unwrapRing(ring) {
                const out = [ring[0]];
                for (let i = 1; i < ring.length; i++) {
                    const prevLon = out[i - 1][0];
                    let [lon, lat] = ring[i];
                    // Whole turns at once, not a loop that never ends on a wild longitude.
                    lon -= 360 * Math.round((lon - prevLon) / 360);
                    out.push([lon, lat]);
                }
                return out;
            }

            function loadShapes(shapes) {
                state.shapes.clear();
                state.coveredBy.clear();
                const features = [];

                for (const shape of shapes) {
                    const rings = (shape.boundary ?? [])
                        .filter((ring) => ring.length > 2)
                        .map((ring) => unwrapRing(ring.map((p) => [p.lon, p.lat])));
                    let bbox = null;
                    for (const ring of rings) {
                        for (const [lon, lat] of ring) {
                            if (!bbox) bbox = [lon, lat, lon, lat];
                            bbox[0] = Math.min(bbox[0], lon); bbox[1] = Math.min(bbox[1], lat);
                            bbox[2] = Math.max(bbox[2], lon); bbox[3] = Math.max(bbox[3], lat);
                        }
                    }
                    const rank = TYPE_RANK[shape.type] ?? 2;
                    state.shapes.set(shape.name, { ...shape, bbox, rings, drawn: rings.length > 0, rank,
                        area: bbox ? (bbox[2] - bbox[0]) * (bbox[3] - bbox[1]) : Infinity });
                    for (const child of shape.responsible_sectors ?? []) {
                        if (!state.coveredBy.has(child)) state.coveredBy.set(child, []);
                        state.coveredBy.get(child).push(shape.name);
                    }
                    if (rings.length) {
                        features.push({
                            type: 'Feature',
                            properties: { name: shape.name, type: shape.type, rank },
                            geometry: { type: 'MultiPolygon', coordinates: rings.map((ring) => [ring]) },
                        });
                    }
                }

                // Big areas first, so smaller sectors (approach, tower) draw on top of the
                // en-route airspace they sit inside and stay visible and clickable.
                features.sort((a, b) => a.properties.rank - b.properties.rank
                    || state.shapes.get(b.properties.name).area - state.shapes.get(a.properties.name).area);

                const data = { type: 'FeatureCollection', features };
                if (map.getSource('sectors')) {
                    map.getSource('sectors').setData(data);
                    lastSectorStates.clear();
                    return;
                }
                map.addSource('sectors', { type: 'geojson', data, promoteId: 'name' });

                // Every sector's look is driven by feature-state set in applySectorStates: owned,
                // show (passes the position filters), hl/dim/sel (selection) and req (requested).
                // A sector the filters hide draws nothing at all, whatever else is true of it.
                const fs = (key) => ['boolean', ['feature-state', key], false];
                const hidden = ['!', fs('show')];
                // Never painted: there for clicks and hover, which need each sector as its own
                // feature. What shows is sectors-shading (see applySectorShading).
                map.addLayer({
                    id: 'sectors-fill', type: 'fill', source: 'sectors',
                    paint: { 'fill-color': UNSTAFFED_COLOUR, 'fill-opacity': 0 },
                });
                map.addSource('sector-shading', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
                map.addLayer({
                    id: 'sectors-shading', type: 'fill', source: 'sector-shading',
                    paint: { 'fill-color': ['get', 'colour'], 'fill-opacity': ['get', 'opacity'] },
                });
                map.addLayer({
                    id: 'sectors-line', type: 'line', source: 'sectors',
                    paint: {
                        'line-color': ['case', fs('hl'), ['coalesce', ['feature-state', 'colour'], HIGHLIGHT_COLOUR],
                            fs('owned'), '#8EA3CC', '#2A3855'],
                        'line-width': ['case', fs('hl'), 2.2, fs('owned'), 1.1, 0.6],
                        'line-opacity': ['case',
                            hidden, 0,
                            fs('hl'), 1,
                            fs('dim'), ['case', fs('owned'), 0.35, 0.25],
                            fs('owned'), 0.85,
                            0.5],
                    },
                });
                map.addLayer({
                    id: 'sectors-requested', type: 'line', source: 'sectors',
                    paint: {
                        'line-color': REQUEST_COLOUR, 'line-width': 2.5, 'line-dasharray': [1.5, 1.2],
                        'line-opacity': ['case', hidden, 0, fs('req'), 1, 0],
                    },
                });
                map.addLayer({
                    id: 'sectors-selected', type: 'line', source: 'sectors',
                    paint: { 'line-color': '#ffffff', 'line-width': 3, 'line-opacity': ['case', fs('sel'), 1, 0] },
                });
                map.addLayer({
                    id: 'sectors-label', type: 'symbol', source: 'sectors',
                    layout: {
                        'text-field': ['get', 'name'], 'text-size': 11, 'text-font': ['DIN Pro Medium', 'Arial Unicode MS Regular'],
                        'symbol-sort-key': ['-', 10, ['get', 'rank']],
                    },
                    paint: {
                        'text-color': ['case', fs('hl'), ['coalesce', ['feature-state', 'colour'], HIGHLIGHT_COLOUR], fs('owned'), '#EEF2FB', '#9AA6C2'],
                        'text-halo-color': '#060A13', 'text-halo-width': 1.2,
                        'text-opacity': ['case', hidden, 0, fs('sel'), 1, fs('hl'), 1, fs('dim'), 0, fs('owned'), 0.9, 0],
                    },
                });

                // Routes: what is still to be flown as a solid line, what has been flown (selected
                // flight only) dashed, and the selected flight's waypoints named.
                const empty = { type: 'FeatureCollection', features: [] };
                map.addSource('routes', { type: 'geojson', data: empty });
                map.addSource('route-points', { type: 'geojson', data: empty });
                map.addLayer({
                    id: 'routes-flown', type: 'line', source: 'routes', filter: ['==', ['get', 'kind'], 'flown'],
                    layout: { 'line-join': 'round' },
                    paint: { 'line-color': ['get', 'colour'], 'line-width': 1.5, 'line-opacity': 0.5, 'line-dasharray': [2, 2] },
                });
                map.addLayer({
                    id: 'routes-remaining', type: 'line', source: 'routes', filter: ['==', ['get', 'kind'], 'remaining'],
                    layout: { 'line-join': 'round', 'line-cap': 'round', 'line-sort-key': ['case', ['get', 'selected'], 1, 0] },
                    paint: {
                        'line-color': ['get', 'colour'],
                        'line-width': ['case', ['get', 'selected'], 2.5, 1.2],
                        'line-opacity': ['case', ['get', 'selected'], 0.95, 0.5],
                    },
                });
                map.addLayer({
                    id: 'route-points', type: 'circle', source: 'route-points',
                    paint: { 'circle-radius': 3, 'circle-color': '#060A13', 'circle-stroke-width': 1.5,
                        'circle-stroke-color': ['case', ['get', 'hold'], '#fb923c', ['get', 'boundary'], BOUNDARY_COLOUR, ['get', 'colour']] },
                });
                map.addLayer({
                    id: 'route-point-labels', type: 'symbol', source: 'route-points',
                    layout: {
                        'text-field': ['get', 'name'], 'text-size': 10, 'text-offset': [0, 0.9], 'text-anchor': 'top',
                        'text-font': ['DIN Pro Medium', 'Arial Unicode MS Regular'],
                    },
                    paint: { 'text-color': ['case', ['get', 'boundary'], BOUNDARY_LABEL_COLOUR, '#cbd5e1'],
                        'text-halo-color': '#060A13', 'text-halo-width': 1.2,
                        'text-opacity': ['case', ['get', 'passed'], 0.45, 1] },
                });

                map.on('click', onMapClick);
                // The pointer only where a click would pick something: held airspace, or any with Shift.
                map.on('mousemove', 'sectors-fill', (e) => {
                    const clickable = e.originalEvent?.shiftKey || e.features.some((f) => isHeld(f.properties.name));
                    map.getCanvas().style.cursor = clickable ? 'pointer' : '';
                });
                map.on('mouseleave', 'sectors-fill', () => { map.getCanvas().style.cursor = ''; });
            }

            // Whether the position filters draw this sector. Anything the current selection lights
            // up is always drawn - choosing a controller should show all of their airspace even if
            // its kind is filtered out.
            function sectorShown(name, focus = selectionFocus()) {
                if (!sectorOn(name)) return false;
                if (focus?.sectors.has(name) || focus?.selected === name) return true;
                const shape = state.shapes.get(name);
                const filters = isHeld(name) ? state.online : state.offline;
                return !!filters[categoryOf(shape?.type)];
            }

            // Overlapping airspace (an approach sector inside the en-route sector above it) means a
            // click often lands on several sectors. Prefer one someone holds, then the most specific
            // (tower over approach over en-route), then the smallest - and offer the rest in the panel.
            function onMapClick(e) {
                // A click on a marker (an ATIS letter, an aerodrome count) or inside a popup is
                // about that, not the airspace beneath it.
                if (e.originalEvent?.target?.closest?.('.mapboxgl-marker, .mapboxgl-popup')) return;
                const hits = map.queryRenderedFeatures(e.point, { layers: ['sectors-fill'] });
                const focus = selectionFocus();
                // A plain click is for online airspace - someone holds it. Offline sectors are drawn
                // underneath everywhere, and picking one up by accident on every click got in the way;
                // they are still there with Shift held.
                const withOffline = !!e.originalEvent?.shiftKey;
                const names = [...new Set(hits.map((f) => f.properties.name))]
                    .filter((n) => state.shapes.has(n) && sectorShown(n, focus) && (withOffline || isHeld(n)));
                if (!names.length) { select(null); return; }
                names.sort((a, b) => {
                    const sa = state.shapes.get(a), sb = state.shapes.get(b);
                    return (isHeld(b) - isHeld(a)) || (sb.rank - sa.rank) || (sa.area - sb.area);
                });
                clickStack = names;
                select({ kind: 'sector', id: names[0] }, { fly: false });
            }
            let clickStack = [];

            // ---------------- selection ----------------

            function select(selection, { fly = true, fromHash = false } = {}) {
                state.selection = selection;
                // The "also under the click" list only means something while the selection is one
                // of the sectors from that click.
                if (selection?.kind !== 'sector' || !clickStack.includes(selection.id)) clickStack = [];
                if (!fromHash) writeHash();
                if (selection?.kind === 'flight' && !routes.has(selection.id)) refreshRoutes();
                renderAll();
                if (fly && selection) flyToSelection();
            }

            // What the current selection lights up on the map: the set of sectors, the controller
            // whose aircraft stay bright, and an override colour (requests are drawn in orange).
            function selectionFocus() {
                const sel = state.selection;
                if (!sel) return null;

                if (sel.kind === 'controller') {
                    const c = state.controllers.get(sel.id);
                    return { sectors: new Set(c?.sectors ?? []), controller: sel.id };
                }
                if (sel.kind === 'sector') {
                    const owner = state.owners.get(sel.id);
                    if (owner) {
                        const c = state.controllers.get(owner.callsign);
                        return { sectors: new Set(c?.sectors ?? [sel.id]), controller: owner.callsign, selected: sel.id };
                    }
                    const shape = state.shapes.get(sel.id);
                    return { sectors: new Set([sel.id, ...(shape?.responsible_sectors ?? [])]), controller: null, selected: sel.id };
                }
                // A flight is shown on its own: selecting one marks the aircraft and opens its panel,
                // but leaves the airspace picture alone - no controller's sectors light up or dim.
                if (sel.kind === 'flight') {
                    return { sectors: new Set(), controller: null, selected: null, flight: sel.id, noDim: true };
                }
                if (sel.kind === 'request') {
                    const rows = (state.ops?.requests ?? []).filter((r) => r.group_id === sel.id);
                    return { sectors: new Set(rows.map((r) => r.sector)), controller: rows[0]?.requesting_callsign ?? null,
                        colour: REQUEST_COLOUR, request: sel.id };
                }
                return null;
            }

            function flyToSelection() {
                const focus = selectionFocus();
                if (!focus) return;
                if (state.selection.kind === 'flight') {
                    const f = state.flightsByCallsign.get(state.selection.id);
                    const point = f ? flightPoint(f) : null;
                    if (point) map.easeTo({ center: point, zoom: Math.max(map.getZoom(), 6), duration: 700 });
                    return;
                }
                const names = state.selection.kind === 'sector' && !isHeld(state.selection.id)
                    ? [state.selection.id] : [...focus.sectors];
                let bbox = null;
                for (const name of names) {
                    const b = state.shapes.get(name)?.bbox;
                    if (!b) continue;
                    bbox = bbox ? [Math.min(bbox[0], b[0]), Math.min(bbox[1], b[1]), Math.max(bbox[2], b[2]), Math.max(bbox[3], b[3])] : [...b];
                }
                if (!bbox) return;
                const wide = window.innerWidth > 900;
                map.fitBounds([[bbox[0], bbox[1]], [bbox[2], bbox[3]]], {
                    padding: wide ? { top: 90, bottom: 40, left: 380, right: 400 } : 40,
                    maxZoom: 8, duration: 700,
                });
            }

            function writeHash() {
                const sel = state.selection;
                const hash = sel ? `#${sel.kind}=${encodeURIComponent(sel.id)}` : '';
                history.replaceState(null, '', REVIEW
                    ? `/records/${review.event?.slug ?? REVIEW_ID}?t=${Math.round(reviewMs / 1000)}${hash}`
                    : `/live-map?server=${encodeURIComponent(currentServer)}${hash}`);
            }
            function readHash() {
                const match = /^#(controller|sector|flight|request)=(.+)$/.exec(window.location.hash);
                // A cut-off link can end in half a %XX, which decodeURIComponent throws on.
                try {
                    return match ? { kind: match[1], id: decodeURIComponent(match[2]) } : null;
                } catch {
                    return null;
                }
            }

            // ---------------- rendering: map ----------------

            const lastSectorStates = new Map();
            let shadingDirty = true;
            function applySectorStates() {
                if (!map.getSource('sectors')) return;
                const focus = selectionFocus();
                const requested = new Set(state.layers.requests ? (state.ops?.requests ?? []).filter((r) => !r.rejected_at).map((r) => r.sector) : []);

                for (const [name, shape] of state.shapes) {
                    if (!shape.drawn) continue;
                    const owner = state.owners.get(name);
                    const ext = !owner && state.external.has(name);
                    const hl = !!focus && focus.sectors.has(name);
                    const next = {
                        owned: !!owner,
                        ext,
                        show: sectorShown(name, focus),
                        colour: hl ? (focus.colour ?? HIGHLIGHT_COLOUR) : (ext ? EXTERNAL_COLOUR : owner ? INFILL_COLOUR : UNSTAFFED_COLOUR),
                        hl,
                        dim: !!focus && !focus.noDim && !hl,
                        sel: !!focus && focus.selected === name,
                        req: requested.has(name),
                    };
                    const key = JSON.stringify(next);
                    if (lastSectorStates.get(name) === key) continue;
                    lastSectorStates.set(name, key);
                    map.setFeatureState({ source: 'sectors', id: name }, next);
                    shadingDirty = true;
                }
                if (shadingDirty) applySectorShading();
            }

            // How strongly a sector is shaded in its current state, or 0 for not at all.
            function shadeOpacity(s) {
                if (!s.show) return 0;
                if (s.sel) return 0.5;
                if (s.hl) return 0.4;
                // Held without the plugin: only a tinge, so it reads as held but not on OzServer.
                if (s.ext) return s.dim ? 0.05 : 0.15;
                if (s.dim) return s.owned ? 0.12 : 0;
                return s.owned ? 0.35 : 0;
            }

            // The sector shading, merged so that each spot is shaded once. A sector's volumes overlap
            // (stacked steps, lower and upper parts) and so do neighbouring sectors; filled one by
            // one, every overlap came out darker. Sectors are grouped by colour and strength, each
            // group's volumes are unioned, and the strongest group takes the overlap: what it covers
            // is cut out of every weaker one. Boundaries still show through sectors-line.
            function applySectorShading() {
                const source = map.getSource('sector-shading');
                if (!source) return;
                shadingDirty = false;

                const groups = new Map();
                for (const [name, shape] of state.shapes) {
                    if (!shape.drawn) continue;
                    const raw = lastSectorStates.get(name);
                    if (!raw) continue;
                    const s = JSON.parse(raw);
                    const opacity = shadeOpacity(s);
                    if (opacity <= 0) continue;
                    const key = `${opacity}|${s.colour}`;
                    if (!groups.has(key)) groups.set(key, { opacity, colour: s.colour, polygons: [] });
                    for (const ring of shape.rings) groups.get(key).polygons.push([ring]);
                }

                const ordered = [...groups.values()].sort((a, b) => b.opacity - a.opacity);
                const features = [];
                let covered = null;
                for (const group of ordered) {
                    let shade;
                    try {
                        shade = polygonClipping.union(...group.polygons.map((p) => [p]));
                        if (covered && shade.length) shade = polygonClipping.difference(shade, covered);
                        covered = covered ? polygonClipping.union(covered, shade) : shade;
                    } catch (err) {
                        // A boundary the clipper can't handle: shaded volume by volume, as before.
                        console.warn('Sector shading merge failed', err);
                        shade = group.polygons;
                    }
                    if (!shade.length) continue;
                    features.push({
                        type: 'Feature',
                        properties: { colour: group.colour, opacity: group.opacity },
                        geometry: { type: 'MultiPolygon', coordinates: shade },
                    });
                }
                source.setData({ type: 'FeatureCollection', features });
            }

            // An aircraft symbol for an FDR coupled to its radar track; a box for one that is not - a
            // flight plan track, placed where the plan says it should be (vatSys draws them the same way).
            // Records from before the plugin reported coupling carry no flag and keep the arrow.
            //
            // vatSys's own ADS symbol (the propeller, from the profile's Tracks.xml) for one with no radar
            // return: seen on ADS alone, and shown as ADS-C. Not turned to its heading, as vatSys does not turn it.
            const ADS_PATH = 'M0-4C0-4 12-12 4 0C4 0 12 12 0 4C0 4-12 12-4 0C-4 0-12-12 0-4Z';
            const onAds = flight => flight.coupled !== false && flight.surveillance === 'ads' && !flight.datafeed_position_at;
            function aircraftSvg(colour, coupled = true, ads = false) {
                if (ads) {
                    return `<svg width="18" height="18" viewBox="-9 -9 18 18"><path d="${ADS_PATH}" fill="none" stroke="#060A13" stroke-width="3"/><path d="${ADS_PATH}" fill="none" stroke="${colour}" stroke-width="1.8"/></svg>`;
                }
                if (!coupled) {
                    return `<svg width="14" height="14" viewBox="0 0 14 14"><rect x="2" y="2" width="10" height="10" fill="none" stroke="${colour}" stroke-width="2"/></svg>`;
                }
                return `<svg width="16" height="16" viewBox="0 0 16 16"><polygon points="8,0 14,16 8,12 2,16" fill="${colour}" stroke="#060A13" stroke-width="0.8"/></svg>`;
            }

            // Where an FDR belongs on the map:
            //  - completed (STATE_FINISHED): counted at its destination aerodrome (red ▼);
            //  - activated but not departed: counted at its departure aerodrome (green ▲) - no ATD
            //    yet and still on the ground (or with no evidence it is airborne);
            //  - otherwise airborne: an aircraft tag at its position, dark green if someone owns
            //    the tag, grey if it is coasting with no owner.
            function flightCategory(f) {
                if (f.state === 'STATE_FINISHED') return 'completed';
                if (!f.atd && f.dep_airport) {
                    if (f.on_ground === true) return 'pending';
                    if (f.on_ground == null && !((f.altitude ?? 0) > 1500) && !((f.ground_speed ?? 0) > 60)) return 'pending';
                    if (!Number.isFinite(f.lat)) return 'pending';
                }
                return 'airborne';
            }
            function aerodromePoint(f, which) {
                const lat = which === 'dep' ? f.dep_lat : f.des_lat;
                const lon = which === 'dep' ? f.dep_lon : f.des_lon;
                if (onGlobe(lat, lon)) return [lon, lat];
                return onGlobe(f.lat, f.lon) ? [f.lon, f.lat] : null;
            }
            // Where the map shows this flight - for flying to it from a list.
            function flightPoint(f) {
                const category = flightCategory(f);
                if (category === 'pending') return aerodromePoint(f, 'dep');
                if (category === 'completed') return aerodromePoint(f, 'des');
                return onGlobe(f.lat, f.lon) ? [f.lon, f.lat] : null;
            }

            // Who has the tag: the OzServer controller tracking it, or - for a controller not on
            // OzServer (a neighbouring FIR's) - whoever the reporting client saw tracking it.
            function ownerOf(f) {
                return f.controlling_callsign || f.tracked_by || null;
            }

            function flightColour(f) {
                const category = flightCategory(f);
                if (category === 'pending') return '#4ade80';
                if (category === 'completed') return '#f87171';
                return ownerOf(f) ? TRACKED_COLOUR : UNTRACKED_COLOUR;
            }
            function categoryBadge(f) {
                const category = flightCategory(f);
                if (category === 'pending') return '<span class="oz-badge good">▲ awaiting dep</span>';
                if (category === 'completed') return '<span class="oz-badge bad">▼ completed</span>';
                return '';
            }

            // marker.addTo() first removes the marker - closing any popup attached to it - so calling
            // it on every refresh (as this page used to) shut a popup moments after it opened. Only
            // add or remove when visibility actually changes.
            const markersOnMap = new WeakSet();
            function setMarkerVisible(marker, visible) {
                if (visible && !markersOnMap.has(marker)) { marker.addTo(map); markersOnMap.add(marker); }
                else if (!visible && markersOnMap.has(marker)) { marker.remove(); markersOnMap.delete(marker); }
            }

            const aerodromeMarkers = new Map(); // ICAO -> { marker, el, popup, point, html }

            function aerodromePopupHtml(icao, pending, completed) {
                const row = (f, cells) => `<tr data-select="flight:${esc(f.callsign)}">${cells.map((c) => `<td>${esc(c ?? '')}</td>`).join('')}</tr>`;
                const squawk = (f) => f.assigned_ssr_code != null ? String(f.assigned_ssr_code).padStart(4, '0') : '';
                return `<div class="oz-ad-popup"><h3>${esc(icao)}</h3>
                    ${pending.length ? `<h4><span style="color:#4ade80">▲</span> Awaiting departure (${pending.length})</h4>
                        <table>${pending.map((f) => row(f, [f.callsign, f.aircraft_type, '→ ' + (f.des_airport ?? '????'),
                            [f.sid_star_string, f.runway_string ?? f.departure_runway].filter(Boolean).join(' '),
                            squawk(f), f.etd ? 'ETD ' + hhmm(f.etd) : '', ownerOf(f) ?? 'no owner'])).join('')}</table>` : ''}
                    ${completed.length ? `<h4><span style="color:#f87171">▼</span> Completed (${completed.length})</h4>
                        <table>${completed.map((f) => row(f, [f.callsign, f.aircraft_type, 'from ' + (f.dep_airport ?? '????'),
                            f.atd ? 'ATD ' + hhmm(f.atd) : ''])).join('')}</table>` : ''}
                </div>`;
            }

            function renderAerodromes() {
                const focus = selectionFocus();
                const groups = new Map(); // ICAO -> { point, pending: [], completed: [] }
                for (const f of visibleFlights()) {
                    const category = flightCategory(f);
                    if (category === 'airborne') continue;
                    const icao = category === 'pending' ? f.dep_airport : f.des_airport;
                    const point = aerodromePoint(f, category === 'pending' ? 'dep' : 'des');
                    if (!icao || !point) continue;
                    if (!groups.has(icao)) groups.set(icao, { point, pending: [], completed: [] });
                    groups.get(icao)[category].push(f);
                }

                // One aerodrome at a time: a record that cannot be drawn costs its own aerodrome,
                // not every one after it.
                for (const [icao, group] of groups) {
                    try {
                        let entry = aerodromeMarkers.get(icao);
                        if (!entry) {
                            const el = document.createElement('div');
                            el.className = 'oz-ad';
                            el.title = 'Show flights';
                            // Opened by hand rather than through marker.setPopup: the popup has to stay
                            // open across refreshes (its rows are how you open each FDR), and a click on
                            // the marker must not also select whatever sector lies underneath it.
                            const popup = new mapboxgl.Popup({ offset: 12, maxWidth: '520px', className: 'oz-ad-popup-wrap' });
                            const marker = new mapboxgl.Marker({ element: el, anchor: 'left', offset: [8, 0] });
                            entry = { marker, el, popup, point: null, html: '' };
                            el.addEventListener('click', (event) => {
                                event.stopPropagation();
                                if (popup.isOpen()) { popup.remove(); return; }
                                popup.setLngLat(entry.point).setHTML(entry.html).addTo(map);
                            });
                            aerodromeMarkers.set(icao, entry);
                        }
                        const sortByCallsign = (a, b) => a.callsign.localeCompare(b.callsign);
                        group.pending.sort(sortByCallsign);
                        group.completed.sort(sortByCallsign);
                        entry.el.innerHTML = `<b>${esc(icao)}</b>`
                            + (group.pending.length ? `<span class="up">▲${group.pending.length}</span>` : '')
                            + (group.completed.length ? `<span class="down">▼${group.completed.length}</span>` : '');
                        entry.el.classList.toggle('selected', !!focus?.flight
                            && [...group.pending, ...group.completed].some((f) => f.callsign === focus.flight));
                        entry.point = group.point;
                        const html = aerodromePopupHtml(icao, group.pending, group.completed);
                        // Rewritten only when it changed, so an open list is not reset under the pointer.
                        if (html !== entry.html) {
                            entry.html = html;
                            if (entry.popup.isOpen()) entry.popup.setHTML(html);
                        }
                        if (entry.popup.isOpen()) entry.popup.setLngLat(group.point);
                        entry.marker.setLngLat(group.point);
                        setMarkerVisible(entry.marker, state.layers.aerodromes);
                        if (!state.layers.aerodromes) entry.popup.remove();
                    } catch (error) {
                        console.warn('aerodrome', icao, error);
                    }
                }
                for (const [icao, entry] of aerodromeMarkers) {
                    if (!groups.has(icao)) { entry.popup.remove(); setMarkerVisible(entry.marker, false); aerodromeMarkers.delete(icao); }
                }
            }

            function renderAircraft() {
                // Aerodromes failing must not stop the aircraft being drawn, nor one aircraft the rest.
                try { renderAerodromes(); } catch (error) { console.warn('renderAerodromes', error); }
                const focus = selectionFocus();
                const seen = new Set();
                for (const flight of visibleFlights()) {
                    try {
                        if (flightCategory(flight) !== 'airborne') continue;
                        if (!onGlobe(flight.lat, flight.lon)) continue;
                        seen.add(flight.callsign);
                        let entry = aircraftMarkers.get(flight.callsign);
                        if (!entry) {
                            const el = document.createElement('div');
                            el.className = 'oz-ac';
                            el.addEventListener('click', (event) => {
                                event.stopPropagation();
                                select({ kind: 'flight', id: flight.callsign }, { fly: false });
                            });
                            const marker = new mapboxgl.Marker({ element: el });
                            entry = { marker, el, colour: null };
                            aircraftMarkers.set(flight.callsign, entry);
                        }
                        const colour = ownerOf(flight) ? TRACKED_COLOUR : UNTRACKED_COLOUR;
                        const coupled = flight.coupled !== false;
                        const ads = onAds(flight);
                        const look = `${colour}|${coupled}|${ads}`;
                        if (entry.colour !== look) {
                            entry.el.innerHTML = aircraftSvg(colour, coupled, ads) + `<span class="oz-ac-label"></span>`;
                            entry.colour = look;
                        }
                        const label = entry.el.querySelector('.oz-ac-label');
                        label.textContent = `${flight.callsign} ${flight.altitude != null ? Math.round(flight.altitude / 100).toString().padStart(3, '0') : ''}`;
                        label.style.setProperty('--c', colour);
                        // A box has no heading to show, nor has the ADS symbol.
                        entry.el.querySelector('svg').style.transform = coupled && !ads ? `rotate(${flight.heading ?? 0}deg)` : '';

                        entry.el.title = `${flight.callsign}${ownerOf(flight) ? ' - ' + ownerOf(flight) : ' - no owner'}`;
                        entry.el.classList.toggle('handover', isHandover(flight.state));
                        entry.el.classList.toggle('selected', focus?.flight === flight.callsign);
                        entry.el.classList.toggle('dim', !!focus && !focus.flight && focus.controller !== flight.controlling_callsign
                            && !(focus.selected && flight.current_sector === focus.selected));
                        entry.marker.setLngLat([flight.lon, flight.lat]);
                        setMarkerVisible(entry.marker, state.layers.aircraft);
                    } catch (error) {
                        console.warn('aircraft', flight?.callsign, error);
                    }
                }
                for (const [callsign, entry] of aircraftMarkers) {
                    if (!seen.has(callsign)) { setMarkerVisible(entry.marker, false); aircraftMarkers.delete(callsign); }
                }
            }

            // ---------------- routes ----------------

            const routes = new Map(); // callsign -> { points: [{n, lat, lon}], next }
            let routesLoaded = false;

            // Routes are only fetched while something needs them: all routes shown, or a flight
            // selected that has one.
            function routesWanted() {
                if (state.layers.routes) return true;
                const sel = state.selection;
                return sel?.kind === 'flight' && !!state.flightsByCallsign.get(sel.id)?.has_route;
            }

            function setRoutes(rows) {
                routes.clear();
                // A point with no usable position is dropped - anything can be pushed as a route -
                // and the next-waypoint index moved back by however many of those came before it.
                const usable = (p) => !!p && onGlobe(p.lat, p.lon);
                for (const row of rows) {
                    if (!Array.isArray(row.route_points)) continue;
                    const next = Number.isInteger(row.route_next_index) ? row.route_next_index : 0;
                    const droppedBefore = row.route_points.slice(0, Math.max(next, 0)).filter((p) => !usable(p)).length;
                    routes.set(row.callsign, { points: row.route_points.filter(usable), next: next - droppedBefore });
                }
                routesLoaded = true;
                renderRoutes();
            }

            async function refreshRoutes() {
                if (!routesWanted()) return;
                if (REVIEW) { setRoutes(reviewRoutes()); return; }
                const server = currentServer;
                try {
                    const rows = await getJson('/api/v1/map/routes');
                    if (server !== currentServer) return;
                    setRoutes(rows);
                } catch (error) {
                    console.warn(error);
                }
            }

            function unwrapLine(coords) {
                if (!coords.length) return coords;
                const out = [coords[0]];
                for (let i = 1; i < coords.length; i++) {
                    let [lon, lat] = coords[i];
                    const prev = out[i - 1][0];
                    lon -= 360 * Math.round((lon - prev) / 360);
                    out.push([lon, lat]);
                }
                return out;
            }

            function renderRoutes() {
                const source = map.getSource('routes');
                if (!source) return;
                const selectedCallsign = state.selection?.kind === 'flight' ? state.selection.id : null;
                const lines = [];
                const points = [];

                for (const flight of visibleFlights()) {
                    const selected = flight.callsign === selectedCallsign;
                    const category = flightCategory(flight);
                    // All routes shows traffic still going somewhere; a completed flight's route
                    // only appears when it is the one selected.
                    if (!selected && (!state.layers.routes || category === 'completed')) continue;
                    const route = routes.get(flight.callsign);
                    if (!route || route.points.length < 2) continue;

                    const colour = selected ? HIGHLIGHT_COLOUR : flightColour(flight);
                    const coords = route.points.map((p) => [p.lon, p.lat]);
                    // A flight that has not departed has flown none of it, whatever the index says.
                    const next = category === 'pending' ? 0 : Math.min(Math.max(route.next, 0), coords.length - 1);

                    // From the aircraft itself to the next waypoint and on, so the line starts where
                    // the tag is rather than at a waypoint already behind it.
                    const here = category === 'airborne' && onGlobe(flight.lat, flight.lon) ? [[flight.lon, flight.lat]] : [];
                    const remaining = unwrapLine([...here, ...coords.slice(next)]);
                    if (remaining.length > 1) {
                        lines.push({ type: 'Feature', properties: { kind: 'remaining', colour, selected },
                            geometry: { type: 'LineString', coordinates: remaining } });
                    }
                    if (selected) {
                        const flown = unwrapLine([...coords.slice(0, next + (here.length ? 0 : 1)), ...here]);
                        if (flown.length > 1 && next > 0) {
                            lines.push({ type: 'Feature', properties: { kind: 'flown', colour, selected },
                                geometry: { type: 'LineString', coordinates: flown } });
                        }
                        const crossings = routeCrossings(route.points);
                        let lastSector = null;
                        route.points.forEach((p, i) => {
                            const crossing = crossings[i];
                            if (crossing) {
                                // A volume no sector contains has no name to show, and a second
                                // volume of the sector just entered is not a change of sector.
                                if (!state.layers.boundaryPoints || !crossing.sector || crossing.sector === lastSector) return;
                                lastSector = crossing.sector;
                            }
                            const boundary = !!crossing;
                            points.push({ type: 'Feature',
                                properties: { name: boundary ? crossing.sector : [p.n, ...pointTimes(p)].join('\n'), colour, boundary, passed: i < next, hold: !!p.hold },
                                geometry: { type: 'Point', coordinates: [p.lon, p.lat] } });
                        });
                    }
                }

                source.setData({ type: 'FeatureCollection', features: lines });
                map.getSource('route-points').setData({ type: 'FeatureCollection', features: points });
            }

            // ---------------- who keeps an untracked FDR current ----------------

            // What actually happened rather than a guess: the plugin picks the one controller who can
            // see the aircraft (FdrSync.ResponsibleSectorForUntracked) and that client names the
            // sector it holds in each push (authority_sector). This page cannot know whose client can
            // see what, so it shows who last reported it and how long ago - a report going stale
            // means nobody who can see the aircraft is updating it.
            const STALE_AFTER_S = 60;
            function responsibleBlock(f) {
                if (f.controlling_callsign || REVIEW) return "";
                const sector = f.authority_sector;
                const owner = sector ? state.owners.get(sector)?.callsign : null;
                const age = f.last_seen_at ? (Date.now() - new Date(f.last_seen_at).getTime()) / 1000 : Infinity;
                const stale = age > STALE_AFTER_S;
                const who = owner
                    ? `${controllerChip(owner)} via ${sectorChip(sector)}`
                    : (sector ? `holder of ${sectorChip(sector)}` : `<span style="color:var(--faint)">unknown</span>`);
                return `<div class="oz-block"><h4>Kept current by</h4>${who}
                    <span style="color:${stale ? "var(--warn)" : "var(--muted)"}">· ${f.last_seen_at ? ago(f.last_seen_at) + " ago" : "never"}</span>
                    ${stale ? `<div class="oz-note-box warn">Not updated for ${ago(f.last_seen_at)} - no connected controller who can see this aircraft is reporting it.${f.datafeed_position_at ? ` Position from the VATSIM datafeed, updated ${ago(f.datafeed_position_at)} ago.` : ''}</div>` : ""}</div>`;
            }

            function setAllRoutes(on) {
                state.layers.routes = on;
                savePrefs();
                const button = document.getElementById('oz-routes-btn');
                button.classList.toggle('on', on);
                button.textContent = on ? 'Hide all routes' : 'Show all routes';
                if (on && !routesLoaded) refreshRoutes(); else { renderRoutes(); refreshRoutes(); }
            }

            function atisPopupHtml(atis) {
                const changed = new Set(atis.changed ?? []);
                const body = typeof atis.content === 'string'
                    ? `<p>${esc(atis.content)}</p>`
                    : Object.entries(atis.content ?? {}).filter(([, v]) => v !== null && v !== '')
                        .map(([k, v]) => `<p style="margin:2px 0"><strong>${changed.has(k) ? '+' : ''}${esc(k)}:</strong> ${esc(v)}</p>`).join('');
                return `<div style="max-width:260px;font-size:12px"><h3 style="margin:0 0 4px;font-size:14px">${esc(atis.icao)} ATIS ${esc(atis.atis_letter)}</h3>
                    ${atis.frequency ? `<p style="margin:2px 0;color:#94a3b8">${esc(atis.frequency)} MHz</p>` : ''}${atis.connected === false ? `<p style="margin:2px 0;color:#94a3b8"><em>Station offline - last ATIS saved on OzServer</em></p>` : ''}${body}
                    ${atis.issued ? `<p style="margin:4px 0 0;color:#64748b">Issued ${esc(atis.issued)}</p>` : ''}</div>`;
            }

            function renderAtis() {
                const seen = new Set();
                for (const atis of state.atis) {
                    seen.add(atis.icao);
                    let marker = atisMarkers.get(atis.icao);
                    if (!marker) {
                        const el = document.createElement('div');
                        el.className = 'oz-atis-marker';
                        marker = new mapboxgl.Marker({ element: el }).setPopup(new mapboxgl.Popup({ offset: 14 }));
                        atisMarkers.set(atis.icao, marker);
                    }
                    marker.getElement().textContent = atis.atis_letter;
                    // Only an explicit false is "saved": an API that does not say (an older deploy) keeps
                    // every marker drawn as on air rather than greying the whole map out.
                    marker.getElement().classList.toggle('saved', atis.connected === false);
                    marker.setLngLat([atis.lon, atis.lat]);
                    marker.getPopup().setHTML(atisPopupHtml(atis));
                    setMarkerVisible(marker, state.layers.atis && regionOn(atis.region));
                }
                for (const [icao, marker] of atisMarkers) {
                    if (!seen.has(icao)) { setMarkerVisible(marker, false); atisMarkers.delete(icao); }
                }
            }

            // ---------------- rendering: panels ----------------

            function controllerFlights(callsign) {
                return state.flights.filter((f) => f.controlling_callsign === callsign);
            }
            function requestGroups() {
                const groups = new Map();
                for (const r of state.ops?.requests ?? []) {
                    if (!groups.has(r.group_id)) groups.set(r.group_id, { ...r, sectors: [] });
                    groups.get(r.group_id).sectors.push(r.sector);
                }
                return [...groups.values()].sort((a, b) => (!!a.rejected_at - !!b.rejected_at) || new Date(a.created_at) - new Date(b.created_at));
            }
            function presence(c) {
                if (!c) return 'off';
                if (c.online) return '';
                return 'stale';
            }

            function renderStats() {
                const ops = state.ops;
                // Counted over the regions switched on only, like everything else on the page.
                const flights = visibleFlights();
                const pending = visibleRequests().filter((r) => !r.rejected_at);
                const pendingGroups = new Set(pending.map((r) => r.group_id)).size;
                const airborne = flights.filter((f) => flightCategory(f) === 'airborne');
                const tracked = airborne.filter((f) => f.controlling_callsign).length;
                const awaiting = flights.filter((f) => flightCategory(f) === 'pending').length;
                const completed = flights.filter((f) => flightCategory(f) === 'completed').length;
                const handovers = flights.filter((f) => isHandover(f.state)).length;
                const totalDrawn = [...state.shapes.values()].filter((s) => s.drawn && regionOn(s.region)).length;
                const controllersOn = (ops?.controllers ?? []).filter(controllerOn).length;
                const held = (ops?.ownerships ?? []).filter((o) => sectorOn(o.sector)).length;
                document.getElementById('oz-stats').innerHTML = [
                    ['ATC on OzServer', controllersOn],
                    ['Sectors held', `${held}<span style="color:var(--faint);font-size:11px">/${totalDrawn}</span>`],
                    ['Pending requests', pendingGroups, pendingGroups ? 'warn' : ''],
                    ['Tags owned', `${tracked}<span style="color:var(--faint);font-size:11px">/${airborne.length} airborne</span>`],
                    ['Awaiting dep', `<span style="color:#4ade80">▲${awaiting}</span>`],
                    ['Completed', `<span style="color:#f87171">▼${completed}</span>`],
                    ['Handoffs', handovers, handovers ? 'warn' : ''],
                ].filter(([label]) => !REVIEW || label !== 'Pending requests')
                    .map(([label, value, cls]) => `<div class="oz-stat ${cls ?? ''}"><b>${value}</b><small>${label}</small></div>`).join('');

                const reqBadge = document.getElementById('oz-req-badge');
                reqBadge.hidden = !pendingGroups;
                reqBadge.textContent = pendingGroups;

                if (REVIEW) return;
                const live = document.getElementById('oz-live');
                live.classList.toggle('on', state.streamOpen);
                live.querySelector('span').textContent = (state.streamOpen ? 'Live' : 'Polling')
                    + (state.lastUpdate ? ` · ${zulu(state.lastUpdate)}` : '');
            }

            function renderControllers() {
                const sel = state.selection;
                const focus = selectionFocus();
                const rows = (state.ops?.controllers ?? []).filter(controllerOn).map((c) => {
                    const flights = controllerFlights(c.callsign).length;
                    const incoming = (state.ops.requests ?? []).filter((r) => r.target_callsign === c.callsign && !r.rejected_at);
                    const outgoing = (state.ops.requests ?? []).filter((r) => r.requesting_callsign === c.callsign && !r.rejected_at);
                    const selected = focus?.controller === c.callsign && sel?.kind !== 'request';
                    const home = c.home_sector ? state.shapes.get(c.home_sector) : null;
                    return `
                        <button class="oz-row ${selected ? 'selected' : ''}" data-select="controller:${esc(c.callsign)}">
                            <i class="oz-swatch" style="--c:${colourFor(c.callsign)}"></i>
                            <div class="oz-main">
                                <div class="oz-title">${esc(c.callsign)} ${c.is_flow ? '<span class="oz-badge flow">FMP</span>' : ''}
                                    ${incoming.length ? `<span class="oz-badge warn" title="Requests waiting on this controller">${new Set(incoming.map((r) => r.group_id)).size} in</span>` : ''}
                                    ${outgoing.length ? `<span class="oz-badge" title="Requests this controller has raised">${new Set(outgoing.map((r) => r.group_id)).size} out</span>` : ''}</div>
                                <div class="oz-sub">${esc(home?.full_name || c.home_sector || 'covering only')}${c.frequency ? ' · ' + esc(freq(c.frequency)) : ''}</div>
                            </div>
                            <div class="oz-right">${c.sectors.length} sect<br>${flights} a/c</div>
                            <i class="oz-dot ${presence(c)}" title="${c.online ? 'Online' : c.last_seen_at ? 'Not heard from in ' + ago(c.last_seen_at) : 'Not responding'}"></i>
                        </button>`;
                }).join('');

                // Controllers connected without the plugin: the airspace they work (the API's external
                // holdings, any server) shaded faintly, or on live the VATSIM datafeed's position.
                const onOz = new Set((state.ops?.controllers ?? []).map((c) => c.callsign));
                const held = new Map((state.ops?.external_controllers ?? []).map((c) => [c.callsign, c]));
                const others = state.vatsimControllers.filter((c) => !c.is_ozserver && !onOz.has(c.callsign) && regionOn(c.region));
                for (const c of held.values()) {
                    if (!others.some((o) => o.callsign === c.callsign) && c.sectors.some(sectorOn)) others.push({ callsign: c.callsign, frequencies: c.frequencies });
                }
                const otherRows = others.map((c) => `
                    <div class="oz-row" style="cursor:default">
                        <i class="oz-swatch" style="--c:${held.has(c.callsign) ? EXTERNAL_COLOUR : '#334155'}"></i>
                        <div class="oz-main"><div class="oz-title">${esc(c.callsign)}</div>
                        <div class="oz-sub">${held.has(c.callsign) ? esc(held.get(c.callsign).sectors.join(' ')) : esc(c.sector_name ?? '')} · ${esc((c.frequencies ?? []).map(freq).join(', '))}</div></div>
                        <span class="oz-badge bad" title="Not connected through OzServer">no plugin</span>
                    </div>`).join('');

                document.getElementById('oz-controllers').innerHTML =
                    (rows || '<div class="oz-empty">Nobody holds a sector on this server.</div>')
                    + (otherRows ? `<div class="oz-section-title">Connected without OzServer</div>${otherRows}` : '');
            }

            function renderSectorsTab() {
                const filter = document.getElementById('oz-sector-search').value.trim().toUpperCase();
                const focus = selectionFocus();
                const shapes = [...state.shapes.values()].filter((s) => {
                    if (!regionOn(s.region)) return false;
                    if (!filter) return state.owners.has(s.name);
                    const owner = state.owners.get(s.name)?.callsign ?? '';
                    return [s.name, s.full_name, s.callsign, owner, s.type].some((v) => String(v ?? '').toUpperCase().includes(filter));
                }).sort((a, b) => a.rank - b.rank || a.name.localeCompare(b.name));

                const html = shapes.slice(0, 300).map((s) => {
                    const owner = state.owners.get(s.name);
                    const selected = state.selection?.kind === 'sector' && state.selection.id === s.name;
                    const inFocus = focus?.sectors.has(s.name);
                    return `
                        <button class="oz-row ${selected || inFocus ? 'selected' : ''}" data-select="sector:${esc(s.name)}">
                            <i class="oz-swatch" style="--c:${owner ? colourFor(owner.callsign) : UNSTAFFED_COLOUR}"></i>
                            <div class="oz-main">
                                <div class="oz-title">${esc(s.name)} <span class="oz-badge">${esc(s.type ?? '')}</span></div>
                                <div class="oz-sub">${esc(s.full_name || '')}</div>
                            </div>
                            <div class="oz-right">${owner ? esc(owner.callsign) : '<span style="color:var(--faint)">unstaffed</span>'}</div>
                        </button>`;
                }).join('');
                document.getElementById('oz-sectors').innerHTML = html
                    || `<div class="oz-empty">${filter ? 'No sector matches.' : 'No sectors held. Type to search every sector.'}</div>`;
            }

            function renderRequestsTab() {
                const groups = requestGroups().filter((g) => g.sectors.some(sectorOn));
                const html = groups.map((g) => {
                    const selected = state.selection?.kind === 'request' && state.selection.id === g.group_id;
                    return `
                        <button class="oz-row ${selected ? 'selected' : ''}" data-select="request:${esc(g.group_id)}" style="align-items:flex-start">
                            <i class="oz-swatch" style="--c:${g.rejected_at ? 'var(--bad)' : REQUEST_COLOUR};margin-top:4px"></i>
                            <div class="oz-main">
                                <div class="oz-title">${esc(g.requesting_callsign)} → ${esc(g.target_callsign)}</div>
                                <div class="oz-sub">${esc(g.sectors.slice(0, 8).join(', '))}${g.sectors.length > 8 ? ` +${g.sectors.length - 8}` : ''}</div>
                                <div style="margin-top:3px">
                                    ${g.rejected_at ? '<span class="oz-badge bad">rejected</span>' : '<span class="oz-badge warn">awaiting answer</span>'}
                                    ${g.is_flow_relief ? '<span class="oz-badge flow">FMP relief · temporary</span>' : ''}
                                </div>
                            </div>
                            <div class="oz-right">${ago(g.rejected_at ?? g.created_at)}</div>
                        </button>`;
                }).join('');
                document.getElementById('oz-requests').innerHTML = html
                    || '<div class="oz-empty">No sector requests between controllers right now.</div>';
            }

            function renderFlightsTab() {
                const filter = document.getElementById('oz-flight-search').value.trim().toUpperCase();
                const focus = selectionFocus();
                const flights = visibleFlights().filter((f) => !filter || [f.callsign, f.aircraft_type, f.dep_airport, f.des_airport,
                    f.controlling_callsign, f.current_sector].some((v) => String(v ?? '').toUpperCase().includes(filter)));

                // Within a controller's focus their own traffic comes first.
                flights.sort((a, b) => {
                    if (focus?.controller) {
                        const d = (b.controlling_callsign === focus.controller) - (a.controlling_callsign === focus.controller);
                        if (d) return d;
                    }
                    return (!!b.controlling_callsign - !!a.controlling_callsign) || a.callsign.localeCompare(b.callsign);
                });

                const html = flights.slice(0, 400).map((f) => {
                    const selected = state.selection?.kind === 'flight' && state.selection.id === f.callsign;
                    return `
                        <button class="oz-row ${selected ? 'selected' : ''}" data-select="flight:${esc(f.callsign)}">
                            <i class="oz-swatch" style="--c:${flightColour(f)}"></i>
                            <div class="oz-main">
                                <div class="oz-title">${esc(f.callsign)} ${categoryBadge(f)} ${isHandover(f.state) ? '<span class="oz-badge warn">handoff</span>' : ''}</div>
                                <div class="oz-sub">${esc(f.aircraft_type ?? '')} ${esc(f.dep_airport ?? '????')}→${esc(f.des_airport ?? '????')}</div>
                            </div>
                            <div class="oz-right">${esc(ownerOf(f) ?? 'no owner')}<br>${flightCategory(f) === 'airborne' && f.altitude != null ? esc(f.altitude) + 'ft' : ''}</div>
                        </button>`;
                }).join('');
                document.getElementById('oz-flights').innerHTML = html || '<div class="oz-empty">No flights.</div>';
            }

            const FEED_ICONS = { claim: '🟢', release: '⚪', transfer: '🔁', request: '🟠', accept: '✅', reject: '⛔', withdraw: '↩️',
                handoff: '✈️', offer: '📡', depart: '🛫', complete: '🛬', quiet: '⚠️', back: '🟢', note: '📝', atis: 'ℹ️' };

            function renderActivity() {
                const html = state.feed.map((item) => `
                    <div class="oz-feed-item" ${item.select ? `data-select="${esc(item.select)}"` : ''}>
                        <time>${zulu(item.at).slice(0, 8)}</time>
                        <span class="oz-icon">${FEED_ICONS[item.type] ?? '•'}</span>
                        <span>${item.html}</span>
                    </div>`).join('');
                document.getElementById('oz-activity').innerHTML = html
                    || '<div class="oz-empty">Changes appear here as they happen - sectors claimed, released and handed over, requests, aircraft handoffs.</div>';
                const badge = document.getElementById('oz-feed-badge');
                badge.hidden = !state.unseenFeed || state.activeTab === 'activity';
                badge.textContent = state.unseenFeed > 99 ? '99+' : state.unseenFeed;
            }

            // The times vatSys keeps on a route point (plugin FdrSync.FillRoute): when it was
            // passed, an estimate set for it, and a hold there (seconds).
            function holdText(seconds) { return `HOLD ${Math.round(seconds / 60)} min`; }
            function pointTimes(p) {
                return [p.ato ? 'ATO ' + hhmm(p.ato) : null, p.hold ? holdText(p.hold) : null, !p.ato && p.est ? 'EST ' + hhmm(p.est) : null].filter(Boolean);
            }
            function routeTimesBlock(f) {
                const rows = Array.isArray(f.route_times) ? f.route_times : [];
                if (!rows.length) return '';
                return `<div class="oz-block"><h4>Route times</h4><table class="oz-table plain">
                    <tr><th>Point</th><th>Passed</th><th>Estimate</th><th>Hold</th></tr>
                    ${rows.map((p) => `<tr><td>${esc(p.n)}</td><td>${p.ato ? esc(hhmm(p.ato)) : ''}</td><td>${p.est ? esc(hhmm(p.est)) : ''}</td><td>${p.hold ? esc(holdText(p.hold)) : ''}</td></tr>`).join('')}
                    </table></div>`;
            }

            function flightDetail(f) {
                const squawk = f.assigned_ssr_code != null ? String(f.assigned_ssr_code).padStart(4, '0') : null;
                const cfl = f.cfl_lower && f.cfl_upper && f.cfl_lower !== f.cfl_upper ? `${f.cfl_lower}-${f.cfl_upper}` : (f.cfl_lower ?? f.cfl_upper);
                const kv = [
                    ['Type', [f.aircraft_type, f.aircraft_wake ? '/' + f.aircraft_wake : ''].join('')],
                    ['Route', `${f.dep_airport ?? '????'} → ${f.des_airport ?? '????'}`],
                    ['SID/STAR · Rwy', [f.sid_star_string, f.runway_string ?? f.departure_runway].filter(Boolean).join(' ')],
                    ['Level', [cfl ? 'CFL ' + cfl : null, f.rfl ? 'RFL ' + f.rfl : null].filter(Boolean).join(' · ')],
                    ['Now', `${f.altitude ?? '?'} ft · ${f.ground_speed ?? '?'} kt${f.heading != null ? ' · ' + f.heading + '°' : ''}${f.vertical_rate ? ` · ${f.vertical_rate > 0 ? '+' : ''}${f.vertical_rate} fpm` : ''}`],
                    ['TAS', f.tas ? `${f.tas} kt` : null],
                    ['Next waypoint', f.next_waypoint],
                    ['Equipment', [f.aircraft_equip, f.aircraft_surv_equip].filter(Boolean).join(' / ')],
                    ['Aircraft', f.aircraft_count > 1 ? `${f.aircraft_count} in formation` : null],
                    ['Voice', f.text_only ? 'Text only' : f.receive_only ? 'Receive only' : null],
                    ['Squawk', squawk],
                    ['Times', [f.atd ? 'ATD ' + hhmm(f.atd) : f.etd ? 'ETD ' + hhmm(f.etd) : null, f.eet_minutes ? `EET ${f.eet_minutes}m` : null, f.eta ? 'ETA ' + hhmm(f.eta) : null].filter(Boolean).join(' · ')],
                    ['Scratchpad', f.label_op_data],
                    ['Global ops', f.global_op_data],
                    ['Label', [f.c_prompt ? 'C' : null, f.otd_left ? `Left ${f.otd_left} NM` : null, f.otd_right ? `Right ${f.otd_right} NM` : null].filter(Boolean).join(' · ')],
                    ['Rules', f.flight_rules],
                    ['State', f.state ? f.state.replace('STATE_', '').toLowerCase() : null],
                    ['Surveillance', f.coupled === false || f.datafeed_position_at ? null : f.surveillance === 'ads' ? 'ADS-C' : f.surveillance === 'radar' ? 'Radar' : null],
                    ['Plugin update', f.last_seen_at && !REVIEW ? `${ago(f.last_seen_at)} ago` : null],
                    // Set by the API when no plugin has updated this record for 15 s: the position
                    // (and level, speed, heading) is then VATSIM's datafeed's, pulled every 15 s.
                    ['Position', f.datafeed_position_at && !REVIEW ? `VATSIM datafeed, ${ago(f.datafeed_position_at)} ago` : null],
                ].filter(([, v]) => v);
                return `
                    <div class="oz-detail-head">
                        <i class="oz-swatch" style="--c:${flightColour(f)}"></i>
                        <div><div class="oz-kind">Flight</div><h2>${esc(f.callsign)}</h2></div>
                        <button class="oz-close" data-close>×</button>
                    </div>
                    <div class="oz-block"><h4>Jurisdiction</h4>${!f.controlling_callsign && f.tracked_by
                        ? `<span class="oz-chip plain">${esc(f.tracked_by)}</span> <span class="oz-badge">not on OzServer</span>`
                        : controllerChip(f.controlling_callsign)}
                        ${f.current_sector ? ' in ' + sectorChip(f.current_sector) : ''}
                        ${isHandover(f.state) ? '<div class="oz-note-box warn">Handoff in progress - being offered to the next controller.</div>' : ''}</div>
                    ${f.dropped ? '<div class="oz-note-box warn">Dropped by its controller - not picked up automatically.</div>' : ''}
                    ${responsibleBlock(f)}
                    <dl class="oz-kv">${kv.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>
                    ${routeTimesBlock(f)}
                    ${f.route ? `<div class="oz-block"><h4>Filed route</h4><div class="oz-route">${esc(f.route)}</div></div>` : ''}
                    ${f.remarks ? `<div class="oz-block"><h4>Remarks</h4><div class="oz-route">${esc(f.remarks)}</div></div>` : ''}`;
            }

            function flightsTable(flights) {
                if (!flights.length) return '<div class="oz-empty">None.</div>';
                return `<table class="oz-table">${flights.slice(0, 60).map((f) => `
                    <tr data-select="flight:${esc(f.callsign)}"><td>${esc(f.callsign)}</td>
                    <td>${esc(f.dep_airport ?? '')}→${esc(f.des_airport ?? '')}</td>
                    <td>${f.altitude != null ? esc(f.altitude) : ''}</td>
                    <td>${isHandover(f.state) ? '<span class="oz-badge warn">handoff</span>' : ''}</td></tr>`).join('')}</table>`;
            }

            function requestsBlock(rows, title) {
                if (!rows.length) return '';
                const groups = new Map();
                for (const r of rows) {
                    if (!groups.has(r.group_id)) groups.set(r.group_id, { ...r, sectors: [] });
                    groups.get(r.group_id).sectors.push(r.sector);
                }
                return `<div class="oz-block"><h4>${esc(title)}</h4>${[...groups.values()].map((g) => `
                    <div class="oz-row" data-select="request:${esc(g.group_id)}" style="padding:5px 6px">
                        <div class="oz-main"><div class="oz-title" style="font-size:12px">${esc(g.requesting_callsign)} → ${esc(g.target_callsign)}</div>
                        <div class="oz-sub">${esc(g.sectors.join(', '))}</div></div>
                        ${g.rejected_at ? '<span class="oz-badge bad">rejected</span>' : '<span class="oz-badge warn">pending</span>'}
                        ${g.is_flow_relief ? '<span class="oz-badge flow">FMP</span>' : ''}
                    </div>`).join('')}</div>`;
            }

            function controllerDetail(callsign) {
                const c = state.controllers.get(callsign);
                if (!c) {
                    return `<div class="oz-detail-head"><div><div class="oz-kind">Controller</div><h2>${esc(callsign)}</h2></div>
                        <button class="oz-close" data-close>×</button></div>
                        <div class="oz-empty">Holds no sectors on this server right now.</div>
                        ${flightsTableBlock(controllerFlights(callsign))}`;
                }
                const home = c.home_sector ? state.shapes.get(c.home_sector) : null;
                const requests = state.ops.requests ?? [];
                const covering = c.sectors.filter((n) => n !== c.home_sector && !(home?.responsible_sectors ?? []).includes(n));
                return `
                    <div class="oz-detail-head">
                        <i class="oz-swatch" style="--c:${colourFor(c.callsign)}"></i>
                        <div><div class="oz-kind">Controller ${c.is_flow ? '<span class="oz-badge flow">FMP</span>' : ''}</div><h2>${esc(c.callsign)}</h2></div>
                        <button class="oz-close" data-close>×</button>
                    </div>
                    <dl class="oz-kv">
                        ${c.cid != null ? `<dt>CID</dt><dd>${esc(c.cid)}</dd>` : ''}
                        <dt>Position</dt><dd>${home ? esc(home.full_name || home.name) : '<span style="color:var(--faint)">none - covering others only</span>'}</dd>
                        ${c.frequency ? `<dt>Frequency</dt><dd>${esc(freq(c.frequency))}</dd>` : ''}
                        <dt>Presence</dt><dd>${c.online ? '<span style="color:var(--good)">online</span>' : `<span style="color:var(--warn)">${c.last_seen_at ? `not heard from for ${ago(c.last_seen_at)}` : 'not responding'}</span>`}</dd>
                    </dl>
                    ${c.is_flow && c.sectors.some((n) => state.shapes.get(n)?.type !== 'FMP')
                        ? '<div class="oz-note-box flow">FMP is covering ENR/TMA airspace as temporary relief for the controller who normally holds it.</div>' : ''}
                    <div class="oz-block"><h4>Holds ${c.sectors.length} sector${c.sectors.length === 1 ? '' : 's'}</h4>${sectorList(c.sectors, c.home_sector)}</div>
                    ${covering.length ? `<div class="oz-block"><h4>Beyond their own position</h4>${sectorList(covering)}</div>` : ''}
                    ${requestsBlock(requests.filter((r) => r.target_cid === c.cid && r.target_callsign === c.callsign), 'Asked of them')}
                    ${requestsBlock(requests.filter((r) => r.requesting_cid === c.cid && r.requesting_callsign === c.callsign), 'Their requests')}
                    ${flightsTableBlock(controllerFlights(c.callsign))}`;
            }
            function flightsTableBlock(flights) {
                return `<div class="oz-block"><h4>Controlling ${flights.length} flight${flights.length === 1 ? '' : 's'}</h4>${flightsTable(flights)}</div>`;
            }

            function sectorDetail(name) {
                const s = state.shapes.get(name);
                if (!s) return `<div class="oz-detail-head"><h2>${esc(name)}</h2><button class="oz-close" data-close>×</button></div><div class="oz-empty">Unknown sector.</div>`;
                const owner = state.owners.get(name);
                const c = owner ? state.controllers.get(owner.callsign) : null;
                const external = owner ? null : state.external.get(name);
                const requests = (state.ops?.requests ?? []).filter((r) => r.sector === name);
                const children = s.responsible_sectors ?? [];
                const parents = state.coveredBy.get(name) ?? [];
                const inside = state.flights.filter((f) => f.current_sector === name);
                const others = clickStack.length > 1 && clickStack.includes(name) ? clickStack.filter((n) => n !== name) : [];

                return `
                    <div class="oz-detail-head">
                        <i class="oz-swatch" style="--c:${owner ? colourFor(owner.callsign) : UNSTAFFED_COLOUR}"></i>
                        <div><div class="oz-kind">Sector · ${esc(s.type ?? '')}</div><h2>${esc(s.name)}</h2>
                            <div style="color:var(--muted)">${esc(s.full_name || '')}</div></div>
                        <button class="oz-close" data-close>×</button>
                    </div>
                    <dl class="oz-kv">
                        ${s.callsign ? `<dt>Position</dt><dd>${esc(s.callsign)}</dd>` : ''}
                        ${s.frequency ? `<dt>Frequency</dt><dd>${esc(freq(s.frequency))}</dd>` : ''}
                        <dt>Held by</dt><dd>${owner ? controllerChip(owner.callsign)
                            : external ? `${esc(external.callsign)} <span class="oz-badge bad">no plugin</span>`
                            : '<span style="color:var(--faint)">unstaffed</span>'}</dd>
                        ${owner?.since ? `<dt>Since</dt><dd>${hhmm(owner.since)} (${ago(owner.since)} ago)</dd>` : ''}
                    </dl>
                    ${external ? `<div class="oz-note-box warn">Worked by ${esc(external.callsign)} without the OzServer plugin. Nobody on OzServer can claim or request it; coordination and tag handoffs are done manually.</div>` : ''}
                    ${owner && isFlow(owner.callsign) && s.type !== 'FMP' ? '<div class="oz-note-box flow">Held by an FMP as temporary relief cover.</div>' : ''}
                    ${c && c.sectors.length > 1 ? `<div class="oz-block"><h4>${esc(c.callsign)} also holds (${c.sectors.length - 1})</h4>${sectorList(c.sectors.filter((n) => n !== name))}</div>` : ''}
                    ${children.length ? `<div class="oz-block"><h4>Subsectors (combined with this position)</h4>${sectorList(children)}</div>` : ''}
                    ${parents.length ? `<div class="oz-block"><h4>Part of</h4>${sectorList(parents)}</div>` : ''}
                    ${requestsBlock(requests, 'Requests for this sector')}
                    <div class="oz-block"><h4>${inside.length} flight${inside.length === 1 ? '' : 's'} in this sector</h4>${flightsTable(inside)}</div>
                    ${others.length ? `<div class="oz-also">Also under the click: ${others.map((n) => sectorChip(n)).join('')}</div>` : ''}`;
            }

            function requestDetail(groupId) {
                const rows = (state.ops?.requests ?? []).filter((r) => r.group_id === groupId);
                if (!rows.length) return `<div class="oz-detail-head"><div><div class="oz-kind">Request</div><h2>Answered</h2></div>
                    <button class="oz-close" data-close>×</button></div><div class="oz-empty">This request is no longer open - see Activity for how it ended.</div>`;
                const r = rows[0];
                return `
                    <div class="oz-detail-head">
                        <i class="oz-swatch" style="--c:${REQUEST_COLOUR}"></i>
                        <div><div class="oz-kind">Sector request</div><h2>${rows.length} sector${rows.length === 1 ? '' : 's'}</h2></div>
                        <button class="oz-close" data-close>×</button>
                    </div>
                    <dl class="oz-kv">
                        <dt>Requested by</dt><dd>${controllerChip(r.requesting_callsign)}</dd>
                        <dt>Asked of</dt><dd>${controllerChip(r.target_callsign)}</dd>
                        <dt>Raised</dt><dd>${hhmm(r.created_at)} (${ago(r.created_at)} ago)</dd>
                        <dt>Status</dt><dd>${r.rejected_at ? `<span style="color:var(--bad)">rejected ${hhmm(r.rejected_at)}</span>` : '<span style="color:var(--warn)">awaiting answer</span>'}</dd>
                    </dl>
                    ${r.is_flow_relief ? '<div class="oz-note-box flow">FMP relief cover - a temporary hand-over so the controller can take a break. FMP should not hold ENR/TMA airspace for extended periods.</div>' : ''}
                    <div class="oz-block"><h4>Sectors</h4>${sectorList(rows.map((x) => x.sector))}</div>`;
            }

            function renderDetail() {
                const panel = document.getElementById('oz-detail');
                const sel = state.selection;
                if (!sel) { panel.hidden = true; panel.innerHTML = ''; return; }
                const scroll = panel.scrollTop;
                panel.hidden = false;
                if (sel.kind === 'controller') panel.innerHTML = controllerDetail(sel.id);
                else if (sel.kind === 'sector') panel.innerHTML = sectorDetail(sel.id);
                else if (sel.kind === 'request') panel.innerHTML = requestDetail(sel.id);
                else if (sel.kind === 'flight') {
                    const f = state.flightsByCallsign.get(sel.id);
                    panel.innerHTML = f ? flightDetail(f)
                        : `<div class="oz-detail-head"><div><div class="oz-kind">Flight</div><h2>${esc(sel.id)}</h2></div><button class="oz-close" data-close>×</button></div><div class="oz-empty">No longer on the map.</div>`;
                }
                panel.scrollTop = scroll;
            }

            // Each part draws independently: one failing (bad data from a client, a map not ready
            // yet) must not leave every panel after it stale.
            function renderAll() {
                for (const step of [applySectorStates, renderAircraft, renderAtis, renderStats,
                    renderControllers, renderSectorsTab, renderRequestsTab, renderFlightsTab, renderActivity, renderDetail, renderRoutes]) {
                    try { step(); } catch (error) { console.warn(step.name, error); }
                }
            }

            // ---------------- activity feed (diffing successive snapshots) ----------------

            function pushFeed(type, html, select = null) {
                state.feed.unshift({ at: nowMs(), type, html, select });
                if (state.feed.length > FEED_LIMIT) state.feed.length = FEED_LIMIT;
                if (state.activeTab !== 'activity') state.unseenFeed++;
            }
            const b = (text) => `<b>${esc(text)}</b>`;
            const cs = (callsign) => `<b style="color:${colourFor(callsign)}">${esc(callsign)}</b>`;
            function listNames(names) {
                const sorted = [...names].sort();
                return b(sorted.slice(0, 6).join(', ')) + (sorted.length > 6 ? ` +${sorted.length - 6}` : '');
            }

            function diffOps(prev, next) {
                if (!prev) return;
                const before = new Map(prev.ownerships.map((o) => [o.sector, o.callsign]));
                const after = new Map(next.ownerships.map((o) => [o.sector, o.callsign]));

                // Sector ownership: grouped by (from, to) so one group claim reads as one line.
                const moves = new Map();
                for (const sector of new Set([...before.keys(), ...after.keys()])) {
                    const from = before.get(sector) ?? null, to = after.get(sector) ?? null;
                    if (from === to) continue;
                    const key = `${from}|${to}`;
                    if (!moves.has(key)) moves.set(key, { from, to, sectors: [] });
                    moves.get(key).sectors.push(sector);
                }

                // Requests: which closed, and how.
                const prevReq = new Map(prev.requests.map((r) => [r.id, r]));
                const nextReq = new Map(next.requests.map((r) => [r.id, r]));
                const closedGroups = new Map();
                for (const [id, r] of prevReq) {
                    if (nextReq.has(id) || r.rejected_at) continue;
                    if (!closedGroups.has(r.group_id)) closedGroups.set(r.group_id, { ...r, sectors: [] });
                    closedGroups.get(r.group_id).sectors.push(r.sector);
                }
                const acceptedMoves = new Set();
                for (const g of closedGroups.values()) {
                    const accepted = g.sectors.some((s) => after.get(s) === g.requesting_callsign);
                    if (accepted) {
                        pushFeed('accept', `${cs(g.target_callsign)} accepted ${cs(g.requesting_callsign)}'s request for ${listNames(g.sectors)}`, `controller:${g.requesting_callsign}`);
                        acceptedMoves.add(`${g.target_callsign}|${g.requesting_callsign}`);
                    } else {
                        pushFeed('withdraw', `${cs(g.requesting_callsign)}'s request for ${listNames(g.sectors)} was withdrawn`, `controller:${g.requesting_callsign}`);
                    }
                }

                for (const m of moves.values()) {
                    if (!m.from) pushFeed('claim', `${cs(m.to)} took ${listNames(m.sectors)}`, `controller:${m.to}`);
                    else if (!m.to) pushFeed('release', `${cs(m.from)} released ${listNames(m.sectors)}`, `sector:${m.sectors[0]}`);
                    else if (!acceptedMoves.has(`${m.from}|${m.to}`)) pushFeed('transfer', `${listNames(m.sectors)} moved ${cs(m.from)} → ${cs(m.to)}`, `controller:${m.to}`);
                }

                const newGroups = new Map();
                for (const [id, r] of nextReq) {
                    const old = prevReq.get(id);
                    if (!old) {
                        if (!newGroups.has(r.group_id)) newGroups.set(r.group_id, { ...r, sectors: [] });
                        newGroups.get(r.group_id).sectors.push(r.sector);
                    } else if (!old.rejected_at && r.rejected_at && !newGroups.has('rej:' + r.group_id)) {
                        newGroups.set('rej:' + r.group_id, { ...r, rejected: true, sectors: next.requests.filter((x) => x.group_id === r.group_id).map((x) => x.sector) });
                    }
                }
                for (const g of newGroups.values()) {
                    if (g.rejected) {
                        pushFeed('reject', `${cs(g.target_callsign)} rejected ${cs(g.requesting_callsign)}'s request for ${listNames(g.sectors)}`, `request:${g.group_id}`);
                    } else if (!g.rejected_at) {
                        pushFeed('request', `${cs(g.requesting_callsign)} asked ${cs(g.target_callsign)} for ${listNames(g.sectors)}${g.is_flow_relief ? ' <span class="oz-badge flow">FMP relief</span>' : ''}`, `request:${g.group_id}`);
                    }
                }

                // Presence.
                const prevCtl = new Map(prev.controllers.map((c) => [c.callsign, c]));
                for (const c of next.controllers) {
                    const old = prevCtl.get(c.callsign);
                    if (!old) continue;
                    if (old.online && !c.online) pushFeed('quiet', `${cs(c.callsign)} has stopped responding - their sectors are held until the grace period ends`, `controller:${c.callsign}`);
                    if (!old.online && c.online) pushFeed('back', `${cs(c.callsign)} is responding again`, `controller:${c.callsign}`);
                }
            }

            function diffFlights(prev, next) {
                if (!prev) return;
                for (const f of next) {
                    const old = prev.get(f.callsign);
                    if (!old) continue;
                    if (old.controlling_callsign !== f.controlling_callsign) {
                        const from = old.controlling_callsign, to = f.controlling_callsign;
                        const text = !from ? `${cs(to)} picked up ${b(f.callsign)}`
                            : !to ? `${cs(from)} dropped ${b(f.callsign)}`
                            : `${b(f.callsign)} handed ${cs(from)} → ${cs(to)}`;
                        pushFeed('handoff', text, `flight:${f.callsign}`);
                    } else if (!isHandover(old.state) && isHandover(f.state)) {
                        pushFeed('offer', `${cs(f.controlling_callsign ?? '?')} is handing off ${b(f.callsign)}`, `flight:${f.callsign}`);
                    }
                    const before = flightCategory(old), after = flightCategory(f);
                    if (before === 'pending' && after === 'airborne') {
                        pushFeed('depart', `${b(f.callsign)} departed ${b(f.dep_airport ?? '????')}`, `flight:${f.callsign}`);
                    } else if (before !== 'completed' && after === 'completed') {
                        pushFeed('complete', `${b(f.callsign)} completed at ${b(f.des_airport ?? '????')}`, `flight:${f.callsign}`);
                    }
                }
            }

            function diffAtis(prev, next) {
                if (!prev) return;
                for (const a of next) {
                    const old = prev.get(a.icao);
                    if (old && old !== a.atis_letter) pushFeed('atis', `${b(a.icao)} ATIS now ${b(a.atis_letter)}`);
                }
            }

            // ---------------- data ----------------

            async function refreshOps() {
                // Asked for under one server and answered after the dropdown moved to another: not
                // this view's data. The same check follows every read below.
                const server = currentServer;
                try {
                    const ops = await getJson('/api/v1/map/ops');
                    if (server !== currentServer) return;
                    diffOps(state.ops, ops);
                    state.ops = ops;
                    state.owners = new Map(ops.ownerships.map((o) => [o.sector, o]));
                    state.external = new Map((ops.external ?? []).map((h) => [h.sector, h]));
                    state.controllers = new Map(ops.controllers.map((c) => [c.callsign, c]));
                    state.lastUpdate = Date.now();
                    renderAll();
                } catch (error) {
                    console.warn(error);
                }
            }

            async function refreshAircraft() {
                const server = currentServer;
                try {
                    const flights = await getJson('/api/v1/map/aircraft');
                    if (server !== currentServer) return;
                    const prev = state.flights.length || state.flightsLoaded ? new Map(state.flights.map((f) => [f.callsign, f])) : null;
                    diffFlights(prev, flights);
                    state.flights = flights;
                    state.flightsLoaded = true;
                    state.flightsByCallsign = new Map(flights.map((f) => [f.callsign, f]));
                    state.lastUpdate = Date.now();
                    renderAll();
                } catch (error) {
                    console.warn(error);
                }
            }

            async function refreshAtis() {
                const server = currentServer;
                try {
                    const atis = await getJson('/api/v1/map/atis');
                    if (server !== currentServer) return;
                    diffAtis(state.atisLoaded ? new Map(state.atis.map((a) => [a.icao, a.atis_letter])) : null, atis);
                    state.atis = atis;
                    state.atisLoaded = true;
                    renderAtis();
                    renderActivity();
                } catch (error) {
                    console.warn(error);
                }
            }

            async function refreshVatsimControllers() {
                const server = currentServer;
                try {
                    const controllers = await getJson('/api/v1/map/controllers');
                    if (server !== currentServer) return;
                    state.vatsimControllers = controllers;
                    renderControllers();
                } catch (error) {
                    console.warn(error);
                }
            }

            function refreshAll() {
                refreshOps();
                refreshAircraft();
                refreshAtis();
                refreshVatsimControllers();
                refreshRoutes();
            }

            function resetForServer() {
                state.ops = null;
                state.owners = new Map();
                state.external = new Map();
                state.controllers = new Map();
                state.flights = [];
                state.flightsByCallsign = new Map();
                state.flightsLoaded = false;
                state.atis = [];
                state.atisLoaded = false;
                state.feed = [];
                state.unseenFeed = 0;
                state.selection = null;
                routes.clear();
                routesLoaded = false;
                renderAll();
            }

            function coalesce(fn, waitMs) {
                let timer = null;
                return () => {
                    if (timer !== null) return;
                    timer = setTimeout(() => { timer = null; if (!document.hidden) fn(); }, waitMs);
                };
            }

            // Runs at once if it has been long enough since the last time, otherwise as soon as it has.
            function paced(fn, gapMs) {
                let timer = null;
                let last = -Infinity;
                const run = () => {
                    timer = null;
                    if (document.hidden) return;
                    last = performance.now();
                    fn();
                };
                return () => {
                    if (timer !== null || document.hidden) return;
                    const waitMs = last + gapMs - performance.now();
                    if (waitMs <= 0) run(); else timer = setTimeout(run, waitMs);
                };
            }

            const paceAircraft = paced(refreshAircraft, AIRCRAFT_INTERVAL_MS);
            const paceRoutes = paced(refreshRoutes, ROUTES_INTERVAL_MS);

            // Nothing is read while the page cannot be seen - another tab in front, or the window
            // minimised. All of it is, once, on coming back.
            function poll() {
                if (document.hidden) return;
                refreshOps();
                refreshAtis();
                refreshVatsimControllers();
                paceAircraft();
                paceRoutes();
                retryShapes();
            }

            // The API pushes bare "something changed" signals per server; the page re-reads the
            // matching endpoint. The interval poll stays underneath as the fallback.
            let eventSource = null;
            let streamRetry = null;
            const STREAM_RETRY_MS = 30000;
            function subscribeToEvents() {
                if (!window.EventSource) return;
                if (eventSource) eventSource.close();
                if (streamRetry !== null) { clearTimeout(streamRetry); streamRetry = null; }
                state.streamOpen = false;
                const source = eventSource = new EventSource(apiUrl('/api/v1/events') + '&view=map');
                eventSource.onopen = () => { state.streamOpen = true; renderStats(); };
                eventSource.onerror = () => {
                    state.streamOpen = false;
                    renderStats();
                    // The browser reconnects by itself after a dropped connection, but a refusal
                    // (a 502 while the API restarts, a 503 when it has too many streams) closes
                    // the stream for good. Asked for again half a minute later, once.
                    if (source.readyState === EventSource.CLOSED && source === eventSource && streamRetry === null) {
                        streamRetry = setTimeout(() => { streamRetry = null; subscribeToEvents(); }, STREAM_RETRY_MS);
                    }
                };
                const onOps = coalesce(refreshOps, 250);
                eventSource.addEventListener('sectors', onOps);
                // "fdr" is a change of controller, state or label; "positions" is aircraft having moved.
                for (const name of ['fdr', 'positions']) {
                    eventSource.addEventListener(name, paceAircraft);
                    // Routes change far less often than positions.
                    eventSource.addEventListener(name, paceRoutes);
                }
                eventSource.addEventListener('atis', coalesce(refreshAtis, 250));
            }

            // ---------------- UI wiring ----------------

            const serverSelect = document.getElementById('oz-server-select');
            function populateServerOptions(servers) {
                serverSelect.innerHTML = servers.map((s) => `<option value="${esc(s.value)}">${esc(s.label)}</option>`).join('');
                if (!servers.some((s) => s.value === currentServer)) currentServer = servers[0]?.value ?? 'live';
                serverSelect.value = currentServer;
            }
            populateServerOptions(DEFAULT_SERVERS);
            getJson('/api/v1/servers', false)
                .then((servers) => { if (Array.isArray(servers) && servers.length) populateServerOptions(servers); })
                .catch(() => {});
            serverSelect.addEventListener('change', () => {
                currentServer = serverSelect.value;
                resetForServer();
                writeHash();
                subscribeToEvents();
                refreshAll();
            });

            document.getElementById('oz-tabs').addEventListener('click', (event) => {
                const button = event.target.closest('[data-tab]');
                if (!button) return;
                state.activeTab = button.dataset.tab;
                if (state.activeTab === 'activity') state.unseenFeed = 0;
                document.querySelectorAll('#oz-tabs [data-tab]').forEach((b) => b.classList.toggle('active', b === button));
                document.querySelectorAll('.oz-tab-body').forEach((body) => { body.hidden = body.dataset.body !== state.activeTab; });
                renderActivity();
            });

            // One delegated handler for every chip, row and feed line that names something.
            document.body.addEventListener('click', (event) => {
                if (event.target.closest('[data-close]')) { select(null); return; }
                const target = event.target.closest('[data-select]');
                if (!target) return;
                const value = target.dataset.select;
                const split = value.indexOf(':');
                const kind = value.slice(0, split), id = value.slice(split + 1);
                if (!id || id === 'undefined') return;
                const same = state.selection?.kind === kind && state.selection?.id === id;
                select(same && target.closest('.oz-sidebar') ? null : { kind, id });
            });

            document.getElementById('oz-sector-search').addEventListener('input', renderSectorsTab);
            document.getElementById('oz-flight-search').addEventListener('input', renderFlightsTab);
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !event.target.closest('input')) select(null);
            });

            // Layer checkboxes and position filters both start from the saved preferences, and every
            // change is written straight back to the cookie.
            for (const input of document.querySelectorAll('#oz-layers [data-layer]')) {
                input.checked = !!state.layers[input.dataset.layer];
            }
            document.body.classList.toggle('show-ac-labels', !!state.layers.acLabels);

            function renderFilters() {
                for (const group of ['online', 'offline']) {
                    const holder = document.querySelector(`[data-filter-group="${group}"]`);
                    holder.parentElement.toggleAttribute('data-offline', group === 'offline');
                    holder.innerHTML = CATEGORIES.map((c) => `<button type="button" class="oz-toggle ${state[group][c.id] ? 'on' : ''}"
                        data-filter="${group}:${c.id}" title="${esc(c.title)} - ${group} sectors">${esc(c.label)}</button>`).join('');
                }
            }
            renderFilters();

            // Region toggles: one button per region, both on by default, saved with the other
            // preferences.
            const regionsBar = document.getElementById('oz-regions');
            function renderRegions() {
                regionsBar.innerHTML = state.regionList.map((r) => `<button type="button" class="oz-btn ${regionOn(r.value) ? 'on' : ''}"
                    data-region="${esc(r.value)}" aria-pressed="${regionOn(r.value)}" title="Show or hide ${esc(r.label)} airspace">${esc(r.label)}</button>`).join('');
            }
            renderRegions();
            getJson('/api/v1/regions', false)
                .then((regions) => { if (Array.isArray(regions) && regions.length) { state.regionList = regions; renderRegions(); } })
                .catch(() => {});

            // Whether what is selected now belongs to a region that is switched off.
            function selectionHidden() {
                const sel = state.selection;
                if (sel?.kind === 'sector') return !sectorOn(sel.id);
                if (sel?.kind === 'flight') { const f = state.flightsByCallsign.get(sel.id); return !!f && !flightOn(f); }
                if (sel?.kind === 'controller') { const c = state.controllers.get(sel.id); return !!c && !controllerOn(c); }
                return false;
            }

            regionsBar.addEventListener('click', (event) => {
                const button = event.target.closest('[data-region]');
                if (!button) return;
                const region = button.dataset.region;
                if (state.only) {
                    // Following the console: a press changes what is shown here only.
                    const shown = state.only.length ? state.only : state.regionList.map((r) => r.value);
                    state.only = regionOn(region) ? shown.filter((r) => r !== region) : [...shown, region];
                } else {
                    if (regionOn(region)) state.regions[region] = false; else delete state.regions[region];
                    savePrefs();
                }
                renderRegions();
                if (selectionHidden()) select(null, { fly: false }); else renderAll();
                fitToRegions();
            });

            // The console says which regions its filter shows: { type: 'oz-regions', regions: [...] },
            // an empty list for every region. Only from this site's own pages.
            if (EMBEDDED) {
                window.addEventListener('message', (event) => {
                    if (event.origin !== window.location.origin || event.data?.type !== 'oz-regions' || !Array.isArray(event.data.regions)) return;
                    state.only = event.data.regions.map(String);
                    renderRegions();
                    if (selectionHidden()) select(null, { fly: false }); else renderAll();
                    fitToRegions();
                });
            }

            // Every drawn sector's box in one region, in one longitude frame: a Pacific sector across
            // the antimeridian can come out of unwrapRing on either side of it, so each box is moved
            // by whole turns to sit nearest the first one.
            function regionBounds(region) {
                let bbox = null, ref = null;
                for (const shape of state.shapes.values()) {
                    if (shape.region !== region || !shape.bbox) continue;
                    let [w, s, e, n] = shape.bbox;
                    const mid = (w + e) / 2;
                    if (ref === null) ref = mid;
                    const shift = Math.round((ref - mid) / 360) * 360;
                    w += shift; e += shift;
                    bbox = bbox ? [Math.min(bbox[0], w), Math.min(bbox[1], s), Math.max(bbox[2], e), Math.max(bbox[3], n)] : [w, s, e, n];
                }
                return bbox;
            }

            // With exactly one region on, the view moves to it: switching off the airspace being
            // looked at, or opening the map with only one region on, should not leave an empty map.
            function fitToRegions({ duration = 700 } = {}) {
                const on = state.regionList.filter((r) => regionOn(r.value));
                if (on.length !== 1) return;
                const bbox = regionBounds(on[0].value);
                if (!bbox) return;
                const wide = window.innerWidth > 900;
                map.fitBounds([[bbox[0], bbox[1]], [bbox[2], bbox[3]]], {
                    padding: wide ? { top: 90, bottom: 40, left: 380, right: 40 } : 40,
                    maxZoom: 7, duration,
                });
            }

            document.getElementById('oz-filters').addEventListener('click', (event) => {
                const button = event.target.closest('[data-filter]');
                if (!button) return;
                const [group, category] = button.dataset.filter.split(':');
                state[group][category] = !state[group][category];
                savePrefs();
                renderFilters();
                applySectorStates();
            });

            document.getElementById('oz-layers').addEventListener('change', (event) => {
                const layer = event.target.dataset.layer;
                if (!layer) return;
                state.layers[layer] = event.target.checked;
                savePrefs();
                applyLayerVisibility();
                if (layer === 'requests') lastSectorStates.clear();
                renderAll();
            });

            function applyLayerVisibility() {
                document.body.classList.toggle('show-ac-labels', !!state.layers.acLabels);
                if (map.getLayer('sectors-label')) {
                    map.setLayoutProperty('sectors-label', 'visibility', state.layers.labels ? 'visible' : 'none');
                }
            }

            // Keep the "ago" timers in the panels moving between data updates.
            setInterval(() => {
                renderRequestsTab();
                if (state.selection) renderDetail();
                renderStats();
            }, 5000);

            // Start-up does not wait for the map's 'load' (which waits for every base-map tile): the
            // panels fill as soon as the data arrives, and the sector layers go in the moment the
            // style itself is usable.
            const fetchShapes = () => getJson('/api/v1/map/sector-shapes', false).catch((error) => { console.warn(error); return []; });
            const shapesReady = fetchShapes();
            const styleReady = new Promise((resolve) => {
                if (map.isStyleLoaded()) resolve(); else map.once('style.load', resolve);
            });

            // Shapes first even without the map: sector names, types and subsectors drive the panels.
            function shapesForPanels(list) {
                for (const shape of list) {
                    state.shapes.set(shape.name, { ...shape, rank: TYPE_RANK[shape.type] ?? 2, drawn: false, bbox: null, area: Infinity });
                }
            }

            let shapes = [];
            let styleLoaded = false;
            let retryingShapes = false;
            // The shapes are read once, and that read can fail (an API restart as the page opens).
            // Nothing asked again, so the map stayed without sectors until reloaded: the poll now
            // asks until there are some.
            async function retryShapes() {
                if (state.shapes.size > 0 || retryingShapes) return;
                retryingShapes = true;
                const fetched = await fetchShapes();
                retryingShapes = false;
                if (!fetched.length || state.shapes.size > 0) return;
                shapes = fetched;
                if (styleLoaded) { loadShapes(shapes); applyLayerVisibility(); } else shapesForPanels(shapes);
                renderAll();
            }

            // ---------------- event review ----------------
            //
            // On /records/{event} this page plays a recording back instead of following the network: the
            // API's frames (GET /records/:id/frames, one every 15 s or so) are put into `state` exactly
            // as the live endpoints' answers are, and everything above draws them unchanged. Read in
            // chunks of CHUNK_S as playback reaches them.

            const CHUNK_S = 600;
            const MAX_CHUNKS = 12;
            // Further apart than this, two frames have a gap in the recording between them: nothing is
            // moved smoothly across it, and playback jumps it.
            const GAP_S = 90;
            const review = {
                event: null, times: [], chunks: new Map(), // chunk number -> { frames: Map(at -> frame), blobs, columns, used }
                loading: new Set(), failedAt: new Map(),
                shown: -1, playing: false, waiting: false,
                frame: null, rows: new Map(), nextRows: null,
                panelsDirty: false, lastPanels: 0, lastStep: 0, held: false, scrubbing: false,
            };

            const chunkOf = (at) => Math.floor(at / CHUNK_S);

            function loadedFrame(at) {
                const chunk = review.chunks.get(chunkOf(at));
                const frame = chunk?.frames.get(at);
                if (!frame) return null;
                chunk.used = performance.now();
                return { ...frame, chunk };
            }

            async function loadChunk(number) {
                if (review.loading.has(number)) return;
                // A failed read is asked for again, but not on every animation frame.
                if (performance.now() - (review.failedAt.get(number) ?? -Infinity) < 3000) return;
                review.loading.add(number);
                try {
                    const body = await getJson(`/api/v1/records/${REVIEW_ID}/frames?from=${number * CHUNK_S}&to=${(number + 1) * CHUNK_S}`, false);
                    review.chunks.set(number, { frames: new Map(body.frames.map((f) => [f.at, f])), blobs: body.blobs, columns: body.columns, used: performance.now() });
                    if (review.chunks.size > MAX_CHUNKS) {
                        const oldest = [...review.chunks].sort((x, y) => x[1].used - y[1].used)[0][0];
                        review.chunks.delete(oldest);
                    }
                    // One still being recorded may come back short of the frame wanted.
                    review.failedAt.set(number, performance.now());
                } catch (error) {
                    console.warn(error);
                    review.failedAt.set(number, performance.now());
                } finally {
                    review.loading.delete(number);
                }
            }

            // The last frame at or before a moment.
            function frameIndexAt(ms) {
                const s = ms / 1000, times = review.times;
                let low = 0, high = times.length - 1;
                while (low < high) {
                    const mid = (low + high + 1) >> 1;
                    if (times[mid] <= s) low = mid; else high = mid - 1;
                }
                return low;
            }

            function rowsOf(frame) {
                const columns = frame.chunk.columns;
                return new Map(frame.aircraft.map((row) => {
                    const moving = {};
                    columns.forEach((column, i) => { moving[column] = row[i]; });
                    return [moving.callsign, moving];
                }));
            }

            function applyFrame(index, frame) {
                const blob = (id) => frame.chunk.blobs[id];
                const recorded = blob(frame.ops);
                if (!recorded) return;
                const ops = { ...recorded, requests: [] };
                review.rows = rowsOf(frame);
                const flights = [...review.rows.values()].map(({ detail, route, ...moving }) => ({ ...blob(detail), ...moving }));

                state.ops = ops;
                state.owners = new Map(ops.ownerships.map((o) => [o.sector, o]));
                state.external = new Map((ops.external ?? []).map((h) => [h.sector, h]));
                state.controllers = new Map(ops.controllers.map((c) => [c.callsign, c]));
                state.flights = flights;
                state.flightsByCallsign = new Map(flights.map((f) => [f.callsign, f]));
                state.vatsimControllers = blob(frame.controllers) ?? [];
                review.frame = frame;
                review.shown = index;
                review.nextRows = null;

                for (const step of [applySectorStates, renderAircraft]) {
                    try { step(); } catch (error) { console.warn(step.name, error); }
                }
                if (routesWanted()) refreshRoutes(); else renderRoutes();
                review.panelsDirty = true;
            }

            // The routes of the frame shown, as /map/routes gives them: the geometry is recorded apart
            // from the times, which are in the flight's route_times, paired by name in order.
            function reviewRoutes() {
                const frame = review.frame;
                if (!frame) return [];
                const only = state.layers.routes ? null : state.selection?.id;
                const rows = [];
                for (const [callsign, moving] of review.rows) {
                    if (only && callsign !== only) continue;
                    const points = frame.chunk.blobs[moving.route];
                    if (!Array.isArray(points)) continue;
                    const flight = state.flightsByCallsign.get(callsign);
                    const times = Array.isArray(flight?.route_times) ? flight.route_times : [];
                    let from = 0;
                    const timed = points.map((p) => {
                        if (from >= times.length || times[from].n !== p.n) return p;
                        const { ato, est, hold } = times[from++];
                        return { ...p, ato, est, hold };
                    });
                    rows.push({ callsign, route_points: timed, route_next_index: flight?.route_next_index ?? 0 });
                }
                return rows;
            }

            // Between two frames each aircraft is moved along a straight line, so playback is smooth
            // rather than a jump every 15 seconds.
            function moveAircraft() {
                const at = review.times[review.shown], nextAt = review.times[review.shown + 1];
                if (nextAt === undefined || nextAt - at > GAP_S) return;
                if (!review.nextRows) {
                    const next = loadedFrame(nextAt);
                    if (!next) return;
                    review.nextRows = rowsOf(next);
                }
                const part = Math.min(Math.max((reviewMs / 1000 - at) / (nextAt - at), 0), 1);
                for (const [callsign, entry] of aircraftMarkers) {
                    const here = review.rows.get(callsign), there = review.nextRows.get(callsign);
                    if (!here || !there || !onGlobe(here.lat, here.lon) || !onGlobe(there.lat, there.lon)) continue;
                    const east = there.lon - here.lon - 360 * Math.round((there.lon - here.lon) / 360);
                    // Further than any aircraft flies between frames: a reconnection, or another aircraft.
                    if (Math.abs(there.lat - here.lat) > 1 || Math.abs(east) > 2) continue;
                    entry.marker.setLngLat([here.lon + east * part, here.lat + (there.lat - here.lat) * part]);
                }
            }

            function renderPlayer() {
                const iso = new Date(reviewMs).toISOString();
                document.getElementById('oz-time').textContent = iso.slice(11, 19) + 'z';
                document.getElementById('oz-date').textContent = review.waiting ? 'Loading…' : iso.slice(0, 10);
                document.getElementById('oz-play').textContent = review.playing ? 'Pause' : 'Play';
                if (!review.scrubbing) document.getElementById('oz-scrub').value = Math.round(reviewMs / 1000);
            }

            function setPlaying(playing) {
                const last = review.times.at(-1) * 1000;
                if (playing && reviewMs >= last) seekTo(review.times[0] * 1000);
                review.playing = playing;
                if (!playing) writeHash();
                renderPlayer();
            }

            function seekTo(ms) {
                const times = review.times;
                reviewMs = Math.min(Math.max(ms, times[0] * 1000), times.at(-1) * 1000);
                review.shown = -1;
                renderPlayer();
            }

            function reviewStep(now) {
                requestAnimationFrame(reviewStep);
                const elapsed = Math.min(now - review.lastStep, 250);
                review.lastStep = now;
                const times = review.times;
                const speed = Number(document.getElementById('oz-speed').value);

                if (review.playing && !review.waiting && !review.scrubbing) {
                    reviewMs += elapsed * speed;
                    const index = frameIndexAt(reviewMs);
                    const next = times[index + 1];
                    // Nothing was recorded until the next frame: go straight to it.
                    if (next !== undefined && next - times[index] > GAP_S && reviewMs / 1000 > times[index] + 15) {
                        reviewMs = next * 1000;
                    }
                    if (reviewMs >= times.at(-1) * 1000) { reviewMs = times.at(-1) * 1000; setPlaying(false); }
                    renderPlayer();
                }

                const index = frameIndexAt(reviewMs);
                const wasWaiting = review.waiting;
                if (index !== review.shown && !review.held) {
                    const frame = loadedFrame(times[index]);
                    review.waiting = !frame;
                    if (frame) applyFrame(index, frame); else loadChunk(chunkOf(times[index]));
                }
                if (review.waiting !== wasWaiting) renderPlayer();
                // Every chunk the next few seconds' playback will reach, before it does.
                const ahead = chunkOf(times[frameIndexAt(reviewMs + Math.max(speed * 5, 60) * 1000)]);
                for (let number = chunkOf(times[index]); number <= ahead; number++) {
                    if (!review.chunks.has(number)) loadChunk(number);
                }
                if (review.shown >= 0 && review.shown === index) moveAircraft();

                // The lists are rewritten whole, so while playing only once a second, and never between a
                // press and its release: the row pressed would be gone and the click lost.
                if (review.panelsDirty && !review.held && now - review.lastPanels > (review.playing ? 1000 : 0)) {
                    review.panelsDirty = false;
                    review.lastPanels = now;
                    for (const step of [renderStats, renderControllers, renderSectorsTab, renderFlightsTab, renderDetail]) {
                        try { step(); } catch (error) { console.warn(step.name, error); }
                    }
                }
            }

            // An event still being recorded grows as it is watched.
            async function extendReview() {
                if (review.event.status !== 'recording') return;
                try {
                    const event = await getJson(`/api/v1/records/${REVIEW_ID}`, false);
                    review.event = event;
                    if (event.frames.length > review.times.length) {
                        review.times = event.frames;
                        renderSpan();
                    }
                } catch (error) {
                    console.warn(error);
                }
            }

            function renderSpan() {
                const first = review.times[0], last = review.times.at(-1);
                const scrub = document.getElementById('oz-scrub');
                scrub.min = first;
                scrub.max = last;
                const percent = (iso) => Math.min(Math.max((new Date(iso).getTime() / 1000 - first) / Math.max(last - first, 1), 0), 1) * 100;
                const from = percent(review.event.start_time), to = percent(review.event.end_time);
                const bar = document.getElementById('oz-span');
                bar.title = `The event, ${hhmm(review.event.start_time)} to ${hhmm(review.event.end_time)}`;
                bar.style.background = `linear-gradient(to right, rgba(255,255,255,.12) ${from}%, var(--accent) ${from}%, var(--accent) ${to}%, rgba(255,255,255,.12) ${to}%)`;
            }

            async function startReview() {
                const message = document.getElementById('oz-message');
                const say = (html) => { message.innerHTML = html + '<br><a href="/records">All events</a>'; };
                try {
                    review.event = await getJson(`/api/v1/records/${REVIEW_ID}`, false);
                } catch (error) {
                    console.warn(error);
                    say(/HTTP 404/.test(error.message) ? 'There is no such event.' : 'The recording could not be read. Try again in a minute.');
                    return;
                }
                document.getElementById('oz-event').textContent = review.event.name;
                document.getElementById('oz-event').title = review.event.name;
                document.title = `OzServer | ${review.event.name}`;
                review.times = review.event.frames;
                if (!review.times.length) {
                    say(review.event.status === 'upcoming' ? `This event has not started. It is recorded from ${isoTime(review.event.window_from).slice(0, 10)} ${hhmm(review.event.window_from)}.`
                        : review.event.status === 'recording' ? 'Nothing has been recorded yet. Try again in a minute.'
                        : 'OzServer has no recording of this event.');
                    return;
                }
                message.hidden = true;
                document.getElementById('oz-player').hidden = false;
                setUpEventControllers();
                renderSpan();

                // Where a shared link says (?t=), or the start of the event.
                const asked = Number(new URLSearchParams(window.location.search).get('t'));
                seekTo(asked > 0 ? asked * 1000 : new Date(review.event.start_time).getTime());
                const fromHash = readHash();
                if (fromHash && fromHash.kind !== 'request') state.selection = fromHash;

                document.getElementById('oz-play').addEventListener('click', () => setPlaying(!review.playing));
                const scrub = document.getElementById('oz-scrub');
                scrub.addEventListener('input', () => { review.scrubbing = true; seekTo(Number(scrub.value) * 1000); });
                scrub.addEventListener('change', () => { review.scrubbing = false; writeHash(); });
                document.addEventListener('keydown', (event) => {
                    if (event.target.closest('input, select, button') || event.ctrlKey || event.metaKey || event.altKey) return;
                    if (event.key === ' ') { event.preventDefault(); setPlaying(!review.playing); }
                    // A minute either way. The map pans on these keys itself when it has the focus.
                    else if (event.target === document.body && event.key === 'ArrowLeft') seekTo(reviewMs - 60000);
                    else if (event.target === document.body && event.key === 'ArrowRight') seekTo(reviewMs + 60000);
                });
                document.addEventListener('pointerdown', (event) => {
                    review.held = !!event.target.closest('.oz-panel, .mapboxgl-popup') && !event.target.closest('.oz-player');
                }, true);
                // Let go after the click that follows has been handled. A drag that ends outside the
                // window, or is taken over as a scroll, ends in pointercancel or the next press.
                for (const type of ['pointerup', 'pointercancel', 'blur']) {
                    window.addEventListener(type, (event) => {
                        // Captured, so the blur of whatever had the focus before the press arrives too.
                        if (type === 'blur' && event.target !== window) return;
                        setTimeout(() => { review.held = false; }, 0);
                    }, true);
                }

                document.getElementById('oz-routes-btn').addEventListener('click', () => setAllRoutes(!state.layers.routes));
                setAllRoutes(!!state.layers.routes);
                setInterval(extendReview, 30000);
                review.lastStep = performance.now();
                requestAnimationFrame(reviewStep);

                await styleReady;
                styleLoaded = true;
                loadShapes(shapes);
                applyLayerVisibility();
                renderAll();
                if (routesWanted()) refreshRoutes();
                if (state.selection) flyToSelection(); else fitToRegions({ duration: 0 });
            }

            // ---------------- All ATC (event review, "view all event controllers" only) ----------------
            //
            // Everyone who connected during the event, by name where VATSIM gave one, each connection
            // on a line: from this site's /records/{event}/controllers, which asks the API for it. The
            // times filter by connection: a controller is listed with each connection that overlaps
            // them, and by region as the top bar's region buttons say: Australia alone switched on shows
            // only Australian positions. A connection's line plays the recording from when it began.
            const evc = { controllers: null, loading: false, loadedAt: 0 };
            const evcClock = (iso) => { const t = new Date(iso).toISOString(); return t.slice(11, 13) + t.slice(14, 16); };
            const evcDuration = (minutes) => minutes >= 60 ? `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m` : `${minutes}m`;

            // The time inputs hold a time of day: the first such moment from the start of the
            // recording window, so an event over midnight UTC reads as it should.
            function evcMoment(value, after) {
                if (!/^\d\d:\d\d$/.test(value)) return null;
                const base = new Date(after);
                const at = Date.UTC(base.getUTCFullYear(), base.getUTCMonth(), base.getUTCDate(), Number(value.slice(0, 2)), Number(value.slice(3, 5)));
                return at < after ? at + 86_400_000 : at;
            }
            function evcRange() {
                const start = new Date(review.event.window_from).getTime();
                const from = evcMoment(document.getElementById('evc-from').value, start) ?? start;
                const to = evcMoment(document.getElementById('evc-to').value, from) ?? new Date(review.event.window_to).getTime();
                return { from, to: to <= from ? to + 86_400_000 : to };
            }
            function evcResetRange() {
                document.getElementById('evc-from').value = isoTime(review.event.start_time).slice(11, 16);
                document.getElementById('evc-to').value = isoTime(review.event.end_time).slice(11, 16);
            }

            async function loadEventControllers() {
                if (evc.loading) return;
                // Read once, and again a minute on while the event is still being recorded.
                if (evc.controllers && (review.event.status !== 'recording' || Date.now() - evc.loadedAt < 60_000)) { renderEventControllers(); return; }
                evc.loading = true;
                try {
                    const response = await fetch(`/records/${encodeURIComponent(REVIEW_ID)}/controllers`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const body = await response.json().catch(() => null);
                    if (!response.ok || !Array.isArray(body?.controllers)) throw new Error(body?.message || `HTTP ${response.status}`);
                    evc.controllers = body.controllers;
                    evc.loadedAt = Date.now();
                    renderEventControllers();
                } catch (error) {
                    console.warn(error);
                    document.getElementById('evc-summary').textContent = '';
                    document.getElementById('evc-list').innerHTML = `<div class="oz-empty">The controllers could not be read: ${esc(error.message)}</div>`;
                } finally {
                    evc.loading = false;
                }
            }

            function renderEventControllers() {
                if (!evc.controllers) return;
                const { from, to } = evcRange();
                const words = document.getElementById('evc-search').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
                const shown = evc.controllers.map((c) => {
                    const connections = c.connections.filter((x) => Date.parse(x.from) < to && Date.parse(x.to) >= from && regionOn(x.region));
                    const minutes = connections.reduce((total, x) =>
                        total + Math.max(0, Math.round((Math.min(Date.parse(x.to), to) - Math.max(Date.parse(x.from), from)) / 60_000)), 0);
                    return { ...c, connections, minutes };
                }).filter((c) => c.connections.length && words.every((word) =>
                    String(c.cid).includes(word) || (c.name ?? '').toLowerCase().includes(word)
                    || c.connections.some((x) => x.callsign.toLowerCase().includes(word))));
                const connections = shown.reduce((total, c) => total + c.connections.length, 0);
                const regions = state.regionList.filter((r) => regionOn(r.value));
                const where = regions.length === state.regionList.length ? '' : ` in ${regions.map((r) => r.label).join(' and ') || 'no region'}`;
                document.getElementById('evc-summary').textContent =
                    `${shown.length} controller${shown.length === 1 ? '' : 's'}, ${connections} connection${connections === 1 ? '' : 's'}${where}, ${evcClock(from)}–${evcClock(to)}z`;
                document.getElementById('evc-list').innerHTML = shown.length ? shown.map((c) => `
                    <div class="oz-evc">
                        <div class="top"><span class="nm">${esc(c.name || `CID ${c.cid}`)}</span>${c.name ? `<span class="cid">${esc(c.cid)}</span>` : ''}
                            <span class="dur" title="Time connected within the times above">${esc(evcDuration(c.minutes))}</span></div>
                        ${c.connections.map((x) => `
                            <button type="button" class="conn" data-evc-at="${Date.parse(x.from)}" title="Play from ${esc(hhmm(x.from))}">
                                <span class="cs">${esc(x.callsign)}</span>
                                <span>${esc(evcClock(x.from))}–${x.online ? '<span class="now">now</span>' : esc(evcClock(x.to)) + 'z'}</span>
                            </button>`).join('')}
                    </div>`).join('') : '<div class="oz-empty">Nobody was connected then.</div>';
            }

            function setUpEventControllers() {
                if (!document.getElementById('evc-list')) return;
                evcResetRange();
                document.getElementById('oz-tabs').addEventListener('click', (event) => {
                    if (event.target.closest('[data-tab]')?.dataset.tab === 'allatc') loadEventControllers();
                });
                for (const id of ['evc-from', 'evc-to', 'evc-search']) document.getElementById(id).addEventListener('input', renderEventControllers);
                document.getElementById('evc-reset').addEventListener('click', () => { evcResetRange(); renderEventControllers(); });
                // After the region buttons' own handler, so what they switched is what is shown.
                regionsBar.addEventListener('click', (event) => { if (event.target.closest('[data-region]')) renderEventControllers(); });
                document.getElementById('evc-list').addEventListener('click', (event) => {
                    const line = event.target.closest('[data-evc-at]');
                    if (line) seekTo(Number(line.dataset.evcAt));
                });
            }

            (async () => {
                shapes = await shapesReady;
                shapesForPanels(shapes);
                if (REVIEW) { await startReview(); return; }
                await Promise.all([refreshOps(), refreshAircraft(), refreshAtis(), refreshVatsimControllers()]);
                const fromHash = readHash();
                if (fromHash) select(fromHash, { fromHash: true, fly: false });
                setInterval(poll, POLL_INTERVAL_MS);
                document.addEventListener('visibilitychange', poll);
                setAllRoutes(!!state.layers.routes);
                document.getElementById('oz-routes-btn').addEventListener('click', () => setAllRoutes(!state.layers.routes));
                subscribeToEvents();

                await styleReady;
                styleLoaded = true;
                loadShapes(shapes);
                applyLayerVisibility();
                renderAll();
                if (state.selection) flyToSelection(); else fitToRegions({ duration: 0 });
            })();
        </script>
    </body>
</html>
