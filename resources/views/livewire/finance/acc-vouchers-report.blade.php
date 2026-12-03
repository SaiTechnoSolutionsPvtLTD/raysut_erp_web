@php
    $items = $vouchers
        ? collect(method_exists($vouchers, 'items') ? $vouchers->items() : $vouchers)
        : collect();

    $totalCount  = $vouchers && method_exists($vouchers, 'total') ? $vouchers->total() : $items->count();
    $pageDebit   = (float) $items->sum(fn ($v) => $v->lines->sum('debit'));
    $pageCredit  = (float) $items->sum(fn ($v) => $v->lines->sum('credit'));
    $pageBalanced = abs($pageDebit - $pageCredit) < 0.0005;
    $statusCounts = $items->countBy('status');
    $statusTotal  = max($items->count(), 1);

    $advActive = collect([$voucher_type ?? null, $account_id ?? null, $created_by ?? null])
        ->filter(fn ($v) => $v !== null && $v !== '')
        ->count();

    $printQuery = array_filter([
        'date_from' => $filters['date_from'],
        'date_to' => $filters['date_to'],
        'voucher_type' => $voucher_type ?: null,
        'status' => $status_filter ?: null,
        'account_id' => $account_id ?: null,
        'created_by' => $created_by ?: null,
        'search' => $search ?: null,
    ], fn ($v) => $v !== null && $v !== '');

    $statusChips = [
        ''         => 'All',
        'POSTED'   => 'Posted',
        'DRAFT'    => 'Draft',
        'REVERSED' => 'Reversed',
    ];
@endphp

