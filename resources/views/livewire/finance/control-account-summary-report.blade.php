<div class="cas">
    <style>
        .cas { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 4rem; }
        .cas *, .cas *::before, .cas *::after { box-sizing: border-box; }
        .cas button, .cas input, .cas select { font-family: inherit; }
        .cas-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .cas-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .cas-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .cas-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .cas-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .cas-date, .cas-sel { height: 2.35rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 600; color: var(--ink); outline: none; }
        .cas-date:focus, .cas-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .cas-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.35rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; }
        .cas-ghost:hover { color: var(--red); border-color: var(--red); }
        .cas-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.35rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; }
        .cas-btn:hover { filter: brightness(.93); }
        .cas-btn svg, .cas-ghost svg { width: .85rem; height: .85rem; }
        .cas-banner { padding: .85rem 1rem; border-radius: .75rem; font-size: .82rem; font-weight: 700; }
        .cas-banner.ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; }
        .cas-banner.bad { background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; }
        .cas-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .cas-scroll { overflow-x: auto; }
        .cas-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .cas-table th { padding: .7rem 1rem; text-align: left; font-size: .65rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); }
        .cas-table td { padding: .8rem 1rem; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
        .cas-table .r { text-align: right; }
        .cas-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: var(--ink); white-space: nowrap; }
        .cas-pill { font-size: .64rem; font-weight: 800; padding: .16rem .55rem; border-radius: .4rem; text-transform: uppercase; letter-spacing: .05em; display: inline-block; }
        .cas-pill.ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .cas-pill.bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .cas-link { color: var(--red); font-weight: 700; text-decoration: none; font-size: .75rem; }
        .cas-link:hover { text-decoration: underline; }
    </style>

    <div class="cas-mast">
        <div>
            <h1 class="cas-title font-heading">Control Account Summary</h1>
            <p class="cas-sub">Receivable &amp; Payable General Ledger control balances vs. AR / AP sub-ledger totals as of {{ $report['as_of'] }} (OMR)</p>
        </div>

        <div class="cas-ctrls">
            <label style="font-size: .75rem; font-weight: 600; color: var(--muted);">As of:</label>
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

            <button wire:click="clearFilters" type="button" class="cas-ghost">Reset</button>

            @php
                $printQuery = array_filter([
                    'as_of' => $report['as_of'],
                    'branch_filter' => $branch_filter !== '' ? $branch_filter : null,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp

            <a href="{{ route('finance.reports.control-account-summary.print', $printQuery) }}" target="_blank" rel="noopener" class="cas-ghost">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Print</span>
            </a>

            <button wire:click="exportCsv" type="button" class="cas-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export CSV</span>
            </button>
        </div>
    </div>

    <div class="cas-banner {{ $report['all_reconciled'] ? 'ok' : 'bad' }}">
        {{ $report['all_reconciled']
            ? 'ALL CONTROL ACCOUNTS RECONCILED: AR and AP General Ledger balances match their respective sub-ledgers as of ' . $report['as_of'] . '.'
            : 'RECONCILIATION VARIANCE DETECTED: One or more control accounts do not match their sub-ledger total as of ' . $report['as_of'] . '.' }}
    </div>

    <div class="cas-panel">
        <div class="cas-scroll">
            <table class="cas-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Control Account</th>
                        <th class="r">GL Balance (OMR)</th>
                        <th class="r">Sub-Ledger Total (OMR)</th>
                        <th class="r">Difference (OMR)</th>
                        <th>Status</th>
                        <th class="r">Sub-Ledger Links</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['rows'] as $row)
                        @php
                            $ageParams = array_filter([
                                'as_of_date' => $report['as_of'],
                                'branch_filter' => $branch_filter !== '' ? $branch_filter : null,
                                'branch_id' => $branch_filter !== '' ? $branch_filter : null,
                            ]);
                        @endphp
                        <tr>
                            <td class="cas-mono" style="font-weight: 700;">{{ $row['account_code'] }}</td>
                            <td style="font-weight: 700; color: var(--ink);">{{ $row['account_name'] }}</td>
                            <td class="r num">{{ number_format((float) $row['gl_balance'], 3) }} <small style="color: var(--faint);">{{ $row['normal_side'] }}</small></td>
                            <td class="r num">{{ number_format((float) $row['subledger_total'], 3) }}</td>
                            <td class="r num" style="color: {{ $row['is_reconciled'] ? '#047857' : '#be123c' }};">
                                {{ number_format((float) $row['difference'], 3) }}
                            </td>
                            <td>
                                <span class="cas-pill {{ $row['is_reconciled'] ? 'ok' : 'bad' }}">
                                    {{ $row['is_reconciled'] ? 'RECONCILED' : 'VARIANCE' }}
                                </span>
                            </td>
                            <td class="r" style="white-space: nowrap;">
                                <a href="{{ route($row['ageing_route'], $ageParams) }}" class="cas-link">{{ $row['ageing_label'] }}</a>
                                <span style="color: var(--faint); margin: 0 .35rem;">&middot;</span>
                                <a href="{{ route($row['ledger_route']) }}" class="cas-link">{{ $row['ledger_label'] }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
