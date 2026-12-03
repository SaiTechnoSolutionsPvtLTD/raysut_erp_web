<div class="cb">
    <style>
        .cb { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .cb *, .cb *::before, .cb *::after { box-sizing: border-box; }
        .cb button, .cb input, .cb select { font-family: inherit; }
        .cb svg { display: block; }
        .cb-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        .cb-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .cb-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .cb-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .cb-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .cb-tabs { display: inline-flex; padding: .25rem; border-radius: .7rem; background: #f1f5f9; border: 1px solid var(--line); gap: .25rem; width: fit-content; }
        .cb-tab { height: 2.1rem; padding: 0 1rem; border: 0; border-radius: .5rem; background: transparent; font-size: .76rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .cb-tab:hover { color: var(--ink); }
        .cb-tab.is-active { background: #fff; color: var(--red); box-shadow: 0 1px 3px rgba(15,23,42,.08); }

        .cb-date { height: 2.25rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 600; color: var(--ink); outline: none; }
        .cb-date:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .cb-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.25rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; }
        .cb-ghost:hover { color: var(--red); border-color: var(--red); }
        .cb-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.25rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; }
        .cb-btn:hover { filter: brightness(.93); }
        .cb-btn-excel { display: inline-flex; align-items: center; gap: .4rem; height: 2.25rem; padding: 0 1rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; }
        .cb-btn-excel:hover { filter: brightness(.93); }
        .cb-btn svg, .cb-btn-excel svg, .cb-ghost svg { width: .85rem; height: .85rem; }

        .cb-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 600; }

        .cb-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
        @media (max-width: 1120px) { .cb-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .cb-sum { grid-template-columns: 1fr; } }
        .cb-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; }
        .cb-label { font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .cb-big { margin-top: .45rem; display: flex; align-items: baseline; gap: .35rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; color: var(--ink); }
        .cb-big small { font-size: .64rem; font-weight: 700; color: var(--faint); }
        .cb-big.is-in { color: #047857; }
        .cb-big.is-out { color: #be123c; }

        .cb-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .cb-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .cb-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .cb-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .cb-scroll { overflow-x: auto; }
        .cb-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .cb-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .cb-table td { padding: .68rem 1rem; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
        .cb-table .r { text-align: right; }
        .cb-table tbody tr:hover { background: var(--soft); }
        .cb-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .cb-table .num.strong { font-weight: 800; }
        .cb-table .num.is-in { color: #047857; }
        .cb-table .num.is-out { color: #be123c; }
        .cb-table tfoot td { border-bottom: 0; padding: .75rem 1rem; background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .cb-open-row { background: #f8fafc; font-weight: 600; }
        .cb-link { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: var(--red); text-decoration: none; }
        .cb-link:hover { text-decoration: underline; }
        .cb-badge { display: inline-flex; padding: .12rem .45rem; border-radius: .35rem; font-size: .62rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; border: 1px solid var(--line); background: #f8fafc; color: #475569; }
        .cb-badge.cash { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .cb-badge.bank { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
        .cb-badge.rev { background: #fff1f2; color: #be123c; border-color: #fecdd3; }
        .cb-empty-row { padding: 2rem 1rem !important; text-align: center; color: var(--faint) !important; }
    </style>

    {{-- Masthead --}}
    <div class="cb-mast">
        <div>
            <h1 class="cb-title font-heading">Cash Book, Bank Book &amp; Summary</h1>
            <p class="cb-sub">Chronological cash &amp; bank ledger movements with opening, running, and closing balances (OMR)</p>
        </div>

        <div class="cb-ctrls">
            @if($tab !== 'summary')
                <div class="w-64" wire:key="cb-picker-{{ $tab }}">
                    <x-searchable-select
                        wire:model.live="account_id"
                        :options="$accountOptions"
                        :clearable="false"
                        placeholder="{{ $tab === 'bank' ? 'Select Bank Account...' : 'Select Cash Account...' }}"
                        emptyText="No matching accounts"
                        class="w-full h-9 rounded-xl" />
                </div>
            @endif

            <input type="date" wire:model.live="date_from" class="cb-date" aria-label="From date" title="From date">
            <span style="color: var(--faint); font-size: .75rem;">to</span>
            <input type="date" wire:model.live="date_to" class="cb-date" aria-label="To date" title="To date">

            <button wire:click="clearFilters" type="button" class="cb-ghost" title="Reset filters">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Reset</span>
            </button>

            @php
                $exportQuery = array_filter([
                    'tab' => $tab,
                    'account_id' => $tab !== 'summary' ? $account_id : null,
                    'date_from' => $fromDate,
                    'date_to' => $toDate,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp

            <a href="{{ route('finance.reports.cash-bank-book.pdf', $exportQuery) }}"
               target="_blank"
               rel="noopener"
               class="cb-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.reports.cash-bank-book.excel', $exportQuery) }}"
               class="cb-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="cb-tabs" role="tablist">
        <button type="button" wire:click="setTab('cash')" class="cb-tab {{ $tab === 'cash' ? 'is-active' : '' }}">Cash Book</button>
        <button type="button" wire:click="setTab('bank')" class="cb-tab {{ $tab === 'bank' ? 'is-active' : '' }}">Bank Book</button>
        <button type="button" wire:click="setTab('summary')" class="cb-tab {{ $tab === 'summary' ? 'is-active' : '' }}">Summary</button>
    </div>

    @if($dateError)
        <div class="cb-err">{{ $dateError }}</div>
    @elseif($tab === 'summary' && $summary)
        @php $tot = $summary['totals']; @endphp

        <div class="cb-sum">
            <div class="cb-card">
                <div class="cb-label">Total Opening</div>
                <div class="cb-big"><span>{{ number_format((float) $tot['opening'], 3) }}</span><small>OMR</small></div>
            </div>
            <div class="cb-card">
                <div class="cb-label">Total Receipts</div>
                <div class="cb-big is-in"><span>{{ number_format((float) $tot['receipts'], 3) }}</span><small>OMR</small></div>
            </div>
            <div class="cb-card">
                <div class="cb-label">Total Payments</div>
                <div class="cb-big is-out"><span>{{ number_format((float) $tot['payments'], 3) }}</span><small>OMR</small></div>
            </div>
            <div class="cb-card">
                <div class="cb-label">Total Closing</div>
                <div class="cb-big"><span>{{ number_format((float) $tot['closing'], 3) }}</span><small>OMR</small></div>
            </div>
        </div>

        <div class="cb-panel">
            <div class="cb-panel-head">
                <div>
                    <h3 class="font-heading">Cash &amp; Bank Accounts Summary</h3>
                    <p>Grouped opening, receipts, payments, and closing balances per cash/bank account</p>
                </div>
                <span class="cb-mono" style="font-size: .74rem; color: var(--muted); font-weight: 700">
                    {{ $summary['date_from'] }} &rarr; {{ $summary['date_to'] }}
                </span>
            </div>

            <div class="cb-scroll">
                <table class="cb-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Code</th>
                            <th>Account Name</th>
                            <th class="r">Opening (OMR)</th>
                            <th class="r">Receipts (OMR)</th>
                            <th class="r">Payments (OMR)</th>
                            <th class="r">Closing (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($summary['rows'] as $row)
                            <tr>
                                <td>
                                    <span class="cb-badge {{ strtolower($row['kind']) }}">{{ $row['kind'] }}</span>
                                </td>
                                <td class="cb-mono" style="font-weight: 700">{{ $row['account_code'] }}</td>
                                <td style="font-weight: 700; color: var(--ink)">{{ $row['account_name'] }}</td>
                                <td class="r num">{{ number_format((float) $row['opening'], 3) }}</td>
                                <td class="r num is-in">{{ number_format((float) $row['receipts'], 3) }}</td>
                                <td class="r num is-out">{{ number_format((float) $row['payments'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $row['closing'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="cb-empty-row">No cash or bank accounts configured.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" style="text-transform: uppercase; font-size: .68rem; letter-spacing: .06em; color: var(--muted)">Grand Total</td>
                            <td class="r num">{{ number_format((float) $tot['opening'], 3) }}</td>
                            <td class="r num is-in">{{ number_format((float) $tot['receipts'], 3) }}</td>
                            <td class="r num is-out">{{ number_format((float) $tot['payments'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $tot['closing'], 3) }} OMR</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @elseif($book)
        <div class="cb-sum">
            <div class="cb-card">
                <div class="cb-label">Opening Balance</div>
                <div class="cb-big"><span>{{ number_format((float) $book['opening_balance'], 3) }}</span><small>OMR</small></div>
            </div>
            <div class="cb-card">
                <div class="cb-label">Total Receipts (Dr)</div>
                <div class="cb-big is-in"><span>{{ number_format((float) $book['total_receipts'], 3) }}</span><small>OMR</small></div>
            </div>
            <div class="cb-card">
                <div class="cb-label">Total Payments (Cr)</div>
                <div class="cb-big is-out"><span>{{ number_format((float) $book['total_payments'], 3) }}</span><small>OMR</small></div>
            </div>
            <div class="cb-card">
                <div class="cb-label">Closing Balance</div>
                <div class="cb-big"><span>{{ number_format((float) $book['closing_balance'], 3) }}</span><small>OMR</small></div>
            </div>
        </div>

        <div class="cb-panel">
            <div class="cb-panel-head">
                <div>
                    <h3 class="font-heading">
                        {{ $tab === 'bank' ? 'Bank Book' : 'Cash Book' }} &mdash; {{ $book['account']->account_code }} {{ $book['account']->account_name }}
                    </h3>
                    <p>Showing posted movements with running balance from {{ $book['date_from'] }} to {{ $book['date_to'] }}</p>
                </div>
                <span class="cb-mono" style="font-size: .74rem; color: var(--muted); font-weight: 700">
                    {{ count($book['rows']) }} {{ \Illuminate\Support\Str::plural('entry', count($book['rows'])) }}
                </span>
            </div>

            <div class="cb-scroll">
                <table class="cb-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Voucher No</th>
                            <th>Type</th>
                            <th>Narration</th>
                            <th>Party</th>
                            <th class="r">Receipt (Dr)</th>
                            <th class="r">Payment (Cr)</th>
                            <th class="r">Balance (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="cb-open-row">
                            <td class="cb-mono">{{ $book['date_from'] }}</td>
                            <td colspan="4">Opening Balance (before {{ $book['date_from'] }})</td>
                            <td class="r num">&mdash;</td>
                            <td class="r num">&mdash;</td>
                            <td class="r num strong">{{ number_format((float) $book['opening_balance'], 3) }}</td>
                        </tr>

                        @forelse($book['rows'] as $row)
                            <tr>
                                <td class="cb-mono" style="white-space: nowrap">{{ $row['date'] }}</td>
                                <td style="white-space: nowrap">
                                    <a href="{{ route('finance.journal-entries', ['search' => $row['search_key']]) }}" class="cb-link">
                                        {{ $row['voucher_no'] }}
                                    </a>
                                    @if($row['status'] === 'REVERSED')
                                        <span class="cb-badge rev" style="margin-left: .25rem">Reversed</span>
                                    @endif
                                </td>
                                <td><span class="cb-badge">{{ $row['type_label'] }}</span></td>
                                <td>{{ $row['narration'] }}</td>
                                <td>{{ $row['party'] }}</td>
                                <td class="r num is-in">
                                    {{ (float) $row['receipt'] > 0 ? number_format((float) $row['receipt'], 3) : '0.000' }}
                                </td>
                                <td class="r num is-out">
                                    {{ (float) $row['payment'] > 0 ? number_format((float) $row['payment'], 3) : '0.000' }}
                                </td>
                                <td class="r num strong">{{ number_format((float) $row['running_balance'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="cb-empty-row">No transactions recorded in this date range.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" style="text-transform: uppercase; font-size: .68rem; letter-spacing: .06em; color: var(--muted)">
                                Totals &amp; Closing Balance
                            </td>
                            <td class="r num is-in">{{ number_format((float) $book['total_receipts'], 3) }}</td>
                            <td class="r num is-out">{{ number_format((float) $book['total_payments'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $book['closing_balance'], 3) }} OMR</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @else
        <div class="cb-panel">
            <div class="cb-empty-row">Please select an account or ensure cash/bank accounts exist in Chart of Accounts.</div>
        </div>
    @endif
</div>
