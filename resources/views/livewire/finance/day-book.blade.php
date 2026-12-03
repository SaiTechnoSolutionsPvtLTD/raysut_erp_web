<div class="db">
    <style>
        .db { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .db *, .db *::before, .db *::after { box-sizing: border-box; }
        .db button, .db input, .db select { font-family: inherit; }
        .db svg { display: block; }
        .db-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        .db-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .db-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .db-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .db-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .38rem; }

        .db-date, .db-sel { height: 2.15rem; padding: 0 .55rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .74rem; font-weight: 600; color: var(--ink); outline: none; }
        .db-sel { padding-right: 1.5rem; max-width: 8.75rem; text-overflow: ellipsis; }
        .db-date:focus, .db-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .db-chk { display: inline-flex; align-items: center; gap: .35rem; height: 2.15rem; padding: 0 .6rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .72rem; font-weight: 600; color: var(--ink); white-space: nowrap; cursor: pointer; }
        .db-chk input { accent-color: var(--red); }
        .db-ghost { display: inline-flex; align-items: center; gap: .3rem; height: 2.15rem; padding: 0 .68rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .73rem; font-weight: 600; color: var(--muted); white-space: nowrap; cursor: pointer; }
        .db-ghost:hover { color: var(--red); border-color: var(--red); }
        .db-btn { display: inline-flex; align-items: center; gap: .32rem; height: 2.15rem; padding: 0 .75rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .73rem; font-weight: 700; color: #fff; text-decoration: none; white-space: nowrap; cursor: pointer; }
        .db-btn:hover { filter: brightness(.93); }
        .db-btn-excel { display: inline-flex; align-items: center; gap: .32rem; height: 2.15rem; padding: 0 .75rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .73rem; font-weight: 700; color: #fff; text-decoration: none; white-space: nowrap; cursor: pointer; }
        .db-btn-excel:hover { filter: brightness(.93); }
        .db-btn svg, .db-btn-excel svg, .db-ghost svg { width: .8rem; height: .8rem; }

        .db-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 600; }
        .db-warn { padding: .75rem 1rem; border-radius: .75rem; border: 1px solid #fde68a; background: #fffbeb; color: #92400e; font-size: .78rem; font-weight: 600; }

        .db-sum { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; }
        @media (max-width: 760px) { .db-sum { grid-template-columns: 1fr; } }
        .db-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; }
        .db-label { font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .db-big { margin-top: .45rem; display: flex; align-items: baseline; gap: .35rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; color: var(--ink); }
        .db-big small { font-size: .64rem; font-weight: 700; color: var(--faint); }

        .db-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .db-scroll { overflow-x: auto; }
        .db-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .db-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .db-table td { padding: .68rem 1rem; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
        .db-table .r { text-align: right; }
        .db-table tbody tr:hover { background: var(--soft); }
        .db-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .db-table .num.strong { font-weight: 800; }
        .db-subrow td { background: #f8fafc; font-weight: 700; border-top: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; }
        .db-table tfoot td { border-bottom: 0; padding: .8rem 1rem; background: #f1f5f9; border-top: 2px solid #cbd5e1; font-weight: 800; }
        .db-link { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: var(--red); text-decoration: none; }
        .db-link:hover { text-decoration: underline; }
        .db-badge { display: inline-flex; padding: .12rem .45rem; border-radius: .35rem; font-size: .62rem; font-weight: 700; text-transform: uppercase; border: 1px solid var(--line); background: #f8fafc; color: #475569; }
        .db-badge.rev { background: #fff1f2; color: #be123c; border-color: #fecdd3; }
        .db-empty { padding: 2rem 1rem; text-align: center; color: var(--faint); }
        @media print { .db-ctrls { display: none; } }
    </style>

    <div class="db-mast">
        <div>
            <h1 class="db-title font-heading">Day Book</h1>
            <p class="db-sub">Chronological register of posted vouchers with daily subtotals and grand totals (OMR)</p>
        </div>

        <div class="db-ctrls">
            <input type="date" wire:model.live="date_from" class="db-date" aria-label="From date" title="From date">
            <span style="color: var(--faint); font-size: .75rem;">to</span>
            <input type="date" wire:model.live="date_to" class="db-date" aria-label="To date" title="To date">

            <select wire:model.live="voucher_type" class="db-sel" title="Voucher Type">
                <option value="">All Categories</option>
                @foreach($categories as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>

            <select wire:model.live="source_filter" class="db-sel" title="Source">
                <option value="">All Sources</option>
                @foreach($sourceLabels as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>

            <label class="db-chk">
                <input type="checkbox" wire:model.live="include_cancelled">
                <span>Include cancelled</span>
            </label>

            <button wire:click="clearFilters" type="button" class="db-ghost">Reset</button>

            @php
                $exportQuery = array_filter([
                    'date_from' => $fromDate,
                    'date_to' => $toDate,
                    'voucher_type' => $voucher_type ?: null,
                    'source_filter' => $source_filter ?: null,
                    'include_cancelled' => $include_cancelled ? 1 : null,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp

            <a href="{{ route('finance.reports.day-book.pdf', $exportQuery) }}"
               target="_blank"
               rel="noopener"
               class="db-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.reports.day-book.excel', $exportQuery) }}"
               class="db-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    @if($dateError)
        <div class="db-err">{{ $dateError }}</div>
    @elseif($report)
        @if(! empty($report['is_truncated']))
            <div class="db-warn">
                Showing first {{ number_format((int) ($report['limit'] ?? 2000)) }} of {{ number_format((int) $report['total_count']) }}, narrow the filters. (Grand totals below reflect all {{ number_format((int) $report['total_count']) }} matching vouchers.)
            </div>
        @endif

        <div class="db-sum">
            <div class="db-card">
                <div class="db-label">Vouchers Listed</div>
                <div class="db-big"><span>{{ $report['grand']['count'] }}</span></div>
            </div>
            <div class="db-card">
                <div class="db-label">Grand Total Debit</div>
                <div class="db-big"><span>{{ number_format((float) $report['grand']['total_debit'], 3) }}</span><small>OMR</small></div>
            </div>
            <div class="db-card">
                <div class="db-label">Grand Total Credit</div>
                <div class="db-big"><span>{{ number_format((float) $report['grand']['total_credit'], 3) }}</span><small>OMR</small></div>
            </div>
        </div>

        <div class="db-panel">
            <div class="db-scroll">
                <table class="db-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Voucher No</th>
                            <th>Type</th>
                            <th>Narration</th>
                            <th>Status</th>
                            <th class="r">Total Debit (OMR)</th>
                            <th class="r">Total Credit (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['days'] as $day)
                            @foreach($day['entries'] as $entry)
                                <tr class="{{ ($entry['is_cancelled'] || ! empty($entry['is_reversal'])) ? 'opacity-75' : '' }}">
                                    <td class="db-mono" style="white-space: nowrap">{{ $entry['date'] }}</td>
                                    <td style="white-space: nowrap">
                                        <a href="{{ route('finance.journal-entries', ['search' => $entry['voucher_no']]) }}" class="db-link">
                                            {{ $entry['voucher_no'] }}
                                        </a>
                                    </td>
                                    <td><span class="db-badge">{{ $entry['type_label'] }}</span></td>
                                    <td>{{ $entry['narration'] }}</td>
                                    <td style="white-space: nowrap">
                                        @if($entry['is_cancelled'])
                                            <span class="db-badge rev">{{ $entry['status'] }}</span>
                                        @else
                                            <span class="db-badge">{{ $entry['status'] }}</span>
                                        @endif
                                        @if(! empty($entry['is_reversal']))
                                            <span class="db-badge rev">REVERSAL</span>
                                        @endif
                                    </td>
                                    <td class="r num">{{ number_format((float) $entry['total_debit'], 3) }}</td>
                                    <td class="r num">{{ number_format((float) $entry['total_credit'], 3) }}</td>
                                </tr>
                            @endforeach
                            <tr class="db-subrow">
                                <td colspan="5">Day Subtotal &mdash; {{ $day['date_label'] }} ({{ $day['count'] }} {{ \Illuminate\Support\Str::plural('voucher', $day['count']) }})</td>
                                <td class="r num strong">{{ number_format((float) $day['subtotal_debit'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $day['subtotal_credit'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="db-empty">No vouchers match the selected date range and filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5">Grand Total ({{ $report['grand']['count'] }} {{ \Illuminate\Support\Str::plural('voucher', $report['grand']['count']) }})</td>
                            <td class="r num strong">{{ number_format((float) $report['grand']['total_debit'], 3) }} OMR</td>
                            <td class="r num strong">{{ number_format((float) $report['grand']['total_credit'], 3) }} OMR</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif
</div>
