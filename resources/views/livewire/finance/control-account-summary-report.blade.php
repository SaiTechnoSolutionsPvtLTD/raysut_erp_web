@php
    $rows = collect($report['rows'] ?? []);
    $allOk = (bool) ($report['all_reconciled'] ?? false);

    $total = $rows->count();
    $okCount = $rows->filter(fn ($r) => (bool) $r['is_reconciled'])->count();
    $badCount = $total - $okCount;
    $okPct = $total > 0 ? ($okCount / $total) * 100 : 0;
    $totalVar = $rows->sum(fn ($r) => abs((float) $r['difference']));

    $C = ['gl' => '#2563eb', 'sub' => '#8b5cf6', 'good' => '#10b981', 'bad' => '#f43f5e', 'warn' => '#f59e0b'];

    if ($total === 0) {
        $mood = ['No control accounts', 'warn'];
    } elseif ($allOk) {
        $mood = ['Fully reconciled', 'ok'];
    } else {
        $mood = ['Variance detected', 'bad'];
    }

    $maxBal = max(1.0, (float) $rows->map(fn ($r) => max(abs((float) $r['gl_balance']), abs((float) $r['subledger_total'])))->max());

    $worst = $rows->sortByDesc(fn ($r) => abs((float) $r['difference']))->first();

    $insights = [];
    if ($total > 0) {
        $insights[] = ['tone' => $allOk ? 'ok' : 'bad', 'lead' => $okCount . ' of ' . $total . ' control accounts',
            'text' => $allOk ? 'agree with their sub-ledger totals.' : 'agree with their sub-ledger totals; ' . $badCount . ' need attention.'];
    }
    if ($worst && ! $worst['is_reconciled']) {
        $insights[] = ['tone' => 'bad', 'lead' => $worst['account_name'],
            'text' => 'has the largest gap: OMR ' . number_format(abs((float) $worst['difference']), 3) . ' between the GL and the sub-ledger.'];
    }
    foreach ($rows as $r) {
        if (! $r['is_reconciled'] && (float) $r['subledger_total'] == 0.0 && (float) $r['gl_balance'] != 0.0) {
            $insights[] = ['tone' => 'warn', 'lead' => $r['account_name'],
                'text' => 'has a GL balance but the sub-ledger shows nothing. Check for manual journals posted straight to the control account.'];
        }
    }
    if ($total > 0 && $allOk) {
        $insights[] = ['tone' => 'info', 'lead' => 'As of ' . $report['as_of'],
            'text' => 'no manual adjustments are needed. Re-run after month-end postings to confirm.'];
    }

    $ageBase = array_filter([
        'as_of_date' => $report['as_of'],
        'branch_filter' => ($branch_filter ?? '') !== '' ? $branch_filter : null,
        'branch_id' => ($branch_filter ?? '') !== '' ? $branch_filter : null,
    ], fn ($v) => $v !== null && $v !== '');

    $printQuery = array_filter([
        'as_of' => $report['as_of'],
        'branch_filter' => ($branch_filter ?? '') !== '' ? $branch_filter : null,
    ], fn ($v) => $v !== null && $v !== '');

    $circ = 2 * M_PI * 52;
    $dash = max(0, min(100, $okPct)) / 100 * $circ;
@endphp

