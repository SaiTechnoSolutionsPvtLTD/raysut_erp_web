@php
    $t = $report['totals'];

    $branchParam = $branch_filter !== '' ? $branch_filter : null;

    $printQuery = array_filter([
        'as_of'         => $report['as_of'],
        'branch_filter' => $branchParam,
    ], fn ($v) => $v !== null && $v !== '');

    $glBase = [
        'date_from'     => $report['fy_start'],
        'date_to'       => $report['as_of'],
        'branch_filter' => $branchParam,
    ];

    $assets      = (float) $t['assets'];
    $liabilities = (float) $t['liabilities'];
    $equityTotal = (float) $t['equity_total'];
    $liabEq      = (float) $t['liabilities_and_equity'];
    $cyProfit    = (float) $t['current_year_profit'];
    $equityExCy  = $equityTotal - $cyProfit;
    $difference  = (float) $t['difference'];

    // Composition of Liabilities + Equity (share of the combined total)
    $barBase = max($liabEq, 0.0001);
    $wLiab   = max(0, min(100, $liabilities / $barBase * 100));
    $wEq     = max(0, min(100 - $wLiab, $equityExCy / $barBase * 100));
    $wCy     = max(0, min(100 - $wLiab - $wEq, $cyProfit / $barBase * 100));

    $glLink = fn ($id) => route('finance.reports.gl-enquiry', array_filter(array_merge(['account_id' => $id], $glBase)));
    $plLink = route('finance.reports.profit-loss', array_filter([
        'date_from' => $report['fy_start'], 'date_to' => $report['as_of'], 'branch_filter' => $branchParam,
    ]));

    $liabFirst = (bool) config('finance.balance_sheet_liabilities_first', true);

    $liabEqCol = [
        'side_key'    => 'liabilities-equity',
        'total_label' => 'Total liabilities & equity',
        'total'       => $liabEq,
        'sections'    => [
            ['title' => 'Liabilities', 'groups' => $report['liability_groups'], 'empty' => 'No liability balances as of ' . $report['as_of'] . '.', 'subtotal_label' => 'Total liabilities', 'subtotal' => $liabilities],
            ['title' => 'Equity',      'groups' => $report['equity_groups'],    'empty' => null, 'cy' => true, 'subtotal_label' => 'Total equity', 'subtotal' => $equityTotal],
        ],
    ];

    $assetsCol = [
        'side_key'    => 'assets',
        'total_label' => 'Total assets',
        'total'       => $assets,
        'sections'    => [
            ['title' => 'Assets', 'groups' => $report['asset_groups'], 'empty' => 'No asset balances as of ' . $report['as_of'] . '.'],
        ],
    ];

    $columns = $liabFirst ? [$liabEqCol, $assetsCol] : [$assetsCol, $liabEqCol];
@endphp

