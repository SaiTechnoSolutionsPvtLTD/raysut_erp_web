@php
    $customerOptions = $customers->map(fn ($c) => [
        'id'      => $c->customer_id,
        'code'    => (string) ($c->customer_code ?? ''),
        'name'    => (string) $c->customer_name,
        'segment' => (string) ($c->customer_segment ?? $c->customer_type ?? ''),
        'status'  => strtoupper((string) ($c->credit_status ?? 'ACTIVE')),
    ])->values();
@endphp

<div class="arl"
     x-data="{
        open: false, q: '', bq: '', bs: '',
        customers: @js($customerOptions),
        colors: { ACTIVE: '#059669', ON_HOLD: '#e11d48', HOLD: '#e11d48', BLOCKED: '#e11d48', SUSPENDED: '#d97706' },
        tone(s) { return this.colors[(s || '').toUpperCase()] || '#475569' },
        get filtered() {
            const s = this.q.trim().toLowerCase();
            if (!s) return this.customers;
            return this.customers.filter(c => c.code.toLowerCase().includes(s) || c.name.toLowerCase().includes(s) || c.segment.toLowerCase().includes(s));
        },
        get segments() {
            const m = {};
            this.customers.forEach(c => { if (c.segment) { m[c.segment] = (m[c.segment] || 0) + 1; } });
            return Object.keys(m).map(k => ({ name: k, n: m[k] }));
        },
        get browse() {
            const s = this.bq.trim().toLowerCase();
            return this.customers.filter(c => (!this.bs || c.segment === this.bs) && (!s || c.code.toLowerCase().includes(s) || c.name.toLowerCase().includes(s)));
        },
        pick(id) { this.open = false; this.q = ''; $wire.selectCustomer(id); }
     }"
     @keydown.escape.window="open = false">

    <style>
        .arl { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .arl *, .arl *::before, .arl *::after { box-sizing: border-box; }
        .arl button, .arl input, .arl select { font-family: inherit; }
        .arl svg { display: block; }
        .arl-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        @keyframes arl-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        /* ---------- Masthead + controls ---------- */
        .arl-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .arl-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .arl-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .arl-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .arl-pick { position: relative; width: 18rem; }
        .arl-pick-btn { width: 100%; height: 2.4rem; padding: 0 .85rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .arl-pick-btn:hover { background: #fff; }
        .arl-pick-btn.is-open { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .arl-pick-btn .t { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .arl-pick-btn .ph { color: var(--faint); }
        .arl-pick-btn svg { width: .9rem; height: .9rem; color: var(--faint); flex: none; transition: transform .2s ease; }
        .arl-pick-btn.is-open svg { transform: rotate(180deg); }

        .arl-menu { position: absolute; left: 0; top: calc(100% + .4rem); width: 24rem; max-width: calc(100vw - 2rem); z-index: 40; background: #fff; border: 1px solid var(--line); border-radius: .8rem; box-shadow: 0 20px 40px -12px rgba(15,23,42,.3); overflow: hidden; }
        .arl-menu-search { padding: .5rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .arl-menu-search input { width: 100%; height: 2.1rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .75rem; color: var(--ink); outline: none; }
        .arl-menu-search input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .arl-menu-list { max-height: 16rem; overflow-y: auto; }
        .arl-opt { width: 100%; display: flex; align-items: center; gap: .6rem; padding: .55rem .8rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: .75rem; cursor: pointer; transition: background-color .12s ease; }
        .arl-opt:hover { background: var(--soft); }
        .arl-opt i { flex: none; width: .5rem; height: .5rem; border-radius: 50%; background: var(--c); }
        .arl-opt .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #334155; }
        .arl-opt .cd { font-weight: 700; color: var(--ink); margin-right: .35rem; }
        .arl-opt .tp { flex: none; font-size: .6rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); }
        .arl-none { padding: 1rem; text-align: center; font-size: .75rem; color: var(--faint); }

        .arl-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .arl-sel:hover { background: #fff; }
        .arl-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .arl-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .arl-ghost:hover { color: var(--red); border-color: var(--red); }
        .arl-ghost svg { width: .75rem; height: .75rem; }

        /* ---------- Summary strip ---------- */
        .arl-sum { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 1rem; animation: arl-rise .4s ease both; }
        @media (max-width: 1280px) { .arl-sum { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 860px) { .arl-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .arl-sum { grid-template-columns: 1fr; } }
        .arl-card { position: relative; background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; overflow: hidden; }
        .arl-label { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .arl-big { margin-top: .5rem; display: flex; align-items: baseline; gap: .4rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; letter-spacing: -.01em; }
        .arl-big small { font-family: inherit; font-size: .65rem; font-weight: 700; color: var(--faint); }
        .arl-big.is-good { color: #047857; }
        .arl-big.is-bad { color: #be123c; }
        .arl-note { margin-top: .35rem; font-size: .7rem; color: var(--faint); font-weight: 500; }
        .arl-note b { font-weight: 700; }
        .arl-note .bad { color: #e11d48; font-weight: 700; }
        .arl-track { margin-top: .65rem; height: 4px; border-radius: 4px; background: #f1f5f9; overflow: hidden; }
        .arl-track i { display: block; height: 100%; border-radius: 4px; background: #2563eb; }
        .arl-track i.is-high { background: #e11d48; }

        .arl-pill { font-size: .6rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .arl-pill.is-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .arl-pill.is-hold { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .arl-cust-name { margin-top: .15rem; font-size: .8rem; font-weight: 600; color: #475569; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        /* ---------- Panels + tables ---------- */
        .arl-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: arl-rise .45s ease both .06s; }
        .arl-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .arl-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .arl-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .arl-panel-head .meta { font-size: .72rem; color: var(--muted); font-weight: 600; }
        .arl-panel-head .meta.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; color: var(--ink); }
        .arl-pdf-actions { display: inline-flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
        .arl-pdf-btn { display: inline-flex; align-items: center; gap: .3rem; height: 1.95rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .72rem; font-weight: 600; color: var(--ink); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .arl-pdf-btn:hover { color: var(--red); border-color: var(--red); background: var(--soft); }
        .arl-pdf-btn.is-primary { background: var(--red); border-color: var(--red); color: #fff; }
        .arl-pdf-btn.is-primary:hover { filter: brightness(.93); color: #fff; }
        .arl-pdf-btn svg { width: .8rem; height: .8rem; }
        .arl-sort { display: inline-flex; padding: .14rem; gap: .12rem; background: #f1f5f9; border: 1px solid var(--line); border-radius: .5rem; }
        .arl-sort button { height: 1.65rem; padding: 0 .55rem; border: 0; border-radius: .38rem; background: transparent; font-size: .68rem; font-weight: 700; color: var(--muted); cursor: pointer; }
        .arl-sort button.is-on { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgba(15,23,42,.08); }
        .arl-th-sort { cursor: pointer; user-select: none; }
        .arl-th-sort:hover { color: var(--ink); }
        .arl-scroll { overflow-x: auto; }
        .arl-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .arl-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .arl-table td { padding: .7rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .arl-table .r { text-align: right; }
        .arl-table tbody tr { transition: background-color .12s ease; }
        .arl-table tbody tr:hover { background: var(--soft); }
        .arl-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .arl-table .num.cr { color: #047857; }
        .arl-table .num.strong { font-weight: 800; }
        .arl-table .dash { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #cbd5e1; }
        .arl-table .date { white-space: nowrap; color: var(--muted); }
        .arl-table tfoot td { border-bottom: 0; padding: .75rem 1rem; background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .arl-table tfoot .cap { text-align: right; font-size: .64rem; font-weight: 800; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .arl-empty-row { padding: 2rem 1rem !important; text-align: center; color: var(--faint) !important; }
        .arl-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; white-space: nowrap; }
        .arl-tag { display: inline-block; font-size: .6rem; font-weight: 800; padding: .14rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .arl-tag.is-sky { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
        .arl-tag.is-green { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .arl-tag.is-amber { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .arl-late { display: inline-block; min-width: 2rem; text-align: center; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .72rem; font-weight: 800; padding: .1rem .45rem; border-radius: .4rem; }
        .arl-late.is-late { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .arl-late.is-ok { background: #f1f5f9; color: var(--muted); border: 1px solid var(--line); }

        /* ---------- Browse (default state) ---------- */
        .arl-browse { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: arl-rise .45s ease both; }
        .arl-browse-head { padding: 1.1rem 1.25rem .9rem; display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; }
        .arl-browse-head h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .arl-browse-head p { margin: .25rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .arl-bsearch { position: relative; width: 16rem; max-width: 100%; }
        .arl-bsearch svg { position: absolute; left: .75rem; top: 50%; width: .9rem; height: .9rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .arl-bsearch input { width: 100%; height: 2.3rem; padding: 0 .8rem 0 2.15rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; color: var(--ink); outline: none; transition: all .15s ease; }
        .arl-bsearch input:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .arl-tabs { display: flex; flex-wrap: wrap; gap: .25rem; padding: 0 1rem; border-bottom: 1px solid var(--line); }
        .arl-tab { position: relative; display: inline-flex; align-items: center; gap: .5rem; padding: .65rem .8rem; border: 0; background: transparent; font-size: .76rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: color .15s ease; }
        .arl-tab:hover { color: var(--ink); }
        .arl-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .66rem; font-weight: 700; padding: .08rem .42rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .arl-tab::after { content: ""; position: absolute; left: .5rem; right: .5rem; bottom: -1px; height: 2px; border-radius: 2px; background: var(--ink); transform: scaleX(0); transition: transform .2s ease; }
        .arl-tab.is-on { color: var(--ink); font-weight: 700; }
        .arl-tab.is-on b { background: var(--ink); color: #fff; }
        .arl-tab.is-on::after { transform: scaleX(1); }

        .arl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: .75rem; padding: 1rem; max-height: 34rem; overflow-y: auto; background: var(--soft); }
        .arl-tile { position: relative; text-align: left; padding: .8rem .95rem .8rem 1.15rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; cursor: pointer; overflow: hidden; display: flex; flex-direction: column; gap: .2rem; transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
        .arl-tile::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .arl-tile:hover { transform: translateY(-2px); border-color: var(--c); box-shadow: 0 10px 20px -14px var(--c); }
        .arl-tile .cd { font-size: .78rem; font-weight: 800; color: var(--c); }
        .arl-tile .nm { font-size: .8rem; font-weight: 600; color: var(--ink); line-height: 1.3; }
        .arl-tile .ft { margin-top: .3rem; display: flex; align-items: center; justify-content: space-between; font-size: .64rem; font-weight: 700; color: var(--faint); text-transform: uppercase; letter-spacing: .05em; }
        .arl-tile .go { color: var(--muted); text-transform: none; letter-spacing: 0; opacity: 0; transform: translateX(-4px); transition: all .18s ease; }
        .arl-tile:hover .go { opacity: 1; transform: none; color: var(--c); }
        .arl-grid-empty { grid-column: 1 / -1; padding: 2.5rem 1rem; text-align: center; font-size: .78rem; color: var(--faint); }

        @media (max-width: 640px) { .arl-pick { width: 100%; } .arl-ctrls { width: 100%; } }
        @media (prefers-reduced-motion: reduce) { .arl *, .arl *::before, .arl *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead + controls ============ --}}
    <div class="arl-mast">
        <div>
            <h1 class="arl-title font-heading">Customer ledger (AR)</h1>
            <p class="arl-sub">Receivables balance, credit exposure, outstanding invoices, and statement in OMR</p>
        </div>

        <div class="arl-ctrls">
            {{-- Searchable customer picker --}}
            <div class="arl-pick" @click.outside="open = false">
                <button type="button" class="arl-pick-btn" :class="open ? 'is-open' : ''"
                        @click="open = !open; if (open) $nextTick(() => $refs.custSearch.focus())">
                    <span class="t">
                        @if($selectedCustomer)
                            <span class="arl-mono" style="font-weight: 700">{{ $selectedCustomer->customer_code }}</span>
                            <span style="color: #475569; margin-left: .25rem">{{ $selectedCustomer->customer_name }}</span>
                        @else
                            <span class="ph">Select customer...</span>
                        @endif
                    </span>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="arl-menu" x-show="open" style="display: none;" x-transition.opacity.duration.120ms>
                    <div class="arl-menu-search">
                        <input x-ref="custSearch" x-model="q" type="text" placeholder="Type code or customer name...">
                    </div>
                    <div class="arl-menu-list">
                        <template x-for="c in filtered" :key="c.id">
                            <button type="button" class="arl-opt" :style="'--c:' + tone(c.status)" @click="pick(c.id)">
                                <i></i>
                                <span class="nm">
                                    <span class="cd arl-mono" x-text="c.code"></span><span x-text="c.name"></span>
                                </span>
                                <span class="tp" x-text="c.segment"></span>
                            </button>
                        </template>
                        <div class="arl-none" x-show="filtered.length === 0">No matching customers found.</div>
                    </div>
                </div>
            </div>

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="arl-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            @if($customer_id || $branch_filter !== '')
                <button wire:click="clearFilters" type="button" class="arl-ghost" title="Reset filters">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Reset</span>
                </button>
            @endif
        </div>
    </div>

    @if(! $selectedCustomer)
        {{-- ============ Default state: customer browser ============ --}}
        <div class="arl-browse">
            <div class="arl-browse-head">
                <div>
                    <h3 class="font-heading">Open a customer ledger</h3>
                    <p>Pick a customer to view credit terms, unpaid invoices, and the chronological statement.</p>
                </div>
                <div class="arl-bsearch">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-model="bq" placeholder="Filter customers">
                </div>
            </div>

            <div class="arl-tabs">
                <button type="button" class="arl-tab" :class="bs === '' ? 'is-on' : ''" @click="bs = ''">
                    <span>All</span><b x-text="customers.length"></b>
                </button>
                <template x-for="s in segments" :key="s.name">
                    <button type="button" class="arl-tab" :class="bs === s.name ? 'is-on' : ''" @click="bs = (bs === s.name ? '' : s.name)">
                        <span x-text="s.name"></span><b x-text="s.n"></b>
                    </button>
                </template>
            </div>

            <div class="arl-grid">
                <template x-for="c in browse" :key="c.id">
                    <button type="button" class="arl-tile" :style="'--c:' + tone(c.status)" @click="pick(c.id)">
                        <span class="cd arl-mono" x-text="c.code"></span>
                        <span class="nm" x-text="c.name"></span>
                        <span class="ft">
                            <span x-text="c.segment || c.status"></span>
                            <span class="go">Open ledger &rarr;</span>
                        </span>
                    </button>
                </template>
                <div class="arl-grid-empty" x-show="browse.length === 0">No customers match your filter.</div>
            </div>
        </div>
    @else
        @php
            $limit       = (float) $creditSummary['credit_limit'];
            $outstanding = (float) $creditSummary['outstanding'];
            $usedPct     = $limit > 0 ? min(100, round(($outstanding / $limit) * 100)) : 0;
            $custStatus  = strtoupper((string) ($selectedCustomer->credit_status ?? 'ACTIVE'));
            $invCount    = $outstandingInvoices->count();
        @endphp

        {{-- ============ Summary strip ============ --}}
        <div class="arl-sum">
            <div class="arl-card">
                <div class="arl-label">
                    <span>AR ledger balance</span>
                    @if($creditSummary['on_hold'])
                        <span class="arl-pill is-hold">On hold</span>
                    @else
                        <span class="arl-pill is-ok">{{ $custStatus }}</span>
                    @endif
                </div>
                <div class="arl-big">
                    <span>{{ number_format((float) $ledgerBalance, 3) }}</span><small>OMR</small>
                </div>
                <div class="arl-note">Posted invoices minus payments</div>
            </div>

            <div class="arl-card">
                <div class="arl-label"><span>Credit limit</span></div>
                <div class="arl-big">
                    <span>{{ number_format($limit, 3) }}</span><small>OMR</small>
                </div>
                <div class="arl-track"><i class="{{ $usedPct >= 90 ? 'is-high' : '' }}" style="width: {{ $usedPct }}%"></i></div>
                <div class="arl-note">{{ $usedPct }}% used &middot; {{ $selectedCustomer->customer_segment ?? $selectedCustomer->customer_type ?? 'Customer' }}</div>
            </div>

            <div class="arl-card">
                <div class="arl-label"><span>Outstanding exposure</span></div>
                <div class="arl-big {{ $creditSummary['overdue'] ? 'is-bad' : '' }}">
                    <span>{{ number_format($outstanding, 3) }}</span><small>OMR</small>
                </div>
                <div class="arl-note">Invoices + open uninvoiced orders</div>
            </div>

            <div class="arl-card">
                <div class="arl-label"><span>Available credit</span></div>
                <div class="arl-big is-good">
                    <span>{{ number_format((float) $creditSummary['available'], 3) }}</span><small>OMR</small>
                </div>
                <div class="arl-note">
                    @if($creditSummary['overdue'])
                        <span class="bad">Overdue invoices present</span>
                    @else
                        Within credit allowance
                    @endif
                </div>
            </div>

            <div class="arl-card">
                <div class="arl-label"><span>Payment terms</span></div>
                <div class="arl-big" style="font-size: 1.05rem; font-family: inherit">{{ $paymentTermsLabel }}</div>
                <div class="arl-note">{{ $creditSummary['on_hold'] ? 'Credit hold active' : 'No credit hold' }}</div>
            </div>
        </div>

        @php
            $pdfQuery = array_filter([
                'customer_id' => $selectedCustomer->customer_id,
                'branch_id'   => $branch_filter !== '' ? $branch_filter : null,
            ], fn ($v) => $v !== null && $v !== '');
        @endphp

        {{-- ============ Outstanding invoices ============ --}}
        <div class="arl-panel">
            <div class="arl-panel-head">
                <div>
                    <h3 class="font-heading">Outstanding invoices</h3>
                    <p>Unpaid posted invoices with remaining balance &gt; 0</p>
                </div>
                <div class="arl-pdf-actions">
                    <span class="meta">{{ $invCount }} {{ \Illuminate\Support\Str::plural('invoice', $invCount) }}</span>
                    <div class="arl-sort" role="group" aria-label="Sort direction">
                        <button type="button" wire:click="setSortDirection('desc')" class="{{ $sortDirection !== 'asc' ? 'is-on' : '' }}" title="Newest first">DESC &darr;</button>
                        <button type="button" wire:click="setSortDirection('asc')" class="{{ $sortDirection === 'asc' ? 'is-on' : '' }}" title="Oldest first">ASC &uarr;</button>
                    </div>
                    <a href="{{ route('finance.customer-ledger.invoices-pdf', $pdfQuery) }}"
                       target="_blank"
                       rel="noopener"
                       class="arl-pdf-btn">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span>View PDF</span>
                    </a>
                    <a href="{{ route('finance.customer-ledger.invoices-pdf', array_merge($pdfQuery, ['download' => 1])) }}"
                       class="arl-pdf-btn is-primary">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download PDF</span>
                    </a>
                </div>
            </div>

            <div class="arl-scroll">
                <table class="arl-table">
                    <thead>
                        <tr>
                            <th>Invoice no</th>
                            <th wire:click="toggleSortDirection" class="arl-th-sort" title="Toggle ASC / DESC">Date {!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</th>
                            <th>Due date</th>
                            <th class="r">Days overdue</th>
                            <th class="r">Total</th>
                            <th class="r">Paid</th>
                            <th class="r">Credited</th>
                            <th class="r">Balance</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($outstandingInvoices as $inv)
                            <tr>
                                <td><span class="arl-ref">{{ $inv['invoice_no'] }}</span></td>
                                <td class="date">{{ $inv['invoice_date'] }}</td>
                                <td class="date">{{ $inv['due_date'] }}</td>
                                <td class="r">
                                    <span class="arl-late {{ $inv['days_overdue'] > 0 ? 'is-late' : 'is-ok' }}">{{ $inv['days_overdue'] }}</span>
                                </td>
                                <td class="r num">{{ number_format($inv['grand_total'], 3) }}</td>
                                <td class="r num cr">{{ number_format($inv['amount_paid'], 3) }}</td>
                                <td class="r num">{{ number_format((float) ($inv['credited_amount'] ?? 0), 3) }}</td>
                                <td class="r num strong">{{ number_format($inv['balance'], 3) }}</td>
                                <td>
                                    <span class="arl-tag {{ $inv['status'] === 'PARTIALLY_PAID' ? 'is-amber' : 'is-sky' }}">
                                        {{ str_replace('_', ' ', $inv['status']) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="arl-empty-row">No outstanding invoices for this customer.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ============ Account statement ============ --}}
        <div class="arl-panel">
            <div class="arl-panel-head">
                <div>
                    <h3 class="font-heading">Account statement</h3>
                    <p>Chronological invoices and customer payments with running receivable balance</p>
                </div>
                <div class="arl-pdf-actions">
                    <span class="meta mono">Closing: {{ number_format((float) $statement['closing_balance'], 3) }} OMR</span>
                    <div class="arl-sort" role="group" aria-label="Sort direction">
                        <button type="button" wire:click="setSortDirection('desc')" class="{{ $sortDirection !== 'asc' ? 'is-on' : '' }}" title="Newest first">DESC &darr;</button>
                        <button type="button" wire:click="setSortDirection('asc')" class="{{ $sortDirection === 'asc' ? 'is-on' : '' }}" title="Oldest first">ASC &uarr;</button>
                    </div>
                    <a href="{{ route('finance.customer-ledger.statement-pdf', $pdfQuery) }}"
                       target="_blank"
                       rel="noopener"
                       class="arl-pdf-btn">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span>View PDF</span>
                    </a>
                    <a href="{{ route('finance.customer-ledger.statement-pdf', array_merge($pdfQuery, ['download' => 1])) }}"
                       class="arl-pdf-btn is-primary">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download PDF</span>
                    </a>
                </div>
            </div>

            <div class="arl-scroll">
                <table class="arl-table">
                    <thead>
                        <tr>
                            <th wire:click="toggleSortDirection" class="arl-th-sort" title="Toggle ASC / DESC">Date {!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</th>
                            <th>Type</th>
                            <th>Reference</th>
                            <th>Description</th>
                            <th>Branch</th>
                            <th class="r">Debit (OMR)</th>
                            <th class="r">Credit (OMR)</th>
                            <th class="r">Running balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($statement['rows'] as $row)
                            <tr>
                                <td class="date">{{ $row['date'] }}</td>
                                <td>
                                    @php
                                        $rawType = strtoupper((string) ($row['type'] ?? ''));
                                        $typeLabel = $row['type_label'] ?? match ($rawType) {
                                            'RECEIPT', 'PAYMENT' => 'Receipt',
                                            'CREDIT_NOTE' => 'Credit Note',
                                            'INVOICE' => 'Invoice',
                                            default => $row['type'],
                                        };
                                        $tagClass = match ($rawType) {
                                            'INVOICE' => 'is-sky',
                                            'CREDIT_NOTE' => 'is-amber',
                                            default => 'is-green',
                                        };
                                    @endphp
                                    <span class="arl-tag {{ $tagClass }}">{{ $typeLabel }}</span>
                                </td>
                                <td><span class="arl-ref">{{ $row['reference'] }}</span></td>
                                <td>{{ $row['description'] }}</td>
                                <td style="color: var(--muted)">{{ $row['branch_name'] }}</td>
                                <td class="r">
                                    @if($row['debit'] > 0)
                                        <span class="num">{{ number_format($row['debit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if($row['credit'] > 0)
                                        <span class="num cr">{{ number_format($row['credit'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r num strong">{{ number_format($row['running_balance'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="arl-empty-row">No invoices or payments recorded for this customer.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if(count($statement['rows']) > 0)
                        <tfoot>
                            <tr>
                                <td colspan="5" class="cap">Statement totals</td>
                                <td class="r num">{{ number_format((float) $statement['total_debit'], 3) }}</td>
                                <td class="r num cr">{{ number_format((float) $statement['total_credit'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $statement['closing_balance'], 3) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif
</div>