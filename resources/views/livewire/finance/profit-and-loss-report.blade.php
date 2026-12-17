@php
    $t = $report['totals'] ?? null;

    if ($t) {
        $inc  = (float) $t['income'];
        $cogs = (float) $t['cogs'];
        $gp   = (float) $t['gross_profit'];
        $opex = (float) $t['opex'];
        $oth  = (float) $t['other'];
        $net  = (float) $t['net_profit'];
        $netPct = (float) $t['net_profit_pct'];
        $gpPct  = (float) $t['gross_profit_pct'];
        $opMargin = $inc != 0.0 ? (($gp - $opex) / $inc) * 100 : 0;

        $C = ['income' => '#2563eb', 'cogs' => '#e11d48', 'opex' => '#f59e0b', 'other' => '#8b5cf6', 'good' => '#10b981', 'bad' => '#f43f5e', 'mid' => '#475569'];
        $netColor = $net >= 0 ? $C['good'] : $C['bad'];

        $glUrl = fn ($a) => route('finance.reports.gl-enquiry', array_filter([
            'account_id' => $a['account_id'] ?? null,
            'date_from' => $report['date_from'],
            'date_to' => $report['date_to'],
            'branch_filter' => ($branch_filter ?? '') !== '' ? $branch_filter : null,
        ], fn ($v) => $v !== null && $v !== ''));

        $baisa = fn ($v) => $inc > 0 ? (int) round(($v / $inc) * 1000) : 0;

        if ($net < 0) {
            $mood = ['Running at a loss', 'bad'];
        } elseif ($netPct < 10) {
            $mood = ['Thin margin', 'warn'];
        } else {
            $mood = ['Healthy margin', 'ok'];
        }

        // ---------- Waffle: 100 squares = all income ----------
        $wfDefs = [];
        if ($cogs > 0) { $wfDefs[] = ['cogs', 'Cost of sales', $cogs, $C['cogs']]; }
        if ($opex > 0) { $wfDefs[] = ['opex', 'Operating expenses', $opex, $C['opex']]; }
        if ($oth < 0)  { $wfDefs[] = ['oth', 'Other expense', abs($oth), $C['other']]; }
        if ($net > 0)  { $wfDefs[] = ['profit', 'Profit kept', $net, $C['good']]; }
        $wfSum = array_sum(array_column($wfDefs, 2));
        $wfCells = [];
        if ($wfSum > 0) {
            $raw = []; $cnt = [];
            foreach ($wfDefs as $i => $d) {
                $raw[$i] = $d[2] / $wfSum * 100;
                $cnt[$i] = (int) floor($raw[$i]);
            }
            $left = 100 - array_sum($cnt);
            $frac = [];
            foreach ($raw as $i => $r) { $frac[$i] = $r - floor($r); }
            arsort($frac);
            foreach (array_keys($frac) as $i) { if ($left <= 0) { break; } $cnt[$i]++; $left--; }
            foreach ($wfDefs as $i => $d) {
                for ($n = 0; $n < $cnt[$i]; $n++) { $wfCells[] = [$d[0], $d[3]]; }
            }
        }

        // ---------- Sankey money flow ----------
        $flat = fn ($groups) => collect($groups)->flatMap(fn ($g) => $g['accounts']);
        $cap = function ($items, $n, $otherLabel) {
            $items = collect($items)->sortByDesc('val')->values();
            if ($items->count() <= $n) { return $items->all(); }
            $head = $items->take($n)->all();
            $rest = $items->slice($n);
            $head[] = ['name' => $otherLabel, 'val' => $rest->sum('val'), 'color' => $items->first()['color'], 'url' => null];
            return $head;
        };
        $mk = fn ($rows, $color, $sign = 1) => collect($rows)
            ->map(fn ($a) => ['name' => $a['account_name'], 'val' => $sign * (float) $a['amount'], 'color' => $color, 'url' => $glUrl($a)])
            ->filter(fn ($r) => $r['val'] > 0)->all();

        $srcInc  = $cap($mk($flat($report['income_groups']), $C['income']), 5, 'Other income lines');
        $srcGain = $cap($mk($flat($report['other_groups']), '#7c3aed'), 2, 'Other gains');
        $L = array_merge($srcInc, $srcGain);
        if ($net < 0) { $L[] = ['name' => 'Shortfall (loss)', 'val' => abs($net), 'color' => $C['bad'], 'url' => null]; }

        $R = array_merge(
            $cap($mk($flat($report['cogs_groups']), $C['cogs']), 3, 'Other cost of sales'),
            $cap($mk($flat($report['opex_groups']), $C['opex']), 4, 'Other operating costs'),
            $cap($mk($flat($report['other_groups']), $C['other'], -1), 2, 'Other losses')
        );
        if ($net > 0) { $R[] = ['name' => 'Net profit', 'val' => $net, 'color' => $C['good'], 'url' => null]; }

        $skT = array_sum(array_column($L, 'val'));
        $sk = null;
        if ($skT > 0 && count($L) && count($R)) {
            $gap = 12; $minH = 18; $targetH = 330;
            $nMax = max(count($L), count($R));
            $k = ($targetH - $gap * ($nMax - 1)) / $skT;
            $colH = function ($items) use ($k, $gap, $minH) {
                $h = 0;
                foreach ($items as $it) { $h += max($it['val'] * $k, $minH); }
                return $h + $gap * (count($items) - 1);
            };
            $hL = $colH($L); $hR = $colH($R); $hM = $skT * $k;
            $hMax = max($hL, $hR, $hM);
            $padT = 34; $padB = 14;
            $xL = 214; $xM = 443; $xR = 672; $nw = 14;
            $path = function ($x1, $ya, $x2, $yb, $th) {
                $xm = ($x1 + $x2) / 2;
                $a = round($ya, 1); $b = round($yb, 1); $a2 = round($ya + $th, 1); $b2 = round($yb + $th, 1);
                return "M{$x1},{$a} C{$xm},{$a} {$xm},{$b} {$x2},{$b} L{$x2},{$b2} C{$xm},{$b2} {$xm},{$a2} {$x1},{$a2} Z";
            };

            $yM0 = $padT + ($hMax - $hM) / 2;
            $mIn = $yM0; $mOut = $yM0;

            $skL = []; $y = $padT + ($hMax - $hL) / 2;
            foreach ($L as $it) {
                $h = max($it['val'] * $k, $minH); $th = $it['val'] * $k;
                $ya = $y + ($h - $th) / 2;
                $skL[] = $it + ['y' => $y, 'h' => $h, 'd' => $path($xL + $nw, $ya, $xM, $mIn, $th)];
                $mIn += $th; $y += $h + $gap;
            }
            $skR = []; $y = $padT + ($hMax - $hR) / 2;
            foreach ($R as $it) {
                $h = max($it['val'] * $k, $minH); $th = $it['val'] * $k;
                $yb = $y + ($h - $th) / 2;
                $skR[] = $it + ['y' => $y, 'h' => $h, 'd' => $path($xM + $nw, $mOut, $xR, $yb, $th)];
                $mOut += $th; $y += $h + $gap;
            }
            $sk = ['L' => $skL, 'R' => $skR, 'xL' => $xL, 'xM' => $xM, 'xR' => $xR, 'nw' => $nw, 'yM' => $yM0, 'hM' => $hM, 'H' => $hMax + $padT + $padB];
        }

        // ---------- Activity rings ----------
        $rings = [
            ['Gross margin',     $gpPct,    $C['good'],   52],
            ['Operating margin', $opMargin, $C['income'], 40],
            ['Net margin',       $netPct,   $netColor,    28],
        ];

        // ---------- Insights ----------
        $topIncome = $flat($report['income_groups'])->sortByDesc(fn ($a) => abs((float) $a['amount']))->first();
        $topCost = $flat($report['cogs_groups'])->merge($flat($report['opex_groups']))
            ->sortByDesc(fn ($a) => abs((float) $a['amount']))->first();

        $insights = [];
        if ($topIncome && $inc > 0) {
            $share = abs((float) $topIncome['amount']) / $inc * 100;
            $insights[] = ['tone' => $share > 60 ? 'warn' : 'info', 'lead' => $topIncome['account_name'],
                'text' => 'brings in ' . number_format($share, 1) . '% of income' . ($share > 60 ? ' — a heavy reliance on one line.' : '.'), 'url' => $glUrl($topIncome)];
        }
        if ($topCost && $inc > 0) {
            $share = abs((float) $topCost['amount']) / $inc * 100;
            $insights[] = ['tone' => 'info', 'lead' => $topCost['account_name'],
                'text' => 'is the largest cost, at ' . number_format($share, 1) . '% of income.', 'url' => $glUrl($topCost)];
        }
        if ($gp > 0 && $opex > 0) {
            $use = $opex / $gp * 100;
            $insights[] = ['tone' => $use > 80 ? 'warn' : 'info', 'lead' => 'Operating expenses',
                'text' => 'consume ' . number_format($use, 1) . '% of gross profit.', 'url' => null];
        }
        if ($gp > 0 && $inc > 0 && $opex > 0) {
            $be = $opex / ($gp / $inc);
            $insights[] = ['tone' => $inc >= $be ? 'ok' : 'bad', 'lead' => 'Break-even',
                'text' => 'is about OMR ' . number_format($be, 3) . ' of income to cover operating expenses; you are at ' . number_format($inc / $be, 2) . '× that level.', 'url' => null];
        }
        if ($oth != 0.0) {
            $insights[] = ['tone' => $oth > 0 ? 'ok' : 'warn', 'lead' => 'Other items',
                'text' => ($oth > 0 ? 'added ' : 'reduced profit by ') . 'OMR ' . number_format(abs($oth), 3) . '.', 'url' => null];
        }

        // ---------- Statement sections ----------
        $sections = [
            ['key' => 'cogs_groups',   'tab' => 'cogs',   'title' => 'Direct costs',            'total' => 'Total direct costs',            'amt' => 'direct_costs',   'pct' => 'direct_costs_pct',   'color' => $C['cogs']],
            ['key' => 'opex_groups',   'tab' => 'opex',   'title' => 'Indirect costs',          'total' => 'Total indirect costs',          'amt' => 'indirect_costs', 'pct' => 'indirect_costs_pct', 'color' => $C['opex']],
            ['key' => 'income_groups', 'tab' => 'income', 'title' => 'Sales & operating income','total' => 'Total operating income',        'amt' => 'income',         'pct' => 'income_pct',         'color' => $C['income']],
            ['key' => 'other_groups',  'tab' => 'other',  'title' => 'Other income',            'total' => 'Total other income',            'amt' => 'other',          'pct' => 'other_pct',          'color' => $C['other']],
        ];
        $tabCounts = [];
        foreach ($sections as $sec) {
            $tabCounts[$sec['tab']] = collect($report[$sec['key']])->sum(fn ($g) => count($g['accounts']));
        }
    }
