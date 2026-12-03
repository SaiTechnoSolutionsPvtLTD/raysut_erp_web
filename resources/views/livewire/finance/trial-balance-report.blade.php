<div class="fs">
    <style>
        .fs { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 4rem; }
        .fs *, .fs *::before, .fs *::after { box-sizing: border-box; }
        .fs button, .fs input, .fs select { font-family: inherit; }
        .fs-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .fs-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .fs-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .fs-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .fs-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .38rem; }
        .fs-date, .fs-sel { height: 2.15rem; padding: 0 .55rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .74rem; font-weight: 600; color: var(--ink); outline: none; }
        .fs-sel { padding-right: 1.45rem; max-width: 8.5rem; text-overflow: ellipsis; }
        .fs-date:focus, .fs-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .fs-check { display: inline-flex; align-items: center; gap: .35rem; height: 2.15rem; padding: 0 .55rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .72rem; font-weight: 600; color: var(--ink); white-space: nowrap; cursor: pointer; }
        .fs-ghost { display: inline-flex; align-items: center; gap: .3rem; height: 2.15rem; padding: 0 .65rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .73rem; font-weight: 600; color: var(--muted); text-decoration: none; white-space: nowrap; cursor: pointer; }
        .fs-ghost:hover { color: var(--red); border-color: var(--red); }
        .fs-btn { display: inline-flex; align-items: center; gap: .32rem; height: 2.15rem; padding: 0 .72rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .73rem; font-weight: 700; color: #fff; text-decoration: none; white-space: nowrap; cursor: pointer; }
        .fs-btn:hover { filter: brightness(.93); }
        .fs-btn-excel { display: inline-flex; align-items: center; gap: .32rem; height: 2.15rem; padding: 0 .72rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .73rem; font-weight: 700; color: #fff; text-decoration: none; white-space: nowrap; cursor: pointer; }
        .fs-btn-excel:hover { filter: brightness(.93); }
        .fs-btn svg, .fs-btn-excel svg, .fs-ghost svg { width: .8rem; height: .8rem; flex: none; }
        .fs-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .82rem; font-weight: 700; }
        .fs-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
        @media (max-width: 1024px) { .fs-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .fs-sum { grid-template-columns: 1fr; } }
        .fs-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; }
        .fs-label { display: flex; align-items: center; justify-content: space-between; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .fs-big { margin-top: .45rem; display: flex; align-items: baseline; gap: .35rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.18rem; font-weight: 800; color: var(--ink); }
        .fs-big small { font-size: .64rem; font-weight: 700; color: var(--faint); }
        .fs-pill { font-size: .6rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; text-transform: uppercase; }
        .fs-pill.ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .fs-pill.bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .fs-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .fs-scroll { overflow-x: auto; }
        .fs-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .fs-table th { padding: .65rem .85rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .fs-table td { padding: .6rem .85rem; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
        .fs-table .r { text-align: right; }
        .fs-table tr.is-grp td { background: #f8fafc; font-weight: 700; color: var(--ink); }
        .fs-table tbody tr:hover td { background: #f1f5f9; }
        .fs-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .fs-table tfoot td { border-bottom: 0; padding: .75rem .85rem; background: var(--soft); border-top: 2px solid var(--line); font-weight: 800; color: var(--ink); }
        .fs-link { color: var(--ink); text-decoration: none; font-weight: 600; }
        .fs-link:hover { color: var(--red); text-decoration: underline; }
        .fs-type { font-size: .62rem; font-weight: 700; padding: .1rem .4rem; border-radius: .35rem; background: #f1f5f9; color: var(--muted); }
    </style>

    <div class="fs-mast">
        <div>
            <h1 class="fs-title font-heading">Trial Balance</h1>
            <p class="fs-sub">Account-wise Opening, Period Movement, and Closing balances (OMR, 3 decimals)</p>
        </div>

        <div class="fs-ctrls">
            <input type="date" wire:model.live="date_from" class="fs-date" aria-label="From date">
            <span style="color: var(--faint); font-size: .75rem;">to</span>
            <input type="date" wire:model.live="date_to" class="fs-date" aria-label="To date">

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="fs-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            <select wire:model.live="level" class="fs-sel" title="Level">
                <option value="detailed">Detailed (All Levels)</option>
                <option value="summary">Group Summary Only</option>
            </select>

            <label class="fs-check">
                <input type="checkbox" wire:model.live="show_zero">
                <span>Show zero balances</span>
            </label>

            <button wire:click="clearFilters" type="button" class="fs-ghost">Reset</button>

            @php
                $exportQuery = array_filter([
                    'date_from' => $date_from,
                    'date_to' => $date_to,
                    'branch_filter' => $branch_filter !== '' ? $branch_filter : null,
                    'level' => $level,
                    'show_zero' => $show_zero ? 1 : null,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp

            <a href="{{ route('finance.reports.trial-balance.pdf', $exportQuery) }}" target="_blank" rel="noopener" class="fs-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.reports.trial-balance.excel', $exportQuery) }}" class="fs-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    @if($dateError)
        <div class="fs-err">{{ $dateError }}</div>
    @elseif($report)
        @php $t = $report['totals']; @endphp

        @if(! $t['is_balanced'])
            <div class="fs-err">
                UNBALANCED TRIAL BALANCE ALERT: Closing Debits ({{ number_format((float) $t['closing_debit'], 3) }} OMR) do not equal Closing Credits ({{ number_format((float) $t['closing_credit'], 3) }} OMR). Difference: {{ number_format((float) $t['closing_diff'], 3) }} OMR.
            </div>
        @endif

        <div class="fs-sum">
            <div class="fs-card">
                <div class="fs-label"><span>Period Debit</span></div>
                <div class="fs-big">{{ number_format((float) $t['period_debit'], 3) }} <small>OMR</small></div>
            </div>
            <div class="fs-card">
                <div class="fs-label"><span>Period Credit</span></div>
                <div class="fs-big">{{ number_format((float) $t['period_credit'], 3) }} <small>OMR</small></div>
            </div>
            <div class="fs-card">
                <div class="fs-label"><span>Closing Debit</span></div>
                <div class="fs-big">{{ number_format((float) $t['closing_debit'], 3) }} <small>OMR</small></div>
            </div>
            <div class="fs-card">
                <div class="fs-label">
                    <span>Closing Credit</span>
                    <span class="fs-pill {{ $t['is_balanced'] ? 'ok' : 'bad' }}">{{ $t['is_balanced'] ? 'Balanced' : 'Unbalanced' }}</span>
                </div>
                <div class="fs-big">{{ number_format((float) $t['closing_credit'], 3) }} <small>OMR</small></div>
            </div>
        </div>

        <div class="fs-panel">
            <div class="fs-scroll">
                <table class="fs-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Account Name</th>
                            <th>Type</th>
                            <th class="r">Opening Dr</th>
                            <th class="r">Opening Cr</th>
                            <th class="r">Period Dr</th>
                            <th class="r">Period Cr</th>
                            <th class="r">Closing Dr</th>
                            <th class="r">Closing Cr</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $row)
                            @php
                                $glParams = array_filter([
                                    'account_id' => $row['account_id'],
                                    'date_from' => $report['date_from'],
                                    'date_to' => $report['date_to'],
                                    'branch_filter' => $branch_filter !== '' ? $branch_filter : null,
                                ], fn ($v) => $v !== null && $v !== '');
                            @endphp
                            <tr class="{{ $row['is_group'] ? 'is-grp' : '' }}">
                                <td class="fs-mono">{{ $row['account_code'] }}</td>
                                <td style="padding-left: {{ 0.85 + (($row['depth'] ?? 0) * 1.1) }}rem;">
                                    <a href="{{ route('finance.reports.gl-enquiry', $glParams) }}" class="fs-link">
                                        {{ $row['account_name'] }}
                                    </a>
                                    @if($row['is_group'])
                                        <span class="fs-type">Group</span>
                                    @endif
                                </td>
                                <td><span class="fs-type">{{ $row['type_code'] }}</span></td>
                                <td class="r num">{{ $row['opening_debit'] > 0 ? number_format((float) $row['opening_debit'], 3) : '—' }}</td>
                                <td class="r num">{{ $row['opening_credit'] > 0 ? number_format((float) $row['opening_credit'], 3) : '—' }}</td>
                                <td class="r num">{{ $row['period_debit'] > 0 ? number_format((float) $row['period_debit'], 3) : '—' }}</td>
                                <td class="r num">{{ $row['period_credit'] > 0 ? number_format((float) $row['period_credit'], 3) : '—' }}</td>
                                <td class="r num">{{ $row['closing_debit'] > 0 ? number_format((float) $row['closing_debit'], 3) : '—' }}</td>
                                <td class="r num">{{ $row['closing_credit'] > 0 ? number_format((float) $row['closing_credit'], 3) : '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" style="text-align: center; padding: 2rem; color: var(--faint);">
                                    No posted ledger movements or balances found for the selected criteria.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($report['rows']->isNotEmpty())
                        <tfoot>
                            <tr>
                                <td colspan="5">GRAND TOTALS ({{ $report['date_from'] }} to {{ $report['date_to'] }})</td>
                                <td class="r num">{{ number_format((float) $t['period_debit'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $t['period_credit'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $t['closing_debit'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $t['closing_credit'], 3) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif
</div>
