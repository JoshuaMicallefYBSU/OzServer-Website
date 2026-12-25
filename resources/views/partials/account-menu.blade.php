{{-- The signed-in member's name, opening their own pages and Log out. Goes at the end of the top bar's links.
     Before it, the console, for those who may open it: in the bar, or on a narrow screen in the menu. --}}
@can('view console')
    <a class="console-link" href="/console">Console</a>
@endcan
<details class="account-menu">
    <summary><span>{{ auth()->user()->fullName('FL') ?? 'CID '.auth()->id() }}</span></summary>
    <div class="account-menu-list">
        @can('view console')
            <a class="console-item" href="/console">Console</a>
        @endcan
        <a href="/my-stats" @if (request()->is('my-stats')) aria-current="page" @endif>My stats</a>
        <a href="{{ config('ozsystems.url') }}/profile">OzSystems Profile</a>
        <hr>
        <a href="/auth/logout">Log out</a>
    </div>
</details>
@once
    <style>
        .account-menu { position: relative; }
        .account-menu > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 8px; color: var(--ice-dim); white-space: nowrap; transition: color .15s; }
        .account-menu > summary::-webkit-details-marker { display: none; }
        .account-menu > summary span { overflow: hidden; text-overflow: ellipsis; max-width: 180px; }
        .account-menu > summary::after { content: ''; flex: none; width: 6px; height: 6px; border: solid currentColor; border-width: 0 1.5px 1.5px 0; transform: translateY(-2px) rotate(45deg); }
        .account-menu > summary:hover, .account-menu[open] > summary, .account-menu:has([aria-current]) > summary { color: var(--ice); }
        .account-menu-list { position: absolute; right: 0; top: calc(100% + 12px); z-index: 50; min-width: 190px; padding: 6px; display: grid; gap: 2px; background: #0D1424; border: 1px solid rgba(238, 242, 251, .14); border-radius: 12px; box-shadow: 0 12px 32px rgba(0, 0, 0, .35); }
        .account-menu .account-menu-list a { padding: 8px 12px; border-radius: 8px; white-space: nowrap; }
        .account-menu .account-menu-list a:hover, .account-menu .account-menu-list a[aria-current] { background: rgba(238, 242, 251, .08); color: var(--ice); }
        .account-menu-list hr { width: calc(100% - 12px); margin: 4px 6px; border: 0; border-top: 1px solid rgba(238, 242, 251, .12); }
        .account-menu .console-item { display: none; }
        @media (max-width: 700px) {
            .account-menu > summary span { max-width: 84px; }
            .console-link { display: none; }
            .account-menu .console-item { display: block; }
        }
    </style>
    <script>
        // Close the menu on a click outside it, or Escape
        document.addEventListener('click', (e) => document.querySelectorAll('details.account-menu[open]').forEach((d) => d.contains(e.target) || d.removeAttribute('open')));
        document.addEventListener('keydown', (e) => e.key === 'Escape' && document.querySelectorAll('details.account-menu[open]').forEach((d) => d.removeAttribute('open')));
    </script>
@endonce