<div class="cas"
     x-data="{
        goTable() {
            this.$nextTick(() => {
                const el = document.getElementById('cas-accounts-panel');
                if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }
     }">

    <style>
        .cas { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .cas *, .cas *::before, .cas *::after { box-sizing: border-box; }
        .cas button, .cas input, .cas select { font-family: inherit; }
        .cas svg { display: block; }
        .cas-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @keyframes cas-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @keyframes cas-dash { from { stroke-dasharray: 0 999; } }
        @keyframes cas-grow { from { transform: scaleX(0); } to { transform: none; } }

        /* ---------- Masthead ---------- */
        .cas-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .cas-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .cas-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .cas-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .cas-to { color: var(--faint); font-size: .75rem; font-weight: 600; }
        .cas-date, .cas-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .cas-date:hover, .cas-sel:hover { background: #fff; }
        .cas-date:focus, .cas-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .cas-sel { cursor: pointer; }
        .cas-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .cas-ghost:hover { color: var(--red); border-color: var(--red); }
        .cas-ghost svg { width: .8rem; height: .8rem; }
        .cas-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .cas-btn:hover { filter: brightness(.93); }
        .cas-btn-excel { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .cas-btn-excel:hover { filter: brightness(.93); }
        .cas-btn svg, .cas-btn-excel svg { width: .85rem; height: .85rem; }

        /* ---------- Hero ---------- */
        .cas-hero { position: relative; overflow: hidden; border: 1px solid var(--line); border-radius: 1.1rem; padding: 1.5rem 1.6rem; background: linear-gradient(115deg, #ffffff 0%, #fff8f8 48%, #f1f6ff 100%); animation: cas-rise .4s ease both; }
        .cas-hero::before { content: ""; position: absolute; right: -6rem; top: -7rem; width: 20rem; height: 20rem; border-radius: 50%; background: radial-gradient(circle, rgba(225,29,46,.08), transparent 65%); pointer-events: none; }
        .cas-hero-grid { position: relative; display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 2rem; align-items: center; }
        @media (max-width: 1000px) { .cas-hero-grid { grid-template-columns: 1fr; } }
        .cas-eyebrow { font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .12em; color: var(--faint); }
        .cas-big { margin-top: .5rem; display: flex; align-items: baseline; gap: .55rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 2.6rem; font-weight: 800; letter-spacing: -.03em; line-height: 1; color: #047857; }
        .cas-big small { font-family: inherit; font-size: .8rem; font-weight: 700; color: var(--faint); letter-spacing: 0; }
        .cas-big.is-bad { color: #be123c; }
        .cas-mood { margin-top: .85rem; display: inline-flex; align-items: center; gap: .45rem; padding: .3rem .75rem; border-radius: 9999px; font-size: .72rem; font-weight: 700; }
        .cas-mood i { width: .5rem; height: .5rem; border-radius: 50%; background: currentColor; }
        .cas-mood.is-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .cas-mood.is-warn { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .cas-mood.is-bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .cas-story { margin: .9rem 0 0; max-width: 34rem; font-size: .92rem; line-height: 1.55; color: #475569; font-weight: 500; }
        .cas-story b { color: var(--ink); font-weight: 800; }

        .cas-hstats { margin-top: 1.1rem; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; max-width: 34rem; }
        @media (max-width: 560px) { .cas-hstats { grid-template-columns: 1fr; } }
        .cas-hstat { position: relative; text-align: left; padding: .7rem .85rem .7rem 1.05rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; color: var(--ink); cursor: pointer; overflow: hidden; transition: transform .15s ease, border-color .15s ease, box-shadow .15s ease; }
        .cas-hstat::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .cas-hstat:hover { transform: translateY(-2px); border-color: var(--c); box-shadow: 0 10px 20px -14px var(--c); }
        .cas-hstat .k { font-size: .6rem; font-weight: 700; text-transform: uppercase; letter-spacing: .09em; color: var(--faint); }
        .cas-hstat .v { margin-top: .3rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .98rem; font-weight: 800; }
        .cas-hstat .p { margin-top: .15rem; font-size: .64rem; color: var(--muted); font-weight: 600; }

        /* ring */
        .cas-ring-wrap { display: flex; align-items: center; gap: 1.25rem; justify-content: center; flex-wrap: wrap; }
        .cas-ring-wrap svg { width: 11rem; height: 11rem; flex: none; }
        .cas-ring-wrap .arc { animation: cas-dash 1s ease both .3s; }
        .cas-ring-leg { display: flex; flex-direction: column; gap: .35rem; min-width: 11rem; }
        .cas-ring-leg h4 { margin: 0 0 .25rem; font-size: .72rem; font-weight: 800; color: var(--ink); }
        .cas-ring-leg h4 span { display: block; margin-top: .1rem; font-size: .64rem; font-weight: 600; color: var(--faint); }
        .cas-ring-leg div { display: flex; align-items: center; gap: .5rem; padding: .3rem .5rem; border-radius: .5rem; font-size: .74rem; font-weight: 600; color: #475569; }
        .cas-ring-leg i { width: .65rem; height: .65rem; border-radius: 3px; background: var(--c); flex: none; }
        .cas-ring-leg span { flex: 1; }
        .cas-ring-leg b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .74rem; color: var(--ink); }

        /* ---------- Panels ---------- */
        .cas-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: cas-rise .45s ease both .06s; }
        .cas-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .cas-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .cas-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .cas-body { padding: 1rem 1.1rem; }
        .cas-hint { font-size: .75rem; color: var(--faint); text-align: center; padding: 1.5rem 0; }

        /* ---------- Main layout ---------- */
        .cas-main { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; align-items: start; }
        .cas-rail { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; align-items: start; }
        @media (max-width: 900px) { .cas-rail { grid-template-columns: minmax(0, 1fr); } }

        /* ---------- Balance comparison ---------- */
        .cas-cmp { display: flex; flex-direction: column; gap: 1.1rem; }
        .cas-cmp-item { display: flex; flex-direction: column; gap: .4rem; }
        .cas-cmp-top { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .78rem; font-weight: 800; }
        .cas-cmp-top .cas-ref { margin-right: .5rem; }
        .cas-bar { display: flex; align-items: center; gap: .65rem; font-size: .68rem; font-weight: 600; color: var(--muted); }
        .cas-bar em { width: 5.2rem; font-style: normal; flex: none; }
        .cas-bar .track { flex: 1; height: 9px; border-radius: 9px; background: #f1f5f9; overflow: hidden; }
        .cas-bar .track i { display: block; height: 100%; border-radius: 9px; background: var(--c); transform-origin: left; animation: cas-grow .8s ease both .25s; }
        .cas-bar b { width: 7.5rem; text-align: right; flex: none; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .72rem; color: var(--ink); }

        /* insights */
        .cas-ins { display: flex; flex-direction: column; gap: .55rem; }
        .cas-in { display: flex; gap: .65rem; padding: .65rem .75rem; border-radius: .7rem; background: var(--soft); border: 1px solid var(--line); font-size: .76rem; line-height: 1.45; color: #475569; }
        .cas-in i { flex: none; margin-top: .3rem; width: .5rem; height: .5rem; border-radius: 50%; background: var(--d); box-shadow: 0 0 0 3px color-mix(in srgb, var(--d) 22%, transparent); }
        .cas-in b { color: var(--ink); font-weight: 800; }

        /* ---------- Statement ---------- */
        .cas-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; padding: .75rem 1.1rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .cas-tabs { display: flex; flex-wrap: wrap; gap: .35rem; }
        .cas-tab { display: inline-flex; align-items: center; gap: .4rem; height: 2rem; padding: 0 .75rem; border: 1px solid var(--line); border-radius: 9999px; background: #fff; font-size: .72rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .cas-tab i { width: .45rem; height: .45rem; border-radius: 50%; background: var(--c, var(--ink)); }
        .cas-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .62rem; padding: .05rem .38rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .cas-tab:hover { color: var(--ink); border-color: var(--faint); }
        .cas-tab.is-on { background: var(--ink); border-color: var(--ink); color: #fff; }
        .cas-tab.is-on b { background: rgba(255,255,255,.18); color: #fff; }
        .cas-find { position: relative; }
        .cas-find svg { position: absolute; left: .65rem; top: 50%; width: .8rem; height: .8rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .cas-find input { width: 11rem; height: 2rem; padding: 0 .7rem 0 2rem; border: 1px solid var(--line); border-radius: .55rem; background: #fff; font-size: .74rem; color: var(--ink); outline: none; transition: all .15s ease; }
        .cas-find input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }

        .cas-scroll { overflow: hidden; }
        .cas-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .cas-table th { padding: .65rem .75rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: #fff; border-bottom: 1px solid var(--line); }
        .cas-table td { padding: .75rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .cas-table .links { text-align: right; line-height: 1.7; }
        .cas-table .links a { display: inline-block; }
        .cas-table .r { text-align: right; }
        .cas-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .cas-table .num small { color: var(--faint); font-weight: 700; margin-left: .2rem; }
        .cas-table tr.acc:hover { background: var(--soft); }
        .cas-table tr.acc.is-bad td:first-child { box-shadow: inset 4px 0 0 #f43f5e; }
        .cas-table tr.acc.is-ok td:first-child { box-shadow: inset 4px 0 0 #10b981; }
        .cas-table .diff-ok { color: #047857; }
        .cas-table .diff-bad { color: #be123c; }
        .cas-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; white-space: nowrap; }
        .cas-name { font-weight: 800; color: var(--ink); }
        .cas-pill { font-size: .64rem; font-weight: 800; padding: .16rem .55rem; border-radius: .4rem; text-transform: uppercase; letter-spacing: .05em; display: inline-block; }
        .cas-pill.ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .cas-pill.bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .cas-link { color: var(--ink); font-weight: 700; text-decoration: none; font-size: .75rem; border-bottom: 1px dashed var(--faint); transition: color .12s ease; }
        .cas-link:hover { color: var(--red); border-color: var(--red); }
        .cas-dot { color: var(--faint); margin: 0 .35rem; }

        .cas-empty { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 3.25rem 1.5rem; text-align: center; }
        .cas-empty h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .cas-empty p { margin: .35rem auto 0; max-width: 28rem; font-size: .78rem; color: var(--muted); font-weight: 500; }

        @media (prefers-reduced-motion: reduce) { .cas *, .cas *::before, .cas *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead + controls ============ --}}
    <div class="cas-mast">
        <div>
            <h1 class="cas-title font-heading">Control Account Summary</h1>
            <p class="cas-sub">Receivable &amp; Payable General Ledger control balances vs. AR / AP sub-ledger totals as of {{ $report['as_of'] }} (OMR)</p>
        </div>

        <div class="cas-ctrls">
            <span class="cas-to">As of</span>
            <input type="date" wire:model.live="as_of" class="cas-date" aria-label="As of date">

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="cas-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            <button wire:click="clearFilters" type="button" class="cas-ghost" title="Reset filters">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Reset</span>
            </button>

            <a href="{{ route('finance.reports.control-account-summary.pdf', $printQuery) }}" target="_blank" rel="noopener" class="cas-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.reports.control-account-summary.excel', $printQuery) }}" class="cas-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    @if($total === 0)
        <div class="cas-empty">
            <h3 class="font-heading">No control accounts to show</h3>
            <p>No receivable or payable control accounts were found for the selected date and branch.</p>
        </div>
    @else

        {{-- ============ Hero: status + reconciliation ring ============ --}}
        <section class="cas-hero">
            <div class="cas-hero-grid">
                <div>
                    <div class="cas-eyebrow">Total variance &middot; as of {{ $report['as_of'] }}</div>
                    <div class="cas-big {{ $allOk ? '' : 'is-bad' }}"><span>{{ number_format($totalVar, 3) }}</span><small>OMR</small></div>
                    <div class="cas-mood is-{{ $mood[1] }}"><i></i>{{ $mood[0] }} &middot; {{ $okCount }}/{{ $total }} reconciled</div>
                    <p class="cas-story">
                        @if($allOk)
                            Every control account matches its sub-ledger. <b>AR and AP General Ledger balances agree</b> with the customer and supplier ledgers.
                        @else
                            <b>{{ $badCount }} of {{ $total }}</b> control {{ $badCount === 1 ? 'account does' : 'accounts do' }} not match the sub-ledger. The combined gap is <b>OMR {{ number_format($totalVar, 3) }}</b>; open the ageing or ledger links below to trace it.
                        @endif
                    </p>

                    <div class="cas-hstats">
                        <button type="button" class="cas-hstat" style="--c: {{ $C['gl'] }}"
                                x-on:click="$wire.setStatusFilter('all').then(() => goTable())">
                            <div class="k">Accounts checked</div>
                            <div class="v">{{ $total }}</div>
                            <div class="p">Show all &rarr;</div>
                        </button>
                        <button type="button" class="cas-hstat" style="--c: {{ $C['good'] }}"
                                x-on:click="$wire.setStatusFilter('reconciled').then(() => goTable())">
                            <div class="k">Reconciled</div>
                            <div class="v">{{ $okCount }}</div>
                            <div class="p">{{ number_format($okPct, 0) }}% of accounts</div>
                        </button>
                        <button type="button" class="cas-hstat" style="--c: {{ $C['bad'] }}"
                                x-on:click="$wire.setStatusFilter('variance').then(() => goTable())">
                            <div class="k">With variance</div>
                            <div class="v">{{ $badCount }}</div>
                            <div class="p">{{ $badCount > 0 ? 'Review these →' : 'None' }}</div>
                        </button>
                    </div>
                </div>

                <div class="cas-ring-wrap">
                    <svg viewBox="0 0 128 128" role="img" aria-label="Share of control accounts reconciled">
                        <circle cx="64" cy="64" r="52" fill="none" stroke="#f1f5f9" stroke-width="11"/>
                        <circle class="arc" cx="64" cy="64" r="52" fill="none" stroke="{{ $okCount === $total ? $C['good'] : ($okCount === 0 ? $C['bad'] : $C['warn']) }}" stroke-width="11" stroke-linecap="round"
                                stroke-dasharray="{{ $dash }} {{ $circ }}" transform="rotate(-90 64 64)"><title>{{ $okCount }} of {{ $total }} reconciled</title></circle>
                        <text x="64" y="62" text-anchor="middle" style="font-size: 22px; font-weight: 800; fill: #0f172a; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;">{{ number_format($okPct, 0) }}%</text>
                        <text x="64" y="78" text-anchor="middle" style="font-size: 8px; font-weight: 700; fill: #94a3b8; letter-spacing: .1em; text-transform: uppercase;">Reconciled</text>
                    </svg>
                    <div class="cas-ring-leg">
                        <h4>Reconciliation status<span>GL balance vs. sub-ledger total</span></h4>
                        <div style="--c: {{ $C['good'] }}"><i></i><span>Reconciled</span><b>{{ $okCount }}</b></div>
                        <div style="--c: {{ $C['bad'] }}"><i></i><span>Variance</span><b>{{ $badCount }}</b></div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============ Statement + side rail ============ --}}
        <div class="cas-main">

            <div class="cas-panel" id="cas-accounts-panel" style="scroll-margin-top: 5rem;">
                <div class="cas-panel-head">
                    <div>
                        <h3 class="font-heading">Control accounts</h3>
                        <p>Filter by status or search an account. Use the links to open the ageing report or the sub-ledger.</p>
                    </div>
                </div>

                <div class="cas-tools">
                    <div class="cas-tabs">
                        <button type="button" class="cas-tab {{ $activeStatus === 'all' ? 'is-on' : '' }}"
                                x-on:click="$wire.setStatusFilter('all').then(() => goTable())">All<b>{{ $total }}</b></button>
                        <button type="button" class="cas-tab {{ $activeStatus === 'reconciled' ? 'is-on' : '' }}" style="--c: {{ $C['good'] }}"
                                x-on:click="$wire.setStatusFilter('reconciled').then(() => goTable())"><i></i>Reconciled<b>{{ $okCount }}</b></button>
                        <button type="button" class="cas-tab {{ $activeStatus === 'variance' ? 'is-on' : '' }}" style="--c: {{ $C['bad'] }}"
                                x-on:click="$wire.setStatusFilter('variance').then(() => goTable())"><i></i>Variance<b>{{ $badCount }}</b></button>
                    </div>
                    <div class="cas-find">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <input type="text" wire:model.live.debounce.250ms="search" placeholder="Find account or code">
                    </div>
                </div>

                <div class="cas-scroll">
                    <table class="cas-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Control account</th>
                                <th class="r">GL balance (OMR)</th>
                                <th class="r">Sub-ledger total (OMR)</th>
                                <th class="r">Difference (OMR)</th>
                                <th>Status</th>
                                <th class="r">Sub-ledger links</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($filteredRows as $row)
                                @php $rowOk = (bool) $row['is_reconciled']; @endphp
                                <tr wire:key="cas-row-{{ $row['key'] ?? $row['account_code'] }}" class="acc {{ $rowOk ? 'is-ok' : 'is-bad' }}">
                                    <td><span class="cas-ref">{{ $row['account_code'] }}</span></td>
                                    <td class="cas-name">{{ $row['account_name'] }}</td>
                                    <td class="r num">{{ number_format((float) $row['gl_balance'], 3) }}<small>{{ $row['normal_side'] }}</small></td>
                                    <td class="r num">{{ number_format((float) $row['subledger_total'], 3) }}</td>
                                    <td class="r num {{ $rowOk ? 'diff-ok' : 'diff-bad' }}">{{ number_format((float) $row['difference'], 3) }}</td>
                                    <td>
                                        <span class="cas-pill {{ $rowOk ? 'ok' : 'bad' }}">{{ $rowOk ? 'Reconciled' : 'Variance' }}</span>
                                    </td>
                                    <td class="links">
                                        <a href="{{ route($row['ageing_route'], $ageBase) }}" class="cas-link">{{ $row['ageing_label'] }}</a>
                                        <span class="cas-dot">&middot;</span>
                                        <a href="{{ route($row['ledger_route']) }}" class="cas-link">{{ $row['ledger_label'] }}</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 1.75rem 1rem; color: var(--faint); font-weight: 600;">
                                        @if($activeStatus === 'variance')
                                            No control accounts with variance found.
                                        @elseif($activeStatus === 'reconciled')
                                            No reconciled control accounts found.
                                        @else
                                            No control accounts match the current filter.
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="cas-rail">

                <div class="cas-panel">
                    <div class="cas-panel-head">
                        <div>
                            <h3 class="font-heading">Balance comparison</h3>
                            <p>GL balance next to the sub-ledger total</p>
                        </div>
                    </div>
                    <div class="cas-body">
                        <div class="cas-cmp">
                            @foreach($rows as $row)
                                @php
                                    $glAbs = abs((float) $row['gl_balance']);
                                    $subAbs = abs((float) $row['subledger_total']);
                                @endphp
                                <div class="cas-cmp-item">
                                    <div class="cas-cmp-top">
                                        <span><span class="cas-ref">{{ $row['account_code'] }}</span>{{ $row['account_name'] }}</span>
                                        <span class="cas-pill {{ $row['is_reconciled'] ? 'ok' : 'bad' }}">{{ $row['is_reconciled'] ? 'Match' : 'Gap' }}</span>
                                    </div>
                                    <div class="cas-bar" style="--c: {{ $C['gl'] }}">
                                        <em>GL</em>
                                        <div class="track"><i style="width: {{ min(100, $glAbs / $maxBal * 100) }}%"></i></div>
                                        <b>{{ number_format((float) $row['gl_balance'], 3) }}</b>
                                    </div>
                                    <div class="cas-bar" style="--c: {{ $C['sub'] }}">
                                        <em>Sub-ledger</em>
                                        <div class="track"><i style="width: {{ min(100, $subAbs / $maxBal * 100) }}%"></i></div>
                                        <b>{{ number_format((float) $row['subledger_total'], 3) }}</b>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="cas-panel">
                    <div class="cas-panel-head">
                        <div>
                            <h3 class="font-heading">What stands out</h3>
                            <p>Plain-language read of this reconciliation</p>
                        </div>
                    </div>
                    <div class="cas-body">
                        @if(count($insights) === 0)
                            <div class="cas-hint">Not enough activity to highlight anything yet.</div>
                        @else
                            <div class="cas-ins">
                                @foreach($insights as $in)
                                    <div class="cas-in" style="--d: {{ ['ok' => '#10b981', 'info' => '#2563eb', 'warn' => '#f59e0b', 'bad' => '#f43f5e'][$in['tone']] }}">
                                        <i></i>
                                        <div><b>{{ $in['lead'] }}</b> {{ $in['text'] }}</div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

            </div>
        </div>
    @endif
</div>