<div class="bs">
    <style>
        .bs { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .bs *, .bs *::before, .bs *::after { box-sizing: border-box; }
        .bs button, .bs input, .bs select { font-family: inherit; }
        .bs svg { display: block; }
        .bs-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        /* ---------- Masthead + controls ---------- */
        .bs-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .bs-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .bs-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .bs-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .bs-fl { font-size: .75rem; font-weight: 600; color: var(--muted); }
        .bs-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .bs-sel:hover { background: #fff; }
        .bs-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .bs-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; transition: all .15s ease; }
        .bs-ghost:hover { color: var(--red); border-color: var(--red); }
        .bs-ghost svg { width: .85rem; height: .85rem; }
        .bs-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .bs-btn:hover { filter: brightness(.93); }
        .bs-btn-excel { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; transition: filter .15s ease; }
        .bs-btn-excel:hover { filter: brightness(.93); }
        .bs-btn svg, .bs-btn-excel svg { width: .85rem; height: .85rem; }

        .bs-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 700; }

        /* ---------- KPI strip ---------- */
        .bs-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
        @media (max-width: 1024px) { .bs-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .bs-sum { grid-template-columns: 1fr; } }
        .bs-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; }
        .bs-label { font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .bs-big { margin-top: .45rem; display: flex; align-items: baseline; gap: .4rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; letter-spacing: -.01em; }
        .bs-big small { font-family: inherit; font-size: .65rem; font-weight: 700; color: var(--faint); }
        .bs-big.is-good { color: #047857; }
        .bs-big.is-bad { color: #be123c; }

        .bs-pill { font-size: .6rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .bs-pill.is-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .bs-pill.is-bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }

        /* ---------- Panel ---------- */
        .bs-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .bs-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .bs-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .bs-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }

        /* ---------- Composition bar ---------- */
        .bs-comp { padding: 1rem 1.1rem 1.1rem; }
        .bs-bar { display: flex; height: .55rem; border-radius: 9999px; background: #f1f5f9; overflow: hidden; }
        .bs-bar > i { display: block; height: 100%; transition: width .4s ease; }
        .bs-legend { margin-top: .75rem; display: flex; flex-wrap: wrap; gap: .4rem 1.25rem; font-size: .72rem; color: var(--muted); font-weight: 600; }
        .bs-legend span { display: inline-flex; align-items: center; gap: .4rem; }
        .bs-legend i { width: .55rem; height: .55rem; border-radius: 50%; background: var(--c); }
        .bs-legend b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); font-weight: 700; }

        /* ---------- Statement ---------- */
        .bs-stmt { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (max-width: 960px) { .bs-stmt { grid-template-columns: 1fr; } .bs-col + .bs-col { border-left: 0; border-top: 1px solid var(--line); } }
        .bs-col { display: flex; flex-direction: column; min-width: 0; }
        .bs-col + .bs-col { border-left: 1px solid var(--line); }
        .bs-sec { padding: .85rem 1.1rem .4rem; font-size: .64rem; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .bs-sec:not(:first-child) { margin-top: .5rem; }
        .bs-scroll { overflow-x: auto; }
        .bs-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .bs-table td { padding: .5rem 1.1rem; color: #475569; vertical-align: middle; }
        .bs-table .code { width: 4.5rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; color: var(--faint); white-space: nowrap; }
        .bs-table .r { text-align: right; }
        .bs-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .bs-table .num.cr { color: #047857; }
        .bs-table .num.dr { color: #be123c; }
        .bs-table tr.grp td { padding-top: .7rem; font-weight: 800; color: var(--ink); }
        .bs-table tr.grp .code { color: var(--muted); font-weight: 700; }
        .bs-table tr.acc:hover td { background: var(--soft); }
        .bs-table tr.sub td { border-top: 1px solid var(--line); background: var(--soft); font-weight: 800; color: var(--ink); }
        .bs-empty { padding: 1.25rem 1.1rem; font-size: .78rem; color: var(--faint); }
        .bs-link { color: #334155; text-decoration: none; transition: color .12s ease; }
        .bs-link:hover { color: var(--red); text-decoration: underline; }
        .bs-total { margin-top: auto; display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .85rem 1.1rem; border-top: 1px solid var(--line); background: var(--soft); }
        .bs-total span { font-size: .66rem; font-weight: 800; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .bs-total b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .85rem; font-weight: 800; }
        .bs-spacer { height: .5rem; }

        @media (max-width: 640px) { .bs-ctrls { width: 100%; } }
    </style>

    {{-- ============ Masthead + controls ============ --}}
    <div class="bs-mast">
        <div>
            <h1 class="bs-title font-heading">Balance sheet</h1>
            <p class="bs-sub">Statement of financial position as of {{ $report['as_of'] }} &middot; in OMR</p>
        </div>

        <div class="bs-ctrls">
            <label class="bs-fl" for="bs-as-of">As of</label>
            <input id="bs-as-of" type="date" wire:model.live="as_of" class="bs-sel" aria-label="As of date">

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="bs-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            <button wire:click="clearFilters" type="button" class="bs-ghost" title="Reset filters">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Reset</span>
            </button>

            <a href="{{ route('finance.reports.balance-sheet.pdf', $printQuery) }}" target="_blank" rel="noopener" class="bs-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.reports.balance-sheet.excel', $printQuery) }}" class="bs-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    @if(! $t['is_balanced'])
        <div class="bs-err">
            Unbalanced balance sheet: Total assets ({{ number_format($assets, 3) }} OMR) do not equal total liabilities &amp; equity ({{ number_format($liabEq, 3) }} OMR). Difference: {{ number_format($difference, 3) }} OMR.
        </div>
    @endif

    {{-- ============ KPI strip ============ --}}
    <div class="bs-sum">
        <div class="bs-card">
            <div class="bs-label">Total assets</div>
            <div class="bs-big"><span>{{ number_format($assets, 3) }}</span><small>OMR</small></div>
        </div>
        <div class="bs-card">
            <div class="bs-label">Total liabilities</div>
            <div class="bs-big"><span>{{ number_format($liabilities, 3) }}</span><small>OMR</small></div>
        </div>
        <div class="bs-card">
            <div class="bs-label">Total equity</div>
            <div class="bs-big {{ $equityTotal < 0 ? 'is-bad' : '' }}"><span>{{ number_format($equityTotal, 3) }}</span><small>OMR</small></div>
        </div>
        <div class="bs-card">
            <div class="bs-label">Current year P&amp;L</div>
            <div class="bs-big {{ $cyProfit < 0 ? 'is-bad' : 'is-good' }}"><span>{{ number_format($cyProfit, 3) }}</span><small>OMR</small></div>
        </div>
    </div>

    {{-- ============ Statement ============ --}}
    <div class="bs-panel">
        <div class="bs-panel-head">
            <div>
                <h3 class="font-heading">Statement of financial position</h3>
                <p>Assets = Liabilities + Equity + Current year profit</p>
            </div>
            <span class="bs-pill {{ $t['is_balanced'] ? 'is-ok' : 'is-bad' }}">{{ $t['is_balanced'] ? 'Balanced' : 'Unbalanced' }}</span>
        </div>

        {{-- Composition of liabilities + equity --}}
        <div class="bs-comp" style="border-bottom: 1px solid var(--line)">
            <div class="bs-bar" title="Composition of liabilities &amp; equity">
                <i style="width: {{ $wLiab }}%; background: #d97706"></i>
                <i style="width: {{ $wEq }}%; background: #059669"></i>
                <i style="width: {{ $wCy }}%; background: #7c3aed"></i>
            </div>
            <div class="bs-legend">
                <span style="--c: #d97706"><i></i>Liabilities <b>{{ number_format($liabilities, 3) }}</b></span>
                <span style="--c: #059669"><i></i>Equity <b>{{ number_format($equityExCy, 3) }}</b></span>
                <span style="--c: #7c3aed"><i></i>Current year P&amp;L <b>{{ number_format($cyProfit, 3) }}</b></span>
            </div>
        </div>

        <div class="bs-stmt">
            @foreach($columns as $idx => $col)
                <div class="bs-col" data-bs-side="{{ $idx === 0 ? 'left' : 'right' }}" data-bs-section="{{ $col['side_key'] }}">
                    @foreach($col['sections'] as $sec)
                        <div class="bs-sec">{{ $sec['title'] }}</div>

                        <div class="bs-scroll">
                            <table class="bs-table">
                                <tbody>
                                    @forelse($sec['groups'] as $g)
                                        <tr class="grp">
                                            <td class="code">{{ $g['group_code'] }}</td>
                                            <td>{{ $g['group_name'] }}</td>
                                            <td class="r num">{{ number_format((float) $g['subtotal'], 3) }}</td>
                                        </tr>
                                        @foreach($g['accounts'] as $a)
                                            <tr class="acc">
                                                <td class="code">{{ $a['account_code'] }}</td>
                                                <td><a href="{{ $glLink($a['account_id']) }}" class="bs-link">{{ $a['account_name'] }}</a></td>
                                                <td class="r num">{{ number_format((float) $a['balance'], 3) }}</td>
                                            </tr>
                                        @endforeach
                                    @empty
                                        @if($sec['empty'])
                                            <tr><td colspan="3" class="bs-empty" style="padding-left: 1.1rem">{{ $sec['empty'] }}</td></tr>
                                        @endif
                                    @endforelse

                                    @if(! empty($sec['cy']))
                                        <tr class="acc">
                                            <td class="code">CY-PNL</td>
                                            <td>
                                                <a href="{{ $plLink }}" class="bs-link">Current year profit / (loss)</a>
                                            </td>
                                            <td class="r num {{ $cyProfit < 0 ? 'dr' : 'cr' }}">{{ number_format($cyProfit, 3) }}</td>
                                        </tr>
                                    @endif

                                    @if(! empty($sec['subtotal_label']))
                                        <tr class="sub">
                                            <td class="code"></td>
                                            <td>{{ $sec['subtotal_label'] }}</td>
                                            <td class="r num">{{ number_format((float) $sec['subtotal'], 3) }}</td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    @endforeach

                    <div class="bs-spacer"></div>

                    <div class="bs-total">
                        <span>{{ $col['total_label'] }}</span>
                        <b>{{ number_format($col['total'], 3) }} OMR</b>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>