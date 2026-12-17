@php
    $glAccounts = $accounts->map(fn ($a) => [
        'id'       => $a->account_id,
        'code'     => (string) $a->account_code,
        'name'     => (string) $a->account_name,
        'type'     => (string) ($a->accountType?->type_code ?? ''),
        'typeName' => (string) ($a->accountType?->type_name ?? $a->accountType?->type_code ?? ''),
        'active'   => (bool) $a->is_active,
    ])->values();

    $hexMap = [
        'ASSET'     => '#2563eb',
        'LIABILITY' => '#d97706',
        'EQUITY'    => '#7c3aed',
        'INCOME'    => '#059669',
        'EXPENSE'   => '#e11d48',
    ];
@endphp

<div class="gl"
     x-data="{
        open: false, q: '', bq: '', bt: '',
        accounts: @js($glAccounts),
        colors: { ASSET: '#2563eb', LIABILITY: '#d97706', EQUITY: '#7c3aed', INCOME: '#059669', EXPENSE: '#e11d48' },
        tone(c) { return this.colors[(c || '').toUpperCase()] || '#475569' },
        get filtered() {
            const s = this.q.trim().toLowerCase();
            if (!s) return this.accounts;
            return this.accounts.filter(a => a.code.toLowerCase().includes(s) || a.name.toLowerCase().includes(s) || a.type.toLowerCase().includes(s));
        },
        get types() {
            const m = {}, names = {};
            this.accounts.forEach(a => { if (a.type) { m[a.type] = (m[a.type] || 0) + 1; names[a.type] = a.typeName; } });
            return Object.keys(m).map(k => ({ code: k, name: names[k], n: m[k] }));
        },
        get browse() {
            const s = this.bq.trim().toLowerCase();
            return this.accounts.filter(a => (!this.bt || a.type === this.bt) && (!s || a.code.toLowerCase().includes(s) || a.name.toLowerCase().includes(s)));
        },
        pick(id) { this.open = false; this.q = ''; $wire.selectAccount(id).then(() => $wire.generateReport()); }
     }">

    <style>
        .gl { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .gl *, .gl *::before, .gl *::after { box-sizing: border-box; }
        .gl button, .gl input { font-family: inherit; }
        .gl svg { display: block; }

        @keyframes gl-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        /* ---------- Masthead + controls ---------- */
        .gl-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .gl-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .gl-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .gl-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .gl-pick { position: relative; width: 18rem; }
        .gl-pick-btn { width: 100%; height: 2.4rem; padding: 0 .85rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .gl-pick-btn:hover { background: #fff; }
        .gl-pick-btn.is-open { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gl-pick-btn .t { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gl-pick-btn .ph { color: var(--faint); }
        .gl-pick-btn svg { width: .9rem; height: .9rem; color: var(--faint); flex: none; transition: transform .2s ease; }
        .gl-pick-btn.is-open svg { transform: rotate(180deg); }
        .gl-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        .gl-menu { position: absolute; left: 0; top: calc(100% + .4rem); width: 24rem; max-width: calc(100vw - 2rem); z-index: 40; background: #fff; border: 1px solid var(--line); border-radius: .8rem; box-shadow: 0 20px 40px -12px rgba(15,23,42,.3); overflow: hidden; }
        .gl-menu-search { padding: .5rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .gl-menu-search input { width: 100%; height: 2.1rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .75rem; color: var(--ink); outline: none; }
        .gl-menu-search input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gl-menu-list { max-height: 16rem; overflow-y: auto; }
        .gl-opt { width: 100%; display: flex; align-items: center; gap: .6rem; padding: .55rem .8rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: .75rem; cursor: pointer; transition: background-color .12s ease; }
        .gl-opt:hover { background: var(--soft); }
        .gl-opt i { flex: none; width: .5rem; height: .5rem; border-radius: 50%; background: var(--c); }
        .gl-opt .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #334155; }
        .gl-opt .cd { font-weight: 700; color: var(--ink); margin-right: .35rem; }
        .gl-opt .tp { flex: none; font-size: .6rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--c); }
        .gl-off { margin-left: .35rem; font-size: .6rem; font-weight: 700; padding: .05rem .35rem; border-radius: .3rem; background: #f1f5f9; color: var(--muted); }
        .gl-none { padding: 1rem; text-align: center; font-size: .75rem; color: var(--faint); }

        .gl-date { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .gl-date:hover { background: #fff; }
        .gl-date:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gl-btn { display: inline-flex; align-items: center; gap: .45rem; height: 2.4rem; padding: 0 1.05rem; border: 0; border-radius: .6rem; background: var(--red); color: #fff; font-size: .75rem; font-weight: 700; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .gl-btn:hover { filter: brightness(.93); }
        .gl-btn:active { transform: scale(.97); }
        .gl-btn svg { width: .9rem; height: .9rem; }
        .gl-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .gl-ghost:hover { color: var(--red); border-color: var(--red); }
        .gl-ghost svg { width: .75rem; height: .75rem; }

        .gl-errors { padding: .75rem 1rem; border-radius: .7rem; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: .75rem; font-weight: 600; display: flex; flex-direction: column; gap: .25rem; }
        .gl-errors p { margin: 0; }

        /* ---------- Summary strip ---------- */
        .gl-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; animation: gl-rise .4s ease both; }
        @media (max-width: 1024px) { .gl-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .gl-sum { grid-template-columns: 1fr; } }
        .gl-card { position: relative; background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; overflow: hidden; }
        .gl-card.is-acc::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .gl-card.is-close { background: var(--ink); border-color: var(--ink); color: #fff; }
        .gl-label { display: flex; align-items: center; justify-content: space-between; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .gl-card.is-close .gl-label { color: rgba(255,255,255,.55); }
        .gl-big { margin-top: .5rem; display: flex; align-items: baseline; gap: .5rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.35rem; font-weight: 800; letter-spacing: -.01em; }
        .gl-note { margin-top: .35rem; font-size: .7rem; color: var(--faint); font-weight: 500; }
        .gl-card.is-close .gl-note { color: rgba(255,255,255,.55); }
        .gl-side { font-family: inherit; font-size: .65rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; letter-spacing: .03em; }
        .gl-side.is-dr { background: #2563eb18; color: #2563eb; }
        .gl-side.is-cr { background: #d9770618; color: #b45309; }
        .gl-card.is-close .gl-side.is-dr { background: rgba(147,197,253,.2); color: #bfdbfe; }
        .gl-card.is-close .gl-side.is-cr { background: rgba(252,211,77,.2); color: #fde68a; }
        .gl-type { font-size: .62rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; letter-spacing: .05em; color: var(--c); background: color-mix(in srgb, var(--c) 10%, #fff); border: 1px solid color-mix(in srgb, var(--c) 30%, #fff); }
        .gl-acc-name { margin-top: .15rem; font-size: .8rem; font-weight: 600; color: #475569; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .gl-flow { margin-top: .6rem; display: flex; flex-direction: column; gap: .5rem; }
        .gl-flow-row { font-size: .72rem; }
        .gl-flow-top { display: flex; justify-content: space-between; color: var(--muted); font-weight: 500; }
        .gl-flow-top b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); font-weight: 700; }
        .gl-track { margin-top: .3rem; height: 4px; border-radius: 4px; background: #f1f5f9; overflow: hidden; }
        .gl-track i { display: block; height: 100%; border-radius: 4px; }

        /* ---------- Ledger table ---------- */
        .gl-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: gl-rise .45s ease both .06s; }
        .gl-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .gl-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .gl-panel-head span { font-size: .72rem; color: var(--muted); font-weight: 500; }
        .gl-sort { display: inline-flex; padding: .14rem; gap: .12rem; background: #f1f5f9; border: 1px solid var(--line); border-radius: .5rem; }
        .gl-sort button { height: 1.65rem; padding: 0 .55rem; border: 0; border-radius: .38rem; background: transparent; font-size: .68rem; font-weight: 700; color: var(--muted); cursor: pointer; }
        .gl-sort button.is-on { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgba(15,23,42,.08); }
        .gl-th-sort { cursor: pointer; user-select: none; }
        .gl-th-sort:hover { color: var(--ink); }
        .gl-scroll { overflow-x: auto; }
        .gl-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .gl-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .gl-table td { padding: .7rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .gl-table .r { text-align: right; }
        .gl-table tbody tr { transition: background-color .12s ease; }
        .gl-table tbody tr:hover { background: var(--soft); }
        .gl-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .gl-table .dash { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #cbd5e1; }
        .gl-table .date { white-space: nowrap; color: var(--muted); }
        .gl-jn { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; }
        .gl-tag { margin-left: .4rem; font-size: .58rem; font-weight: 800; padding: .1rem .38rem; border-radius: .3rem; letter-spacing: .03em; }
        .gl-tag.is-rev { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .gl-tag.is-reversal { background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe; }
        .gl-row-open td { background: #fcfcfd; font-weight: 600; }
        .gl-row-open .lbl { font-size: .64rem; font-weight: 800; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .gl-row-open .it { font-style: italic; color: var(--faint); font-weight: 500; }
        .gl-bal { white-space: nowrap; }
        .gl-table tfoot td { border-bottom: 0; padding: .75rem 1rem; }
        .gl-table tfoot tr.tot td { background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .gl-table tfoot tr.cls td { background: #f1f5f9; border-top: 1px solid var(--line); font-weight: 800; color: var(--ink); }
        .gl-table tfoot .cap { text-align: right; font-size: .64rem; font-weight: 800; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .gl-empty-row { padding: 2rem 1rem !important; text-align: center; color: var(--faint) !important; }

        /* ---------- Browse (default state) ---------- */
        .gl-browse { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: gl-rise .45s ease both; }
        .gl-browse-head { padding: 1.1rem 1.25rem .9rem; display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; }
        .gl-browse-head h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .gl-browse-head p { margin: .25rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .gl-bsearch { position: relative; width: 16rem; max-width: 100%; }
        .gl-bsearch svg { position: absolute; left: .75rem; top: 50%; width: .9rem; height: .9rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .gl-bsearch input { width: 100%; height: 2.3rem; padding: 0 .8rem 0 2.15rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; color: var(--ink); outline: none; transition: all .15s ease; }
        .gl-bsearch input:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .gl-tabs { display: flex; flex-wrap: wrap; gap: .25rem; padding: 0 1rem; border-bottom: 1px solid var(--line); }
        .gl-tab { position: relative; display: inline-flex; align-items: center; gap: .5rem; padding: .65rem .8rem; border: 0; background: transparent; font-size: .76rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: color .15s ease; }
        .gl-tab:hover { color: var(--ink); }
        .gl-tab i { width: .5rem; height: .5rem; border-radius: 50%; background: var(--c, #94a3b8); }
        .gl-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .66rem; font-weight: 700; padding: .08rem .42rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .gl-tab::after { content: ""; position: absolute; left: .5rem; right: .5rem; bottom: -1px; height: 2px; border-radius: 2px; background: var(--c, var(--ink)); transform: scaleX(0); transition: transform .2s ease; }
        .gl-tab.is-on { color: var(--ink); font-weight: 700; }
        .gl-tab.is-on b { background: var(--c, var(--ink)); color: #fff; }
        .gl-tab.is-on::after { transform: scaleX(1); }

        .gl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: .75rem; padding: 1rem; max-height: 34rem; overflow-y: auto; background: var(--soft); }
        .gl-tile { position: relative; text-align: left; padding: .8rem .95rem .8rem 1.15rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; cursor: pointer; overflow: hidden; display: flex; flex-direction: column; gap: .2rem; transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
        .gl-tile::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .gl-tile:hover { transform: translateY(-2px); border-color: var(--c); box-shadow: 0 10px 20px -14px var(--c); }
        .gl-tile .cd { font-size: .78rem; font-weight: 800; color: var(--c); }
        .gl-tile .nm { font-size: .8rem; font-weight: 600; color: var(--ink); line-height: 1.3; }
        .gl-tile .ft { margin-top: .3rem; display: flex; align-items: center; justify-content: space-between; font-size: .64rem; font-weight: 700; color: var(--faint); text-transform: uppercase; letter-spacing: .05em; }
        .gl-tile .go { color: var(--muted); text-transform: none; letter-spacing: 0; opacity: 0; transform: translateX(-4px); transition: all .18s ease; }
        .gl-tile:hover .go { opacity: 1; transform: none; color: var(--c); }
        .gl-grid-empty { grid-column: 1 / -1; padding: 2.5rem 1rem; text-align: center; font-size: .78rem; color: var(--faint); }

        @media (max-width: 640px) { .gl-pick { width: 100%; } .gl-ctrls { width: 100%; } }
        @media (prefers-reduced-motion: reduce) { .gl *, .gl *::before, .gl *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead + controls ============ --}}
    <div class="gl-mast">
        <div>
            <h1 class="gl-title font-heading">General ledger</h1>
            <p class="gl-sub">Account-level transaction history, opening balances, and running Dr/Cr balances</p>
        </div>

        <div class="gl-ctrls">
            {{-- Searchable account picker --}}
            <div class="gl-pick" @click.outside="open = false">
                <button type="button" class="gl-pick-btn" :class="open ? 'is-open' : ''"
                        @click="open = !open; if (open) $nextTick(() => $refs.accSearchInput.focus())">
                    <span class="t">
                        @if($selectedAccount)
                            <span class="gl-mono" style="font-weight: 700">{{ $selectedAccount->account_code }}</span>
                            <span style="color: #475569; margin-left: .25rem">{{ $selectedAccount->account_name }}</span>
                        @else
                            <span class="ph">Select account...</span>
                        @endif
                    </span>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="gl-menu" x-show="open" style="display: none;" x-transition.opacity.duration.120ms>
                    <div class="gl-menu-search">
                        <input x-ref="accSearchInput" x-model="q" type="text" placeholder="Type code or account name...">
                    </div>
                    <div class="gl-menu-list">
                        <template x-for="a in filtered" :key="a.id">
                            <button type="button" class="gl-opt" :style="'--c:' + tone(a.type)" @click="pick(a.id)">
                                <i></i>
                                <span class="nm">
                                    <span class="cd gl-mono" x-text="a.code"></span><span x-text="a.name"></span>
                                    <template x-if="!a.active"><span class="gl-off">Inactive</span></template>
                                </span>
                                <span class="tp" x-text="a.type"></span>
                            </button>
                        </template>
                        <div class="gl-none" x-show="filtered.length === 0">No matching posting accounts found.</div>
                    </div>
                </div>
            </div>

            <input type="date" wire:model.live="date_from" title="From Date" class="gl-date">
            <input type="date" wire:model.live="date_to" title="To Date" class="gl-date">

            <button wire:click="generateReport" type="button" class="gl-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>View ledger</span>
            </button>

            @if($account_id)
                <button wire:click="clearFilters" type="button" class="gl-ghost" title="Reset filters">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Reset</span>
                </button>
            @endif
        </div>
    </div>

    {{-- ============ Validation / date error ============ --}}
    @if($errors->any() || $dateError)
        <div class="gl-errors">
            @foreach($errors->all() as $err)
                <p>{{ $err }}</p>
            @endforeach
            @if($dateError)
                <p>{{ $dateError }}</p>
            @endif
        </div>
    @endif

    @if($ledger)
        @php
            $acc      = $ledger['account'];
            $typeCode = $acc->accountType?->type_code ?? '';
            $accHex   = $hexMap[strtoupper((string) $typeCode)] ?? '#475569';

            $pd = (float) $ledger['period_debit'];
            $pc = (float) $ledger['period_credit'];
            $pm = max($pd, $pc, 0.0001);
            $pdW = round(($pd / $pm) * 100);
            $pcW = round(($pc / $pm) * 100);
            $lineCount = count($ledger['lines']);
        @endphp

        {{-- ============ Summary strip ============ --}}
        <div class="gl-sum">
            <div class="gl-card is-acc" style="--c: {{ $accHex }}">
                <div class="gl-label">
                    <span>Account</span>
                    <span class="gl-type">{{ $typeCode ?: 'N/A' }}</span>
                </div>
                <div class="gl-big" style="font-size: 1.15rem">{{ $acc->account_code }}</div>
                <div class="gl-acc-name" title="{{ $acc->account_name }}">{{ $acc->account_name }}</div>
                <div class="gl-note">Normal balance: <strong style="color: #475569">{{ $ledger['normal_balance'] }}</strong></div>
            </div>

            <div class="gl-card">
                <div class="gl-label"><span>Opening balance</span></div>
                <div class="gl-big">
                    <span>{{ number_format(abs($ledger['opening_balance']), 3) }}</span>
                    <span class="gl-side {{ $ledger['opening_side'] === 'Dr' ? 'is-dr' : 'is-cr' }}">{{ $ledger['opening_side'] }}</span>
                </div>
                <div class="gl-note">Before {{ \Carbon\Carbon::parse($ledger['from_date'])->format('d M Y') }}</div>
            </div>

            <div class="gl-card">
                <div class="gl-label"><span>Period movement</span><span style="text-transform: none; letter-spacing: 0">OMR</span></div>
                <div class="gl-flow">
                    <div class="gl-flow-row">
                        <div class="gl-flow-top"><span>Total debits</span><b>{{ number_format($pd, 3) }}</b></div>
                        <div class="gl-track"><i style="width: {{ $pdW }}%; background: #2563eb"></i></div>
                    </div>
                    <div class="gl-flow-row">
                        <div class="gl-flow-top"><span>Total credits</span><b>{{ number_format($pc, 3) }}</b></div>
                        <div class="gl-track"><i style="width: {{ $pcW }}%; background: #d97706"></i></div>
                    </div>
                </div>
            </div>

            <div class="gl-card is-close">
                <div class="gl-label"><span>Closing balance</span></div>
                <div class="gl-big">
                    <span>{{ number_format(abs($ledger['closing_balance']), 3) }}</span>
                    <span class="gl-side {{ $ledger['closing_side'] === 'Dr' ? 'is-dr' : 'is-cr' }}">{{ $ledger['closing_side'] }}</span>
                </div>
                <div class="gl-note">As of {{ \Carbon\Carbon::parse($ledger['to_date'])->format('d M Y') }}</div>
            </div>
        </div>

        {{-- ============ Ledger lines ============ --}}
        <div class="gl-panel">
            <div class="gl-panel-head">
                <h3 class="font-heading">Transactions</h3>
                <div style="display: flex; align-items: center; gap: .6rem; flex-wrap: wrap;">
                    <span>{{ $lineCount }} {{ \Illuminate\Support\Str::plural('movement', $lineCount) }} &middot; {{ \Carbon\Carbon::parse($ledger['from_date'])->format('d M Y') }} to {{ \Carbon\Carbon::parse($ledger['to_date'])->format('d M Y') }}</span>
                    <div class="gl-sort" role="group" aria-label="Sort direction">
                        <button type="button" wire:click="setSortDirection('desc')" class="{{ $sortDirection !== 'asc' ? 'is-on' : '' }}" title="Newest first">DESC &darr;</button>
                        <button type="button" wire:click="setSortDirection('asc')" class="{{ $sortDirection === 'asc' ? 'is-on' : '' }}" title="Oldest first">ASC &uarr;</button>
                    </div>
                </div>
            </div>

            <div class="gl-scroll">
                <table class="gl-table">
                    <thead>
                        <tr>
                            <th wire:click="toggleSortDirection" class="gl-th-sort" style="width: 7rem" title="Toggle ASC / DESC">Date {!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</th>
                            <th style="width: 11rem">Journal number</th>
                            <th>Narration</th>
                            <th class="r" style="width: 9rem">Debit (OMR)</th>
                            <th class="r" style="width: 9rem">Credit (OMR)</th>
                            <th class="r" style="width: 11rem">Running balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($sortDirection === 'asc')
                            {{-- Opening row (top in chronological ASC mode) --}}
                            <tr class="gl-row-open">
                                <td class="date">{{ \Carbon\Carbon::parse($ledger['from_date'])->format('d M Y') }}</td>
                                <td><span class="lbl">Opening balance</span></td>
                                <td class="it">Balance brought forward</td>
                                <td class="r"><span class="dash">—</span></td>
                                <td class="r"><span class="dash">—</span></td>
                                <td class="r gl-bal num">
                                    {{ number_format(abs($ledger['opening_balance']), 3) }}
                                    <span class="gl-side {{ $ledger['opening_side'] === 'Dr' ? 'is-dr' : 'is-cr' }}">{{ $ledger['opening_side'] }}</span>
                                </td>
                            </tr>
                        @endif

                        @forelse($ledger['lines'] as $line)
                            <tr>
                                <td class="date">{{ \Carbon\Carbon::parse($line['journal_date'])->format('d M Y') }}</td>
                                <td style="white-space: nowrap">
                                    <span class="gl-jn">{{ $line['journal_number'] ?: "#{$line['journal_id']}" }}</span>
                                    @if($line['status'] === 'REVERSED')
                                        <span class="gl-tag is-rev">REV</span>
                                    @elseif($line['source_type'] === 'REVERSAL')
                                        <span class="gl-tag is-reversal">REVERSAL</span>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $line['narration'] }}</div>
                                    @if(!empty($line['currency_code']) && $line['currency_code'] !== ($ledger['base_currency'] ?? 'OMR'))
                                        <div class="text-[11px] text-slate-400 gl-mono mt-0.5">
                                            {{ $line['currency_code'] }} {{ number_format((float) ($line['foreign_amount'] ?? 0), 3) }} @ {{ number_format((float) ($line['exchange_rate'] ?? 1), 6) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="r">
                                    @if($line['debit'] > 0)
                                        <span class="num">{{ number_format($line['debit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if($line['credit'] > 0)
                                        <span class="num">{{ number_format($line['credit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r gl-bal num">
                                    {{ number_format(abs($line['running_balance']), 3) }}
                                    <span class="gl-side {{ $line['running_side'] === 'Dr' ? 'is-dr' : 'is-cr' }}">{{ $line['running_side'] }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="gl-empty-row">No posted journal movements in this date range.</td>
                            </tr>
                        @endforelse
                        @if($sortDirection !== 'asc')
                            {{-- Opening row (bottom in DESC newest-first mode) --}}
                            <tr class="gl-row-open">
                                <td class="date">{{ \Carbon\Carbon::parse($ledger['from_date'])->format('d M Y') }}</td>
                                <td><span class="lbl">Opening balance</span></td>
                                <td class="it">Balance brought forward</td>
                                <td class="r"><span class="dash">—</span></td>
                                <td class="r"><span class="dash">—</span></td>
                                <td class="r gl-bal num">
                                    {{ number_format(abs($ledger['opening_balance']), 3) }}
                                    <span class="gl-side {{ $ledger['opening_side'] === 'Dr' ? 'is-dr' : 'is-cr' }}">{{ $ledger['opening_side'] }}</span>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                    <tfoot>
                        <tr class="tot">
                            <td colspan="3" class="cap">Period totals</td>
                            <td class="r num">{{ number_format($pd, 3) }}</td>
                            <td class="r num">{{ number_format($pc, 3) }}</td>
                            <td></td>
                        </tr>
                        <tr class="cls">
                            <td colspan="5" class="cap">Closing balance</td>
                            <td class="r gl-bal num" style="font-size: .85rem">
                                {{ number_format(abs($ledger['closing_balance']), 3) }}
                                <span class="gl-side {{ $ledger['closing_side'] === 'Dr' ? 'is-dr' : 'is-cr' }}">{{ $ledger['closing_side'] }}</span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @else
        {{-- ============ Default state: account browser ============ --}}
        <div class="gl-browse">
            <div class="gl-browse-head">
                <div>
                    <h3 class="font-heading">Open an account ledger</h3>
                    <p>Set the date range above, then pick an account. Its ledger opens right away.</p>
                </div>
                <div class="gl-bsearch">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-model="bq" placeholder="Filter accounts">
                </div>
            </div>

            <div class="gl-tabs">
                <button type="button" class="gl-tab" :class="bt === '' ? 'is-on' : ''" style="--c: #0f172a" @click="bt = ''">
                    <span>All</span><b x-text="accounts.length"></b>
                </button>
                <template x-for="t in types" :key="t.code">
                    <button type="button" class="gl-tab" :class="bt === t.code ? 'is-on' : ''" :style="'--c:' + tone(t.code)" @click="bt = (bt === t.code ? '' : t.code)">
                        <i></i><span x-text="t.name"></span><b x-text="t.n"></b>
                    </button>
                </template>
            </div>

            <div class="gl-grid">
                <template x-for="a in browse" :key="a.id">
                    <button type="button" class="gl-tile" :style="'--c:' + tone(a.type)" @click="pick(a.id)">
                        <span class="cd gl-mono" x-text="a.code"></span>
                        <span class="nm" x-text="a.name"></span>
                        <span class="ft">
                            <span>
                                <span x-text="a.typeName"></span>
                                <template x-if="!a.active"><span class="gl-off">Inactive</span></template>
                            </span>
                            <span class="go">Open ledger &rarr;</span>
                        </span>
                    </button>
                </template>
                <div class="gl-grid-empty" x-show="browse.length === 0">No accounts match your filter.</div>
            </div>
        </div>
    @endif
</div>