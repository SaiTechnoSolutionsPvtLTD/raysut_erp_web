@php
    $palette = [
        'ASSET'     => ['#2563eb', '#2563eb12'],
        'LIABILITY' => ['#d97706', '#d9770612'],
        'EQUITY'    => ['#7c3aed', '#7c3aed12'],
        'INCOME'    => ['#059669', '#05966912'],
        'EXPENSE'   => ['#e11d48', '#e11d4812'],
    ];
    $tone = fn ($code) => $palette[strtoupper((string) $code)] ?? ['#475569', '#47556912'];

    $sectionList = collect($sections);
    $countByType = collect($countByType ?? []);
    $grandTotal  = (int) $countByType->sum();
    $typeIds     = $sectionList->map(fn ($s) => $s['type']->account_type_id)->values();
    $hasFilters  = $search || $type_filter || $status_filter !== '';
    $distTotal   = collect($allTypes)->sum(fn ($t) => (int) $countByType->get((string) $t->account_type_id, 0));
@endphp

<div x-data="{ open: @entangle('showModal'), folds: {}, ids: @js($typeIds), setAll(v) { this.ids.forEach(i => this.folds[i] = v) } }"
     @keydown.escape.window="if (open) { open = false; $wire.closeModal() }"
     @keydown.window="if ($event.key === '/' && !['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) { $event.preventDefault(); $refs.q.focus() }"
     class="coa">

    <style>
        .coa, .coa-overlay { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc; }
        .coa { display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); padding-bottom: 5rem; }
        .coa *, .coa *::before, .coa *::after, .coa-overlay *, .coa-overlay *::before, .coa-overlay *::after { box-sizing: border-box; }
        .coa button, .coa-overlay button { font-family: inherit; }
        .coa svg, .coa-overlay svg { display: block; }

        @keyframes coa-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @keyframes coa-pop  { from { opacity: 0; transform: translateY(12px) scale(.97); } to { opacity: 1; transform: none; } }

        /* ---------- Masthead ---------- */
        .coa-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
        .coa-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .coa-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .coa-btn { display: inline-flex; align-items: center; gap: .45rem; height: 2.4rem; padding: 0 1.1rem; border: 0; border-radius: .6rem; background: var(--red); color: #fff; font-size: .75rem; font-weight: 700; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .coa-btn:hover { filter: brightness(.93); }
        .coa-btn:active { transform: scale(.97); }
        .coa-btn svg { width: .9rem; height: .9rem; }

        /* ---------- Panel: distribution + tabs + toolbar ---------- */
        .coa-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .coa-dist { display: flex; gap: 2px; height: 5px; background: #f1f5f9; }
        .coa-dist i { display: block; height: 100%; background: var(--c); transition: flex .4s ease; }

        .coa-tabs { display: flex; flex-wrap: wrap; gap: .25rem; padding: .5rem .75rem 0; border-bottom: 1px solid var(--line); }
        .coa-tab { position: relative; display: inline-flex; align-items: center; gap: .5rem; padding: .7rem .85rem; border: 0; background: transparent; font-size: .78rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: color .15s ease; }
        .coa-tab:hover { color: var(--ink); }
        .coa-tab i { width: .5rem; height: .5rem; border-radius: 50%; background: var(--c, #94a3b8); }
        .coa-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .68rem; font-weight: 700; padding: .1rem .45rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .coa-tab::after { content: ""; position: absolute; left: .5rem; right: .5rem; bottom: -1px; height: 2px; border-radius: 2px; background: var(--c, var(--ink)); transform: scaleX(0); transition: transform .2s ease; }
        .coa-tab.is-on { color: var(--ink); font-weight: 700; }
        .coa-tab.is-on b { background: var(--c, var(--ink)); color: #fff; }
        .coa-tab.is-on::after { transform: scaleX(1); }

        .coa-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: .75rem; }
        .coa-search { position: relative; flex: 1 1 15rem; max-width: 24rem; }
        .coa-search > svg { position: absolute; left: .8rem; top: 50%; width: .95rem; height: .95rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .coa-search input { width: 100%; height: 2.3rem; padding: 0 2.6rem 0 2.3rem; border-radius: .6rem; border: 1px solid var(--line); background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease; }
        .coa-search input::placeholder { color: var(--faint); }
        .coa-search input:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .coa-kbd { position: absolute; right: .55rem; top: 50%; transform: translateY(-50%); font-size: .62rem; font-weight: 700; color: var(--faint); border: 1px solid var(--line); border-radius: .3rem; padding: .05rem .38rem; background: #fff; }
        .coa-x { position: absolute; right: .4rem; top: 50%; transform: translateY(-50%); width: 1.5rem; height: 1.5rem; border: 0; background: transparent; color: var(--faint); border-radius: .4rem; cursor: pointer; display: flex; align-items: center; justify-content: center; }
        .coa-x:hover { background: #e2e8f0; color: var(--ink); }
        .coa-x svg { width: .75rem; height: .75rem; position: static !important; transform: none !important; color: inherit !important; }

        .coa-seg { display: inline-flex; padding: .2rem; gap: .1rem; border-radius: .6rem; background: #f1f5f9; }
        .coa-seg button { height: 1.9rem; padding: 0 .85rem; border: 0; border-radius: .45rem; background: transparent; font-size: .72rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .coa-seg button:hover { color: var(--ink); }
        .coa-seg button.is-on { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgba(15,23,42,.15); }
        .coa-link { border: 0; background: transparent; padding: .3rem .5rem; border-radius: .4rem; font-size: .72rem; font-weight: 600; color: var(--muted); cursor: pointer; }
        .coa-link:hover { background: #f1f5f9; color: var(--ink); }
        .coa-link.is-red:hover { color: var(--red); background: #fef2f2; }
        .coa-spacer { margin-left: auto; display: flex; align-items: center; gap: .15rem; }

        /* ---------- Flash ---------- */
        .coa-flash { padding: .7rem 1rem; border-radius: .6rem; font-size: .75rem; font-weight: 600; border: 1px solid; }
        .coa-flash.is-ok { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
        .coa-flash.is-err { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }

        /* ---------- Sections ---------- */
        .coa-list { display: flex; flex-direction: column; gap: 1rem; }
        .coa-sec { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: coa-rise .4s ease both; animation-delay: calc(var(--s, 0) * 60ms); }
        .coa-sec-head { position: relative; display: flex; align-items: center; gap: .75rem; width: 100%; padding: .85rem 1.1rem .85rem 1.25rem; border: 0; background: var(--cs); text-align: left; cursor: pointer; }
        .coa-sec-head::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .coa-sec-name { font-size: .9rem; font-weight: 800; color: var(--ink); }
        .coa-sec-meta { font-size: .7rem; font-weight: 500; color: var(--muted); }
        .coa-chip { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .62rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; background: #fff; color: var(--c); border: 1px solid var(--c); letter-spacing: .03em; }
        .coa-sec-right { margin-left: auto; display: flex; align-items: center; gap: .75rem; }
        .coa-sec-count { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .85rem; font-weight: 800; color: var(--c); }
        .coa-caret { width: 1rem; height: 1rem; color: var(--faint); transition: transform .25s ease; }
        .coa-caret.is-folded { transform: rotate(-90deg); }

        .coa-cols, .coa-row { display: grid; grid-template-columns: 5.5rem minmax(0, 1fr) 11rem 3.5rem 4.5rem; align-items: stretch; column-gap: .5rem; padding: 0 1.1rem 0 1.25rem; }
        .coa-cols { padding-top: .5rem; padding-bottom: .5rem; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); background: #fff; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--faint); }
        .coa-row { position: relative; min-height: 2.75rem; border-bottom: 1px solid #f1f5f9; font-size: .78rem; color: #475569; transition: background-color .15s ease; }
        .coa-row:last-child { border-bottom: 0; }
        .coa-row:hover, .coa-row:focus-within { background: var(--soft); }
        .coa-row.is-header { background: #fcfcfd; }
        .coa-row.is-header:hover { background: var(--soft); }
        .coa-row.is-off .coa-label { color: var(--faint); }
        .coa-c { display: flex; align-items: center; min-width: 0; }
        .coa-c.is-end { justify-content: flex-end; }

        .coa-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; font-weight: 700; color: #334155; }
        .coa-row.is-header .coa-code { color: var(--c); }

        .coa-g { flex: none; width: 1.3rem; align-self: stretch; border-left: 1px solid #e2e8f0; }
        .coa-elbow { flex: none; width: .7rem; height: 1px; background: #cbd5e1; margin-right: .5rem; }
        .coa-node { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 1.4rem; height: 1.4rem; margin-right: .5rem; color: var(--c); }
        .coa-node svg { width: .95rem; height: .95rem; }
        .coa-node i { width: .32rem; height: .32rem; border-radius: 50%; background: #cbd5e1; transition: background-color .15s ease, transform .2s ease; }
        .coa-row:hover .coa-node i { background: var(--c); transform: scale(1.5); }
        .coa-label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; color: #1e293b; }
        .coa-row.is-header .coa-label { font-weight: 700; color: var(--ink); }
        .coa-lock { flex: none; width: .8rem; height: .8rem; margin-left: .5rem; color: var(--faint); }
        .coa-group { color: var(--faint); font-size: .72rem; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .coa-switch { position: relative; width: 2.2rem; height: 1.25rem; border: 0; border-radius: 9999px; background: #cbd5e1; cursor: pointer; padding: 0; transition: background-color .2s ease; }
        .coa-switch::after { content: ""; position: absolute; top: .15rem; left: .15rem; width: .95rem; height: .95rem; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.3); transition: transform .2s ease; }
        .coa-switch.is-on { background: #10b981; }
        .coa-switch.is-on::after { transform: translateX(.95rem); }
        .coa-dot { width: .55rem; height: .55rem; border-radius: 50%; background: #cbd5e1; }
        .coa-dot.is-on { background: #10b981; }

        /* Action icons are always visible (no hover-reveal) */
        .coa-acts { display: flex; gap: .15rem; }
        .coa-icon { width: 1.8rem; height: 1.8rem; border: 0; border-radius: .5rem; background: transparent; color: var(--muted); cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background-color .15s ease, color .15s ease; }
        .coa-icon:hover { background: #e2e8f0; color: var(--ink); }
        .coa-icon.is-danger { color: #f87171; }
        .coa-icon.is-danger:hover { background: #fef2f2; color: #dc2626; }
        .coa-icon svg { width: .95rem; height: .95rem; }

        @media (max-width: 820px) {
            .coa-cols, .coa-row { grid-template-columns: 4.5rem minmax(0, 1fr) 3.5rem 4.5rem; }
            .coa-group, .coa-cols .coa-hide-sm { display: none; }
        }

        /* ---------- Empty ---------- */
        .coa-empty { padding: 3rem 1rem; text-align: center; border: 1px dashed #cbd5e1; border-radius: .9rem; background: #fff; }
        .coa-empty h3 { margin: 0 0 .3rem; font-size: .9rem; font-weight: 700; }
        .coa-empty p { margin: 0 0 1rem; font-size: .75rem; color: var(--muted); }

        /* ---------- Modals ---------- */
        .coa-overlay { position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 1rem; overflow-y: auto; background: rgba(15,23,42,.55); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px); }
        .coa-dialog { position: relative; width: 100%; max-width: 34rem; max-height: calc(100vh - 2rem); display: flex; flex-direction: column; background: #fff; border-radius: 1rem; box-shadow: 0 30px 60px -20px rgba(15,23,42,.5); overflow: hidden; animation: coa-pop .25s cubic-bezier(.2,1,.3,1) both; color: var(--ink); }
        .coa-dialog.is-sm { max-width: 22rem; }
        .coa-dialog-bar { flex: none; height: 4px; background: var(--c, var(--red)); transition: background-color .25s ease; }
        .coa-dialog-head { flex: none; display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 1.1rem 1.5rem .25rem; }
        .coa-dialog-head h3 { margin: 0; font-size: 1.05rem; font-weight: 800; }
        .coa-dialog-head p { margin: .2rem 0 0; font-size: .75rem; color: var(--muted); }
        .coa-x-btn { border: 0; background: transparent; color: var(--faint); width: 1.9rem; height: 1.9rem; border-radius: .5rem; cursor: pointer; display: flex; align-items: center; justify-content: center; flex: none; }
        .coa-x-btn:hover { background: #f1f5f9; color: var(--ink); }
        .coa-x-btn svg { width: 1rem; height: 1rem; }
        .coa-dialog-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding: .75rem 1.5rem 1.25rem; display: flex; flex-direction: column; gap: 1rem; }

        .coa-preview { display: flex; align-items: center; gap: .7rem; padding: .7rem .9rem; border-radius: .7rem; background: var(--cs); border-left: 4px solid var(--c); transition: all .25s ease; }
        .coa-preview-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .72rem; font-weight: 800; color: var(--c); }
        .coa-preview-name { font-size: .88rem; font-weight: 700; color: var(--ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .coa-preview .coa-chip { margin-left: auto; }

        .coa-field { display: flex; flex-direction: column; gap: .35rem; }
        .coa-field label, .coa-label-sm { font-size: .72rem; font-weight: 700; color: #334155; }
        .coa-label-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .coa-inline-spin { display: inline-flex; align-items: center; gap: .3rem; font-size: .68rem; font-weight: 600; color: #e11d2e; }
        .coa-inline-spin svg { width: .78rem; height: .78rem; animation: coa-spin .65s linear infinite; }
        .coa-select.is-updating { opacity: .6; pointer-events: none; }
        .coa-solid:disabled { opacity: .6; cursor: not-allowed; }
        @keyframes coa-spin { to { transform: rotate(360deg); } }
        .coa-input, .coa-select { width: 100%; height: 2.4rem; padding: 0 .8rem; border-radius: .6rem; border: 1px solid var(--line); background: #fff; font-size: .8rem; font-weight: 500; color: var(--ink); outline: none; font-family: inherit; transition: border-color .15s ease, box-shadow .15s ease; }
        .coa-input.is-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; }
        .coa-input:focus, .coa-select:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .coa-input[readonly] { background: #f1f5f9; color: var(--muted); cursor: not-allowed; }
        .coa-hint { font-size: .68rem; color: var(--faint); }
        .coa-err { font-size: .68rem; color: var(--red); font-weight: 600; }
        .coa-two { display: grid; grid-template-columns: 1fr; gap: 1rem; }
        .coa-code-name { display: grid; grid-template-columns: 1fr; gap: 1rem; }
        @media (min-width: 560px) { .coa-two { grid-template-columns: 1fr 1fr; } .coa-code-name { grid-template-columns: 9rem 1fr; } }

        .coa-types { display: flex; flex-wrap: wrap; gap: .4rem; }
        .coa-type-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2rem; padding: 0 .8rem; border-radius: 9999px; border: 1px solid var(--line); background: #fff; font-size: .72rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .coa-type-btn i { width: .5rem; height: .5rem; border-radius: 50%; background: var(--c); }
        .coa-type-btn:hover { border-color: var(--c); color: var(--ink); }
        .coa-type-btn.is-on { background: var(--c); border-color: var(--c); color: #fff; }
        .coa-type-btn.is-on i { background: #fff; }

        .coa-kind { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }
        .coa-kind button { text-align: left; padding: .65rem .8rem; border-radius: .7rem; border: 1px solid var(--line); background: #fff; cursor: pointer; transition: all .15s ease; }
        .coa-kind button strong { display: block; font-size: .75rem; color: var(--ink); }
        .coa-kind button span { display: block; margin-top: .15rem; font-size: .68rem; color: var(--muted); line-height: 1.35; }
        .coa-kind button:hover { border-color: var(--c, var(--red)); }
        .coa-kind button.is-on { background: var(--cs, #fef2f2); border-color: var(--c, var(--red)); box-shadow: inset 0 0 0 1px var(--c, var(--red)); }

        .coa-toggle-row { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .7rem .9rem; border: 1px solid var(--line); border-radius: .7rem; }
        .coa-toggle-row strong { display: block; font-size: .75rem; }
        .coa-toggle-row span.d { display: block; margin-top: .1rem; font-size: .68rem; color: var(--muted); }
        .coa-sw { position: relative; flex: none; width: 2.5rem; height: 1.4rem; }
        .coa-sw input { position: absolute; top: 0; left: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; z-index: 2; }
        .coa-sw i { position: absolute; top: 0; right: 0; bottom: 0; left: 0; border-radius: 9999px; background: #cbd5e1; transition: background-color .2s ease; }
        .coa-sw i::after { content: ""; position: absolute; top: .17rem; left: .17rem; width: 1.06rem; height: 1.06rem; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.3); transition: transform .2s ease; }
        .coa-sw input:checked + i { background: #10b981; }
        .coa-sw input:checked + i::after { transform: translateX(1.1rem); }

        .coa-dialog-foot { flex: none; display: flex; justify-content: flex-end; gap: .6rem; padding: .85rem 1.5rem; border-top: 1px solid var(--line); background: var(--soft); }
        .coa-ghost { height: 2.3rem; padding: 0 1.1rem; border-radius: .6rem; border: 1px solid var(--line); background: #fff; font-size: .75rem; font-weight: 700; color: #334155; cursor: pointer; }
        .coa-ghost:hover { background: #f1f5f9; }
        .coa-solid { height: 2.3rem; padding: 0 1.3rem; border-radius: .6rem; border: 0; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; cursor: pointer; transition: filter .15s ease; }
        .coa-solid:hover { filter: brightness(.93); }
        .coa-solid.is-danger { background: #dc2626; }

        .coa-del { padding: 1.5rem 1.5rem 1.1rem; text-align: center; }
        .coa-del-ico { width: 3rem; height: 3rem; margin: 0 auto .9rem; border-radius: 50%; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; }
        .coa-del-ico svg { width: 1.4rem; height: 1.4rem; }
        .coa-del h3 { margin: 0 0 .4rem; font-size: 1rem; font-weight: 800; }
        .coa-del p { margin: 0; font-size: .75rem; color: var(--muted); line-height: 1.55; }
        .coa-del p b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); }
        .coa-dialog.is-sm .coa-dialog-foot { justify-content: center; }

        .coa-t-enter { transition: opacity .2s ease; }
        .coa-t-enter-start { opacity: 0; }
        .coa-t-enter-end { opacity: 1; }
        .coa-t-leave { transition: opacity .15s ease; }
        .coa-t-leave-start { opacity: 1; }
        .coa-t-leave-end { opacity: 0; }

        @media (max-width: 560px) { .coa-overlay { padding: .5rem; align-items: flex-end; } }
        @media (prefers-reduced-motion: reduce) {
            .coa *, .coa *::before, .coa *::after, .coa-overlay, .coa-overlay * { animation: none !important; transition: none !important; }
        }
    </style>

    {{-- ============ Masthead ============ --}}
    <div class="coa-mast">
        <div>
            <h1 class="coa-title font-heading">Chart of accounts</h1>
            <p class="coa-sub">{{ $grandTotal }} {{ \Illuminate\Support\Str::plural('account', $grandTotal) }} across {{ $sectionList->count() }} {{ \Illuminate\Support\Str::plural('type', $sectionList->count()) }}. Header accounts group their children, posting accounts take journal lines.</p>
        </div>

        @if($canCreateAccount)
            <button wire:click="openCreateModal" @click="open = true" type="button" class="coa-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M12 4v16m8-8H4"/></svg>
                <span>Add account</span>
            </button>
        @endif
    </div>

    {{-- ============ Panel: distribution, type tabs, toolbar ============ --}}
    <div class="coa-panel">
        @if($distTotal > 0)
            <div class="coa-dist" title="Accounts by type">
                @foreach($allTypes as $t)
                    @php [$dc] = $tone($t->type_code); $dn = (int) $countByType->get((string) $t->account_type_id, 0); @endphp
                    @if($dn > 0)
                        <i style="--c: {{ $dc }}; flex: {{ $dn }} 1 0%" title="{{ $t->type_name }}: {{ $dn }}"></i>
                    @endif
                @endforeach
            </div>
        @endif

        <div class="coa-tabs">
            <button type="button" wire:click="$set('type_filter', '')" class="coa-tab {{ (string) $type_filter === '' ? 'is-on' : '' }}" style="--c: #0f172a">
                <span>All</span><b>{{ $grandTotal }}</b>
            </button>
            @foreach($allTypes as $t)
                @php
                    [$c] = $tone($t->type_code);
                    $isOn = (string) $type_filter === (string) $t->account_type_id;
                    $cnt  = $countByType->get((string) $t->account_type_id);
                @endphp
                <button type="button"
                        wire:key="chip-{{ $t->account_type_id }}"
                        wire:click="$set('type_filter', '{{ $isOn ? '' : $t->account_type_id }}')"
                        class="coa-tab {{ $isOn ? 'is-on' : '' }}"
                        style="--c: {{ $c }}">
                    <i></i><span>{{ $t->type_name }}</span><b>{{ $cnt ?? '–' }}</b>
                </button>
            @endforeach
        </div>

        <div class="coa-bar">
            <div class="coa-search">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input x-ref="q" type="text" wire:model.live.debounce.300ms="search" placeholder="Search by code or name">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="coa-x" title="Clear search">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @else
                    <span class="coa-kbd">/</span>
                @endif
            </div>

            <div class="coa-seg" role="group" aria-label="Status filter">
                @foreach(['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $val => $lbl)
                    <button type="button" wire:click="$set('status_filter', '{{ $val }}')" class="{{ (string) $status_filter === (string) $val ? 'is-on' : '' }}">{{ $lbl }}</button>
                @endforeach
            </div>

            @if($hasFilters)
                <button wire:click="clearFilters" type="button" class="coa-link is-red">Clear filters</button>
            @endif

            <div class="coa-spacer">
                <button type="button" class="coa-link" @click="setAll(false)">Expand all</button>
                <button type="button" class="coa-link" @click="setAll(true)">Collapse all</button>
            </div>
        </div>
    </div>

    {{-- ============ Flash ============ --}}
    @if(session()->has('message'))
        <div class="coa-flash is-ok">{{ session('message') }}</div>
    @endif
    @if(session()->has('error'))
        <div class="coa-flash is-err">{{ session('error') }}</div>
    @endif

    {{-- ============ Sections ============ --}}
    <div class="coa-list">
        @forelse($sections as $section)
            @php
                $type     = $section['type'];
                $accounts = $section['accounts'];
                [$c, $cs] = $tone($type->type_code);
                $headerCount  = collect($accounts)->filter(fn ($a) => $a->is_group)->count();
                $postingCount = collect($accounts)->filter(fn ($a) => ! $a->is_group)->count();
                $isDebit = str_starts_with(strtoupper((string) $type->normal_balance), 'D');
                $tid = $type->account_type_id;
            @endphp

            <section class="coa-sec" wire:key="sec-{{ $tid }}" style="--c: {{ $c }}; --cs: {{ $cs }}; --s: {{ $loop->index }}">
                <button type="button" class="coa-sec-head" @click="folds[{{ $tid }}] = !folds[{{ $tid }}]" :aria-expanded="(!folds[{{ $tid }}]).toString()">
                    <span class="coa-sec-name font-heading">{{ $type->type_name }}</span>
                    <span class="coa-sec-meta">{{ $headerCount }} {{ \Illuminate\Support\Str::plural('header', $headerCount) }} &middot; {{ $postingCount }} posting</span>
                    <span class="coa-chip" title="Normal balance: {{ $type->normal_balance }}">{{ $isDebit ? 'DR' : 'CR' }}</span>
                    <span class="coa-sec-right">
                        <span class="coa-sec-count">{{ $section['total_count'] }}</span>
                        <svg class="coa-caret" :class="folds[{{ $tid }}] ? 'is-folded' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M19 9l-7 7-7-7"/></svg>
                    </span>
                </button>

                <div x-show="!folds[{{ $tid }}]" x-transition.opacity.duration.150ms>
                    <div class="coa-cols">
                        <span class="coa-c">Code</span>
                        <span class="coa-c">Account</span>
                        <span class="coa-c coa-hide-sm">Group</span>
                        <span class="coa-c">Status</span>
                        <span class="coa-c is-end">Actions</span>
                    </div>

                    @foreach($accounts as $acc)
                        @php $depth = (int) ($acc->tree_depth ?? 0); @endphp
                        <div wire:key="acc-{{ $acc->account_id }}" class="coa-row {{ $acc->is_group ? 'is-header' : '' }} {{ ! $acc->is_active ? 'is-off' : '' }}">
                            <div class="coa-c"><span class="coa-code">{{ $acc->account_code }}</span></div>

                            <div class="coa-c">
                                @for($g = 0; $g < $depth; $g++)
                                    <span class="coa-g"></span>
                                @endfor
                                @if($depth > 0)
                                    <span class="coa-elbow"></span>
                                @endif
                                <span class="coa-node">
                                    @if($acc->is_group)
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/></svg>
                                    @else
                                        <i></i>
                                    @endif
                                </span>
                                <span class="coa-label" title="{{ $acc->account_name }}">{{ $acc->account_name }}</span>
                                @if($acc->is_system)
                                    <svg class="coa-lock" fill="none" stroke="currentColor" viewBox="0 0 24 24"><title>System account</title><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                @endif
                                @if($acc->cost_nature)
                                    <span style="margin-left: .4rem; padding: .1rem .4rem; border-radius: .35rem; font-size: .62rem; font-weight: 700; background: {{ $acc->cost_nature === 'DIRECT' ? '#fff1f2' : '#fef3c7' }}; color: {{ $acc->cost_nature === 'DIRECT' ? '#be123c' : '#b45309' }};">{{ $acc->cost_nature }}</span>
                                @endif
                            </div>

                            <div class="coa-c coa-group">{{ $acc->group?->group_name ?? '' }}</div>

                            <div class="coa-c">
                                @if($canUpdateAccount)
                                    <button type="button"
                                            wire:click="confirmToggleStatus({{ $acc->account_id }})"
                                            class="coa-switch {{ $acc->is_active ? 'is-on' : '' }}"
                                            role="switch"
                                            aria-checked="{{ $acc->is_active ? 'true' : 'false' }}"
                                            title="{{ $acc->is_active ? 'Active: click to deactivate' : 'Inactive: click to activate' }}"></button>
                                @else
                                    <span class="coa-dot {{ $acc->is_active ? 'is-on' : '' }}" title="{{ $acc->is_active ? 'Active' : 'Inactive' }}"></span>
                                @endif
                            </div>

                            <div class="coa-c is-end">
                                <div class="coa-acts">
                                    @if($canUpdateAccount)
                                        <button type="button" wire:click="openEditModal({{ $acc->account_id }})" @click="open = true" class="coa-icon" title="Edit account" aria-label="Edit account">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                    @endif
                                    @if($canDeleteAccount)
                                        <button type="button" wire:click="confirmDelete({{ $acc->account_id }})" class="coa-icon is-danger" title="Delete account" aria-label="Delete account">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="coa-empty">
                <h3 class="font-heading">No accounts found</h3>
                <p>Nothing matches your search or filters.</p>
                @if($hasFilters)
                    <button wire:click="clearFilters" type="button" class="coa-ghost">Clear filters</button>
                @endif
            </div>
        @endforelse
        @if(isset($paginator) && $paginator->hasPages())
            <div class="coa-panel" style="padding: .75rem 1rem;">
                {{ $paginator->links() }}
            </div>
        @endif
    </div>

    {{-- ============ Create / Edit modal ============ --}}
    @if($showModal)
    @php
        $selType = collect($allTypes)->firstWhere('account_type_id', $account_type_id);
        [$mc, $mcs] = $tone($selType?->type_code);
    @endphp
    <template x-teleport="body">
        <div x-show="open"
             x-transition:enter="coa-t-enter"
             x-transition:enter-start="coa-t-enter-start"
             x-transition:enter-end="coa-t-enter-end"
             x-transition:leave="coa-t-leave"
             x-transition:leave-start="coa-t-leave-start"
             x-transition:leave-end="coa-t-leave-end"
             class="coa-overlay">
            <div class="coa-dialog" style="--c: {{ $mc }}; --cs: {{ $mcs }}" role="dialog" aria-modal="true">
                <div class="coa-dialog-bar"></div>

                <div class="coa-dialog-head">
                    <div>
                        <h3 class="font-heading">{{ $isEdit ? 'Edit account' : 'Add new account' }}</h3>
                        <p>{{ $isEdit ? 'Update general ledger account details' : 'Create a new general ledger header or posting account' }}</p>
                    </div>
                    <button type="button" @click="open = false; $wire.closeModal()" class="coa-x-btn" title="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit="save" style="display: contents">
                    <div class="coa-dialog-body">

                        <div class="coa-preview">
                            <div style="min-width: 0">
                                <div class="coa-preview-code" x-text="$wire.account_code || 'Code assigned on save'"></div>
                                <div class="coa-preview-name" x-text="$wire.account_name || 'Account name'"></div>
                            </div>
                            <span class="coa-chip" x-text="$wire.is_group ? 'HEADER' : 'POSTING'"></span>
                        </div>

                        <div class="coa-code-name">
                            <div class="coa-field">
                                <div class="coa-label-row">
                                    <label>Account code *</label>
                                    <span wire:loading.inline-flex wire:target="account_type_id, parent_account_id, is_group" class="coa-inline-spin" style="display: none;">
                                        <svg fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                        Updating...
                                    </span>
                                </div>
                                <input type="text"
                                       wire:model="account_code"
                                       {{ (! $isEdit || $is_system) ? 'readonly' : '' }}
                                       class="coa-input is-mono"
                                       placeholder="Auto (e.g. 1160)">
                                @if(! $isEdit)
                                    <span class="coa-hint">Generated by the system.</span>
                                @elseif($is_system)
                                    <span class="coa-hint">Locked for system accounts.</span>
                                @endif
                                @error('account_code') <span class="coa-err">{{ $message }}</span> @enderror
                            </div>
                            <div class="coa-field">
                                <label>Account name *</label>
                                <input type="text" wire:model="account_name" class="coa-input" placeholder="e.g. Cash on Hand, Bank Accounts">
                                @error('account_name') <span class="coa-err">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="coa-field">
                            <div class="coa-label-row">
                                <span class="coa-label-sm">Account type *</span>
                                <span wire:loading.inline-flex wire:target="account_type_id" class="coa-inline-spin" style="display: none;">
                                    <svg fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                    Loading category...
                                </span>
                            </div>
                            <div class="coa-types">
                                @foreach($allTypes as $t)
                                    @php [$tc] = $tone($t->type_code); @endphp
                                    <button type="button"
                                            wire:key="mt-{{ $t->account_type_id }}"
                                            @click="$wire.set('account_type_id', {{ $t->account_type_id }})"
                                            class="coa-type-btn {{ (string) $account_type_id === (string) $t->account_type_id ? 'is-on' : '' }}"
                                            style="--c: {{ $tc }}">
                                        <i></i>{{ $t->type_name }}
                                    </button>
                                @endforeach
                            </div>
                            @error('account_type_id') <span class="coa-err">{{ $message }}</span> @enderror
                        </div>

                        <div class="coa-two">
                            <div class="coa-field">
                                <label>Account group (optional)</label>
                                <select wire:model="account_group_id"
                                        wire:loading.class="is-updating"
                                        wire:target="account_type_id"
                                        class="coa-select">
                                    <option value="">None (top of type)</option>
                                    @foreach($availableGroups as $g)
                                        <option value="{{ $g->account_group_id }}">{{ $g->group_name }}</option>
                                    @endforeach
                                </select>
                                @error('account_group_id') <span class="coa-err">{{ $message }}</span> @enderror
                            </div>
                            <div class="coa-field">
                                <label>Parent header account (optional)</label>
                                <select wire:model.live="parent_account_id"
                                        wire:loading.class="is-updating"
                                        wire:target="account_type_id"
                                        class="coa-select">
                                    <option value="">None (top-level account)</option>
                                    @foreach($availableParents as $p)
                                        <option value="{{ $p->account_id }}">{{ $p->account_code }} - {{ $p->account_name }}</option>
                                    @endforeach
                                </select>
                                @error('parent_account_id') <span class="coa-err">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <span class="coa-hint" style="margin-top: -.5rem">Only header accounts of the same type can be a parent.</span>

                        @if(strtoupper((string) ($selType?->type_code ?? '')) === 'EXPENSE')
                            <div class="coa-field">
                                <label>Cost classification (Profit &amp; Loss)</label>
                                <select wire:model="cost_nature" class="coa-select">
                                    <option value="">Auto (inherit from parent / account group)</option>
                                    <option value="DIRECT">Direct Cost (Cost of Sales / COGS)</option>
                                    <option value="INDIRECT">Indirect Cost (Operating / Overhead Expense)</option>
                                </select>
                                @error('cost_nature') <span class="coa-err">{{ $message }}</span> @enderror
                            </div>
                        @endif

                        <div class="coa-field">
                            <span class="coa-label-sm">Account kind</span>
                            <div class="coa-kind">
                                <button type="button" @click="$wire.set('is_group', false)" class="{{ ! $is_group ? 'is-on' : '' }}">
                                    <strong>Posting account</strong>
                                    <span>Takes journal lines directly.</span>
                                </button>
                                <button type="button" @click="$wire.set('is_group', true)" class="{{ $is_group ? 'is-on' : '' }}">
                                    <strong>Header account</strong>
                                    <span>Groups child accounts. No direct journal lines.</span>
                                </button>
                            </div>
                        </div>

                        <div class="coa-toggle-row">
                            <div>
                                <strong>Active status</strong>
                                <span class="d">Inactive accounts are hidden from posting pickers.</span>
                            </div>
                            <label class="coa-sw">
                                <input type="checkbox" wire:model="is_active">
                                <i></i>
                            </label>
                        </div>
                    </div>

                    <div class="coa-dialog-foot">
                        <button type="button" @click="open = false; $wire.closeModal()" class="coa-ghost">Cancel</button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="save, account_type_id, parent_account_id, is_group"
                                class="coa-solid">
                            <span wire:loading.remove wire:target="save">{{ $isEdit ? 'Update account' : 'Save account' }}</span>
                            <span wire:loading wire:target="save" style="display: none;">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif

    {{-- ============ Delete confirmation ============ --}}
    <template x-teleport="body">
        <div x-show="$wire.showDeleteModal"
             x-transition:enter="coa-t-enter"
             x-transition:enter-start="coa-t-enter-start"
             x-transition:enter-end="coa-t-enter-end"
             x-transition:leave="coa-t-leave"
             x-transition:leave-start="coa-t-leave-start"
             x-transition:leave-end="coa-t-leave-end"
             class="coa-overlay"
             style="display: none;">
            <div class="coa-dialog is-sm" style="--c: #dc2626" role="dialog" aria-modal="true">
                <div class="coa-dialog-bar"></div>
                <div class="coa-del">
                    <div class="coa-del-ico">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <h3 class="font-heading">Delete account?</h3>
                    <p>You are about to delete <b>{{ $accountToDeleteCode }} - "{{ $accountToDeleteName }}"</b>. This action cannot be undone.</p>
                </div>
                <div class="coa-dialog-foot">
                    <button type="button" @click="$wire.set('showDeleteModal', false)" class="coa-ghost">Cancel</button>
                    <button type="button" wire:click="executeDelete" class="coa-solid is-danger">Delete account</button>
                </div>
            </div>
        </div>
    </template>

    {{-- ============ Status change confirmation ============ --}}
    <template x-teleport="body">
        <div x-show="$wire.showToggleStatusModal"
             x-transition:enter="coa-t-enter"
             x-transition:enter-start="coa-t-enter-start"
             x-transition:enter-end="coa-t-enter-end"
             x-transition:leave="coa-t-leave"
             x-transition:leave-start="coa-t-leave-start"
             x-transition:leave-end="coa-t-leave-end"
             class="coa-overlay"
             style="display: none;">
            <div class="coa-dialog is-sm" style="--c: {{ $accountToToggleNextActive ? '#059669' : '#d97706' }}" role="alertdialog" aria-modal="true">
                <div class="coa-dialog-bar"></div>
                <div class="coa-del">
                    <div class="coa-del-ico" style="background: {{ $accountToToggleNextActive ? '#d1fae5' : '#fef3c7' }}; color: {{ $accountToToggleNextActive ? '#059669' : '#d97706' }};">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    </div>
                    <h3 class="font-heading">{{ $accountToToggleNextActive ? 'Activate account?' : 'Deactivate account?' }}</h3>
                    <p>Are you sure you want to {{ $accountToToggleNextActive ? 'activate' : 'deactivate' }} <b>{{ $accountToToggleCode }} - "{{ $accountToToggleName }}"</b>?</p>
                </div>
                <div class="coa-dialog-foot">
                    <button type="button" wire:click="closeToggleStatusModal" class="coa-ghost">Cancel</button>
                    <button type="button" wire:click="executeToggleStatus" class="coa-solid" style="background: {{ $accountToToggleNextActive ? '#059669' : '#d97706' }};">
                        {{ $accountToToggleNextActive ? 'Activate' : 'Deactivate' }}
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>