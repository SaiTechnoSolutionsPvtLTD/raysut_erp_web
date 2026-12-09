@php
    $rows        = collect($previewRows);
    $net         = (float) $netGainLoss;
    $state       = abs($net) >= 0.0005 ? ($net > 0 ? 'gain' : 'loss') : 'flat';
    $asOfLabel   = \Carbon\Carbon::parse($as_of_date ?: now())->format('d M Y');
    $canPost     = ! $previewError && $rows->count() > 0;

    $gainTotal   = (float) $rows->filter(fn ($r) => (float) $r['adjustment'] > 0)->sum(fn ($r) => (float) $r['adjustment']);
    $lossTotal   = abs((float) $rows->filter(fn ($r) => (float) $r['adjustment'] < 0)->sum(fn ($r) => (float) $r['adjustment']));
    $gainCount   = $rows->filter(fn ($r) => (float) $r['adjustment'] > 0.0000)->count();
    $lossCount   = $rows->filter(fn ($r) => (float) $r['adjustment'] < 0.0000)->count();
    $scale       = max(0.0005, $gainTotal, $lossTotal);
    $maxAbs      = max(0.0005, (float) ($rows->map(fn ($r) => abs((float) $r['adjustment']))->max() ?? 0));

    $groups = $rows->groupBy('currency_code')->map(function ($g) {
        $first = $g->first();
        return [
            'rows'    => $g,
            'net'     => (float) $g->sum(fn ($r) => (float) $r['adjustment']),
            'foreign' => (float) $g->sum(fn ($r) => (float) $r['foreign_net']),
            'rate'    => (float) ($first['exchange_rate'] ?? 0),
            'count'   => $g->count(),
        ];
    });
    $maxCur = max(0.0005, (float) ($groups->map(fn ($g) => abs($g['net']))->max() ?? 0));
    $top    = $rows->sortByDesc(fn ($r) => abs((float) $r['adjustment']))->first();

    $netCls = $state === 'gain' ? 'is-gain' : ($state === 'loss' ? 'is-loss' : 'is-flat');

    if ($state === 'gain') {
        $verdict = 'Your foreign balances are worth ' . $baseCurrencyCode . ' ' . number_format(abs($net), 3) . ' more than they are booked at. Posting books this as an unrealized gain.';
    } elseif ($state === 'loss') {
        $verdict = 'Your foreign balances are worth ' . $baseCurrencyCode . ' ' . number_format(abs($net), 3) . ' less than they are booked at. Posting books this as an unrealized loss.';
    } else {
        $verdict = 'Every foreign balance already matches the rates on ' . $asOfLabel . '. There is nothing to post.';
    }

    $steps = [
        ['Pick the date', $asOfLabel, 'done'],
        ['Review changes', $previewError ? 'Fix the error first' : ($rows->count() > 0 ? $rows->count() . ' balance' . ($rows->count() === 1 ? '' : 's') . ' to adjust' : 'Nothing to adjust'), $previewError ? 'warn' : ($rows->count() > 0 ? 'now' : 'done')],
        ['Post the journal', $canPost ? 'Ready when you are' : 'Not available', $canPost ? 'next' : 'off'],
    ];
@endphp

