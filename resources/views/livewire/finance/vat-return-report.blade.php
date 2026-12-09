@php
    $printQuery = array_filter([
        'date_from' => $date_from,
        'date_to'   => $date_to,
        'branch_id' => $branch_filter !== '' ? $branch_filter : null,
    ], fn ($v) => $v !== null && $v !== '');

    $C = ['out' => '#2563eb', 'in' => '#8b5cf6', 'good' => '#10b981', 'bad' => '#f43f5e'];

    if (! $dateError && $report) {
        $t   = $report['totals'];
        $rec = $report['reconciliation'];

        $out    = (float) $t['output_vat'];
        $in     = (float) $t['input_vat'];
        $net    = (float) $t['net_vat'];
        $refund = $t['net_position'] === 'REFUNDABLE' || $net < 0;
        $isRec  = (bool) $rec['is_reconciled'];
        $base   = max(0.0005, $out, $in);

        $salesRows    = collect($report['sales_rows']);
        $purchaseRows = collect($report['purchase_rows']);
        $salesTotal   = max(0.0005, (float) $salesRows->sum(fn ($r) => abs((float) $r['vat_amount'])));
        $purchTotal   = max(0.0005, (float) $purchaseRows->sum(fn ($r) => abs((float) $r['vat_amount'])));

        $effRate = (float) $t['sales_taxable'] != 0.0 ? ($out / (float) $t['sales_taxable']) * 100 : 0;

        try {
            $days = \Carbon\Carbon::parse($report['date_from'])->diffInDays(\Carbon\Carbon::parse($report['date_to'])) + 1;
        } catch (\Throwable $e) {
            $days = null;
        }

        if (abs($net) < 0.0005) {
            $verdict = 'Output and input VAT cancel out for this period. Nothing is payable or refundable.';
            $tone = 'flat';
        } elseif ($refund) {
            $verdict = 'You paid more VAT on purchases than you collected on sales, so OMR ' . number_format(abs($net), 3) . ' is refundable for this period.';
            $tone = 'good';
        } else {
            $verdict = 'You collected more VAT on sales than you paid on purchases, so OMR ' . number_format(abs($net), 3) . ' is payable for this period.';
            $tone = 'bad';
        }

        $checks = [
            ['Output VAT', (float) $t['output_vat'], (float) $rec['ledger_output_vat'], (float) $rec['output_diff']],
            ['Input VAT',  (float) $t['input_vat'],  (float) $rec['ledger_input_vat'],  (float) $rec['input_diff']],
            ['Net VAT',    (float) $t['net_vat'],    (float) $rec['ledger_net_vat'],    (float) $rec['net_diff']],
        ];
        $badChecks = collect($checks)->filter(fn ($c) => abs($c[3]) >= 0.001)->count();
    }
@endphp

