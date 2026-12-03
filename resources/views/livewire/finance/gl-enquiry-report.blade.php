@php
    // Normalise $accountOptions (works with id=>label maps, arrays of arrays, or objects)
    $accountTiles = collect($accountOptions ?? [])->map(function ($o, $k) {
        if (is_scalar($o)) {
            $o = ['id' => $k, 'label' => (string) $o];
        }
        $o = json_decode(json_encode($o), true) ?: [];

        $id    = $o['id'] ?? $o['value'] ?? $o['account_id'] ?? null;
        $label = (string) ($o['label'] ?? $o['text'] ?? $o['name'] ?? $o['account_name'] ?? '');
        $code  = (string) ($o['code'] ?? $o['account_code'] ?? '');
        $name  = (string) ($o['account_name'] ?? $o['name'] ?? $label);

        if ($code === '' && preg_match('/^([\w\.\-\/]+)\s*[-–—:]\s*(.+)$/u', $label, $mm)) {
            $code = $mm[1];
            $name = $mm[2];
        } elseif ($code !== '' && $name === '') {
            $name = $label;
        }

        $isGroup = ! empty($o['is_group']) || ! empty($o['is_group_account'])
            || strtoupper((string) ($o['kind'] ?? $o['node_type'] ?? '')) === 'GROUP';
        $type = (string) ($o['type'] ?? $o['account_type'] ?? $o['group'] ?? $o['category'] ?? '');

        return [
            'id'      => $id,
            'code'    => $code,
            'name'    => $name,
            'segment' => $type !== '' ? $type : ($isGroup ? 'Group' : 'Posting'),
            'group'   => $isGroup,
        ];
    })->filter(fn ($a) => $a['id'] !== null && $a['id'] !== '')->values();
@endphp

