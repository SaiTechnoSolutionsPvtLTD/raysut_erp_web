@php
    $supplierOptions = $suppliers->map(fn ($s) => [
        'id'       => $s->supplier_id,
        'code'     => (string) ($s->supplier_code ?? ''),
        'name'     => (string) $s->supplier_name,
        'currency' => strtoupper((string) ($s->currency_code ?: 'OMR')),
        'country'  => (string) ($s->country ?? ''),
        'active'   => (bool) $s->is_active,
    ])->values();
@endphp

<div class="apl"
     x-data="{
        open: false, q: '', bq: '', bc: '',
        suppliers: @js($supplierOptions),
        tone(active) { return active ? '#059669' : '#64748b'; },
        get filtered() {
            const s = this.q.trim().toLowerCase();
            if (!s) return this.suppliers;
            return this.suppliers.filter(v =>
                v.code.toLowerCase().includes(s)
                || v.name.toLowerCase().includes(s)
                || v.currency.toLowerCase().includes(s)
            );
        },
        get currencies() {
            const m = {};
            this.suppliers.forEach(v => { if (v.currency) { m[v.currency] = (m[v.currency] || 0) + 1; } });
            return Object.keys(m).map(k => ({ name: k, n: m[k] }));
        },
        get browse() {
            const s = this.bq.trim().toLowerCase();
            return this.suppliers.filter(v =>
                (!this.bc || v.currency === this.bc)
                && (!s || v.code.toLowerCase().includes(s) || v.name.toLowerCase().includes(s))
            );
        },
        pick(id) { this.open = false; this.q = ''; $wire.selectSupplier(id); }
     }"
     @keydown.escape.window="open = false">

    <style>
        .apl { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .apl *, .apl *::before, .apl *::after { box-sizing: border-box; }
        .apl button, .apl input, .apl select { font-family: inherit; }
        .apl svg { display: block; }
        .apl-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        @keyframes apl-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        .apl-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .apl-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .apl-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .apl-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .apl-pick { position: relative; width: 18rem; }
        .apl-pick-btn { width: 100%; height: 2.4rem; padding: 0 .85rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .apl-pick-btn:hover { background: #fff; }
        .apl-pick-btn.is-open { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apl-pick-btn .t { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .apl-pick-btn .ph { color: var(--faint); }
        .apl-pick-btn svg { width: .9rem; height: .9rem; color: var(--faint); flex: none; transition: transform .2s ease; }
        .apl-pick-btn.is-open svg { transform: rotate(180deg); }

        .apl-menu { position: absolute; left: 0; top: calc(100% + .4rem); width: 24rem; max-width: calc(100vw - 2rem); z-index: 40; background: #fff; border: 1px solid var(--line); border-radius: .8rem; box-shadow: 0 20px 40px -12px rgba(15,23,42,.3); overflow: hidden; }
        .apl-menu-search { padding: .5rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .apl-menu-search input { width: 100%; height: 2.1rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .75rem; color: var(--ink); outline: none; }
        .apl-menu-search input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apl-menu-list { max-height: 16rem; overflow-y: auto; }
        .apl-opt { width: 100%; display: flex; align-items: center; gap: .6rem; padding: .55rem .8rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: .75rem; cursor: pointer; transition: background-color .12s ease; }
        .apl-opt:hover { background: var(--soft); }
        .apl-opt i { flex: none; width: .5rem; height: .5rem; border-radius: 50%; background: var(--c); }
        .apl-opt .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #334155; }
        .apl-opt .cd { font-weight: 700; color: var(--ink); margin-right: .35rem; }
        .apl-opt .tp { flex: none; font-size: .6rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); }
        .apl-none { padding: 1rem; text-align: center; font-size: .75rem; color: var(--faint); }

        .apl-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .apl-sel:hover { background: #fff; }
        .apl-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apl-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .apl-ghost:hover { color: var(--red); border-color: var(--red); }
        .apl-ghost svg { width: .75rem; height: .75rem; }
        .apl-seg { display: inline-flex; padding: .18rem; gap: .15rem; background: #f1f5f9; border: 1px solid var(--line); border-radius: .6rem; }
        .apl-seg button { height: 1.95rem; padding: 0 .7rem; border: 0; border-radius: .45rem; background: transparent; font-size: .72rem; font-weight: 700; color: var(--muted); cursor: pointer; }
        .apl-seg button.is-on { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgba(15,23,42,.08); }
        .apl-pdf-actions { display: inline-flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
        .apl-pdf-btn { display: inline-flex; align-items: center; gap: .3rem; height: 1.95rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .72rem; font-weight: 600; color: var(--ink); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .apl-pdf-btn:hover { color: var(--red); border-color: var(--red); background: var(--soft); }
        .apl-pdf-btn.is-primary { background: var(--red); border-color: var(--red); color: #fff; }
        .apl-pdf-btn.is-primary:hover { filter: brightness(.93); color: #fff; }
        .apl-pdf-btn.is-excel { background: #047857; border-color: #047857; color: #fff; }
        .apl-pdf-btn.is-excel:hover { filter: brightness(.93); color: #fff; }
        .apl-pdf-btn svg { width: .8rem; height: .8rem; }
        .apl-sort { display: inline-flex; padding: .14rem; gap: .12rem; background: #f1f5f9; border: 1px solid var(--line); border-radius: .5rem; }
        .apl-sort button { height: 1.65rem; padding: 0 .55rem; border: 0; border-radius: .38rem; background: transparent; font-size: .68rem; font-weight: 700; color: var(--muted); cursor: pointer; }
        .apl-sort button.is-on { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgba(15,23,42,.08); }
        .apl-th-sort { cursor: pointer; user-select: none; }
        .apl-th-sort:hover { color: var(--ink); }

        .apl-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; animation: apl-rise .4s ease both; }
        @media (max-width: 1120px) { .apl-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .apl-sum { grid-template-columns: 1fr; } }
        .apl-card { position: relative; background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; overflow: hidden; }
        .apl-label { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .apl-big { margin-top: .5rem; display: flex; align-items: baseline; gap: .4rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; letter-spacing: -.01em; }
        .apl-big small { font-family: inherit; font-size: .65rem; font-weight: 700; color: var(--faint); }
        .apl-big.is-good { color: #047857; }
        .apl-big.is-bad { color: #be123c; }
        .apl-note { margin-top: .35rem; font-size: .7rem; color: var(--faint); font-weight: 500; }

        .apl-pill { font-size: .6rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .apl-pill.is-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .apl-pill.is-muted { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }

        .apl-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: apl-rise .45s ease both .06s; }
        .apl-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .apl-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .apl-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .apl-panel-head .meta { font-size: .72rem; color: var(--muted); font-weight: 600; }
        .apl-panel-head .meta.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; color: var(--ink); }
        .apl-scroll { overflow-x: auto; }
        .apl-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .apl-table th { padding: .65rem .9rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .apl-table td { padding: .68rem .9rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .apl-table .r { text-align: right; }
        .apl-table tbody tr { transition: background-color .12s ease; }
        .apl-table tbody tr:hover { background: var(--soft); }
        .apl-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .apl-table .num.dr { color: #047857; }
        .apl-table .num.strong { font-weight: 800; }
        .apl-table .fx-sub { display: block; font-size: .65rem; font-weight: 500; color: var(--faint); margin-top: .1rem; }
        .apl-table .dash { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #cbd5e1; }
        .apl-table .date { white-space: nowrap; color: var(--muted); }
        .apl-table tfoot td { border-bottom: 0; padding: .75rem .9rem; background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .apl-table tfoot .cap { text-align: right; font-size: .64rem; font-weight: 800; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .apl-empty-row { padding: 2rem 1rem !important; text-align: center; color: var(--faint) !important; }
        .apl-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; white-space: nowrap; }
        .apl-tag { display: inline-block; font-size: .6rem; font-weight: 800; padding: .14rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .apl-tag.is-sky { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
        .apl-tag.is-green { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .apl-tag.is-amber { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .apl-late { display: inline-block; min-width: 2rem; text-align: center; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .72rem; font-weight: 800; padding: .1rem .45rem; border-radius: .4rem; }
        .apl-late.is-late { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .apl-late.is-ok { background: #f1f5f9; color: var(--muted); border: 1px solid var(--line); }

        .apl-browse { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: apl-rise .45s ease both; }
        .apl-browse-head { padding: 1.1rem 1.25rem .9rem; display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; }
        .apl-browse-head h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .apl-browse-head p { margin: .25rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .apl-bsearch { position: relative; width: 16rem; max-width: 100%; }
        .apl-bsearch svg { position: absolute; left: .75rem; top: 50%; width: .9rem; height: .9rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .apl-bsearch input { width: 100%; height: 2.3rem; padding: 0 .8rem 0 2.15rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; color: var(--ink); outline: none; transition: all .15s ease; }
        .apl-bsearch input:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apl-tabs { display: flex; flex-wrap: wrap; gap: .25rem; padding: 0 1rem; border-bottom: 1px solid var(--line); }
        .apl-tab { position: relative; display: inline-flex; align-items: center; gap: .5rem; padding: .65rem .8rem; border: 0; background: transparent; font-size: .76rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: color .15s ease; }
        .apl-tab:hover { color: var(--ink); }
        .apl-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .66rem; font-weight: 700; padding: .08rem .42rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .apl-tab::after { content: ""; position: absolute; left: .5rem; right: .5rem; bottom: -1px; height: 2px; border-radius: 2px; background: var(--ink); transform: scaleX(0); transition: transform .2s ease; }
        .apl-tab.is-on { color: var(--ink); font-weight: 700; }
        .apl-tab.is-on b { background: var(--ink); color: #fff; }
        .apl-tab.is-on::after { transform: scaleX(1); }

        .apl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: .75rem; padding: 1rem; max-height: 34rem; overflow-y: auto; background: var(--soft); }
        .apl-tile { position: relative; text-align: left; padding: .8rem .95rem .8rem 1.15rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; cursor: pointer; overflow: hidden; display: flex; flex-direction: column; gap: .2rem; transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
        .apl-tile::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .apl-tile:hover { transform: translateY(-2px); border-color: var(--c); box-shadow: 0 10px 20px -14px var(--c); }
        .apl-tile .cd { font-size: .78rem; font-weight: 800; color: var(--c); }
        .apl-tile .nm { font-size: .8rem; font-weight: 600; color: var(--ink); line-height: 1.3; }
        .apl-tile .ft { margin-top: .3rem; display: flex; align-items: center; justify-content: space-between; font-size: .64rem; font-weight: 700; color: var(--faint); text-transform: uppercase; letter-spacing: .05em; }
        .apl-tile .go { color: var(--muted); text-transform: none; letter-spacing: 0; opacity: 0; transform: translateX(-4px); transition: all .18s ease; }
        .apl-tile:hover .go { opacity: 1; transform: none; color: var(--c); }
        .apl-grid-empty { grid-column: 1 / -1; padding: 2.5rem 1rem; text-align: center; font-size: .78rem; color: var(--faint); }

        @media (max-width: 640px) { .apl-pick { width: 100%; } .apl-ctrls { width: 100%; } }
        @media (prefers-reduced-motion: reduce) { .apl *, .apl *::before, .apl *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- Masthead + controls --}}
    <div class="apl-mast">
        <div>
            <h1 class="apl-title font-heading">Supplier ledger (AP)</h1>
            <p class="apl-sub">Payables balance, unpaid supplier bills, and chronological statement in foreign currency and OMR</p>
        </div>

        <div class="apl-ctrls">
            <div class="apl-seg">
                <button type="button" wire:click="setTab('ledger')" class="{{ $tab === 'ledger' ? 'is-on' : '' }}">Supplier Ledger</button>
                <button type="button" wire:click="setTab('summary')" class="{{ $tab === 'summary' ? 'is-on' : '' }}">Balance Summary</button>
            </div>
            <div class="apl-pick" @click.outside="open = false">
                <button type="button" class="apl-pick-btn" :class="open ? 'is-open' : ''"
                        @click="open = !open; if (open) $nextTick(() => $refs.supSearch.focus())">
                    <span class="t">
                        @if($selectedSupplier)
                            <span class="apl-mono" style="font-weight: 700">{{ $selectedSupplier->supplier_code }}</span>
                            <span style="color: #475569; margin-left: .25rem">{{ $selectedSupplier->supplier_name }}</span>
                        @else
                            <span class="ph">Select supplier...</span>
                        @endif
                    </span>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="apl-menu" x-show="open" style="display: none;" x-transition.opacity.duration.120ms>
                    <div class="apl-menu-search">
                        <input x-ref="supSearch" x-model="q" type="text" placeholder="Type code, supplier name, or currency...">
                    </div>
                    <div class="apl-menu-list">
                        <template x-for="s in filtered" :key="s.id">
                            <button type="button" class="apl-opt" :style="'--c:' + tone(s.active)" @click="pick(s.id)">
                                <i></i>
                                <span class="nm">
                                    <span class="cd apl-mono" x-text="s.code"></span><span x-text="s.name"></span>
                                </span>
                                <span class="tp" x-text="s.currency"></span>
                            </button>
                        </template>
                        <div class="apl-none" x-show="filtered.length === 0">No matching suppliers found.</div>
                    </div>
                </div>
            </div>

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="apl-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            @if($supplier_id || $branch_filter !== '')
                <button wire:click="clearFilters" type="button" class="apl-ghost" title="Reset filters">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Reset</span>
                </button>
            @endif
        </div>
    </div>

    @if($tab === 'summary' && $balanceSummary)
        @php
            $sumTotals = $balanceSummary['totals'];
            $sumQuery = array_filter(['type' => 'balance-summary', 'branch_filter' => $branch_filter !== '' ? $branch_filter : null]);
        @endphp
        <div class="apl-panel">
            <div class="apl-panel-head">
                <div>
                    <h3 class="font-heading">Supplier balance summary</h3>
                    <p>All suppliers AP total billed, paid, overdue, and closing payable as of {{ $balanceSummary['as_of_date'] }} (OMR)</p>
                </div>
                <div class="apl-pdf-actions">
                    <span class="meta">{{ $sumTotals['supplier_count'] }} suppliers</span>
                    <a href="{{ route('finance.supplier-ledger.pdf', $sumQuery) }}"
                       target="_blank"
                       rel="noopener"
                       class="apl-pdf-btn">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span>View PDF</span>
                    </a>
                    <a href="{{ route('finance.supplier-ledger.pdf', array_merge($sumQuery, ['download' => 1])) }}"
                       class="apl-pdf-btn is-primary">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download PDF</span>
                    </a>
                    <a href="{{ route('finance.supplier-ledger.excel', $sumQuery) }}"
                       class="apl-pdf-btn is-excel">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Export Excel</span>
                    </a>
                </div>
            </div>
            <div class="apl-scroll">
                <table class="apl-table">
                    <thead>
                        <tr><th>Supplier</th><th>Curr</th><th class="r">Bills</th><th class="r">Total Billed (OMR)</th><th class="r">Total Paid (OMR)</th><th class="r">Overdue (OMR)</th><th class="r">Balance (OMR)</th></tr>
                    </thead>
                    <tbody>
                        @forelse($balanceSummary['rows'] as $row)
                            <tr>
                                <td>
                                    <button type="button" wire:click="selectSupplier({{ $row['supplier_id'] }})" style="border:0;background:none;padding:0;font-weight:700;color:var(--ink);cursor:pointer;text-align:left;">{{ $row['supplier_name'] }}</button>
                                    <div class="apl-mono" style="font-size:.68rem;color:var(--faint);">{{ $row['supplier_code'] }}</div>
                                </td>
                                <td class="apl-mono">{{ $row['currency_code'] }}</td>
                                <td class="r num">{{ $row['bill_count'] }}</td>
                                <td class="r num">{{ number_format((float) $row['billed'], 3) }}</td>
                                <td class="r num dr">{{ number_format((float) $row['paid'], 3) }}</td>
                                <td class="r num" style="color: {{ $row['overdue'] > 0 ? '#be123c' : 'var(--muted)' }}">{{ number_format((float) $row['overdue'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $row['balance'], 3) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="apl-empty-row">No posted supplier activity recorded.</td></tr>
                        @endforelse
                    </tbody>
                    @if($balanceSummary['rows']->isNotEmpty())
                        <tfoot>
                            <tr>
                                <td colspan="2" class="cap">Totals</td>
                                <td class="r num">{{ $sumTotals['bill_count'] }}</td>
                                <td class="r num">{{ number_format((float) $sumTotals['billed'], 3) }}</td>
                                <td class="r num dr">{{ number_format((float) $sumTotals['paid'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $sumTotals['overdue'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $sumTotals['balance'], 3) }} OMR</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @elseif(! $selectedSupplier)
        <div class="apl-browse">
            <div class="apl-browse-head">
                <div>
                    <h3 class="font-heading">Open a supplier ledger</h3>
                    <p>Pick a supplier to inspect open bills, foreign vs OMR amounts, and statement activity.</p>
                </div>
                <div class="apl-bsearch">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-model="bq" placeholder="Filter suppliers">
                </div>
            </div>

            <div class="apl-tabs">
                <button type="button" class="apl-tab" :class="bc === '' ? 'is-on' : ''" @click="bc = ''">
                    <span>All</span><b x-text="suppliers.length"></b>
                </button>
                <template x-for="c in currencies" :key="c.name">
                    <button type="button" class="apl-tab" :class="bc === c.name ? 'is-on' : ''" @click="bc = (bc === c.name ? '' : c.name)">
                        <span x-text="c.name"></span><b x-text="c.n"></b>
                    </button>
                </template>
            </div>

            <div class="apl-grid">
                <template x-for="s in browse" :key="s.id">
                    <button type="button" class="apl-tile" :style="'--c:' + tone(s.active)" @click="pick(s.id)">
                        <span class="cd apl-mono" x-text="s.code"></span>
                        <span class="nm" x-text="s.name"></span>
                        <span class="ft">
                            <span x-text="s.currency + (s.country ? ' · ' + s.country : '')"></span>
                            <span class="go">Open ledger &rarr;</span>
                        </span>
                    </button>
                </template>
                <div class="apl-grid-empty" x-show="browse.length === 0">No suppliers match your filter.</div>
            </div>
        </div>
    @else
        @php
            $billCount = $outstandingBills->count();
        @endphp

        {{-- Summary strip --}}
        <div class="apl-sum">
            <div class="apl-card">
                <div class="apl-label">
                    <span>AP ledger balance</span>
                    <span class="apl-pill {{ $selectedSupplier->is_active ? 'is-ok' : 'is-muted' }}">
                        {{ $selectedSupplier->is_active ? 'ACTIVE' : 'INACTIVE' }}
                    </span>
                </div>
                <div class="apl-big {{ $ledgerBalance > 0.0005 ? '' : 'is-good' }}">
                    <span>{{ number_format((float) $ledgerBalance, 3) }}</span><small>OMR</small>
                </div>
                <div class="apl-note">Posted supplier bills minus settled payments</div>
            </div>

            <div class="apl-card">
                <div class="apl-label"><span>Overdue payable</span></div>
                <div class="apl-big {{ $overdueTotal > 0.0005 ? 'is-bad' : 'is-good' }}">
                    <span>{{ number_format((float) $overdueTotal, 3) }}</span><small>OMR</small>
                </div>
                <div class="apl-note">{{ $overdueTotal > 0.0005 ? 'Past due date as of today' : 'No overdue payable balance' }}</div>
            </div>

            <div class="apl-card">
                <div class="apl-label"><span>Outstanding bills</span></div>
                <div class="apl-big">
                    <span>{{ $billCount }}</span><small>{{ \Illuminate\Support\Str::plural('bill', $billCount) }}</small>
                </div>
                <div class="apl-note">Non-void posted bills with open balance</div>
            </div>

            <div class="apl-card">
                <div class="apl-label"><span>Terms &amp; currency</span></div>
                <div class="apl-big" style="font-size: 1.05rem; font-family: inherit">
                    {{ strtoupper((string) ($selectedSupplier->currency_code ?: 'OMR')) }} &middot; {{ $paymentTermsLabel }}
                </div>
                <div class="apl-note">{{ $selectedSupplier->country ?: 'Supplier profile' }}</div>
            </div>
        </div>

        {{-- Outstanding bills --}}
        @php
            $supQueryBase = array_filter(['supplier_id' => $selectedSupplier->supplier_id, 'branch_filter' => $branch_filter !== '' ? $branch_filter : null]);
        @endphp
        <div class="apl-panel">
            <div class="apl-panel-head">
                <div>
                    <h3 class="font-heading">Outstanding bills</h3>
                    <p>Open posted supplier bills with remaining payable balance</p>
                </div>
                <div class="apl-pdf-actions">
                    <span class="meta">{{ $billCount }} {{ \Illuminate\Support\Str::plural('bill', $billCount) }}</span>
                    <div class="apl-sort" role="group" aria-label="Sort direction">
                        <button type="button" wire:click="setSortDirection('desc')" class="{{ $sortDirection !== 'asc' ? 'is-on' : '' }}" title="Newest first">DESC &darr;</button>
                        <button type="button" wire:click="setSortDirection('asc')" class="{{ $sortDirection === 'asc' ? 'is-on' : '' }}" title="Oldest first">ASC &uarr;</button>
                    </div>
                    <a href="{{ route('finance.supplier-ledger.pdf', array_merge($supQueryBase, ['type' => 'bills'])) }}"
                       target="_blank"
                       rel="noopener"
                       class="apl-pdf-btn">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span>View PDF</span>
                    </a>
                    <a href="{{ route('finance.supplier-ledger.pdf', array_merge($supQueryBase, ['type' => 'bills', 'download' => 1])) }}"
                       class="apl-pdf-btn is-primary">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download PDF</span>
                    </a>
                    <a href="{{ route('finance.supplier-ledger.excel', array_merge($supQueryBase, ['type' => 'bills'])) }}"
                       class="apl-pdf-btn is-excel">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Export Excel</span>
                    </a>
                </div>
            </div>

            <div class="apl-scroll">
                <table class="apl-table">
                    <thead>
                        <tr>
                            <th>Bill no</th>
                            <th>Vendor ref</th>
                            <th wire:click="toggleSortDirection" class="apl-th-sort" title="Toggle ASC / DESC">Date {!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</th>
                            <th>Due date</th>
                            <th class="r">Days overdue</th>
                            <th class="r">Foreign balance</th>
                            <th class="r">Total (OMR)</th>
                            <th class="r">Paid (OMR)</th>
                            <th class="r">Balance (OMR)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($outstandingBills as $bill)
                            <tr>
                                <td><span class="apl-ref">{{ $bill['bill_no'] }}</span></td>
                                <td class="apl-mono" style="font-size: .72rem;">{{ $bill['supplier_bill_ref'] ?: '—' }}</td>
                                <td class="date">{{ $bill['bill_date'] }}</td>
                                <td class="date">{{ $bill['due_date'] }}</td>
                                <td class="r">
                                    <span class="apl-late {{ $bill['days_overdue'] > 0 ? 'is-late' : 'is-ok' }}">{{ $bill['days_overdue'] }}</span>
                                </td>
                                <td class="r num">
                                    {{ $bill['currency_code'] }} {{ number_format($bill['foreign_balance'], 3) }}
                                    @if($bill['currency_code'] !== 'OMR')
                                        <span class="fx-sub">of {{ number_format($bill['foreign_amount'], 3) }} @ {{ number_format($bill['exchange_rate'], 6) }}</span>
                                    @endif
                                </td>
                                <td class="r num">{{ number_format($bill['base_amount'], 3) }}</td>
                                <td class="r num dr">{{ number_format($bill['paid_amount'], 3) }}</td>
                                <td class="r num strong">{{ number_format($bill['balance'], 3) }}</td>
                                <td>
                                    <span class="apl-tag {{ $bill['status'] === 'PARTIALLY_PAID' ? 'is-amber' : 'is-sky' }}">
                                        {{ str_replace('_', ' ', $bill['status']) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="apl-empty-row">No outstanding bills for this supplier.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Account statement --}}
        <div class="apl-panel">
            <div class="apl-panel-head">
                <div>
                    <h3 class="font-heading">Account statement</h3>
                    <p>Chronological supplier bills and posted payments with foreign currency and OMR equivalent columns</p>
                </div>
                <div class="apl-pdf-actions">
                    <span class="meta mono">Closing: {{ number_format((float) $statement['closing_balance'], 3) }} OMR</span>
                    <div class="apl-sort" role="group" aria-label="Sort direction">
                        <button type="button" wire:click="setSortDirection('desc')" class="{{ $sortDirection !== 'asc' ? 'is-on' : '' }}" title="Newest first">DESC &darr;</button>
                        <button type="button" wire:click="setSortDirection('asc')" class="{{ $sortDirection === 'asc' ? 'is-on' : '' }}" title="Oldest first">ASC &uarr;</button>
                    </div>
                    <a href="{{ route('finance.supplier-ledger.pdf', array_merge($supQueryBase, ['type' => 'statement'])) }}"
                       target="_blank"
                       rel="noopener"
                       class="apl-pdf-btn">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span>View PDF</span>
                    </a>
                    <a href="{{ route('finance.supplier-ledger.pdf', array_merge($supQueryBase, ['type' => 'statement', 'download' => 1])) }}"
                       class="apl-pdf-btn is-primary">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download PDF</span>
                    </a>
                    <a href="{{ route('finance.supplier-ledger.excel', array_merge($supQueryBase, ['type' => 'statement'])) }}"
                       class="apl-pdf-btn is-excel">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Export Excel</span>
                    </a>
                </div>
            </div>

            <div class="apl-scroll">
                <table class="apl-table">
                    <thead>
                        <tr>
                            <th wire:click="toggleSortDirection" class="apl-th-sort" title="Toggle ASC / DESC">Date {!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</th>
                            <th>Type</th>
                            <th>Reference</th>
                            <th>Description</th>
                            <th>Branch</th>
                            <th class="r">Foreign amount</th>
                            <th class="r">Debit (OMR)</th>
                            <th class="r">Credit (OMR)</th>
                            <th class="r">Running balance (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($statement['rows'] as $row)
                            <tr>
                                <td class="date">{{ $row['date'] }}</td>
                                <td>
                                    <span class="apl-tag {{ $row['type'] === 'BILL' ? 'is-sky' : 'is-green' }}">{{ $row['type'] }}</span>
                                </td>
                                <td><span class="apl-ref">{{ $row['reference'] }}</span></td>
                                <td>{{ $row['description'] }}</td>
                                <td style="color: var(--muted)">{{ $row['branch_name'] }}</td>
                                <td class="r num">
                                    {{ $row['currency_code'] }} {{ number_format($row['foreign_amount'], 3) }}
                                    @if($row['currency_code'] !== 'OMR')
                                        <span class="fx-sub">@ {{ number_format($row['exchange_rate'], 6) }}</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if($row['debit'] > 0)
                                        <span class="num dr">{{ number_format($row['debit'], 3) }}</span>
                                    @else
                                        <span class="dash">&mdash;</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if($row['credit'] > 0)
                                        <span class="num">{{ number_format($row['credit'], 3) }}</span>
                                    @else
                                        <span class="dash">&mdash;</span>
                                    @endif
                                </td>
                                <td class="r num strong">{{ number_format($row['running_balance'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="apl-empty-row">No posted bills or payments found for this supplier.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($statement['rows']->isNotEmpty())
                        <tfoot>
                            <tr>
                                <td colspan="6" class="cap">Totals / Closing balance</td>
                                <td class="r num dr">{{ number_format((float) $statement['total_debit'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $statement['total_credit'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $statement['closing_balance'], 3) }} OMR</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif
</div>