<div class="vr" x-data="{
        tab: 'sales',
        pad(n) { return String(n).padStart(2, '0'); },
        fmt(d) { return d.getFullYear() + '-' + this.pad(d.getMonth() + 1) + '-' + this.pad(d.getDate()); },
        rangeFor(k) {
            const n = new Date(), y = n.getFullYear(), m = n.getMonth(), q = Math.floor(m / 3);
            if (k === 'month') return [this.fmt(new Date(y, m, 1)), this.fmt(new Date(y, m + 1, 0))];
            if (k === 'lastmonth') return [this.fmt(new Date(y, m - 1, 1)), this.fmt(new Date(y, m, 0))];
            if (k === 'quarter') return [this.fmt(new Date(y, q * 3, 1)), this.fmt(new Date(y, q * 3 + 3, 0))];
            if (k === 'lastquarter') return [this.fmt(new Date(y, (q - 1) * 3, 1)), this.fmt(new Date(y, q * 3, 0))];
            if (k === 'ytd') return [this.fmt(new Date(y, 0, 1)), this.fmt(n)];
            return null;
        },
        isPreset(k) {
            const r = this.rangeFor(k);
            return !!r && $wire.date_from === r[0] && $wire.date_to === r[1];
        },
        preset(k) {
            const r = this.rangeFor(k);
            if (r) { $wire.set('date_from', r[0]); $wire.set('date_to', r[1]); }
        }
     }">

    <style>
        .vr { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc; --out: #2563eb; --in: #8b5cf6; --good: #10b981; --bad: #f43f5e;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .vr *, .vr *::before, .vr *::after { box-sizing: border-box; }
        .vr button, .vr input, .vr select { font-family: inherit; }
        .vr svg { display: block; }
        .vr-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @keyframes vr-rise { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        @keyframes vr-grow { from { transform: scaleX(0); } to { transform: none; } }
        .vr .in { animation: vr-rise .45s cubic-bezier(.2,1,.3,1) both; animation-delay: calc(var(--i, 0) * 60ms); }

        /* masthead */
        .vr-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .vr-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .vr-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .vr-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .vr-to { color: var(--faint); font-size: .75rem; font-weight: 600; }
        .vr-date, .vr-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 600; color: var(--ink); outline: none; transition: all .15s ease; }
        .vr-date:hover, .vr-sel:hover { background: #fff; }
        .vr-date:focus, .vr-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .vr-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .vr-ghost:hover { color: var(--red); border-color: var(--red); }
        .vr-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .vr-btn:hover { filter: brightness(.93); }
        .vr-btn-excel { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .vr-btn-excel:hover { filter: brightness(.93); }
        .vr-btn svg, .vr-btn-excel svg, .vr-ghost svg { width: .85rem; height: .85rem; }

        .vr-presets { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
        .vr-presets > span { font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; color: var(--faint); margin-right: .25rem; }
        .vr-preset { height: 1.9rem; padding: 0 .75rem; border: 1px dashed var(--faint); border-radius: 9999px; background: #fff; font-size: .72rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .vr-preset:hover { color: var(--red); border-color: var(--red); border-style: solid; }
        .vr-preset.is-on { background: var(--red); border-color: var(--red); border-style: solid; color: #fff; box-shadow: 0 2px 6px -2px rgba(225,29,46,.35); }
        .vr-preset.is-on:hover { color: #fff; }

        .vr-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 700; }
        .vr-empty { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 3rem 1.5rem; text-align: center; }
        .vr-empty h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .vr-empty p { margin: .35rem auto 0; max-width: 28rem; font-size: .78rem; color: var(--muted); font-weight: 500; }

        /* hero */
        .vr-hero { position: relative; overflow: hidden; border: 1px solid var(--line); border-radius: 1.1rem; padding: 1.5rem 1.6rem; background: linear-gradient(115deg, #ffffff 0%, #fff8f8 48%, #f1f6ff 100%); }
        .vr-hero::before { content: ""; position: absolute; right: -6rem; top: -7rem; width: 20rem; height: 20rem; border-radius: 50%; background: radial-gradient(circle, rgba(225,29,46,.08), transparent 65%); pointer-events: none; }
        .vr-hero-grid { position: relative; display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 2rem; align-items: center; }
        @media (max-width: 1000px) { .vr-hero-grid { grid-template-columns: 1fr; } }
        .vr-eyebrow { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .12em; color: var(--faint); }
        .vr-chip { padding: .15rem .6rem; border-radius: 9999px; font-size: .64rem; font-weight: 800; letter-spacing: .02em; text-transform: none; }
        .vr-chip.good { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .vr-chip.bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .vr-chip.flat { background: #f1f5f9; color: #475569; border: 1px solid var(--line); }
        .vr-net { margin-top: .5rem; display: flex; align-items: baseline; gap: .55rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 2.6rem; font-weight: 800; letter-spacing: -.03em; line-height: 1; }
        .vr-net small { font-family: inherit; font-size: .8rem; font-weight: 700; color: var(--faint); letter-spacing: 0; }
        .vr-net.good { color: #047857; } .vr-net.bad { color: #be123c; } .vr-net.flat { color: var(--ink); }
        .vr-verdict { margin: .9rem 0 0; max-width: 33rem; font-size: .9rem; line-height: 1.55; color: #475569; font-weight: 500; }

        /* equation strip */
        .vr-eq { margin-top: 1.2rem; display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr) auto minmax(0, 1fr); gap: .5rem; align-items: stretch; max-width: 36rem; }
        @media (max-width: 640px) { .vr-eq { grid-template-columns: 1fr; } .vr-eq .op { display: none; } }
        .vr-eq .op { align-self: center; font-size: 1.2rem; font-weight: 800; color: var(--faint); }
        .vr-eq .box { position: relative; padding: .7rem .85rem .7rem 1.05rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; overflow: hidden; }
        .vr-eq .box::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .vr-eq .k { font-size: .6rem; font-weight: 700; text-transform: uppercase; letter-spacing: .09em; color: var(--faint); }
        .vr-eq .v { margin-top: .3rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .95rem; font-weight: 800; }
        .vr-eq .p { margin-top: .15rem; font-size: .64rem; color: var(--muted); font-weight: 600; }

        /* flow bars */
        .vr-flow h4 { margin: 0 0 .15rem; font-size: .8rem; font-weight: 800; }
        .vr-flow > p { margin: 0 0 1.1rem; font-size: .7rem; color: var(--muted); font-weight: 500; }
        .vr-fl { display: grid; grid-template-columns: 5.2rem minmax(0, 1fr) 6.6rem; align-items: center; gap: .75rem; margin-bottom: .8rem; }
        .vr-fl em { font-style: normal; font-size: .72rem; font-weight: 700; color: #475569; }
        .vr-fl .track { height: 1.35rem; border-radius: .5rem; background: #f1f5f9; border: 1px solid var(--line); overflow: hidden; }
        .vr-fl .track i { display: block; height: 100%; width: var(--w); border-radius: .4rem; background: var(--c); transform-origin: left; animation: vr-grow .9s cubic-bezier(.3,.9,.2,1) both .3s; }
        .vr-fl b { text-align: right; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .76rem; font-weight: 800; }
        .vr-fl.net { margin-top: 1rem; padding-top: .9rem; border-top: 1px dashed var(--line); }
        .vr-facts { margin-top: 1rem; display: flex; flex-wrap: wrap; gap: .4rem; }
        .vr-fact { padding: .3rem .65rem; border-radius: 9999px; background: #fff; border: 1px solid var(--line); font-size: .68rem; font-weight: 600; color: var(--muted); }
        .vr-fact b { color: var(--ink); font-weight: 800; }

        /* section heads + tabs */
        .vr-sec-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; }
        .vr-sec-head h3 { margin: 0; font-size: .95rem; font-weight: 800; }
        .vr-sec-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; max-width: 40rem; }
        .vr-tabs { display: flex; flex-wrap: wrap; gap: .35rem; }
        .vr-tab { display: inline-flex; align-items: center; gap: .4rem; height: 2.1rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: 9999px; background: #fff; font-size: .74rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .vr-tab i { width: .45rem; height: .45rem; border-radius: 50%; background: var(--c); }
        .vr-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .62rem; padding: .05rem .4rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .vr-tab:hover { color: var(--ink); border-color: var(--faint); }
        .vr-tab.is-on { background: var(--ink); border-color: var(--ink); color: #fff; }
        .vr-tab.is-on b { background: rgba(255,255,255,.18); color: #fff; }

        /* rate cards */
        .vr-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr)); gap: .85rem; }
        .vr-rate { position: relative; padding: 1rem 1.1rem; border: 1px solid var(--line); border-top: 3px solid var(--c); border-radius: .9rem; background: #fff; animation: vr-rise .4s ease both; animation-delay: calc(var(--n, 0) * 60ms); transition: transform .15s ease, box-shadow .15s ease; }
        .vr-rate:hover { transform: translateY(-2px); box-shadow: 0 14px 24px -20px #0f172a; }
        .vr-rate .top { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; }
        .vr-rate .nm { font-size: .85rem; font-weight: 800; }
        .vr-rate .cd { display: inline-block; margin-top: .3rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .68rem; font-weight: 700; padding: .1rem .45rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; }
        .vr-rate .pc { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.5rem; font-weight: 800; letter-spacing: -.03em; color: var(--c); line-height: 1; }
        .vr-rate .vat { margin-top: .9rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.15rem; font-weight: 800; }
        .vr-rate .vat small { margin-left: .3rem; font-size: .62rem; color: var(--faint); font-weight: 700; }
        .vr-rate .cap { display: block; font-size: .6rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); margin-bottom: .15rem; }
        .vr-rate .bar { margin-top: .7rem; height: 6px; border-radius: 6px; background: #f1f5f9; overflow: hidden; }
        .vr-rate .bar i { display: block; height: 100%; width: var(--w); background: var(--c); border-radius: 6px; transform-origin: left; animation: vr-grow .8s cubic-bezier(.3,.9,.2,1) both .3s; }
        .vr-rate .meta { margin-top: .6rem; display: flex; justify-content: space-between; gap: .5rem; font-size: .68rem; font-weight: 600; color: var(--muted); }
        .vr-rate .meta b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); font-weight: 700; }
        .vr-total { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: .95rem 1.2rem; border: 1px solid var(--line); border-top: 2px solid var(--ink); border-radius: .9rem; background: #f1f5f9; font-size: .8rem; font-weight: 800; }
        .vr-total .parts { display: flex; flex-wrap: wrap; gap: 1.2rem; font-size: .7rem; font-weight: 600; color: var(--muted); }
        .vr-total .parts b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); }
        .vr-total > b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1rem; }
        .vr-nodata { padding: 2rem 1rem; border: 1px dashed var(--line); border-radius: .9rem; text-align: center; font-size: .78rem; color: var(--faint); font-weight: 500; background: #fff; }
        .vr-foot-note { padding: .75rem 1rem; border-radius: .75rem; background: #fffbeb; border: 1px solid #fde68a; font-size: .72rem; color: #92400e; font-weight: 500; line-height: 1.5; }

        /* reconciliation */
        .vr-rec-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .75rem; }
        .vr-rec-head h3 { margin: 0; font-size: .95rem; font-weight: 800; }
        .vr-rec-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; max-width: 40rem; }
        .vr-pill { font-size: .66rem; font-weight: 800; padding: .25rem .7rem; border-radius: 9999px; letter-spacing: .03em; }
        .vr-pill.ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .vr-pill.bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .vr-checks { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .85rem; }
        @media (max-width: 900px) { .vr-checks { grid-template-columns: 1fr; } }
        .vr-check { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .vr-check.is-ok { border-top: 3px solid var(--good); }
        .vr-check.is-bad { border-top: 3px solid var(--bad); }
        .vr-check .hd { display: flex; align-items: center; justify-content: space-between; padding: .8rem 1rem .5rem; font-size: .82rem; font-weight: 800; }
        .vr-check .ic { width: 1.6rem; height: 1.6rem; border-radius: 50%; display: grid; place-items: center; font-size: .8rem; font-weight: 800; color: #fff; }
        .vr-check.is-ok .ic { background: var(--good); } .vr-check.is-bad .ic { background: var(--bad); }
        .vr-check .ln { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .45rem 1rem; font-size: .74rem; color: var(--muted); font-weight: 600; }
        .vr-check .ln b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); font-weight: 700; }
        .vr-check .df { display: flex; align-items: center; justify-content: space-between; margin-top: .35rem; padding: .65rem 1rem; background: var(--soft); border-top: 1px solid var(--line); font-size: .72rem; font-weight: 800; }
        .vr-check .df b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .85rem; }
        .vr-check.is-ok .df b { color: #047857; } .vr-check.is-bad .df b { color: #be123c; }

        @media (prefers-reduced-motion: reduce) { .vr *, .vr *::before, .vr *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead + filters ============ --}}
    <div class="vr-mast in" style="--i: 0">
        <div>
            <h1 class="vr-title font-heading">VAT Return</h1>
            <p class="vr-sub">Output VAT on sales, input VAT on purchases, net payable/refundable, and GL reconciliation (OMR)</p>
        </div>

        <div class="vr-ctrls">
            <input type="date" wire:model.live="date_from" class="vr-date" aria-label="From date" title="From date">
            <span class="vr-to">to</span>
            <input type="date" wire:model.live="date_to" class="vr-date" aria-label="To date" title="To date">

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="vr-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            <button wire:click="clearFilters" type="button" class="vr-ghost" title="Reset filters">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Reset</span>
            </button>

            <a href="{{ route('finance.reports.vat-return.pdf', $printQuery) }}" target="_blank" rel="noopener" class="vr-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.reports.vat-return.excel', $printQuery) }}" class="vr-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    <div class="vr-presets in" style="--i: 1">
        <span>Quick period</span>
        <button type="button" class="vr-preset" :class="isPreset('month') && 'is-on'" @click="preset('month')">This month</button>
        <button type="button" class="vr-preset" :class="isPreset('lastmonth') && 'is-on'" @click="preset('lastmonth')">Last month</button>
        <button type="button" class="vr-preset" :class="isPreset('quarter') && 'is-on'" @click="preset('quarter')">This quarter</button>
        <button type="button" class="vr-preset" :class="isPreset('lastquarter') && 'is-on'" @click="preset('lastquarter')">Last quarter</button>
        <button type="button" class="vr-preset" :class="isPreset('ytd') && 'is-on'" @click="preset('ytd')">Year to date</button>
    </div>

    @if($dateError)
        <div class="vr-err">{{ $dateError }}</div>
    @elseif(! $report)
        <div class="vr-empty">
            <h3 class="font-heading">No return to show</h3>
            <p>Choose a valid date range to generate the VAT return.</p>
        </div>
    @else

        {{-- ============ Hero: net VAT + equation + flow ============ --}}
        <section class="vr-hero in" style="--i: 2">
            <div class="vr-hero-grid">
                <div>
                    <div class="vr-eyebrow">
                        <span>Net VAT {{ $refund ? 'refundable' : 'payable' }} &middot; {{ $report['date_from'] }} &rarr; {{ $report['date_to'] }}</span>
                        <span class="vr-chip {{ $tone }}">{{ $tone === 'flat' ? 'Nothing due' : ($refund ? 'Refundable' : 'Payable') }}</span>
                    </div>
                    <div class="vr-net {{ $tone }}"><span>{{ number_format($net, 3) }}</span><small>OMR</small></div>
                    <p class="vr-verdict">{{ $verdict }}</p>

                    <div class="vr-eq">
                        <div class="box" style="--c: {{ $C['out'] }}">
                            <div class="k">Output VAT</div>
                            <div class="v">{{ number_format($out, 3) }}</div>
                            <div class="p">collected on sales</div>
                        </div>
                        <span class="op">&minus;</span>
                        <div class="box" style="--c: {{ $C['in'] }}">
                            <div class="k">Input VAT</div>
                            <div class="v">{{ number_format($in, 3) }}</div>
                            <div class="p">paid on purchases</div>
                        </div>
                        <span class="op">=</span>
                        <div class="box" style="--c: {{ $tone === 'good' ? $C['good'] : ($tone === 'bad' ? $C['bad'] : '#475569') }}">
                            <div class="k">Net VAT</div>
                            <div class="v">{{ number_format($net, 3) }}</div>
                            <div class="p">{{ $refund ? 'refundable' : 'payable' }}</div>
                        </div>
                    </div>
                </div>

                <div class="vr-flow">
                    <h4 class="font-heading">Where the VAT comes from</h4>
                    <p>Output and input VAT side by side, scaled to the larger of the two.</p>

                    <div class="vr-fl">
                        <em>Output VAT</em>
                        <div class="track"><i style="--w: {{ round($out / $base * 100, 2) }}%; --c: {{ $C['out'] }}"></i></div>
                        <b>{{ number_format($out, 3) }}</b>
                    </div>
                    <div class="vr-fl">
                        <em>Input VAT</em>
                        <div class="track"><i style="--w: {{ round($in / $base * 100, 2) }}%; --c: {{ $C['in'] }}"></i></div>
                        <b>{{ number_format($in, 3) }}</b>
                    </div>
                    <div class="vr-fl net">
                        <em>Net</em>
                        <div class="track"><i style="--w: {{ round(abs($net) / $base * 100, 2) }}%; --c: {{ $tone === 'good' ? $C['good'] : ($tone === 'bad' ? $C['bad'] : '#94a3b8') }}"></i></div>
                        <b>{{ number_format(abs($net), 3) }}</b>
                    </div>

                    <div class="vr-facts">
                        <span class="vr-fact"><b>{{ $t['sales_doc_count'] }}</b> sales docs</span>
                        <span class="vr-fact"><b>{{ $t['purchases_doc_count'] }}</b> purchase docs</span>
                        <span class="vr-fact">Effective sales rate <b>{{ number_format($effRate, 2) }}%</b></span>
                        @if($days)
                            <span class="vr-fact"><b>{{ $days }}</b> day{{ $days === 1 ? '' : 's' }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        {{-- ============ Sales / Purchases by tax rate ============ --}}
        <div class="vr-sec-head in" style="--i: 3">
            <div>
                <h3 class="font-heading" x-text="tab === 'sales' ? 'Sales — Output VAT' : 'Purchases — Input VAT'">Sales — Output VAT</h3>
                <p x-show="tab === 'sales'">Wholesale invoices, POS &amp; grocery sales, and credit notes (negatives); cancelled/voided documents excluded</p>
                <p x-show="tab === 'purchases'" style="display: none;">Grouped by tax rate from posted goods receipt and debit note VAT input ledger lines</p>
            </div>
            <div class="vr-tabs">
                <button type="button" class="vr-tab" style="--c: {{ $C['out'] }}" :class="tab === 'sales' ? 'is-on' : ''" @click="tab = 'sales'"><i></i>Sales<b>{{ $salesRows->count() }}</b></button>
                <button type="button" class="vr-tab" style="--c: {{ $C['in'] }}" :class="tab === 'purchases' ? 'is-on' : ''" @click="tab = 'purchases'"><i></i>Purchases<b>{{ $purchaseRows->count() }}</b></button>
            </div>
        </div>

        {{-- Sales --}}
        <div class="in" style="--i: 4; display: flex; flex-direction: column; gap: .85rem;" x-show="tab === 'sales'">
            @if($salesRows->count() > 0)
                <div class="vr-cards">
                    @foreach($salesRows as $row)
                        @php $share = abs((float) $row['vat_amount']) / $salesTotal * 100; @endphp
                        <div class="vr-rate" style="--c: {{ $C['out'] }}; --n: {{ $loop->index }}">
                            <div class="top">
                                <div>
                                    <div class="nm">{{ $row['tax_name'] }}</div>
                                    <span class="cd">{{ $row['tax_code'] }}</span>
                                </div>
                                <div class="pc">{{ number_format((float) $row['rate_percent'], 2) }}%</div>
                            </div>
                            <div class="vat"><span class="cap">VAT amount</span>{{ number_format((float) $row['vat_amount'], 3) }}<small>OMR</small></div>
                            <div class="bar"><i style="--w: {{ round(min(100, $share), 2) }}%"></i></div>
                            <div class="meta">
                                <span>Taxable <b>{{ number_format((float) $row['taxable_value'], 3) }}</b></span>
                                <span><b>{{ $row['doc_count'] }}</b> docs &middot; {{ number_format($share, 1) }}%</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="vr-nodata">No posted sales activity found for this period.</div>
            @endif

            <div class="vr-total">
                <span>Total Output VAT</span>
                <div class="parts">
                    <span>Documents <b>{{ $t['sales_doc_count'] }}</b></span>
                    <span>Taxable <b>{{ number_format((float) $t['sales_taxable'], 3) }}</b></span>
                </div>
                <b>{{ number_format($out, 3) }} OMR</b>
            </div>
        </div>

        {{-- Purchases --}}
        <div class="in" style="--i: 4; display: none; flex-direction: column; gap: .85rem;" x-show="tab === 'purchases'" x-bind:style="tab === 'purchases' ? 'display: flex' : 'display: none'">
            @if($purchaseRows->count() > 0)
                <div class="vr-cards">
                    @foreach($purchaseRows as $row)
                        @php $share = abs((float) $row['vat_amount']) / $purchTotal * 100; @endphp
                        <div class="vr-rate" style="--c: {{ $C['in'] }}; --n: {{ $loop->index }}">
                            <div class="top">
                                <div>
                                    <div class="nm">{{ $row['tax_name'] }}</div>
                                    <span class="cd">{{ $row['tax_code'] }}</span>
                                </div>
                                <div class="pc">{{ number_format((float) $row['rate_percent'], 2) }}%</div>
                            </div>
                            <div class="vat"><span class="cap">VAT amount</span>{{ number_format((float) $row['vat_amount'], 3) }}<small>OMR</small></div>
                            <div class="bar"><i style="--w: {{ round(min(100, $share), 2) }}%"></i></div>
                            <div class="meta">
                                <span>Taxable <b>{{ number_format((float) $row['taxable_value'], 3) }}</b></span>
                                <span><b>{{ $row['doc_count'] }}</b> docs &middot; {{ number_format($share, 1) }}%</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="vr-nodata">No VAT input ledger lines recorded in this period.</div>
            @endif

            <div class="vr-total">
                <span>Total Input VAT</span>
                <div class="parts">
                    <span>Documents <b>{{ $t['purchases_doc_count'] }}</b></span>
                    <span>Taxable <b>{{ number_format((float) $t['purchases_taxable'], 3) }}</b></span>
                </div>
                <b>{{ number_format($in, 3) }} OMR</b>
            </div>

            @if(! $report['has_grn_vat_lines'])
                <div class="vr-foot-note">
                    Note: Goods receipt lines carry no VAT in this period; only VAT input ledger lines recorded on receipts, debit notes, or journals are included above.
                </div>
            @endif
        </div>

        {{-- ============ Reconciliation ============ --}}
        <div class="vr-rec-head in" style="--i: 5">
            <div>
                <h3 class="font-heading">VAT ledger reconciliation</h3>
                <p>Compares the return totals against posted and reversed balances in the configured VAT ledger accounts</p>
            </div>
            <span class="vr-pill {{ $isRec ? 'ok' : 'bad' }}">
                {{ $isRec ? 'Balanced (0.000 diff)' : 'Difference detected' . ($badChecks > 0 ? ' · ' . $badChecks . ' of 3' : '') }}
            </span>
        </div>

        <div class="vr-checks in" style="--i: 6">
            @foreach($checks as $c)
                @php $ok = abs($c[3]) < 0.001; @endphp
                <div class="vr-check {{ $ok ? 'is-ok' : 'is-bad' }}">
                    <div class="hd">
                        <span>{{ $c[0] }}@if($c[0] === 'Net VAT') <span style="font-size: .62rem; font-weight: 700; color: var(--faint); text-transform: uppercase; letter-spacing: .06em;">({{ $t['net_position'] }})</span>@endif</span>
                        <span class="ic">{{ $ok ? '✓' : '!' }}</span>
                    </div>
                    <div class="ln"><span>Return report</span><b>{{ number_format($c[1], 3) }}</b></div>
                    <div class="ln"><span>VAT ledger accounts</span><b>{{ number_format($c[2], 3) }}</b></div>
                    <div class="df"><span>Difference (OMR)</span><b>{{ number_format($c[3], 3) }}</b></div>
                </div>
            @endforeach
        </div>
    @endif
</div>