<div class="gle"
     x-data="{
        open: false, q: '', bq: '', bs: '',
        accounts: @js($accountTiles),
        tone(a) { return a.group ? '#2563eb' : '#475569'; },
        get filtered() {
            const s = this.q.trim().toLowerCase();
            if (!s) return this.accounts;
            return this.accounts.filter(a => a.code.toLowerCase().includes(s) || a.name.toLowerCase().includes(s) || a.segment.toLowerCase().includes(s));
        },
        get segments() {
            const m = {};
            this.accounts.forEach(a => { if (a.segment) { m[a.segment] = (m[a.segment] || 0) + 1; } });
            return Object.keys(m).map(k => ({ name: k, n: m[k] }));
        },
        get browse() {
            const s = this.bq.trim().toLowerCase();
            return this.accounts.filter(a => (!this.bs || a.segment === this.bs) && (!s || a.code.toLowerCase().includes(s) || a.name.toLowerCase().includes(s)));
        },
        pick(id) { this.open = false; this.q = ''; $wire.set('account_id', id); }
     }"
     @keydown.escape.window="open = false">

    <style>
        .gle { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .gle *, .gle *::before, .gle *::after { box-sizing: border-box; }
        .gle button, .gle input, .gle select { font-family: inherit; }
        .gle svg { display: block; }
        .gle-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        @keyframes gle-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        /* ---------- Masthead + controls ---------- */
        .gle-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .gle-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .gle-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .gle-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .gle-to { color: var(--faint); font-size: .75rem; font-weight: 600; }

        .gle-pick { position: relative; width: 18rem; }
        .gle-pick-btn { width: 100%; height: 2.4rem; padding: 0 .85rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .gle-pick-btn:hover { background: #fff; }
        .gle-pick-btn.is-open { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gle-pick-btn .t { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gle-pick-btn .ph { color: var(--faint); }
        .gle-pick-btn svg { width: .9rem; height: .9rem; color: var(--faint); flex: none; transition: transform .2s ease; }
        .gle-pick-btn.is-open svg { transform: rotate(180deg); }

        .gle-menu { position: absolute; left: 0; top: calc(100% + .4rem); width: 26rem; max-width: calc(100vw - 2rem); z-index: 40; background: #fff; border: 1px solid var(--line); border-radius: .8rem; box-shadow: 0 20px 40px -12px rgba(15,23,42,.3); overflow: hidden; }
        .gle-menu-search { padding: .5rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .gle-menu-search input { width: 100%; height: 2.1rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .75rem; color: var(--ink); outline: none; }
        .gle-menu-search input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gle-menu-list { max-height: 16rem; overflow-y: auto; }
        .gle-opt { width: 100%; display: flex; align-items: center; gap: .6rem; padding: .55rem .8rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: .75rem; cursor: pointer; transition: background-color .12s ease; }
        .gle-opt:hover { background: var(--soft); }
        .gle-opt i { flex: none; width: .5rem; height: .5rem; border-radius: 50%; background: var(--c); }
        .gle-opt .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #334155; }
        .gle-opt .cd { font-weight: 700; color: var(--ink); margin-right: .45rem; }
        .gle-opt .tp { flex: none; font-size: .6rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); }
        .gle-none { padding: 1rem; text-align: center; font-size: .75rem; color: var(--faint); }

        .gle-date, .gle-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .gle-date:hover, .gle-sel:hover { background: #fff; }
        .gle-date:focus, .gle-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gle-sel { cursor: pointer; }

        .gle-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .gle-ghost:hover { color: var(--red); border-color: var(--red); }
        .gle-ghost svg { width: .8rem; height: .8rem; }

        .gle-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .gle-btn:hover { filter: brightness(.93); }
        .gle-btn-excel { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .gle-btn-excel:hover { filter: brightness(.93); }
        .gle-btn svg, .gle-btn-excel svg { width: .85rem; height: .85rem; }

        .gle-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .82rem; font-weight: 700; animation: gle-rise .3s ease both; }

        /* ---------- Summary strip ---------- */
        .gle-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; animation: gle-rise .4s ease both; }
        @media (max-width: 1024px) { .gle-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .gle-sum { grid-template-columns: 1fr; } }
        .gle-card { position: relative; background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; overflow: hidden; }
        .gle-label { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .gle-big { margin-top: .5rem; display: flex; align-items: baseline; gap: .4rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; letter-spacing: -.01em; color: var(--ink); }
        .gle-big small { font-family: inherit; font-size: .65rem; font-weight: 700; color: var(--faint); }
        .gle-big.is-debit { color: #0369a1; }
        .gle-big.is-credit { color: #047857; }
        .gle-note { margin-top: .35rem; font-size: .7rem; color: var(--faint); font-weight: 500; }

        .gle-pill { font-size: .6rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .gle-pill.is-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .gle-pill.is-sky { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
        .gle-pill.is-muted { background: #f1f5f9; color: var(--muted); border: 1px solid var(--line); }

        /* ---------- Panels + tables ---------- */
        .gle-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: gle-rise .45s ease both .06s; }
        .gle-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .gle-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .gle-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .gle-panel-head .meta { font-size: .72rem; color: var(--muted); font-weight: 600; }
        .gle-panel-head .meta.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; color: var(--ink); }
        .gle-actions { display: inline-flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
        .gle-chip-btn { display: inline-flex; align-items: center; gap: .3rem; height: 1.95rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .72rem; font-weight: 600; color: var(--ink); cursor: pointer; transition: all .15s ease; }
        .gle-chip-btn:hover { color: var(--red); border-color: var(--red); background: var(--soft); }
        .gle-chip-btn svg { width: .7rem; height: .7rem; }

        .gle-scroll { overflow-x: auto; }
        .gle-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .gle-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .gle-table td { padding: .7rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .gle-table .r { text-align: right; }
        .gle-table tbody tr { transition: background-color .12s ease; }
        .gle-table tbody tr:hover { background: var(--soft); }
        .gle-table tbody tr.clickable { cursor: pointer; }
        .gle-table tbody tr.is-active { background: #fff1f2; box-shadow: inset 3px 0 0 var(--red); }
        .gle-table tbody tr.is-active td { color: var(--ink); }
        .gle-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .gle-table .num.cr { color: #047857; }
        .gle-table .num.dr { color: #0369a1; }
        .gle-table .num.strong { font-weight: 800; }
        .gle-table .dash { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #cbd5e1; }
        .gle-table .date { white-space: nowrap; color: var(--muted); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .gle-table .month { font-weight: 700; color: var(--ink); white-space: nowrap; }
        .gle-table .narr { max-width: 22rem; }
        .gle-table .acc-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: var(--ink); margin-right: .3rem; }
        .gle-table tfoot td { border-bottom: 0; padding: .75rem 1rem; background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .gle-table tfoot .cap { text-align: right; font-size: .64rem; font-weight: 800; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .gle-empty-row { padding: 2rem 1rem !important; text-align: center; color: var(--faint) !important; }

        .gle-noscroll { overflow-x: hidden; }
        .gle-fixed { table-layout: fixed; width: 100%; }
        .gle-fixed th, .gle-fixed td { padding: .65rem .6rem; white-space: normal; overflow-wrap: anywhere; word-break: break-word; }
        .gle-fixed th { font-size: .6rem; letter-spacing: .04em; }
        .gle-fixed .num, .gle-fixed .date, .gle-fixed .gle-ref, .gle-fixed .gle-tag { white-space: normal; overflow-wrap: anywhere; }
        .gle-fixed .narr { max-width: none; }
        .gle-fixed .gle-side { display: inline-block; }

        .gle-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; white-space: nowrap; text-decoration: none; }
        a.gle-ref { color: var(--red); background: #fff1f2; border-color: #fecdd3; transition: all .15s ease; }
        a.gle-ref:hover { background: var(--red); border-color: var(--red); color: #fff; }

        .gle-tag { display: inline-block; font-size: .6rem; font-weight: 800; padding: .14rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .gle-tag.is-sky { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
        .gle-tag.is-green { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .gle-tag.is-rose { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .gle-side { margin-left: .3rem; font-size: .58rem; font-weight: 800; padding: .08rem .35rem; border-radius: .3rem; background: #f1f5f9; color: var(--muted); text-transform: uppercase; vertical-align: middle; }

        /* ---------- Browse (default state) ---------- */
        .gle-browse { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: gle-rise .45s ease both; }
        .gle-browse-head { padding: 1.1rem 1.25rem .9rem; display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; }
        .gle-browse-head h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .gle-browse-head p { margin: .25rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .gle-bsearch { position: relative; width: 16rem; max-width: 100%; }
        .gle-bsearch svg { position: absolute; left: .75rem; top: 50%; width: .9rem; height: .9rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .gle-bsearch input { width: 100%; height: 2.3rem; padding: 0 .8rem 0 2.15rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; color: var(--ink); outline: none; transition: all .15s ease; }
        .gle-bsearch input:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gle-tabs { display: flex; flex-wrap: wrap; gap: .25rem; padding: 0 1rem; border-bottom: 1px solid var(--line); }
        .gle-tab { position: relative; display: inline-flex; align-items: center; gap: .5rem; padding: .65rem .8rem; border: 0; background: transparent; font-size: .76rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: color .15s ease; }
        .gle-tab:hover { color: var(--ink); }
        .gle-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .66rem; font-weight: 700; padding: .08rem .42rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .gle-tab::after { content: ""; position: absolute; left: .5rem; right: .5rem; bottom: -1px; height: 2px; border-radius: 2px; background: var(--ink); transform: scaleX(0); transition: transform .2s ease; }
        .gle-tab.is-on { color: var(--ink); font-weight: 700; }
        .gle-tab.is-on b { background: var(--ink); color: #fff; }
        .gle-tab.is-on::after { transform: scaleX(1); }

        .gle-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: .75rem; padding: 1rem; background: var(--soft); }
        .gle-tile { position: relative; text-align: left; padding: .8rem .95rem .8rem 1.15rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; cursor: pointer; overflow: hidden; display: flex; flex-direction: column; gap: .2rem; transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
        .gle-tile::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .gle-tile:hover { transform: translateY(-2px); border-color: var(--c); box-shadow: 0 10px 20px -14px var(--c); }
        .gle-tile .cd { font-size: .78rem; font-weight: 800; color: var(--c); }
        .gle-tile .nm { font-size: .8rem; font-weight: 600; color: var(--ink); line-height: 1.3; }
        .gle-tile .ft { margin-top: .3rem; display: flex; align-items: center; justify-content: space-between; font-size: .64rem; font-weight: 700; color: var(--faint); text-transform: uppercase; letter-spacing: .05em; }
        .gle-tile .go { color: var(--muted); text-transform: none; letter-spacing: 0; opacity: 0; transform: translateX(-4px); transition: all .18s ease; }
        .gle-tile:hover .go { opacity: 1; transform: none; color: var(--c); }
        .gle-grid-empty { grid-column: 1 / -1; padding: 2.5rem 1rem; text-align: center; font-size: .78rem; color: var(--faint); }

        @media (max-width: 640px) { .gle-pick { width: 100%; } .gle-ctrls { width: 100%; } }
        @media (prefers-reduced-motion: reduce) { .gle *, .gle *::before, .gle *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead + controls ============ --}}
    <div class="gle-mast">
        <div>
            <h1 class="gle-title font-heading">GL Enquiry</h1>
            <p class="gle-sub">Account &amp; group monthly breakup with voucher drill-down and source links (OMR)</p>
        </div>

        <div class="gle-ctrls">
            {{-- Searchable account picker --}}
            <div class="gle-pick" @click.outside="open = false">
                <button type="button" class="gle-pick-btn" :class="open ? 'is-open' : ''"
                        @click="open = !open; if (open) $nextTick(() => $refs.accSearch.focus())">
                    <span class="t">
                        @if($enquiry)
                            <span class="gle-mono" style="font-weight: 700">{{ $enquiry['account']->account_code }}</span>
                            <span style="color: #475569; margin-left: .25rem">{{ $enquiry['account']->account_name }}</span>
                        @else
                            <span class="ph">Select account or group...</span>
                        @endif
                    </span>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="gle-menu" x-show="open" style="display: none;" x-transition.opacity.duration.120ms>
                    <div class="gle-menu-search">
                        <input x-ref="accSearch" x-model="q" type="text" placeholder="Type code or account name...">
                    </div>
                    <div class="gle-menu-list">
                        <template x-for="a in filtered" :key="a.id">
                            <button type="button" class="gle-opt" :style="'--c:' + tone(a)" @click="pick(a.id)">
                                <i></i>
                                <span class="nm">
                                    <span class="cd gle-mono" x-text="a.code"></span><span x-text="a.name"></span>
                                </span>
                                <span class="tp" x-text="a.segment"></span>
                            </button>
                        </template>
                        <div class="gle-none" x-show="filtered.length === 0">No matching accounts found.</div>
                    </div>
                </div>
            </div>

            <input type="date" wire:model.live="date_from" class="gle-date" aria-label="From date">
            <span class="gle-to">to</span>
            <input type="date" wire:model.live="date_to" class="gle-date" aria-label="To date">

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="gle-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            <button wire:click="clearFilters" type="button" class="gle-ghost" title="Reset filters">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Reset</span>
            </button>

            @if($enquiry)
                @php
                    $exportQuery = array_filter([
                        'account_id' => $enquiry['account']->account_id,
                        'date_from' => $enquiry['date_from'],
                        'date_to' => $enquiry['date_to'],
                        'branch_filter' => $branch_filter !== '' ? $branch_filter : null,
                        'month' => $selectedMonth !== '' ? $selectedMonth : null,
                    ], fn ($v) => $v !== null && $v !== '');
                @endphp

                <a href="{{ route('finance.reports.gl-enquiry.pdf', $exportQuery) }}" target="_blank" rel="noopener" class="gle-btn">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    <span>Export PDF</span>
                </a>

                <a href="{{ route('finance.reports.gl-enquiry.excel', $exportQuery) }}" class="gle-btn-excel">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>Export Excel</span>
                </a>
            @endif
        </div>
    </div>

    @if($dateError)
        <div class="gle-err">{{ $dateError }}</div>
    @endif

    @if(! $enquiry)
        {{-- ============ Default state: account browser ============ --}}
        <div class="gle-browse">
            <div class="gle-browse-head">
                <div>
                    <h3 class="font-heading">Open a ledger account</h3>
                    <p>Pick a posting account or a group account to view its monthly breakup, voucher lines and source documents.</p>
                </div>
                <div class="gle-bsearch">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-model="bq" placeholder="Filter accounts">
                </div>
            </div>

            <div class="gle-tabs">
                <button type="button" class="gle-tab" :class="bs === '' ? 'is-on' : ''" @click="bs = ''">
                    <span>All</span><b x-text="accounts.length"></b>
                </button>
                <template x-for="s in segments" :key="s.name">
                    <button type="button" class="gle-tab" :class="bs === s.name ? 'is-on' : ''" @click="bs = (bs === s.name ? '' : s.name)">
                        <span x-text="s.name"></span><b x-text="s.n"></b>
                    </button>
                </template>
            </div>

            <div class="gle-grid">
                <template x-for="a in browse" :key="a.id">
                    <button type="button" class="gle-tile" :style="'--c:' + tone(a)" @click="pick(a.id)">
                        <span class="cd gle-mono" x-text="a.code"></span>
                        <span class="nm" x-text="a.name"></span>
                        <span class="ft">
                            <span x-text="a.group ? 'Group · ' + a.segment : a.segment"></span>
                            <span class="go">Open ledger &rarr;</span>
                        </span>
                    </button>
                </template>
                <div class="gle-grid-empty" x-show="browse.length === 0">No accounts match your filter.</div>
            </div>
        </div>
    @else
        @php
            $t = $enquiry['totals'];
            $acc = $enquiry['account'];
        @endphp

        {{-- ============ Summary strip ============ --}}
        <div class="gle-sum">
            <div class="gle-card">
                <div class="gle-label">
                    <span>Opening balance</span>
                    <span class="gle-pill {{ $enquiry['is_group_account'] ? 'is-sky' : 'is-muted' }}">{{ $enquiry['is_group_account'] ? 'Group sum' : $enquiry['normal_balance'] }}</span>
                </div>
                <div class="gle-big">
                    <span>{{ number_format((float) $enquiry['opening_balance'], 3) }}</span><small>{{ $enquiry['opening_side'] }}</small>
                </div>
                <div class="gle-note">{{ $acc->account_code }} &middot; {{ $acc->account_name }}</div>
            </div>

            <div class="gle-card">
                <div class="gle-label"><span>Period debit</span></div>
                <div class="gle-big is-debit">
                    <span>{{ number_format((float) $t['debit'], 3) }}</span><small>OMR</small>
                </div>
                <div class="gle-note">{{ $enquiry['date_from'] }} &rarr; {{ $enquiry['date_to'] }}</div>
            </div>

            <div class="gle-card">
                <div class="gle-label"><span>Period credit</span></div>
                <div class="gle-big is-credit">
                    <span>{{ number_format((float) $t['credit'], 3) }}</span><small>OMR</small>
                </div>
                <div class="gle-note">{{ $enquiry['date_from'] }} &rarr; {{ $enquiry['date_to'] }}</div>
            </div>

            <div class="gle-card">
                <div class="gle-label">
                    <span>Closing balance</span>
                    <span class="gle-pill is-ok">{{ $t['closing_side'] }}</span>
                </div>
                <div class="gle-big">
                    <span>{{ number_format((float) $t['closing_balance'], 3) }}</span><small>OMR</small>
                </div>
                <div class="gle-note">Opening + debit &minus; credit</div>
            </div>
        </div>

        {{-- ============ Monthly breakup ============ --}}
        <div class="gle-panel">
            <div class="gle-panel-head">
                <div>
                    <h3 class="font-heading">Monthly breakup</h3>
                    <p>{{ $acc->account_code }} {{ $acc->account_name }} &middot; click a month to filter vouchers</p>
                </div>
                <div class="gle-actions">
                    <span class="meta">{{ count($enquiry['months']) }} {{ \Illuminate\Support\Str::plural('month', count($enquiry['months'])) }}</span>
                    @if($selectedMonth !== '')
                        <button wire:click="selectMonth('{{ $selectedMonth }}')" type="button" class="gle-chip-btn">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                            <span>Clear month ({{ $selectedMonth }})</span>
                        </button>
                    @endif
                </div>
            </div>

            <div class="gle-scroll">
                <table class="gle-table">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th class="r">Opening (OMR)</th>
                            <th class="r">Debit (OMR)</th>
                            <th class="r">Credit (OMR)</th>
                            <th class="r">Net movement</th>
                            <th class="r">Closing (OMR)</th>
                            <th class="r">Vouchers</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($enquiry['months'] as $m)
                            <tr wire:click="selectMonth('{{ $m['ym'] }}')" class="clickable {{ $selectedMonth === $m['ym'] ? 'is-active' : '' }}">
                                <td class="month">{{ $m['month_label'] }}</td>
                                <td class="r num">{{ number_format((float) $m['opening_balance'], 3) }}</td>
                                <td class="r">
                                    @if((float) $m['debit'] > 0)
                                        <span class="num dr">{{ number_format((float) $m['debit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if((float) $m['credit'] > 0)
                                        <span class="num cr">{{ number_format((float) $m['credit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r num">{{ number_format((float) $m['net'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $m['closing_balance'], 3) }}<span class="gle-side">{{ $m['closing_side'] }}</span></td>
                                <td class="r"><span class="gle-ref">{{ $m['doc_count'] }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="gle-empty-row">No monthly movements in this range.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if(count($enquiry['months']) > 0)
                        <tfoot>
                            <tr>
                                <td colspan="2" class="cap">Period totals</td>
                                <td class="r num dr">{{ number_format((float) $t['debit'], 3) }}</td>
                                <td class="r num cr">{{ number_format((float) $t['credit'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $t['debit'] - (float) $t['credit'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $t['closing_balance'], 3) }}<span class="gle-side">{{ $t['closing_side'] }}</span></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- ============ Voucher transactions ============ --}}
        <div class="gle-panel">
            <div class="gle-panel-head">
                <div>
                    <h3 class="font-heading">
                        Voucher transactions
                        @if($enquiry['selected_month'])
                            — {{ $enquiry['selected_month'] }}
                        @else
                            — All months
                        @endif
                    </h3>
                    <p>Chronological ledger lines with source document links and running balance</p>
                </div>
                <span class="meta mono">Opening: {{ number_format((float) $enquiry['month_opening'], 3) }} {{ $enquiry['month_opening_side'] }}</span>
            </div>

            <div class="gle-noscroll">
                <table class="gle-table gle-fixed">
                    <colgroup>
                        <col style="width: 7%">
                        <col style="width: 10%">
                        <col style="width: 7%">
                        <col style="width: 14%">
                        <col style="width: 19%">
                        <col style="width: 10%">
                        <col style="width: 7%">
                        <col style="width: 8%">
                        <col style="width: 8%">
                        <col style="width: 10%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Voucher no</th>
                            <th>Source</th>
                            <th>Account</th>
                            <th>Narration</th>
                            <th>Party</th>
                            <th>Status</th>
                            <th class="r">Debit (OMR)</th>
                            <th class="r">Credit (OMR)</th>
                            <th class="r">Running balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($enquiry['entries'] as $row)
                            <tr>
                                <td class="date">{{ $row['date'] }}</td>
                                <td>
                                    @if(! empty($row['source_url']))
                                        <a href="{{ $row['source_url'] }}" class="gle-ref">{{ $row['voucher_no'] }}</a>
                                    @else
                                        <span class="gle-ref">{{ $row['voucher_no'] }}</span>
                                    @endif
                                </td>
                                <td><span class="gle-tag is-sky">{{ $row['source_type'] }}</span></td>
                                <td><span class="acc-code">{{ $row['account_code'] }}</span>{{ $row['account_name'] }}</td>
                                <td class="narr">{{ $row['narration'] }}</td>
                                <td>{{ $row['party'] ?: '—' }}</td>
                                <td>
                                    <span class="gle-tag {{ $row['status'] === 'REVERSED' ? 'is-rose' : 'is-green' }}">{{ $row['status'] }}</span>
                                </td>
                                <td class="r">
                                    @if($row['debit'] > 0)
                                        <span class="num dr">{{ number_format((float) $row['debit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if($row['credit'] > 0)
                                        <span class="num cr">{{ number_format((float) $row['credit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r num strong">{{ number_format((float) $row['running_balance'], 3) }}<span class="gle-side">{{ $row['running_side'] }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="gle-empty-row">No ledger lines found for the selected period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if(count($enquiry['entries']) > 0)
                        <tfoot>
                            <tr>
                                <td colspan="7" class="cap">Listed totals</td>
                                <td class="r num dr">{{ number_format((float) collect($enquiry['entries'])->sum('debit'), 3) }}</td>
                                <td class="r num cr">{{ number_format((float) collect($enquiry['entries'])->sum('credit'), 3) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif
</div>