<div x-data="{ f: 'all', q: '' }"
     wire:loading.class="is-busy" wire:target="as_of_date"
     @keydown.escape.window="if ($wire.showConfirmModal) { $wire.closeConfirmModal() }"
     class="fxd">

    <style>
        .fxd { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc; --gain: #10b981; --loss: #f43f5e;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 4rem; }
        .fxd *, .fxd *::before, .fxd *::after { box-sizing: border-box; }
        .fxd button, .fxd input { font-family: inherit; }
        .fxd svg { display: block; }
        .fxd .mono, .fxd-modal .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @keyframes fxd-rise { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        @keyframes fxd-grow { from { transform: scaleX(0); } to { transform: none; } }
        @keyframes fxd-sweep { 0% { transform: translateX(-100%); } 100% { transform: translateX(260%); } }
        @keyframes fxd-pulse { 0% { box-shadow: 0 0 0 0 rgba(225,29,46,.4); } 100% { box-shadow: 0 0 0 .8rem rgba(225,29,46,0); } }
        .fxd .in { animation: fxd-rise .45s cubic-bezier(.2,1,.3,1) both; animation-delay: calc(var(--i, 0) * 60ms); }
        .fxd.is-busy .dim { opacity: .5; }
        .fxd .dim { transition: opacity .2s ease; }

        /* masthead */
        .fxd-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .fxd-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .fxd-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .fxd-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .fxd-busy { font-size: .7rem; font-weight: 600; color: var(--muted); }
        .fxd-datebox { display: inline-flex; align-items: center; gap: .5rem; height: 2.4rem; padding: 0 .35rem 0 .8rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); }
        .fxd-date { height: 1.8rem; padding: 0 .6rem; border: 1px solid var(--line); border-radius: .45rem; background: var(--soft); font-size: .78rem; font-weight: 600; color: var(--ink); outline: none; cursor: pointer; transition: all .15s ease; }
        .fxd-date:hover { background: #fff; }
        .fxd-date:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .fxd-post { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1.1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .78rem; font-weight: 700; color: #fff; cursor: pointer; transition: filter .15s ease; }
        .fxd-post svg { width: .9rem; height: .9rem; }
        .fxd-post:hover:not([disabled]) { filter: brightness(.93); }
        .fxd-post:not([disabled]) { animation: fxd-pulse 1.8s ease-out 1 .9s; }
        .fxd-post[disabled] { opacity: .45; cursor: not-allowed; }

        .fxd-err { display: flex; align-items: center; gap: .55rem; padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 700; }
        .fxd-err svg { width: 1rem; height: 1rem; flex: none; }

        /* stepper */
        .fxd-steps { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; }
        @media (max-width: 760px) { .fxd-steps { grid-template-columns: 1fr; } }
        .fxd-step { position: relative; display: flex; align-items: center; gap: .75rem; padding: .7rem .9rem; border: 1px solid var(--line); border-radius: .8rem; background: #fff; }
        .fxd-step .no { flex: none; width: 1.7rem; height: 1.7rem; border-radius: 50%; display: grid; place-items: center; font-size: .72rem; font-weight: 800; background: #f1f5f9; color: var(--faint); border: 1px solid var(--line); }
        .fxd-step .tx b { display: block; font-size: .78rem; font-weight: 800; }
        .fxd-step .tx span { display: block; margin-top: .1rem; font-size: .68rem; font-weight: 600; color: var(--muted); }
        .fxd-step.done .no { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
        .fxd-step.now { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.08); }
        .fxd-step.now .no { background: var(--red); border-color: var(--red); color: #fff; }
        .fxd-step.next .no { background: #fff; border-color: var(--ink); color: var(--ink); }
        .fxd-step.warn { border-color: #fecdd3; background: #fff1f2; }
        .fxd-step.warn .no { background: #be123c; border-color: #be123c; color: #fff; }
        .fxd-step.off { opacity: .6; }

        /* hero */
        .fxd-hero { position: relative; overflow: hidden; border: 1px solid var(--line); border-radius: 1.1rem; background: linear-gradient(115deg, #ffffff 0%, #fff8f8 50%, #f1f6ff 100%); }
        .fxd-hero .bar { position: absolute; left: 0; right: 0; top: 0; height: 2px; overflow: hidden; background: #f1f5f9; }
        .fxd-hero .bar::after { content: ""; display: block; width: 40%; height: 100%; background: var(--red); animation: fxd-sweep 1s ease-in-out infinite; }
        .fxd-hero-grid { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 2rem; padding: 1.6rem; align-items: center; }
        @media (max-width: 1000px) { .fxd-hero-grid { grid-template-columns: 1fr; } }
        .fxd-eyebrow { display: flex; align-items: center; gap: .6rem; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .12em; color: var(--faint); }
        .fxd-chip { padding: .15rem .6rem; border-radius: 9999px; font-size: .64rem; font-weight: 800; letter-spacing: .02em; text-transform: none; }
        .fxd-chip.is-gain { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .fxd-chip.is-loss { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .fxd-chip.is-flat { background: #f1f5f9; color: #475569; border: 1px solid var(--line); }
        .fxd-net { margin-top: .5rem; display: flex; align-items: baseline; gap: .55rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 2.6rem; font-weight: 800; letter-spacing: -.03em; line-height: 1; }
        .fxd-net small { font-family: inherit; font-size: .8rem; font-weight: 700; color: var(--faint); letter-spacing: 0; }
        .fxd-net.is-gain { color: #047857; } .fxd-net.is-loss { color: #be123c; } .fxd-net.is-flat { color: var(--ink); }
        .fxd-verdict { margin: .9rem 0 0; max-width: 33rem; font-size: .9rem; line-height: 1.55; color: #475569; font-weight: 500; }
        .fxd-facts { margin-top: 1.1rem; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; max-width: 34rem; }
        @media (max-width: 560px) { .fxd-facts { grid-template-columns: 1fr; } }
        .fxd-fact { padding: .7rem .85rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; }
        .fxd-fact .k { font-size: .6rem; font-weight: 700; text-transform: uppercase; letter-spacing: .09em; color: var(--faint); }
        .fxd-fact .v { margin-top: .3rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1rem; font-weight: 800; }
        .fxd-fact .p { margin-top: .15rem; font-size: .64rem; color: var(--muted); font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        /* tide gauge */
        .fxd-tide h4 { margin: 0 0 .15rem; font-size: .8rem; font-weight: 800; }
        .fxd-tide > p { margin: 0 0 1.1rem; font-size: .7rem; color: var(--muted); font-weight: 500; }
        .fxd-gauge { position: relative; height: 3.2rem; display: grid; grid-template-columns: 1fr 1fr; }
        .fxd-gauge::before { content: ""; position: absolute; inset: 0; border-radius: .7rem; background: #f1f5f9; border: 1px solid var(--line); }
        .fxd-gauge::after { content: ""; position: absolute; left: 50%; top: -.35rem; bottom: -.35rem; width: 2px; background: var(--ink); border-radius: 2px; z-index: 2; }
        .fxd-gauge .half { position: relative; z-index: 1; display: flex; align-items: center; padding: .35rem; }
        .fxd-gauge .half.l { justify-content: flex-end; }
        .fxd-gauge .fill { height: 100%; min-width: 4px; border-radius: .45rem; animation: fxd-grow .9s cubic-bezier(.3,.9,.2,1) both .3s; }
        .fxd-gauge .l .fill { background: linear-gradient(270deg, #fb7185, #f43f5e); transform-origin: right; width: var(--w); }
        .fxd-gauge .r .fill { background: linear-gradient(90deg, #34d399, #10b981); transform-origin: left; width: var(--w); }
        .fxd-gauge-leg { display: grid; grid-template-columns: 1fr 1fr; margin-top: .75rem; }
        .fxd-gauge-leg > div { padding: 0 .35rem; }
        .fxd-gauge-leg > div:last-child { text-align: right; }
        .fxd-gauge-leg b { display: block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .95rem; font-weight: 800; }
        .fxd-gauge-leg span { font-size: .68rem; font-weight: 600; color: var(--muted); }
        .fxd-gauge-leg .lo b { color: #be123c; } .fxd-gauge-leg .ga b { color: #047857; }
        .fxd-gauge-empty { padding: 1.2rem 0; font-size: .78rem; color: var(--faint); font-weight: 500; }

        /* toolbar */
        .fxd-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; }
        .fxd-tabs { display: flex; flex-wrap: wrap; gap: .35rem; }
        .fxd-tab { display: inline-flex; align-items: center; gap: .4rem; height: 2rem; padding: 0 .75rem; border: 1px solid var(--line); border-radius: 9999px; background: #fff; font-size: .72rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .fxd-tab i { width: .45rem; height: .45rem; border-radius: 50%; background: var(--c, var(--ink)); }
        .fxd-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .62rem; padding: .05rem .38rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .fxd-tab:hover { color: var(--ink); border-color: var(--faint); }
        .fxd-tab.is-on { background: var(--ink); border-color: var(--ink); color: #fff; }
        .fxd-tab.is-on b { background: rgba(255,255,255,.18); color: #fff; }
        .fxd-tools-r { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
        .fxd-find { position: relative; }
        .fxd-find svg { position: absolute; left: .65rem; top: 50%; width: .8rem; height: .8rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .fxd-find input { width: 12rem; height: 2rem; padding: 0 .7rem 0 2rem; border: 1px solid var(--line); border-radius: .55rem; background: #fff; font-size: .74rem; color: var(--ink); outline: none; transition: all .15s ease; }
        .fxd-find input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .fxd-mini { display: inline-flex; align-items: center; height: 2rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .55rem; background: #fff; font-size: .72rem; font-weight: 600; color: var(--ink); cursor: pointer; transition: all .15s ease; }
        .fxd-mini:hover { color: var(--red); border-color: var(--red); }
        .fxd-link { font-size: .74rem; font-weight: 700; color: var(--red); text-decoration: none; }
        .fxd-link:hover { text-decoration: underline; }

        /* currency lanes */
        .fxd-lanes { display: flex; flex-direction: column; gap: .9rem; }
        .fxd-lane { background: #fff; border: 1px solid var(--line); border-radius: .95rem; overflow: hidden; }
        .fxd-lane-head { display: grid; grid-template-columns: auto minmax(0, 1fr) minmax(10rem, 16rem) auto; align-items: center; gap: 1rem; width: 100%; padding: .9rem 1.1rem; background: var(--soft); border: 0; border-bottom: 1px solid var(--line); text-align: left; cursor: pointer; color: var(--ink); }
        @media (max-width: 760px) { .fxd-lane-head { grid-template-columns: auto minmax(0, 1fr) auto; } .fxd-lane-head .meter { grid-column: 1 / -1; order: 5; } }
        .fxd-coin { width: 2.5rem; height: 2.5rem; border-radius: 50%; display: grid; place-items: center; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .72rem; font-weight: 800; color: #fff; background: var(--ink); box-shadow: 0 0 0 3px #fff, 0 0 0 4px var(--line); }
        .fxd-lane.is-gain .fxd-coin { background: #059669; } .fxd-lane.is-loss .fxd-coin { background: #e11d48; }
        .fxd-lane-head .who b { display: block; font-size: .85rem; font-weight: 800; }
        .fxd-lane-head .who span { display: block; margin-top: .1rem; font-size: .68rem; font-weight: 600; color: var(--muted); }
        .fxd-lane-head .meter .dv { position: relative; height: 8px; border-radius: 8px; background: #e2e8f0; }
        .fxd-lane-head .meter .dv::before { content: ""; position: absolute; left: 50%; top: -3px; bottom: -3px; width: 1px; background: #94a3b8; z-index: 1; }
        .fxd-lane-head .meter .dv i { position: absolute; top: 0; bottom: 0; width: calc(var(--p) * .5%); animation: fxd-grow .8s cubic-bezier(.3,.9,.2,1) both .3s; }
        .fxd-lane-head .meter .dv i.is-gain { left: 50%; background: var(--gain); border-radius: 0 8px 8px 0; transform-origin: left; }
        .fxd-lane-head .meter .dv i.is-loss { right: 50%; background: var(--loss); border-radius: 8px 0 0 8px; transform-origin: right; }
        .fxd-lane-head .tot { text-align: right; }
        .fxd-lane-head .tot b { display: block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .95rem; font-weight: 800; }
        .fxd-lane-head .tot span { font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--faint); }
        .fxd-lane-head .tot .chev { display: inline-block; margin-left: .5rem; color: var(--faint); transition: transform .15s ease; }
        .fxd-lane-head .tot .chev.is-open { transform: rotate(90deg); }
        .is-gain .tot b, .tot b.is-gain { color: #047857; } .is-loss .tot b, .tot b.is-loss { color: #be123c; }

        .fxd-row { position: relative; display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, .9fr) minmax(0, 1.2fr) minmax(0, 1.2fr); gap: 1rem; align-items: center; padding: .85rem 1.1rem; border-bottom: 1px solid #f1f5f9; animation: fxd-rise .4s ease both; animation-delay: calc(min(var(--n, 0), 10) * 40ms); }
        .fxd-row:last-child { border-bottom: 0; }
        .fxd-row:hover { background: var(--soft); }
        .fxd-row::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: transparent; }
        .fxd-row.is-gain::before { background: var(--gain); } .fxd-row.is-loss::before { background: var(--loss); }
        @media (max-width: 900px) { .fxd-row { grid-template-columns: 1fr 1fr; } .fxd-row > :first-child, .fxd-row > :last-child { grid-column: 1 / -1; } }
        .fxd-row .cap { display: block; font-size: .6rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); margin-bottom: .2rem; }
        .fxd-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; }
        .fxd-row .nm { display: block; margin-top: .3rem; font-size: .78rem; font-weight: 700; color: var(--ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .fxd-row .fb { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .82rem; font-weight: 800; color: var(--ink); }
        .fxd-row .rt { display: block; margin-top: .15rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .66rem; font-weight: 600; color: var(--muted); }
        .fxd-shift { display: flex; align-items: center; gap: .45rem; flex-wrap: wrap; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .76rem; }
        .fxd-shift span { color: var(--muted); font-weight: 600; text-decoration: line-through; text-decoration-color: #cbd5e1; }
        .fxd-shift i { font-style: normal; color: var(--faint); }
        .fxd-shift b { color: var(--ink); font-weight: 800; }
        .fxd-adj .dv { position: relative; height: 7px; border-radius: 7px; background: #e2e8f0; margin-top: .35rem; }
        .fxd-adj .dv::before { content: ""; position: absolute; left: 50%; top: -2px; bottom: -2px; width: 1px; background: #94a3b8; z-index: 1; }
        .fxd-adj .dv i { position: absolute; top: 0; bottom: 0; width: calc(var(--p) * .5%); animation: fxd-grow .8s cubic-bezier(.3,.9,.2,1) both; animation-delay: calc(min(var(--n, 0), 10) * 40ms + 250ms); }
        .fxd-adj .dv i.is-gain { left: 50%; background: var(--gain); border-radius: 0 7px 7px 0; transform-origin: left; }
        .fxd-adj .dv i.is-loss { right: 50%; background: var(--loss); border-radius: 7px 0 0 7px; transform-origin: right; }
        .fxd-adj b { display: block; text-align: right; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .86rem; font-weight: 800; }
        .fxd-adj b.is-gain { color: #047857; } .fxd-adj b.is-loss { color: #be123c; } .fxd-adj b.is-flat { color: var(--ink); }

        .fxd-foot { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: .95rem 1.2rem; border: 1px solid var(--line); border-top: 2px solid var(--ink); border-radius: .9rem; background: #f1f5f9; font-size: .8rem; font-weight: 800; }
        .fxd-foot b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .95rem; }
        .fxd-foot b.is-gain { color: #047857; } .fxd-foot b.is-loss { color: #be123c; }

        .fxd-empty { background: #fff; border: 1px solid var(--line); border-radius: .95rem; padding: 3rem 1.5rem; text-align: center; }
        .fxd-empty .ok { width: 2.6rem; height: 2.6rem; margin: 0 auto .8rem; border-radius: 50%; display: grid; place-items: center; background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        .fxd-empty .ok svg { width: 1.3rem; height: 1.3rem; }
        .fxd-empty h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .fxd-empty p { margin: .35rem auto 0; max-width: 28rem; font-size: .78rem; color: var(--muted); font-weight: 500; }

        /* recent journals */
        .fxd-sec-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1rem; margin-top: .5rem; }
        .fxd-sec-head h3 { margin: 0; font-size: .95rem; font-weight: 800; }
        .fxd-sec-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .fxd-jgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: .75rem; }
        .fxd-j { position: relative; padding: .9rem 1rem; border: 1px solid var(--line); border-top: 3px solid var(--gain); border-radius: .8rem; background: #fff; animation: fxd-rise .4s ease both; animation-delay: calc(var(--n, 0) * 60ms + 200ms); transition: transform .15s ease, box-shadow .15s ease; }
        .fxd-j:hover { transform: translateY(-2px); box-shadow: 0 12px 22px -18px #0f172a; }
        .fxd-j.is-rev { border-top-color: var(--loss); }
        .fxd-j .top { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .fxd-j .no { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .76rem; font-weight: 800; color: var(--red); }
        .fxd-j .dt { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .68rem; font-weight: 600; color: var(--muted); }
        .fxd-j .nr { margin: .5rem 0 0; font-size: .74rem; font-weight: 500; color: #475569; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 2.1rem; }
        .fxd-j .bt { margin-top: .7rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .fxd-j .bt b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .82rem; font-weight: 800; }
        .fxd-pill { font-size: .62rem; font-weight: 800; padding: .16rem .55rem; border-radius: .4rem; text-transform: uppercase; letter-spacing: .05em; }
        .fxd-pill.ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .fxd-pill.bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .fxd-jempty { padding: 1.6rem; border: 1px dashed var(--line); border-radius: .8rem; text-align: center; font-size: .78rem; color: var(--faint); font-weight: 500; background: #fff; }

        @media (prefers-reduced-motion: reduce) { .fxd *, .fxd *::before, .fxd *::after { animation: none !important; transition: none !important; } }

        /* modal (teleported to body, so not nested under .fxd) */
        .fxd-modal { position: fixed; inset: 0; z-index: 50; overflow-y: auto; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(15,23,42,.6); backdrop-filter: blur(3px); }
        .fxd-modal-card { width: 100%; max-width: 27rem; background: #fff; border-radius: 1.1rem; border: 1px solid #e2e8f0; box-shadow: 0 30px 60px -20px rgba(15,23,42,.5); overflow: hidden; color: #0f172a; }
        .fxd-modal-top { padding: 1.4rem 1.5rem 1.1rem; text-align: center; background: linear-gradient(180deg, #f8fafc, #fff); border-bottom: 1px solid #f1f5f9; }
        .fxd-modal-top .ic { width: 2.9rem; height: 2.9rem; margin: 0 auto .8rem; border-radius: 50%; display: grid; place-items: center; }
        .fxd-modal-top .ic svg { width: 1.4rem; height: 1.4rem; }
        .fxd-modal-top .ic.is-gain { background: #ecfdf5; color: #059669; } .fxd-modal-top .ic.is-loss { background: #fff1f2; color: #e11d48; }
        .fxd-modal-top h3 { margin: 0; font-size: 1.02rem; font-weight: 800; }
        .fxd-modal-top p { margin: .35rem 0 0; font-size: .76rem; color: #64748b; font-weight: 500; line-height: 1.5; }
        .fxd-modal-big { margin-top: .9rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.8rem; font-weight: 800; letter-spacing: -.02em; }
        .fxd-modal-big.is-gain { color: #047857; } .fxd-modal-big.is-loss { color: #be123c; }
        .fxd-modal-big small { font-size: .75rem; color: #94a3b8; font-weight: 700; margin-left: .35rem; letter-spacing: 0; }
        .fxd-modal-list { padding: 1rem 1.5rem; display: flex; flex-direction: column; gap: .55rem; font-size: .76rem; }
        .fxd-modal-list > div { display: flex; align-items: center; justify-content: space-between; }
        .fxd-modal-list span { color: #64748b; font-weight: 600; }
        .fxd-modal-list b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; }
        .fxd-modal-act { display: flex; gap: .6rem; padding: 0 1.5rem 1.4rem; }
        .fxd-modal-act button { flex: 1; height: 2.6rem; border-radius: .7rem; font-size: .78rem; font-weight: 700; cursor: pointer; font-family: inherit; transition: all .15s ease; }
        .fxd-modal-act .cancel { background: #fff; border: 1px solid #e2e8f0; color: #334155; }
        .fxd-modal-act .cancel:hover { background: #f8fafc; }
        .fxd-modal-act .go { background: #e11d2e; border: 1px solid #e11d2e; color: #fff; }
        .fxd-modal-act .go:hover { filter: brightness(.93); }
    </style>

    {{-- ============ Masthead ============ --}}
    <div class="fxd-mast in" style="--i: 0">
        <div>
            <h1 class="fxd-title font-heading">Currency Revaluation</h1>
            <p class="fxd-sub">Preview and post unrealized foreign exchange gain/loss adjustments as at closing date</p>
        </div>

        <div class="fxd-ctrls">
            <span wire:loading wire:target="as_of_date" class="fxd-busy">Recalculating…</span>

            <div class="fxd-datebox">
                <label for="reval-as-of">As of date</label>
                <input id="reval-as-of" type="date" wire:model.live="as_of_date" class="fxd-date">
            </div>

            @if($this->canPostRevaluation)
                <button type="button" wire:click="openConfirmModal" @if(! $canPost) disabled @endif class="fxd-post">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Post Revaluation</span>
                </button>
            @endif
        </div>
    </div>

    @if($previewError)
        <div class="fxd-err in" style="--i: 1">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <span>{{ $previewError }}</span>
        </div>
    @endif

    {{-- ============ Stepper ============ --}}
    <div class="fxd-steps in" style="--i: 1">
        @foreach($steps as $i => $s)
            <div class="fxd-step {{ $s[2] }}">
                <span class="no">{{ $s[2] === 'done' ? '✓' : ($i + 1) }}</span>
                <div class="tx"><b>{{ $s[0] }}</b><span>{{ $s[1] }}</span></div>
            </div>
        @endforeach
    </div>

    {{-- ============ Hero: net result + tide gauge ============ --}}
    <section class="fxd-hero in dim" style="--i: 2"
         wire:key="hero-{{ md5($as_of_date . '|' . $netGainLoss) }}"
         x-data="{
            v: 0,
            t: {{ round($net, 3) }},
            init() {
                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { this.v = this.t; return; }
                const s = performance.now(), d = 900;
                const f = (n) => {
                    const p = Math.min(1, (n - s) / d);
                    this.v = this.t * (1 - Math.pow(1 - p, 3));
                    if (p < 1) { requestAnimationFrame(f); } else { this.v = this.t; }
                };
                requestAnimationFrame(f);
            },
            get txt() {
                return (this.v >= 0 ? '+' : '-') + Math.abs(this.v).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
            }
         }">
        <div class="bar" wire:loading.block wire:target="as_of_date"></div>

        <div class="fxd-hero-grid">
            <div>
                <div class="fxd-eyebrow">
                    <span>Net unrealized gain / loss &middot; {{ $asOfLabel }}</span>
                    <span class="fxd-chip {{ $netCls }}">{{ $state === 'gain' ? 'Unrealized gain' : ($state === 'loss' ? 'Unrealized loss' : 'No adjustment needed') }}</span>
                </div>
                <div class="fxd-net {{ $netCls }}"><span x-text="txt">{{ $net >= 0 ? '+' : '' }}{{ number_format($net, 3) }}</span><small>{{ $baseCurrencyCode }}</small></div>
                <p class="fxd-verdict">{{ $verdict }}</p>

                <div class="fxd-facts">
                    <div class="fxd-fact">
                        <div class="k">Balances to adjust</div>
                        <div class="v">{{ $rows->count() }}</div>
                        <div class="p">{{ $gainCount }} up &middot; {{ $lossCount }} down</div>
                    </div>
                    <div class="fxd-fact">
                        <div class="k">Currencies</div>
                        <div class="v">{{ $groups->count() }}</div>
                        <div class="p">{{ $groups->keys()->take(4)->implode(', ') ?: 'None' }}</div>
                    </div>
                    <div class="fxd-fact">
                        <div class="k">Biggest mover</div>
                        <div class="v {{ $top ? ((float) $top['adjustment'] > 0 ? 'mono' : 'mono') : '' }}">{{ $top ? ((float) $top['adjustment'] >= 0 ? '+' : '') . number_format((float) $top['adjustment'], 3) : '—' }}</div>
                        <div class="p">{{ $top ? $top['account_code'] . ' · ' . $top['currency_code'] : 'Nothing yet' }}</div>
                    </div>
                </div>
            </div>

            <div class="fxd-tide">
                <h4 class="font-heading">Gains vs losses</h4>
                <p>Which way the tide went, in {{ $baseCurrencyCode }}. The centre line is zero.</p>

                @if($gainTotal + $lossTotal > 0)
                    <div class="fxd-gauge" role="img" aria-label="Gains compared with losses">
                        <div class="half l"><i class="fill" style="--w: {{ round($lossTotal / $scale * 100, 2) }}%"></i></div>
                        <div class="half r"><i class="fill" style="--w: {{ round($gainTotal / $scale * 100, 2) }}%"></i></div>
                    </div>
                    <div class="fxd-gauge-leg">
                        <div class="lo"><b>-{{ number_format($lossTotal, 3) }}</b><span>Losses &middot; {{ $lossCount }} balance{{ $lossCount === 1 ? '' : 's' }}</span></div>
                        <div class="ga"><b>+{{ number_format($gainTotal, 3) }}</b><span>Gains &middot; {{ $gainCount }} balance{{ $gainCount === 1 ? '' : 's' }}</span></div>
                    </div>
                @else
                    <div class="fxd-gauge-empty">Gains and losses will be compared here once balances need revaluing.</div>
                @endif
            </div>
        </div>
    </section>

    {{-- ============ Review: currency lanes ============ --}}
    @if($rows->count() > 0)
        <div class="fxd-tools in" style="--i: 3">
            <div class="fxd-tabs">
                <button type="button" class="fxd-tab" :class="f === 'all' ? 'is-on' : ''" @click="f = 'all'">All<b>{{ $rows->count() }}</b></button>
                <button type="button" class="fxd-tab" style="--c: #10b981" :class="f === 'gain' ? 'is-on' : ''" @click="f = 'gain'"><i></i>Gains<b>{{ $gainCount }}</b></button>
                <button type="button" class="fxd-tab" style="--c: #f43f5e" :class="f === 'loss' ? 'is-on' : ''" @click="f = 'loss'"><i></i>Losses<b>{{ $lossCount }}</b></button>
            </div>
            <div class="fxd-tools-r">
                <div class="fxd-find">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-model="q" placeholder="Find account or code">
                </div>
                <button type="button" class="fxd-mini" @click="$dispatch('fxd-toggle', { open: true })">Expand</button>
                <button type="button" class="fxd-mini" @click="$dispatch('fxd-toggle', { open: false })">Collapse</button>
                @if(Route::has('finance.exchange-rates'))
                    <a href="{{ route('finance.exchange-rates') }}" class="fxd-link">Exchange rates &rarr;</a>
                @endif
            </div>
        </div>

        <div class="fxd-lanes dim">
            @foreach($groups as $code => $g)
                @php
                    $gDir = $g['net'] > 0.0005 ? 'gain' : ($g['net'] < -0.0005 ? 'loss' : 'flat');
                    $gPct = min(100, abs($g['net']) / $maxCur * 100);
                @endphp
                <section class="fxd-lane is-{{ $gDir }} in" style="--i: {{ 4 + $loop->index }}" x-data="{ open: true }" @fxd-toggle.window="open = $event.detail.open">
                    <button type="button" class="fxd-lane-head" @click="open = !open" :aria-expanded="open">
                        <span class="fxd-coin">{{ $code }}</span>
                        <span class="who">
                            <b>{{ $code }} balances</b>
                            <span>{{ $g['count'] }} account{{ $g['count'] === 1 ? '' : 's' }} &middot; rate @ {{ number_format($g['rate'], 6) }}</span>
                        </span>
                        <span class="meter"><span class="dv" style="display:block"><i class="is-{{ $gDir }}" style="--p: {{ round($gPct, 2) }}"></i></span></span>
                        <span class="tot">
                            <b>{{ $g['net'] >= 0 ? '+' : '' }}{{ number_format($g['net'], 3) }}</b>
                            <span>Net {{ $baseCurrencyCode }}<span class="chev" :class="open ? 'is-open' : ''">&#9656;</span></span>
                        </span>
                    </button>

                    <div x-show="open" x-transition.opacity>
                        @foreach($g['rows'] as $row)
                            @php
                                $adj = (float) $row['adjustment'];
                                $dir = $adj > 0 ? 'gain' : ($adj < 0 ? 'loss' : 'flat');
                                $pct = min(100, (abs($adj) / $maxAbs) * 100);
                            @endphp
                            <div class="fxd-row is-{{ $dir }}" style="--n: {{ $loop->index }}"
                                 data-s="{{ strtolower($row['account_code'] . ' ' . $row['account_name']) }}"
                                 x-show="(f === 'all' || f === '{{ $dir }}') && (q.trim() === '' || $el.dataset.s.includes(q.toLowerCase().trim()))">
                                <div style="min-width: 0">
                                    <span class="fxd-ref">{{ $row['account_code'] }}</span>
                                    <span class="nm" title="{{ $row['account_name'] }}">{{ $row['account_name'] }}</span>
                                </div>
                                <div>
                                    <span class="cap">Foreign balance</span>
                                    <span class="fb">{{ number_format((float) $row['foreign_net'], 3) }} <small style="color: var(--faint)">{{ $row['currency_code'] }}</small></span>
                                    <span class="rt">@ {{ number_format((float) $row['exchange_rate'], 6) }}</span>
                                </div>
                                <div>
                                    <span class="cap">Booked &rarr; revalued ({{ $baseCurrencyCode }})</span>
                                    <div class="fxd-shift">
                                        <span>{{ number_format((float) $row['booked_base_net'], 3) }}</span>
                                        <i>&rarr;</i>
                                        <b>{{ number_format((float) $row['revalued_base'], 3) }}</b>
                                    </div>
                                </div>
                                <div class="fxd-adj">
                                    <span class="cap">Adjustment</span>
                                    <b class="is-{{ $dir }}">{{ $adj >= 0 ? '+' : '' }}{{ number_format($adj, 3) }}</b>
                                    <div class="dv">@if($dir !== 'flat')<i class="is-{{ $dir }}" style="--p: {{ round($pct, 2) }}"></i>@endif</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="fxd-foot in dim" style="--i: 6">
            <span>Total gain / loss ({{ $baseCurrencyCode }})</span>
            <b class="{{ $netCls }}">{{ $net >= 0 ? '+' : '' }}{{ number_format($net, 3) }}</b>
        </div>
    @else
        <div class="fxd-empty in dim" style="--i: 3">
            <div class="ok"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg></div>
            <h3 class="font-heading">Nothing to revalue</h3>
            <p>No unrealized exchange gain/loss adjustments are due as at {{ $asOfLabel }}. Foreign-currency balances on posted journals already match the rates for this date.</p>
        </div>
    @endif

    {{-- ============ Recent revaluation journals ============ --}}
    <div class="fxd-sec-head in" style="--i: 7">
        <div>
            <h3 class="font-heading">Recent revaluation journals</h3>
            <p>Last 5 posted or reversed currency revaluation vouchers</p>
        </div>
        @if(Route::has('finance.journal-entries'))
            <a href="{{ route('finance.journal-entries') }}" class="fxd-link">Journal entries &rarr;</a>
        @endif
    </div>

    @if(collect($recentRevaluations)->count() > 0)
        <div class="fxd-jgrid">
            @foreach($recentRevaluations as $j)
                @php $rev = $j->status === 'REVERSED'; @endphp
                <div class="fxd-j {{ $rev ? 'is-rev' : '' }}" style="--n: {{ $loop->index }}">
                    <div class="top">
                        <span class="no">{{ $j->journal_number ?: "#{$j->journal_id}" }}</span>
                        <span class="dt">{{ $j->journal_date ? $j->journal_date->format('Y-m-d') : '-' }}</span>
                    </div>
                    <p class="nr" title="{{ $j->narration }}">{{ $j->narration ?: '—' }}</p>
                    <div class="bt">
                        <b>{{ number_format((float) $j->total_debit, 3) }} {{ $baseCurrencyCode }}</b>
                        <span class="fxd-pill {{ $rev ? 'bad' : 'ok' }}">{{ $rev ? 'Reversed' : ucfirst(strtolower((string) $j->status)) }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="fxd-jempty">No revaluation journals posted yet.</div>
    @endif

    {{-- ============ Confirm modal ============ --}}
    <template x-teleport="body">
        <div x-show="$wire.showConfirmModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fxd-modal"
             style="display: none;">
            <div class="fxd-modal-card">
                <div class="fxd-modal-top">
                    <div class="ic {{ $state === 'loss' ? 'is-loss' : 'is-gain' }}">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h3 class="font-heading">Post currency revaluation?</h3>
                    <p>A general ledger journal will be posted as at <strong style="color:#0f172a">{{ $asOfLabel }}</strong>, adjusting {{ $rows->count() }} foreign balance{{ $rows->count() === 1 ? '' : 's' }}.</p>
                    <div class="fxd-modal-big mono {{ $state === 'loss' ? 'is-loss' : 'is-gain' }}">{{ $net >= 0 ? '+' : '-' }}{{ number_format(abs($net), 3) }}<small>{{ $baseCurrencyCode }}</small></div>
                </div>

                <div class="fxd-modal-list">
                    <div><span>As at</span><b>{{ $asOfLabel }}</b></div>
                    <div><span>Balances adjusted</span><b>{{ $rows->count() }}</b></div>
                    <div><span>Currencies</span><b>{{ $groups->count() }}</b></div>
                    <div><span>Net {{ $net >= 0 ? 'gain' : 'loss' }}</span><b style="color: {{ $net >= 0 ? '#047857' : '#be123c' }}">{{ number_format(abs($net), 3) }} {{ $baseCurrencyCode }}</b></div>
                </div>

                <div class="fxd-modal-act">
                    <button type="button" class="cancel" @click="$wire.closeConfirmModal()">Cancel</button>
                    <button type="button" class="go" wire:click="postRevaluation">Confirm &amp; post</button>
                </div>
            </div>
        </div>
    </template>
</div>