@endphp

<div class="pnl" x-data="{ tab: 'all', q: '', wf: null }">

    <style>
        .pnl { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .pnl *, .pnl *::before, .pnl *::after { box-sizing: border-box; }
        .pnl button, .pnl input, .pnl select { font-family: inherit; }
        .pnl svg { display: block; }
        .pnl-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @keyframes pnl-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @keyframes pnl-cell { from { opacity: 0; transform: scale(.3); } to { opacity: 1; transform: none; } }
        @keyframes pnl-dash { from { stroke-dasharray: 0 999; } }
        @keyframes pnl-fade { from { opacity: 0; } }

        /* ---------- Masthead ---------- */
        .pnl-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .pnl-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .pnl-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .pnl-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .pnl-to { color: var(--faint); font-size: .75rem; font-weight: 600; }
        .pnl-date, .pnl-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .pnl-date:hover, .pnl-sel:hover { background: #fff; }
        .pnl-date:focus, .pnl-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .pnl-sel { cursor: pointer; }
        .pnl-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .pnl-ghost:hover { color: var(--red); border-color: var(--red); }
        .pnl-ghost svg { width: .8rem; height: .8rem; }
        .pnl-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .pnl-btn:hover { filter: brightness(.93); }
        .pnl-btn-excel { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .pnl-btn-excel:hover { filter: brightness(.93); }
        .pnl-btn svg, .pnl-btn-excel svg { width: .85rem; height: .85rem; }
        .pnl-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .82rem; font-weight: 700; }

        /* ---------- Hero (light) ---------- */
        .pnl-hero { position: relative; overflow: hidden; border: 1px solid var(--line); border-radius: 1.1rem; padding: 1.5rem 1.6rem; background: linear-gradient(115deg, #ffffff 0%, #fff8f8 48%, #f1f6ff 100%); animation: pnl-rise .4s ease both; }
        .pnl-hero::before { content: ""; position: absolute; right: -6rem; top: -7rem; width: 20rem; height: 20rem; border-radius: 50%; background: radial-gradient(circle, rgba(225,29,46,.08), transparent 65%); pointer-events: none; }
        .pnl-hero-grid { position: relative; display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 2rem; align-items: center; }
        @media (max-width: 1000px) { .pnl-hero-grid { grid-template-columns: 1fr; } }
        .pnl-eyebrow { font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .12em; color: var(--faint); }
        .pnl-net { margin-top: .5rem; display: flex; align-items: baseline; gap: .55rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 2.6rem; font-weight: 800; letter-spacing: -.03em; line-height: 1; color: #047857; }
        .pnl-net small { font-family: inherit; font-size: .8rem; font-weight: 700; color: var(--faint); letter-spacing: 0; }
        .pnl-net.is-bad { color: #be123c; }
        .pnl-mood { margin-top: .85rem; display: inline-flex; align-items: center; gap: .45rem; padding: .3rem .75rem; border-radius: 9999px; font-size: .72rem; font-weight: 700; }
        .pnl-mood i { width: .5rem; height: .5rem; border-radius: 50%; background: currentColor; }
        .pnl-mood.is-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .pnl-mood.is-warn { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .pnl-mood.is-bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .pnl-story { margin: .9rem 0 0; max-width: 34rem; font-size: .92rem; line-height: 1.55; color: #475569; font-weight: 500; }
        .pnl-story b { color: var(--ink); font-weight: 800; }

        .pnl-hstats { margin-top: 1.1rem; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; max-width: 34rem; }
        @media (max-width: 560px) { .pnl-hstats { grid-template-columns: 1fr; } }
        .pnl-hstat { position: relative; text-align: left; padding: .7rem .85rem .7rem 1.05rem; border: 1px solid var(--line); border-radius: .75rem; background: #fff; color: var(--ink); cursor: pointer; overflow: hidden; transition: transform .15s ease, border-color .15s ease, box-shadow .15s ease; }
        .pnl-hstat::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c); }
        .pnl-hstat:hover { transform: translateY(-2px); border-color: var(--c); box-shadow: 0 10px 20px -14px var(--c); }
        .pnl-hstat .k { font-size: .6rem; font-weight: 700; text-transform: uppercase; letter-spacing: .09em; color: var(--faint); }
        .pnl-hstat .v { margin-top: .3rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .98rem; font-weight: 800; }
        .pnl-hstat .p { margin-top: .15rem; font-size: .64rem; color: var(--muted); font-weight: 600; }

        /* waffle */
        .pnl-wf-wrap { display: flex; align-items: center; gap: 1.25rem; justify-content: center; flex-wrap: wrap; }
        .pnl-wf { display: grid; grid-template-columns: repeat(10, 1fr); gap: 4px; width: 12.5rem; flex: none; }
        .pnl-wf i { aspect-ratio: 1; border-radius: 4px; background: var(--c); animation: pnl-cell .45s ease both; animation-delay: calc(var(--i) * 9ms); transition: opacity .2s ease, transform .2s ease; }
        .pnl-wf i.is-dim { opacity: .14; transform: scale(.82); }
        .pnl-wf-leg { display: flex; flex-direction: column; gap: .35rem; min-width: 11rem; }
        .pnl-wf-leg h4 { margin: 0 0 .25rem; font-size: .72rem; font-weight: 800; color: var(--ink); }
        .pnl-wf-leg h4 span { display: block; margin-top: .1rem; font-size: .64rem; font-weight: 600; color: var(--faint); }
        .pnl-wf-leg div { display: flex; align-items: center; gap: .5rem; padding: .3rem .5rem; border-radius: .5rem; font-size: .74rem; font-weight: 600; color: #475569; cursor: default; transition: background-color .15s ease; }
        .pnl-wf-leg div:hover { background: #fff; box-shadow: 0 0 0 1px var(--line); }
        .pnl-wf-leg i { width: .65rem; height: .65rem; border-radius: 3px; background: var(--c); flex: none; }
        .pnl-wf-leg span { flex: 1; }
        .pnl-wf-leg b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .74rem; color: var(--ink); }

        /* ---------- Panels ---------- */
        .pnl-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: pnl-rise .45s ease both .06s; }
        .pnl-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .pnl-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .pnl-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .pnl-body { padding: 1rem 1.1rem; }
        .pnl-hint { font-size: .75rem; color: var(--faint); text-align: center; padding: 1.5rem 0; }

        /* ---------- Sankey ---------- */
        .pnl-sk-scroll { overflow-x: auto; padding: .5rem 1rem 1rem; }
        .pnl-sk { width: 100%; min-width: 680px; height: auto; }
        .pnl-sk text { font-family: inherit; }
        .pnl-sk .nm { font-size: 11.5px; font-weight: 700; fill: #334155; }
        .pnl-sk .vl { font-size: 10px; font-weight: 600; fill: #64748b; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .pnl-sk .cap { font-size: 10px; font-weight: 800; fill: #94a3b8; letter-spacing: .1em; text-transform: uppercase; }
        .pnl-sk .lk { opacity: .3; transition: opacity .2s ease; animation: pnl-fade .8s ease both .2s; }
        .pnl-sk .it { cursor: default; }
        .pnl-sk .it:hover .lk { opacity: .72; }
        .pnl-sk:hover .it:not(:hover) .lk { opacity: .12; }
        .pnl-sk .it:hover .nm { fill: var(--ink); }
        .pnl-sk a .nm { text-decoration: none; }
        .pnl-sk a:hover .nm { fill: var(--red); text-decoration: underline; }

        /* ---------- Main ---------- */
        .pnl-main { display: flex; flex-direction: column; gap: 1rem; }
        .pnl-rail { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; align-items: start; }
        @media (max-width: 960px) { .pnl-rail { grid-template-columns: 1fr; } }

        /* T-Format Grid */
        .pnl-t-band { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); border-bottom: 1px solid var(--line); }
        .pnl-t-band.is-head { background: #0f172a; color: #fff; }
        .pnl-t-band.is-head .pnl-t-col { padding: .65rem 1rem; font-size: .74rem; font-weight: 800; letter-spacing: .09em; text-transform: uppercase; display: flex; align-items: center; justify-content: space-between; }
        .pnl-t-band.is-grand { background: #f1f5f9; border-top: 2px solid var(--ink); border-bottom: 0; }
        .pnl-t-band.is-grand .pnl-t-col { padding: .9rem 1rem; font-size: .84rem; font-weight: 800; display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
        .pnl-t-col { display: flex; flex-direction: column; min-width: 0; }
        .pnl-t-col.is-left { border-right: 2px solid var(--ink); }
        .pnl-t-col .pnl-t-grow { flex: 1 1 auto; }
        @media (max-width: 960px) {
            .pnl-t-band { grid-template-columns: 1fr; }
            .pnl-t-col.is-left { border-right: 0; border-bottom: 2px solid var(--ink); }
        }
        .pnl-table tr.carry td { background: #ecfdf5; font-weight: 800; color: #047857; border-top: 1px solid #a7f3d0; border-bottom: 1px solid #a7f3d0; }
        .pnl-table tr.carry-loss td { background: #fff1f2; font-weight: 800; color: #be123c; border-top: 1px solid #fecdd3; border-bottom: 1px solid #fecdd3; }
        .pnl-table tr.bal-sub td { background: #f8fafc; font-weight: 800; color: var(--ink); border-top: 1.5px solid #94a3b8; border-bottom: 1px solid var(--line); }

        /* rings */
        .pnl-rings { display: flex; align-items: center; gap: 1.1rem; flex-wrap: wrap; justify-content: center; }
        .pnl-rings svg { width: 9rem; height: 9rem; flex: none; }
        .pnl-rings .arc { animation: pnl-dash 1s ease both .3s; }
        .pnl-rings-leg { display: flex; flex-direction: column; gap: .55rem; min-width: 9rem; }
        .pnl-rings-leg div { display: flex; align-items: center; gap: .5rem; font-size: .74rem; font-weight: 600; color: #475569; }
        .pnl-rings-leg i { width: .65rem; height: .65rem; border-radius: 50%; background: var(--c); flex: none; }
        .pnl-rings-leg span { flex: 1; }
        .pnl-rings-leg b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); }

        /* insights */
        .pnl-ins { display: flex; flex-direction: column; gap: .55rem; }
        .pnl-in { display: flex; gap: .65rem; padding: .65rem .75rem; border-radius: .7rem; background: var(--soft); border: 1px solid var(--line); font-size: .76rem; line-height: 1.45; color: #475569; }
        .pnl-in i { flex: none; margin-top: .3rem; width: .5rem; height: .5rem; border-radius: 50%; background: var(--d); box-shadow: 0 0 0 3px color-mix(in srgb, var(--d) 22%, transparent); }
        .pnl-in b { color: var(--ink); font-weight: 800; }
        .pnl-in a { color: var(--ink); font-weight: 800; text-decoration: none; border-bottom: 1px dashed var(--faint); }
        .pnl-in a:hover { color: var(--red); border-color: var(--red); }

        /* ---------- Statement ---------- */
        .pnl-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; padding: .75rem 1.1rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .pnl-tabs { display: flex; flex-wrap: wrap; gap: .35rem; }
        .pnl-tab { display: inline-flex; align-items: center; gap: .4rem; height: 2rem; padding: 0 .75rem; border: 1px solid var(--line); border-radius: 9999px; background: #fff; font-size: .72rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .pnl-tab i { width: .45rem; height: .45rem; border-radius: 50%; background: var(--c, var(--ink)); }
        .pnl-tab b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .62rem; padding: .05rem .38rem; border-radius: 9999px; background: #f1f5f9; color: var(--muted); }
        .pnl-tab:hover { color: var(--ink); border-color: var(--faint); }
        .pnl-tab.is-on { background: var(--ink); border-color: var(--ink); color: #fff; }
        .pnl-tab.is-on b { background: rgba(255,255,255,.18); color: #fff; }
        .pnl-tools-r { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
        .pnl-find { position: relative; }
        .pnl-find svg { position: absolute; left: .65rem; top: 50%; width: .8rem; height: .8rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .pnl-find input { width: 11rem; height: 2rem; padding: 0 .7rem 0 2rem; border: 1px solid var(--line); border-radius: .55rem; background: #fff; font-size: .74rem; color: var(--ink); outline: none; transition: all .15s ease; }
        .pnl-find input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .pnl-chip-btn { display: inline-flex; align-items: center; height: 2rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .55rem; background: #fff; font-size: .72rem; font-weight: 600; color: var(--ink); cursor: pointer; transition: all .15s ease; }
        .pnl-chip-btn:hover { color: var(--red); border-color: var(--red); }

        .pnl-scroll { overflow-x: auto; }
        .pnl-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .pnl-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: #fff; border-bottom: 1px solid var(--line); white-space: nowrap; }
        .pnl-table td { padding: .6rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .pnl-table .r { text-align: right; }
        .pnl-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .pnl-table .neg { color: #be123c; }
        .pnl-table tr.sec td { padding: .7rem 1rem; background: color-mix(in srgb, var(--c) 7%, #fff); border-bottom: 1px solid var(--line); border-top: 1px solid var(--line); font-size: .7rem; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; color: var(--ink); box-shadow: inset 4px 0 0 var(--c); }
        .pnl-table tr.grp { cursor: pointer; background: var(--soft); }
        .pnl-table tr.grp:hover { background: #f1f5f9; }
        .pnl-table tr.grp td { font-weight: 700; color: var(--ink); }
        .pnl-table tr.grp .chev { display: inline-block; width: .9rem; margin-right: .35rem; color: var(--faint); transition: transform .15s ease; }
        .pnl-table tr.grp .chev.is-open { transform: rotate(90deg); }
        .pnl-table tr.acc:hover { background: var(--soft); }
        .pnl-table tr.acc td:nth-child(2) { padding-left: 2.4rem; }
        .pnl-table tr.subtot td { background: #fff; font-weight: 800; color: var(--ink); border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); }
        .pnl-table tr.hl td { background: #ecfdf5; font-weight: 800; color: #047857; border-bottom: 1px solid #a7f3d0; }
        .pnl-table tfoot td { padding: .95rem 1rem; background: #f1f5f9; color: var(--ink); font-weight: 800; font-size: .85rem; border-top: 2px solid var(--ink); }
        .pnl-table tfoot td.loss .num { color: #be123c; }
        .pnl-table tfoot td.gain .num { color: #047857; }
        .pnl-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; white-space: nowrap; }
        .pnl-link { color: var(--ink); text-decoration: none; transition: color .12s ease; }
        .pnl-link:hover { color: var(--red); text-decoration: underline; }
        .pnl-pct { display: flex; align-items: center; justify-content: flex-end; gap: .55rem; }
        .pnl-pct .mini { width: 3.6rem; height: 5px; border-radius: 5px; background: #f1f5f9; overflow: hidden; flex: none; }
        .pnl-pct .mini i { display: block; height: 100%; border-radius: 5px; background: var(--c); }
        .pnl-pct span { min-width: 3.4rem; text-align: right; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); }

        .pnl-empty { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 3.25rem 1.5rem; text-align: center; }
        .pnl-empty h3 { margin: 0; font-size: 1rem; font-weight: 800; }
        .pnl-empty p { margin: .35rem auto 0; max-width: 28rem; font-size: .78rem; color: var(--muted); font-weight: 500; }

        /* ---------- T-Format refresh ---------- */
        .pnl .pnl-t-band.is-head { background: #fff; color: var(--ink); border-bottom: 1px solid #cbd5e1; }
        .pnl .pnl-t-band.is-head .pnl-t-col { flex-direction: row; justify-content: flex-start; align-items: center; gap: .55rem; padding: .8rem 1rem; font-size: .72rem; }
        .pnl .pnl-t-band.is-head .pnl-t-col::before { content: ""; width: .55rem; height: .55rem; border-radius: 3px; background: #e11d48; }
        .pnl .pnl-t-band.is-head .pnl-t-col:not(.is-left)::before { background: #2563eb; }
        .pnl .pnl-t-band.is-head span:last-child { display: none; }
        .pnl .pnl-t-col.is-left { border-right: 1px solid #cbd5e1; }
        .pnl .pnl-table th { padding: .5rem 1rem; font-size: .6rem; background: var(--soft); }
        .pnl .pnl-table tr.sec td { background: #fff; box-shadow: none; border-top: 0; border-bottom: 2px solid color-mix(in srgb, var(--c) 45%, #fff); color: color-mix(in srgb, var(--c) 75%, #0f172a); padding: 1.1rem 1rem .45rem; font-size: .66rem; }
        .pnl .pnl-table td { padding-top: .5rem; padding-bottom: .5rem; }
        .pnl .pnl-table tr.grp { background: #fff; }
        .pnl .pnl-table tr.grp:hover, .pnl .pnl-table tr.acc:hover { background: var(--soft); }
        .pnl .pnl-table .pnl-ref { background: transparent; border: 0; padding: 0; font-weight: 600; color: var(--muted); }
        .pnl .pnl-table tr.acc .num { font-weight: 500; }
        .pnl .pnl-table tr.subtot td { border-top: 1px solid #cbd5e1; font-weight: 700; }
        .pnl .pnl-table tr.carry td, .pnl .pnl-table tr.carry-loss td { font-size: .82rem; padding-top: .7rem; padding-bottom: .7rem; }
        .pnl .pnl-table tr.bal-sub td { background: #fff; border-top: 1px solid var(--ink); border-bottom: 3px double var(--ink); }
        .pnl .pnl-t-band.is-grand { background: #f1f5f9; border-top: 0; }
        .pnl .pnl-t-band.is-grand .pnl-t-col { flex-direction: row; flex-wrap: wrap; justify-content: space-between; align-items: center; padding: 1rem; font-size: .75rem; letter-spacing: .05em; }
        .pnl .pnl-t-band.is-grand .pnl-mono { font-size: 1.05rem; letter-spacing: 0; white-space: nowrap; }
        @media (max-width: 960px) {
            .pnl .pnl-t-col.is-left { border-right: 0; border-bottom: 1px solid #cbd5e1; }
        }

        @media (prefers-reduced-motion: reduce) { .pnl *, .pnl *::before, .pnl *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead + controls ============ --}}
    <div class="pnl-mast">
        <div>
            <h1 class="pnl-title font-heading">Profit &amp; Loss</h1>
            <p class="pnl-sub">Income, cost of sales, expenses and net result with margin analysis (OMR)</p>
        </div>

        <div class="pnl-ctrls">
            <input type="date" wire:model.live="date_from" class="pnl-date" aria-label="From date">
            <span class="pnl-to">to</span>
            <input type="date" wire:model.live="date_to" class="pnl-date" aria-label="To date">

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="pnl-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            <button wire:click="clearFilters" type="button" class="pnl-ghost" title="Reset filters">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Reset</span>
            </button>

            @if($t)
                @php
                    $printQuery = array_filter([
                        'date_from' => $date_from,
                        'date_to' => $date_to,
                        'branch_filter' => $branch_filter !== '' ? $branch_filter : null,
                    ], fn ($v) => $v !== null && $v !== '');
                @endphp

                <a href="{{ route('finance.reports.profit-loss.pdf', $printQuery) }}" target="_blank" rel="noopener" class="pnl-btn">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    <span>Export PDF</span>
                </a>

                <a href="{{ route('finance.reports.profit-loss.excel', $printQuery) }}" class="pnl-btn-excel">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>Export Excel</span>
                </a>
            @endif
        </div>
    </div>

    @if(! empty($dateError))
        <div class="pnl-err">{{ $dateError }}</div>
    @endif

    @if(! $t)
        <div class="pnl-empty">
            <h3 class="font-heading">No report to show</h3>
            <p>Choose a valid date range to generate the profit &amp; loss statement.</p>
        </div>
    @else

        {{-- ============ Hero: story + 100-square waffle ============ --}}
        <section class="pnl-hero">
            <div class="pnl-hero-grid">
                <div>
                    <div class="pnl-eyebrow">Net result &middot; {{ $report['date_from'] }} &rarr; {{ $report['date_to'] }}</div>
                    <div class="pnl-net {{ $net < 0 ? 'is-bad' : '' }}"><span>{{ number_format($net, 3) }}</span><small>OMR</small></div>
                    <div class="pnl-mood is-{{ $mood[1] }}"><i></i>{{ $mood[0] }} &middot; {{ number_format($netPct, 1) }}% net margin</div>
                    <p class="pnl-story">
                        @if($inc > 0)
                            For every <b>OMR 1.000</b> earned,
                            @if($net >= 0)
                                <b>{{ number_format($baisa($net)) }} baisa</b> stayed as profit.
                            @else
                                <b>{{ number_format(abs($baisa($net))) }} baisa</b> was lost.
                            @endif
                            Cost of sales took {{ number_format($baisa($cogs)) }} and operating expenses {{ number_format($baisa($opex)) }}.
                        @else
                            No income was recorded in this period.
                        @endif
                    </p>

                    <div class="pnl-hstats">
                        <button type="button" class="pnl-hstat" style="--c: {{ $C['income'] }}" @click="tab = 'income'; $nextTick(() => $refs.stmt.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
                            <div class="k">Income</div>
                            <div class="v">{{ number_format($inc, 3) }}</div>
                            <div class="p">View income &rarr;</div>
                        </button>
                        <button type="button" class="pnl-hstat" style="--c: {{ $C['good'] }}" @click="tab = 'cogs'; $nextTick(() => $refs.stmt.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
                            <div class="k">Gross profit</div>
                            <div class="v">{{ number_format($gp, 3) }}</div>
                            <div class="p">{{ number_format($gpPct, 1) }}% margin</div>
                        </button>
                        <button type="button" class="pnl-hstat" style="--c: {{ $C['opex'] }}" @click="tab = 'opex'; $nextTick(() => $refs.stmt.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
                            <div class="k">Op. expenses</div>
                            <div class="v">{{ number_format($opex, 3) }}</div>
                            <div class="p">{{ number_format((float) $t['opex_pct'], 1) }}% of income</div>
                        </button>
                    </div>
                </div>

                @if($inc > 0 && count($wfCells) === 100)
                    <div class="pnl-wf-wrap">
                        <div class="pnl-wf" role="img" aria-label="100 squares showing how income is split">
                            @foreach($wfCells as $i => $c)
                                <i style="--c: {{ $c[1] }}; --i: {{ $i }}" :class="wf && wf !== '{{ $c[0] }}' ? 'is-dim' : ''"></i>
                            @endforeach
                        </div>
                        <div class="pnl-wf-leg">
                            <h4>Every square = 1% of income<span>Hover a line to find it</span></h4>
                            @foreach($wfDefs as $d)
                                <div style="--c: {{ $d[3] }}" @mouseenter="wf = '{{ $d[0] }}'" @mouseleave="wf = null">
                                    <i></i><span>{{ $d[1] }}</span><b>{{ number_format($d[2] / $inc * 100, 1) }}%</b>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </section>

        {{-- ============ Money flow (Sankey) ============ --}}
        @if($sk)
            <div class="pnl-panel">
                <div class="pnl-panel-head">
                    <div>
                        <h3 class="font-heading">Money flow</h3>
                        <p>Follow every rial: where income comes from, where it goes, and what is left. Hover a ribbon to isolate it.</p>
                    </div>
                </div>
                <div class="pnl-sk-scroll">
                    <svg class="pnl-sk" viewBox="0 0 886 {{ round($sk['H']) }}" role="img" aria-label="Money flow from income sources to costs and net profit">
                        <text class="cap" x="{{ $sk['xL'] - 10 }}" y="14" text-anchor="end">Where it comes from</text>
                        <text class="cap" x="{{ $sk['xM'] + $sk['nw'] / 2 }}" y="14" text-anchor="middle">Total inflow</text>
                        <text class="cap" x="{{ $sk['xR'] + $sk['nw'] + 10 }}" y="14" text-anchor="start">Where it goes</text>

                        @foreach($sk['L'] as $n)
                            <g class="it">
                                <path class="lk" d="{{ $n['d'] }}" fill="{{ $n['color'] }}"><title>{{ $n['name'] }}: {{ number_format($n['val'], 3) }} OMR</title></path>
                                <rect x="{{ $sk['xL'] }}" y="{{ round($n['y'], 1) }}" width="{{ $sk['nw'] }}" height="{{ round($n['h'], 1) }}" rx="4" fill="{{ $n['color'] }}"/>
                                @if($n['url'])<a href="{{ $n['url'] }}">@endif
                                    <text class="nm" x="{{ $sk['xL'] - 10 }}" y="{{ round($n['y'] + $n['h'] / 2 - 1, 1) }}" text-anchor="end">{{ \Illuminate\Support\Str::limit($n['name'], 26) }}</text>
                                @if($n['url'])</a>@endif
                                <text class="vl" x="{{ $sk['xL'] - 10 }}" y="{{ round($n['y'] + $n['h'] / 2 + 11, 1) }}" text-anchor="end">{{ number_format($n['val'], 3) }} · {{ number_format($n['val'] / $skT * 100, 1) }}%</text>
                            </g>
                        @endforeach

                        <rect x="{{ $sk['xM'] }}" y="{{ round($sk['yM'], 1) }}" width="{{ $sk['nw'] }}" height="{{ round($sk['hM'], 1) }}" rx="4" fill="{{ $C['mid'] }}"/>
                        <text class="nm" x="{{ $sk['xM'] + $sk['nw'] / 2 }}" y="{{ round($sk['yM'] - 18, 1) }}" text-anchor="middle">{{ number_format($skT, 3) }}</text>
                        <text class="vl" x="{{ $sk['xM'] + $sk['nw'] / 2 }}" y="{{ round($sk['yM'] - 6, 1) }}" text-anchor="middle">OMR in total</text>

                        @foreach($sk['R'] as $n)
                            <g class="it">
                                <path class="lk" d="{{ $n['d'] }}" fill="{{ $n['color'] }}"><title>{{ $n['name'] }}: {{ number_format($n['val'], 3) }} OMR</title></path>
                                <rect x="{{ $sk['xR'] }}" y="{{ round($n['y'], 1) }}" width="{{ $sk['nw'] }}" height="{{ round($n['h'], 1) }}" rx="4" fill="{{ $n['color'] }}"/>
                                @if($n['url'])<a href="{{ $n['url'] }}">@endif
                                    <text class="nm" x="{{ $sk['xR'] + $sk['nw'] + 10 }}" y="{{ round($n['y'] + $n['h'] / 2 - 1, 1) }}">{{ \Illuminate\Support\Str::limit($n['name'], 26) }}</text>
                                @if($n['url'])</a>@endif
                                <text class="vl" x="{{ $sk['xR'] + $sk['nw'] + 10 }}" y="{{ round($n['y'] + $n['h'] / 2 + 11, 1) }}">{{ number_format($n['val'], 3) }} · {{ number_format($n['val'] / $skT * 100, 1) }}%</text>
                            </g>
                        @endforeach
                    </svg>
                </div>
            </div>
        @endif

        {{-- ============ Statement (T-Format) + side rail ============ --}}
        <div class="pnl-main">

            <div class="pnl-panel" x-ref="stmt">
                <div class="pnl-panel-head">
                    <div>
                        <h3 class="font-heading">Trading &amp; Profit &amp; Loss Account (T-Format)</h3>
                        <p>Expenses on the left (Direct Costs, Gross Profit c/d, Indirect Costs, Net Profit) balanced against Income on the right (Sales &amp; Other Income, Net Loss). Click any account to open its ledger.</p>
                    </div>
                </div>

                <div class="pnl-tools">
                    <div class="pnl-tabs">
                        <button type="button" class="pnl-tab" :class="tab === 'all' ? 'is-on' : ''" @click="tab = 'all'">All</button>
                        @foreach($sections as $sec)
                            <button type="button" class="pnl-tab" style="--c: {{ $sec['color'] }}" :class="tab === '{{ $sec['tab'] }}' ? 'is-on' : ''" @click="tab = '{{ $sec['tab'] }}'">
                                <i></i>{{ $sec['title'] }}<b>{{ $tabCounts[$sec['tab']] }}</b>
                            </button>
                        @endforeach
                    </div>
                    <div class="pnl-tools-r">
                        <div class="pnl-find">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            <input type="text" x-model="q" placeholder="Find account or code">
                        </div>
                        <button type="button" class="pnl-chip-btn" @click="$dispatch('pnl-toggle', { open: true })">Expand</button>
                        <button type="button" class="pnl-chip-btn" @click="$dispatch('pnl-toggle', { open: false })">Collapse</button>
                    </div>
                </div>

                <div class="pnl-scroll">
                    {{-- T-Format Side Headers --}}
                    <div class="pnl-t-band is-head">
                        <div class="pnl-t-col is-left">
                            <span>EXPENSES (Debit)</span>
                            <span style="font-size: .64rem; opacity: .75;">OMR</span>
                        </div>
                        <div class="pnl-t-col">
                            <span>INCOME (Credit)</span>
                            <span style="font-size: .64rem; opacity: .75;">OMR</span>
                        </div>
                    </div>

                    {{-- Tier 1: Trading Account (Direct Costs + Gross Profit c/d vs Sales & Operating Income) --}}
                    <div class="pnl-t-band" x-show="tab === 'all' || tab === 'cogs' || tab === 'income'">
                        {{-- LEFT: Direct Costs + Gross Profit c/d --}}
                        <div class="pnl-t-col is-left">
                            <div class="pnl-t-grow" x-show="tab === 'all' || tab === 'cogs'">
                                <table class="pnl-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 5.5rem">Code</th>
                                            <th>Particulars</th>
                                            <th class="r">Amount (OMR)</th>
                                            <th class="r">% Inc.</th>
                                        </tr>
                                    </thead>
                                    <tbody style="--c: {{ $C['cogs'] }}">
                                        <tr class="sec"><td colspan="4">Direct Costs (Cost of Sales)</td></tr>
                                    </tbody>
                                    @forelse($report['direct_costs']['groups'] as $g)
                                        @php
                                            $gTotal = (float) $g['subtotal'];
                                            $gPct = $g['pct_of_income'] ?? null;
                                        @endphp
                                        <tbody style="--c: {{ $C['cogs'] }}" x-data="{ open: true }" @pnl-toggle.window="open = $event.detail.open">
                                            <tr class="grp" @click="open = !open">
                                                <td class="pnl-mono">{{ $g['group_code'] }}</td>
                                                <td><span class="chev" :class="open ? 'is-open' : ''">&#9656;</span>{{ $g['group_name'] }}</td>
                                                <td class="r num {{ $gTotal < 0 ? 'neg' : '' }}">{{ number_format($gTotal, 3) }}</td>
                                                <td class="r num">{{ $gPct !== null ? number_format((float) $gPct, 2) . '%' : '' }}</td>
                                            </tr>
                                            @foreach($g['accounts'] as $a)
                                                <tr class="acc" data-s="{{ strtolower($a['account_code'] . ' ' . $a['account_name']) }}" x-show="(open || q !== '') && (q.trim() === '' || $el.dataset.s.includes(q.toLowerCase().trim()))">
                                                    <td><span class="pnl-ref">{{ $a['account_code'] }}</span></td>
                                                    <td><a href="{{ $glUrl($a) }}" class="pnl-link">{{ $a['account_name'] }}</a></td>
                                                    <td class="r num {{ (float) $a['amount'] < 0 ? 'neg' : '' }}">{{ number_format((float) $a['amount'], 3) }}</td>
                                                    <td class="r">
                                                        <div class="pnl-pct">
                                                            <div class="mini"><i style="width: {{ min(100, abs((float) $a['pct_of_income'])) }}%"></i></div>
                                                            <span>{{ number_format((float) $a['pct_of_income'], 2) }}%</span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    @empty
                                        <tbody><tr><td colspan="4" style="text-align: center; color: var(--faint); padding: 1rem;">No direct costs recorded.</td></tr></tbody>
                                    @endforelse
                                    <tbody>
                                        <tr class="subtot">
                                            <td></td>
                                            <td>Total Direct Costs</td>
                                            <td class="r num">{{ number_format($cogs, 3) }}</td>
                                            <td class="r num">{{ number_format((float) $t['direct_costs_pct'], 2) }}%</td>
                                        </tr>
                                        @if($gp >= 0)
                                            <tr class="carry">
                                                <td></td>
                                                <td>Gross Profit c/d</td>
                                                <td class="r num" style="color: inherit">{{ number_format($gp, 3) }}</td>
                                                <td class="r num" style="color: inherit">{{ number_format($gpPct, 2) }}%</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            <table class="pnl-table" x-show="tab === 'all'">
                                <tbody>
                                    <tr class="bal-sub">
                                        <td>Trading Total</td>
                                        <td class="r num" style="width: 8rem">{{ number_format((float) $t['trading_side_total'], 3) }}</td>
                                        <td style="width: 5.5rem"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        {{-- RIGHT: Sales & Operating Income (+ Gross Loss c/d if < 0) --}}
                        <div class="pnl-t-col">
                            <div class="pnl-t-grow" x-show="tab === 'all' || tab === 'income'">
                                <table class="pnl-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 5.5rem">Code</th>
                                            <th>Particulars</th>
                                            <th class="r">Amount (OMR)</th>
                                            <th class="r">% Inc.</th>
                                        </tr>
                                    </thead>
                                    <tbody style="--c: {{ $C['income'] }}">
                                        <tr class="sec"><td colspan="4">Sales &amp; Operating Income</td></tr>
                                    </tbody>
                                    @forelse($report['income']['operating_groups'] as $g)
                                        @php
                                            $gTotal = (float) $g['subtotal'];
                                            $gPct = $g['pct_of_income'] ?? null;
                                        @endphp
                                        <tbody style="--c: {{ $C['income'] }}" x-data="{ open: true }" @pnl-toggle.window="open = $event.detail.open">
                                            <tr class="grp" @click="open = !open">
                                                <td class="pnl-mono">{{ $g['group_code'] }}</td>
                                                <td><span class="chev" :class="open ? 'is-open' : ''">&#9656;</span>{{ $g['group_name'] }}</td>
                                                <td class="r num {{ $gTotal < 0 ? 'neg' : '' }}">{{ number_format($gTotal, 3) }}</td>
                                                <td class="r num">{{ $gPct !== null ? number_format((float) $gPct, 2) . '%' : '' }}</td>
                                            </tr>
                                            @foreach($g['accounts'] as $a)
                                                <tr class="acc" data-s="{{ strtolower($a['account_code'] . ' ' . $a['account_name']) }}" x-show="(open || q !== '') && (q.trim() === '' || $el.dataset.s.includes(q.toLowerCase().trim()))">
                                                    <td><span class="pnl-ref">{{ $a['account_code'] }}</span></td>
                                                    <td><a href="{{ $glUrl($a) }}" class="pnl-link">{{ $a['account_name'] }}</a></td>
                                                    <td class="r num {{ (float) $a['amount'] < 0 ? 'neg' : '' }}">{{ number_format((float) $a['amount'], 3) }}</td>
                                                    <td class="r">
                                                        <div class="pnl-pct">
                                                            <div class="mini"><i style="width: {{ min(100, abs((float) $a['pct_of_income'])) }}%"></i></div>
                                                            <span>{{ number_format((float) $a['pct_of_income'], 2) }}%</span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    @empty
                                        <tbody><tr><td colspan="4" style="text-align: center; color: var(--faint); padding: 1rem;">No operating income recorded.</td></tr></tbody>
                                    @endforelse
                                    <tbody>
                                        <tr class="subtot">
                                            <td></td>
                                            <td>Total Sales &amp; Operating Income</td>
                                            <td class="r num">{{ number_format($inc, 3) }}</td>
                                            <td class="r num">{{ number_format((float) $t['income_pct'], 2) }}%</td>
                                        </tr>
                                        @if($gp < 0)
                                            <tr class="carry-loss">
                                                <td></td>
                                                <td>Gross Loss c/d</td>
                                                <td class="r num" style="color: inherit">{{ number_format(abs($gp), 3) }}</td>
                                                <td class="r num" style="color: inherit">{{ number_format(abs($gpPct), 2) }}%</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            <table class="pnl-table" x-show="tab === 'all'">
                                <tbody>
                                    <tr class="bal-sub">
                                        <td>Trading Total</td>
                                        <td class="r num" style="width: 8rem">{{ number_format((float) $t['trading_side_total'], 3) }}</td>
                                        <td style="width: 5.5rem"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Tier 2: Profit & Loss Account (Indirect Costs + Net Profit vs Gross Profit b/d + Other Income + Net Loss) --}}
                    <div class="pnl-t-band" x-show="tab === 'all' || tab === 'opex' || tab === 'other'">
                        {{-- LEFT: Gross Loss b/d (if < 0) + Indirect Costs + Net Profit (if >= 0) --}}
                        <div class="pnl-t-col is-left">
                            <div class="pnl-t-grow" x-show="tab === 'all' || tab === 'opex'">
                                <table class="pnl-table">
                                    <tbody>
                                        @if($gp < 0)
                                            <tr class="carry-loss">
                                                <td style="width: 5.5rem"></td>
                                                <td>Gross Loss b/d</td>
                                                <td class="r num" style="color: inherit">{{ number_format(abs($gp), 3) }}</td>
                                                <td class="r num" style="color: inherit; width: 6rem">{{ number_format(abs($gpPct), 2) }}%</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                    <tbody style="--c: {{ $C['opex'] }}">
                                        <tr class="sec"><td colspan="4">Indirect Costs (Operating &amp; Overheads)</td></tr>
                                    </tbody>
                                    @forelse($report['indirect_costs']['groups'] as $g)
                                        @php
                                            $gTotal = (float) $g['subtotal'];
                                            $gPct = $g['pct_of_income'] ?? null;
                                        @endphp
                                        <tbody style="--c: {{ $C['opex'] }}" x-data="{ open: true }" @pnl-toggle.window="open = $event.detail.open">
                                            <tr class="grp" @click="open = !open">
                                                <td class="pnl-mono" style="width: 5.5rem">{{ $g['group_code'] }}</td>
                                                <td><span class="chev" :class="open ? 'is-open' : ''">&#9656;</span>{{ $g['group_name'] }}</td>
                                                <td class="r num {{ $gTotal < 0 ? 'neg' : '' }}">{{ number_format($gTotal, 3) }}</td>
                                                <td class="r num" style="width: 6rem">{{ $gPct !== null ? number_format((float) $gPct, 2) . '%' : '' }}</td>
                                            </tr>
                                            @foreach($g['accounts'] as $a)
                                                <tr class="acc" data-s="{{ strtolower($a['account_code'] . ' ' . $a['account_name']) }}" x-show="(open || q !== '') && (q.trim() === '' || $el.dataset.s.includes(q.toLowerCase().trim()))">
                                                    <td><span class="pnl-ref">{{ $a['account_code'] }}</span></td>
                                                    <td><a href="{{ $glUrl($a) }}" class="pnl-link">{{ $a['account_name'] }}</a></td>
                                                    <td class="r num {{ (float) $a['amount'] < 0 ? 'neg' : '' }}">{{ number_format((float) $a['amount'], 3) }}</td>
                                                    <td class="r">
                                                        <div class="pnl-pct">
                                                            <div class="mini"><i style="width: {{ min(100, abs((float) $a['pct_of_income'])) }}%"></i></div>
                                                            <span>{{ number_format((float) $a['pct_of_income'], 2) }}%</span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    @empty
                                        <tbody><tr><td colspan="4" style="text-align: center; color: var(--faint); padding: 1rem;">No indirect costs recorded.</td></tr></tbody>
                                    @endforelse
                                    <tbody>
                                        <tr class="subtot">
                                            <td></td>
                                            <td>Total Indirect Costs</td>
                                            <td class="r num">{{ number_format($opex, 3) }}</td>
                                            <td class="r num">{{ number_format((float) $t['indirect_costs_pct'], 2) }}%</td>
                                        </tr>
                                        @if($net >= 0)
                                            <tr class="carry">
                                                <td></td>
                                                <td>Net Profit</td>
                                                <td class="r num" style="color: inherit">{{ number_format($net, 3) }}</td>
                                                <td class="r num" style="color: inherit">{{ number_format($netPct, 2) }}%</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            <table class="pnl-table" x-show="tab === 'all'">
                                <tbody>
                                    <tr class="bal-sub">
                                        <td>Profit &amp; Loss Total</td>
                                        <td class="r num" style="width: 8rem">{{ number_format((float) $t['pnl_side_total'], 3) }}</td>
                                        <td style="width: 5.5rem"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        {{-- RIGHT: Gross Profit b/d (if >= 0) + Other Income + Net Loss (if < 0) --}}
                        <div class="pnl-t-col">
                            <div class="pnl-t-grow" x-show="tab === 'all' || tab === 'other'">
                                <table class="pnl-table">
                                    <tbody>
                                        @if($gp >= 0)
                                            <tr class="carry">
                                                <td style="width: 5.5rem"></td>
                                                <td>Gross Profit b/d</td>
                                                <td class="r num" style="color: inherit">{{ number_format($gp, 3) }}</td>
                                                <td class="r num" style="color: inherit; width: 6rem">{{ number_format($gpPct, 2) }}%</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                    <tbody style="--c: {{ $C['other'] }}">
                                        <tr class="sec"><td colspan="4">Other Income / Gains</td></tr>
                                    </tbody>
                                    @forelse($report['income']['other_groups'] as $g)
                                        @php
                                            $gTotal = (float) $g['subtotal'];
                                            $gPct = $g['pct_of_income'] ?? null;
                                        @endphp
                                        <tbody style="--c: {{ $C['other'] }}" x-data="{ open: true }" @pnl-toggle.window="open = $event.detail.open">
                                            <tr class="grp" @click="open = !open">
                                                <td class="pnl-mono" style="width: 5.5rem">{{ $g['group_code'] }}</td>
                                                <td><span class="chev" :class="open ? 'is-open' : ''">&#9656;</span>{{ $g['group_name'] }}</td>
                                                <td class="r num {{ $gTotal < 0 ? 'neg' : '' }}">{{ number_format($gTotal, 3) }}</td>
                                                <td class="r num" style="width: 6rem">{{ $gPct !== null ? number_format((float) $gPct, 2) . '%' : '' }}</td>
                                            </tr>
                                            @foreach($g['accounts'] as $a)
                                                <tr class="acc" data-s="{{ strtolower($a['account_code'] . ' ' . $a['account_name']) }}" x-show="(open || q !== '') && (q.trim() === '' || $el.dataset.s.includes(q.toLowerCase().trim()))">
                                                    <td><span class="pnl-ref">{{ $a['account_code'] }}</span></td>
                                                    <td><a href="{{ $glUrl($a) }}" class="pnl-link">{{ $a['account_name'] }}</a></td>
                                                    <td class="r num {{ (float) $a['amount'] < 0 ? 'neg' : '' }}">{{ number_format((float) $a['amount'], 3) }}</td>
                                                    <td class="r">
                                                        <div class="pnl-pct">
                                                            <div class="mini"><i style="width: {{ min(100, abs((float) $a['pct_of_income'])) }}%"></i></div>
                                                            <span>{{ number_format((float) $a['pct_of_income'], 2) }}%</span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    @empty
                                        <tbody><tr><td colspan="4" style="text-align: center; color: var(--faint); padding: 1rem;">No other income recorded.</td></tr></tbody>
                                    @endforelse
                                    <tbody>
                                        <tr class="subtot">
                                            <td></td>
                                            <td>Total Other Income</td>
                                            <td class="r num {{ $oth < 0 ? 'neg' : '' }}">{{ number_format($oth, 3) }}</td>
                                            <td class="r num">{{ number_format((float) $t['other_pct'], 2) }}%</td>
                                        </tr>
                                        @if($net < 0)
                                            <tr class="carry-loss">
                                                <td></td>
                                                <td>Net Loss</td>
                                                <td class="r num" style="color: inherit">{{ number_format(abs($net), 3) }}</td>
                                                <td class="r num" style="color: inherit">{{ number_format(abs($netPct), 2) }}%</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            <table class="pnl-table" x-show="tab === 'all'">
                                <tbody>
                                    <tr class="bal-sub">
                                        <td>Profit &amp; Loss Total</td>
                                        <td class="r num" style="width: 8rem">{{ number_format((float) $t['pnl_side_total'], 3) }}</td>
                                        <td style="width: 5.5rem"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Grand Balancing Footer --}}
                    <div class="pnl-t-band is-grand">
                        <div class="pnl-t-col is-left">
                            <span>TOTAL EXPENSES {{ $net >= 0 ? '+ NET PROFIT' : '' }}</span>
                            <span class="pnl-mono {{ $net < 0 ? 'neg' : '' }}">{{ number_format((float) $t['t_left_total'], 3) }} OMR</span>
                        </div>
                        <div class="pnl-t-col">
                            <span>TOTAL INCOME {{ $net < 0 ? '+ NET LOSS' : '' }}</span>
                            <span class="pnl-mono {{ $net < 0 ? 'neg' : '' }}">{{ number_format((float) $t['t_right_total'], 3) }} OMR</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pnl-rail">

                <div class="pnl-panel">
                    <div class="pnl-panel-head">
                        <div>
                            <h3 class="font-heading">Margin rings</h3>
                            <p>How much of income survives each stage</p>
                        </div>
                    </div>
                    <div class="pnl-body">
                        <div class="pnl-rings">
                            <svg viewBox="0 0 128 128" role="img" aria-label="Concentric margin rings">
                                @foreach($rings as $rg)
                                    @php
                                        $circ = 2 * M_PI * $rg[3];
                                        $dash = max(0, min(100, $rg[1])) / 100 * $circ;
                                    @endphp
                                    <circle cx="64" cy="64" r="{{ $rg[3] }}" fill="none" stroke="#f1f5f9" stroke-width="9"/>
                                    <circle class="arc" cx="64" cy="64" r="{{ $rg[3] }}" fill="none" stroke="{{ $rg[1] < 0 ? $C['bad'] : $rg[2] }}" stroke-width="9" stroke-linecap="round"
                                            stroke-dasharray="{{ $dash }} {{ $circ }}" transform="rotate(-90 64 64)"><title>{{ $rg[0] }}: {{ number_format($rg[1], 1) }}%</title></circle>
                                @endforeach
                            </svg>
                            <div class="pnl-rings-leg">
                                @foreach($rings as $rg)
                                    <div style="--c: {{ $rg[1] < 0 ? $C['bad'] : $rg[2] }}"><i></i><span>{{ $rg[0] }}</span><b>{{ number_format($rg[1], 1) }}%</b></div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pnl-panel">
                    <div class="pnl-panel-head">
                        <div>
                            <h3 class="font-heading">What stands out</h3>
                            <p>Plain-language read of this period</p>
                        </div>
                    </div>
                    <div class="pnl-body">
                        @if(count($insights) === 0)
                            <div class="pnl-hint">Not enough activity to highlight anything yet.</div>
                        @else
                            <div class="pnl-ins">
                                @foreach($insights as $in)
                                    <div class="pnl-in" style="--d: {{ ['ok' => '#10b981', 'info' => '#2563eb', 'warn' => '#f59e0b', 'bad' => '#f43f5e'][$in['tone']] }}">
                                        <i></i>
                                        <div>
                                            @if($in['url'])
                                                <a href="{{ $in['url'] }}">{{ $in['lead'] }}</a>
                                            @else
                                                <b>{{ $in['lead'] }}</b>
                                            @endif
                                            {{ $in['text'] }}
                                        </div>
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