<div class="av"
     x-data="{
        adv: {{ $advActive > 0 ? 'true' : 'false' }},
        fmt(d) {
            const p = n => String(n).padStart(2, '0');
            return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
        },
        range(k) {
            const t = new Date();
            let a = new Date(t);
            if (k === 'month') { a = new Date(t.getFullYear(), t.getMonth(), 1); }
            else if (k === '30') { a.setDate(t.getDate() - 29); }
            else if (k === 'year') { a = new Date(t.getFullYear(), 0, 1); }
            $wire.set('date_from', this.fmt(a), false);
            $wire.set('date_to', this.fmt(t));
        }
     }">

    <style>
        [x-cloak] { display: none !important; }
        .av { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .av *, .av *::before, .av *::after { box-sizing: border-box; }
        .av button, .av input, .av select { font-family: inherit; }
        .av svg { display: block; }
        .av-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @keyframes av-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        /* ---------- Masthead ---------- */
        .av-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .av-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .av-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; max-width: 44rem; }
        .av-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .av-ghost { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 .9rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .av-ghost:hover { color: var(--red); border-color: var(--red); }
        .av-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1.05rem; border: 0; border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .av-btn:hover { filter: brightness(.93); }
        .av-btn:active { transform: scale(.97); }
        .av-btn:disabled { opacity: .6; cursor: not-allowed; }
        .av-btn-excel { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1.05rem; border: 0; border-radius: .6rem; background: #047857; font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .av-btn-excel:hover { filter: brightness(.93); }
        .av-btn svg, .av-btn-excel svg, .av-ghost svg { width: .9rem; height: .9rem; flex: none; }

        /* ---------- KPI strip ---------- */
        .av-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; animation: av-rise .4s ease both; }
        @media (max-width: 1024px) { .av-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .av-kpis { grid-template-columns: 1fr; } }
        .av-kpi { position: relative; background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; overflow: hidden; }
        .av-kpi::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--k, var(--line)); }
        .av-klabel { font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .av-kval { margin-top: .45rem; display: flex; align-items: baseline; gap: .4rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; letter-spacing: -.01em; }
        .av-kval small { font-family: inherit; font-size: .65rem; font-weight: 700; color: var(--faint); }
        .av-knote { margin-top: .3rem; font-size: .68rem; color: var(--faint); font-weight: 500; }
        .av-mix { display: flex; height: .5rem; margin-top: .75rem; border-radius: 999px; overflow: hidden; background: #f1f5f9; }
        .av-mix i { display: block; height: 100%; }
        .av-legend { display: flex; flex-wrap: wrap; gap: .25rem .8rem; margin-top: .55rem; font-size: .66rem; font-weight: 600; color: var(--muted); }
        .av-legend span { display: inline-flex; align-items: center; gap: .3rem; }
        .av-legend i { width: .5rem; height: .5rem; border-radius: 50%; display: inline-block; }

        /* ---------- Filters ---------- */
        .av-filters { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; display: flex; flex-direction: column; gap: .85rem; animation: av-rise .42s ease both .03s; }
        .av-frow { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .75rem; }
        .av-f { display: flex; flex-direction: column; gap: .3rem; min-width: 0; }
        .av-f.grow { flex: 1 1 16rem; }
        .av-flabel { font-size: .62rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); }
        .av-inp, .av-sel { width: 100%; height: 2.4rem; padding: 0 .75rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .av-inp:hover, .av-sel:hover { background: #fff; }
        .av-inp:focus, .av-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .av-inp::placeholder { color: var(--faint); }
        .av-search { position: relative; }
        .av-search svg { position: absolute; left: .75rem; top: 50%; width: .9rem; height: .9rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .av-search .av-inp { padding-left: 2.15rem; }

        .av-seg { display: inline-flex; padding: .2rem; gap: .15rem; background: #f1f5f9; border: 1px solid var(--line); border-radius: .7rem; }
        .av-seg button { height: 1.9rem; padding: 0 .75rem; border: 0; border-radius: .5rem; background: transparent; font-size: .72rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; display: inline-flex; align-items: center; gap: .35rem; }
        .av-seg button:hover { color: var(--ink); }
        .av-seg button.is-on { background: #fff; color: var(--red); box-shadow: 0 1px 3px rgba(15,23,42,.12); }
        .av-seg button i { width: .45rem; height: .45rem; border-radius: 50%; display: inline-block; }

        .av-chips { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
        .av-chip { height: 1.8rem; padding: 0 .7rem; border: 1px dashed #cbd5e1; border-radius: 999px; background: #fff; font-size: .7rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .av-chip:hover { color: var(--red); border-color: var(--red); border-style: solid; }
        .av-more { margin-left: auto; display: inline-flex; align-items: center; gap: .4rem; height: 1.8rem; padding: 0 .75rem; border: 1px solid var(--line); border-radius: 999px; background: var(--soft); font-size: .7rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .av-more:hover { color: var(--red); border-color: var(--red); }
        .av-more svg { width: .8rem; height: .8rem; transition: transform .2s ease; }
        .av-more.is-open svg { transform: rotate(180deg); }
        .av-count { min-width: 1.1rem; height: 1.1rem; padding: 0 .3rem; border-radius: 999px; background: var(--red); color: #fff; font-size: .62rem; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; }
        .av-adv { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: .75rem; padding-top: .85rem; border-top: 1px dashed var(--line); }

        /* ---------- List toolbar ---------- */
        .av-listbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; }
        .av-listbar h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .av-listbar p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .av-tgl { display: inline-flex; gap: .35rem; }
        .av-tgl button { height: 2rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .55rem; background: #fff; font-size: .7rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .av-tgl button:hover { color: var(--red); border-color: var(--red); }

        .av-list { display: flex; flex-direction: column; gap: .9rem; transition: opacity .15s ease; }
        .av-list.av-busy { opacity: .5; pointer-events: none; }

        .av-err { display: flex; align-items: center; gap: .6rem; padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 600; }
        .av-err svg { width: 1.1rem; height: 1.1rem; flex: none; }

        /* ---------- Voucher card ---------- */
        .av-voucher { --st: #94a3b8; position: relative; background: #fff; border: 1px solid var(--line); border-left: 4px solid var(--st); border-radius: .9rem; overflow: hidden; animation: av-rise .4s ease both; }
        .av-voucher.st-posted { --st: #10b981; }
        .av-voucher.st-draft { --st: #f59e0b; }
        .av-voucher.st-reversed { --st: #e11d48; }
        .av-vhead { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1rem; padding: .85rem 1.1rem; cursor: pointer; transition: background-color .15s ease; }
        .av-vhead:hover { background: var(--soft); }
        .av-chev { flex: none; width: 1.9rem; height: 1.9rem; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--line); border-radius: .5rem; background: #fff; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .av-chev:hover { color: var(--red); border-color: var(--red); }
        .av-chev svg { width: 1rem; height: 1rem; transition: transform .2s ease; }
        .av-chev.is-open svg { transform: rotate(90deg); }
        .av-vmain { flex: 1 1 18rem; min-width: 0; }
        .av-vline1 { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem .6rem; }
        .av-link { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; color: var(--red); text-decoration: none; font-size: .88rem; }
        .av-link:hover { text-decoration: underline; }
        .av-date { font-size: .72rem; font-weight: 600; color: var(--muted); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .av-badge { display: inline-flex; align-items: center; gap: .3rem; padding: .14rem .5rem; border-radius: .35rem; font-size: .6rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; border: 1px solid var(--line); background: #fff; color: #475569; }
        .av-badge.posted { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .av-badge.reversed { background: #fff1f2; color: #be123c; border-color: #fecdd3; }
        .av-badge.draft { background: #fffbeb; color: #b45309; border-color: #fde68a; }
        .av-badge.branch { background: var(--soft); color: var(--muted); text-transform: none; letter-spacing: 0; font-weight: 700; }
        .av-vnarr { margin-top: .35rem; font-size: .74rem; color: #475569; overflow-wrap: anywhere; }
        .av-vright { display: grid; grid-template-columns: 11rem 11rem; align-items: center; gap: 1.25rem; margin-left: auto; flex: none; }
        .av-user { display: flex; align-items: center; gap: .5rem; min-width: 0; }
        .av-avatar { flex: none; width: 1.9rem; height: 1.9rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; font-size: .66rem; font-weight: 800; }
        .av-user small { display: block; font-size: .6rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--faint); }
        .av-user b { display: block; font-size: .74rem; font-weight: 700; color: var(--ink); max-width: 9rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .av-amt { display: flex; flex-direction: column; align-items: flex-end; padding-left: 1.25rem; border-left: 1px solid var(--line); white-space: nowrap; }
        .av-amt .n { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1rem; font-weight: 800; letter-spacing: -.01em; }
        .av-amt .c { font-size: .62rem; font-weight: 700; color: var(--faint); margin-left: .25rem; }
        .av-bal { display: inline-flex; align-items: center; gap: .25rem; margin-top: .2rem; font-size: .62rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; }
        .av-bal svg { width: .75rem; height: .75rem; }
        .av-bal.ok { color: #047857; }
        .av-bal.bad { color: #be123c; }

        /* ---------- Lines (fit to width, no horizontal scroll) ---------- */
        .av-lines { border-top: 1px solid var(--line); }
        .av-lrow { display: grid; grid-template-columns: minmax(0, 1fr) 8rem 8rem; gap: .75rem; align-items: center; padding: .6rem 1.1rem; }
        .av-lines.has-fx .av-lrow { grid-template-columns: minmax(0, 1fr) 11rem 8rem 8rem; }
        .av-lhead { background: var(--soft); border-bottom: 1px solid var(--line); padding-top: .5rem; padding-bottom: .5rem; font-size: .62rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); }
        .av-lbody .av-lrow { border-bottom: 1px solid #f1f5f9; transition: background-color .12s ease; }
        .av-lbody .av-lrow:hover { background: var(--soft); }
        .av-lacc { display: flex; align-items: flex-start; gap: .6rem; min-width: 0; }
        .av-code { flex: none; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 800; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; }
        .av-aname { font-size: .78rem; font-weight: 700; color: var(--ink); overflow-wrap: anywhere; }
        .av-anarr { margin-top: .15rem; font-size: .68rem; color: var(--muted); overflow-wrap: anywhere; }
        .av-fx { font-size: .7rem; color: var(--muted); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .av-fx b { color: var(--ink); font-weight: 700; }
        .av-fx em { display: block; margin-top: .1rem; font-style: normal; color: var(--faint); font-size: .64rem; }
        .av-money { text-align: right; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .78rem; font-weight: 700; color: var(--ink); }
        .av-money.dr::before, .av-money.cr::before { display: inline-block; margin-right: .4rem; padding: .05rem .3rem; border-radius: .3rem; font-size: .56rem; font-weight: 800; letter-spacing: .04em; vertical-align: middle; }
        .av-money.dr:not(.nil)::before { content: "DR"; background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
        .av-money.cr:not(.nil)::before { content: "CR"; background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .av-money.nil { color: #cbd5e1; font-weight: 500; }
        .av-lfoot { background: var(--soft); border-top: 1px solid var(--line); font-weight: 800; }
        .av-lfoot .t { font-size: .64rem; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .av-lfoot .av-money { font-weight: 800; }
        .av-lfoot .av-money::before { display: none !important; }

        @media (max-width: 760px) {
            .av-lhead { display: none; }
            .av-lrow, .av-lines.has-fx .av-lrow { grid-template-columns: 1fr 1fr; gap: .4rem .75rem; }
            .av-lrow > :first-child { grid-column: 1 / -1; }
            .av-lrow .av-fx { grid-column: 1 / -1; }
            .av-money { text-align: left; }
            .av-lfoot .t { grid-column: 1 / -1; }
            .av-vright { margin-left: 0; width: 100%; grid-template-columns: 1fr auto; }
            .av-amt { padding-left: 0; border-left: 0; }
        }

        /* ---------- Empty ---------- */
        .av-empty { background: #fff; border: 1px dashed #cbd5e1; border-radius: .9rem; padding: 3rem 1rem; text-align: center; color: var(--muted); }
        .av-empty .ic { width: 3.2rem; height: 3.2rem; margin: 0 auto .8rem; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: #fff1f2; color: var(--red); }
        .av-empty .ic svg { width: 1.5rem; height: 1.5rem; }
        .av-empty h4 { margin: 0; font-size: .95rem; font-weight: 800; color: var(--ink); }
        .av-empty p { margin: .3rem 0 1rem; font-size: .78rem; }
        .av-pages { padding: .75rem 1.1rem; border: 1px solid var(--line); border-radius: .9rem; background: var(--soft); }

        @media (prefers-reduced-motion: reduce) { .av *, .av *::before, .av *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead ============ --}}
    <div class="av-mast">
        <div>
            <h1 class="av-title font-heading">Accounting Vouchers (ACC_VOUCHERS)</h1>
            <p class="av-sub">Detailed voucher register with debit/credit lines, foreign currencies, and PDF / Excel export</p>
        </div>

        <div class="av-actions">
            <a href="{{ route('finance.reports.acc-vouchers.pdf', $printQuery) }}"
               target="_blank"
               rel="noopener"
               class="av-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.reports.acc-vouchers.excel', $printQuery) }}"
               class="av-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    {{-- ============ KPI strip ============ --}}
    @if(! $dateError && $items->isNotEmpty())
        <div class="av-kpis">
            <div class="av-kpi" style="--k: var(--red)">
                <div class="av-klabel">Matching vouchers</div>
                <div class="av-kval"><span>{{ number_format($totalCount) }}</span></div>
                <div class="av-knote">Showing {{ $items->count() }} on this page</div>
            </div>

            <div class="av-kpi" style="--k: #0284c7">
                <div class="av-klabel">Total debit (this page)</div>
                <div class="av-kval"><span>{{ number_format($pageDebit, 3) }}</span><small>{{ $baseCode }}</small></div>
                <div class="av-knote">Sum of all debit lines</div>
            </div>

            <div class="av-kpi" style="--k: #e11d48">
                <div class="av-klabel">Total credit (this page)</div>
                <div class="av-kval"><span>{{ number_format($pageCredit, 3) }}</span><small>{{ $baseCode }}</small></div>
                <div class="av-knote" style="{{ $pageBalanced ? 'color:#047857;font-weight:700' : 'color:#be123c;font-weight:700' }}">
                    {{ $pageBalanced ? 'Books balanced' : 'Out of balance by ' . number_format(abs($pageDebit - $pageCredit), 3) }}
                </div>
            </div>

            <div class="av-kpi" style="--k: #10b981">
                <div class="av-klabel">Status mix (this page)</div>
                <div class="av-mix">
                    <i style="width: {{ ($statusCounts['POSTED'] ?? 0) / $statusTotal * 100 }}%; background: #10b981"></i>
                    <i style="width: {{ ($statusCounts['DRAFT'] ?? 0) / $statusTotal * 100 }}%; background: #f59e0b"></i>
                    <i style="width: {{ ($statusCounts['REVERSED'] ?? 0) / $statusTotal * 100 }}%; background: #e11d48"></i>
                </div>
                <div class="av-legend">
                    <span><i style="background:#10b981"></i>Posted {{ $statusCounts['POSTED'] ?? 0 }}</span>
                    <span><i style="background:#f59e0b"></i>Draft {{ $statusCounts['DRAFT'] ?? 0 }}</span>
                    <span><i style="background:#e11d48"></i>Reversed {{ $statusCounts['REVERSED'] ?? 0 }}</span>
                </div>
            </div>
        </div>
    @endif

    {{-- ============ Filters ============ --}}
    <div class="av-filters">
        <div class="av-frow">
            <div class="av-f grow">
                <label class="av-flabel">Search</label>
                <div class="av-search">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Voucher no or narration..." class="av-inp">
                </div>
            </div>

            <div class="av-f" style="width: 9.5rem">
                <label class="av-flabel">From date</label>
                <input type="date" wire:model.live="date_from" class="av-inp">
            </div>

            <div class="av-f" style="width: 9.5rem">
                <label class="av-flabel">To date</label>
                <input type="date" wire:model.live="date_to" class="av-inp">
            </div>

            <div class="av-f">
                <label class="av-flabel">Status</label>
                <div class="av-seg" role="group" aria-label="Status filter">
                    @foreach($statusChips as $val => $label)
                        <button type="button"
                                wire:click="$set('status_filter', '{{ $val }}')"
                                class="{{ ($status_filter ?? '') === $val ? 'is-on' : '' }}">
                            @if($val === 'POSTED') <i style="background:#10b981"></i>
                            @elseif($val === 'DRAFT') <i style="background:#f59e0b"></i>
                            @elseif($val === 'REVERSED') <i style="background:#e11d48"></i>
                            @endif
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="av-chips">
            <span class="av-flabel" style="margin-right: .15rem">Quick range</span>
            <button type="button" class="av-chip" @click="range('today')">Today</button>
            <button type="button" class="av-chip" @click="range('30')">Last 30 days</button>
            <button type="button" class="av-chip" @click="range('month')">This month</button>
            <button type="button" class="av-chip" @click="range('year')">This year</button>

            <button type="button" class="av-more" :class="adv ? 'is-open' : ''" @click="adv = !adv">
                <span>More filters</span>
                @if($advActive > 0)<span class="av-count">{{ $advActive }}</span>@endif
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <button type="button" wire:click="clearFilters" class="av-ghost" style="height: 1.8rem; border-radius: 999px; font-size: .7rem; padding: 0 .75rem;">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Reset</span>
            </button>
        </div>

        <div class="av-adv" x-show="adv" x-cloak x-transition.opacity.duration.150ms>
            <div class="av-f">
                <label class="av-flabel">Voucher type</label>
                <select wire:model.live="voucher_type" class="av-sel">
                    <option value="">All Types</option>
                    @foreach($sourceLabels as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="av-f">
                <label class="av-flabel">Account</label>
                <x-searchable-select
                    wire:model.live="account_id"
                    :options="$accountOptions"
                    placeholder="All Accounts"
                    emptyText="No matching accounts"
                    class="w-full h-9 rounded-xl" />
            </div>
            <div class="av-f">
                <label class="av-flabel">Created by</label>
                <x-searchable-select
                    wire:model.live="created_by"
                    :options="$userOptions"
                    placeholder="All Users"
                    emptyText="No matching users"
                    class="w-full h-9 rounded-xl" />
            </div>
        </div>
    </div>

    {{-- ============ Register ============ --}}
    @if($dateError)
        <div class="av-err">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <span>{{ $dateError }}</span>
        </div>
    @elseif($vouchers)
        @if(! empty($isTruncated))
            <div style="padding: .75rem 1rem; border-radius: .75rem; border: 1px solid #fde68a; background: #fffbeb; color: #92400e; font-size: .78rem; font-weight: 600;">
                Showing first {{ number_format((int) ($screenLimit ?? 2000)) }} of {{ number_format((int) $totalMatching) }}, narrow the filters.
            </div>
        @endif

        <div class="av-listbar">
            <div>
                <h3 class="font-heading">Voucher register</h3>
                <p>{{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('voucher', $totalCount) }} · expand a voucher to see its debit / credit lines</p>
            </div>
            @if($items->isNotEmpty())
                <div class="av-tgl">
                    <button type="button" @click="$dispatch('av-toggle', true)">Expand all</button>
                    <button type="button" @click="$dispatch('av-toggle', false)">Collapse all</button>
                </div>
            @endif
        </div>

        <div class="av-list"
             wire:loading.class="av-busy"
             wire:target="search,date_from,date_to,voucher_type,status_filter,account_id,created_by,clearFilters,gotoPage,nextPage,previousPage">
            @forelse($vouchers as $voucher)
                @php
                    $src = strtoupper((string) ($voucher->source_type ?: 'MANUAL'));
                    $typeLabel = $sourceLabels[$src] ?? $src;
                    $voucherNo = $voucher->journal_number ?: ('DRAFT #' . $voucher->journal_id);
                    $statusClass = match($voucher->status) {
                        'POSTED' => 'posted',
                        'REVERSED' => 'reversed',
                        default => 'draft',
                    };
                    $creatorName = $voucher->creator?->full_name ?: $voucher->creator?->username ?: 'System';
                    $initials = collect(preg_split('/\s+/', trim((string) $creatorName)))
                        ->filter()->take(2)
                        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
                        ->implode('');
                    $vDebit = (float) $voucher->lines->sum('debit');
                    $vCredit = (float) $voucher->lines->sum('credit');
                    $vBalanced = abs($vDebit - $vCredit) < 0.0005;
                    $hasFx = $voucher->lines->contains(
                        fn ($l) => strtoupper((string) ($l->currency_code ?: $baseCode)) !== $baseCode
                    );
                @endphp

                <div class="av-voucher st-{{ $statusClass }}"
                     wire:key="acc-voucher-{{ $voucher->journal_id }}"
                     x-data="{ open: false }"
                     @av-toggle.window="open = $event.detail">

                    <div class="av-vhead" @click="open = !open">
                        <button type="button" class="av-chev" :class="open ? 'is-open' : ''" @click.stop="open = !open"
                                :aria-expanded="open" aria-label="Toggle voucher lines">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                        </button>

                        <div class="av-vmain">
                            <div class="av-vline1">
                                <a href="{{ route('finance.journal-entries', ['search' => $voucher->journal_number ?: $voucher->journal_id]) }}" class="av-link" @click.stop>{{ $voucherNo }}</a>
                                <span class="av-date">{{ $voucher->journal_date?->format('d M Y') }}</span>
                                <span class="av-badge">{{ $typeLabel }}</span>
                                <span class="av-badge {{ $statusClass }}">{{ $voucher->status }}</span>
                                @if($voucher->branch)
                                    <span class="av-badge branch">{{ $voucher->branch->branch_name }}</span>
                                @endif
                            </div>
                            @if($voucher->narration)
                                <div class="av-vnarr">{{ $voucher->narration }}</div>
                            @endif
                        </div>

                        <div class="av-vright">
                            <div class="av-user">
                                <span class="av-avatar">{{ $initials ?: 'S' }}</span>
                                <div>
                                    <small>Created by</small>
                                    <b title="{{ $creatorName }}">{{ $creatorName }}</b>
                                </div>
                            </div>

                            <div class="av-amt">
                                <div><span class="n">{{ number_format($vDebit, 3) }}</span><span class="c">{{ $baseCode }}</span></div>
                                @if($vBalanced)
                                    <span class="av-bal ok">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                        Balanced
                                    </span>
                                @else
                                    <span class="av-bal bad">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M12 9v2m0 4h.01"/></svg>
                                        Diff {{ number_format(abs($vDebit - $vCredit), 3) }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="av-lines {{ $hasFx ? 'has-fx' : '' }}" x-show="open" x-cloak x-transition.opacity.duration.150ms>
                        <div class="av-lrow av-lhead">
                            <div>Account</div>
                            @if($hasFx)<div>Foreign amount</div>@endif
                            <div style="text-align: right">Debit ({{ $baseCode }})</div>
                            <div style="text-align: right">Credit ({{ $baseCode }})</div>
                        </div>

                        <div class="av-lbody">
                            @foreach($voucher->lines as $line)
                                @php
                                    $curr = strtoupper((string) ($line->currency_code ?: $baseCode));
                                    $isForeign = $curr !== $baseCode;
                                    $fAmt = (float) ($line->foreign_debit ?? 0) > 0
                                        ? (float) $line->foreign_debit
                                        : (float) ($line->foreign_credit ?? 0);
                                    $dr = (float) $line->debit;
                                    $cr = (float) $line->credit;
                                @endphp
                                <div class="av-lrow">
                                    <div class="av-lacc">
                                        <span class="av-code">{{ $line->account?->account_code }}</span>
                                        <div style="min-width: 0">
                                            <div class="av-aname">{{ $line->account?->account_name }}</div>
                                            @if($line->narration)
                                                <div class="av-anarr">{{ $line->narration }}</div>
                                            @endif
                                        </div>
                                    </div>

                                    @if($hasFx)
                                        <div class="av-fx">
                                            @if($isForeign)
                                                <b>{{ $curr }} {{ number_format($fAmt, 3) }}</b>
                                                <em>@ {{ number_format((float) ($line->exchange_rate ?? 1), 6) }}</em>
                                            @else
                                                <span style="color: #cbd5e1">—</span>
                                            @endif
                                        </div>
                                    @endif

                                    <div class="av-money dr {{ $dr > 0 ? '' : 'nil' }}">{{ $dr > 0 ? number_format($dr, 3) : '—' }}</div>
                                    <div class="av-money cr {{ $cr > 0 ? '' : 'nil' }}">{{ $cr > 0 ? number_format($cr, 3) : '—' }}</div>
                                </div>
                            @endforeach
                        </div>

                        <div class="av-lrow av-lfoot">
                            <div class="t">Voucher totals</div>
                            @if($hasFx)<div></div>@endif
                            <div class="av-money">{{ number_format($vDebit, 3) }}</div>
                            <div class="av-money">{{ number_format($vCredit, 3) }}</div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="av-empty">
                    <div class="ic">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                    <h4>No vouchers found</h4>
                    <p>No vouchers match the selected filters. Try widening the date range or clearing filters.</p>
                    <button type="button" wire:click="clearFilters" class="av-btn">Reset filters</button>
                </div>
            @endforelse
        </div>

        @if($vouchers->hasPages())
            <div class="av-pages">{{ $vouchers->links() }}</div>
        @endif
    @endif
</div>