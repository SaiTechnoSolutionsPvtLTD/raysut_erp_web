<div class="vr">
    <style>
        .vr { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .vr *, .vr *::before, .vr *::after { box-sizing: border-box; }
        .vr button, .vr input, .vr select { font-family: inherit; }
        .vr svg { display: block; }
        .vr-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        .vr-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .vr-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .vr-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .vr-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .vr-date, .vr-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 600; color: var(--ink); outline: none; }
        .vr-date:focus, .vr-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .vr-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); text-decoration: none; cursor: pointer; }
        .vr-ghost:hover { color: var(--red); border-color: var(--red); }
        .vr-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; text-decoration: none; cursor: pointer; }
        .vr-btn:hover { filter: brightness(.93); }
        .vr-btn svg, .vr-ghost svg { width: .85rem; height: .85rem; }

        .vr-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 600; }

        .vr-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
        @media (max-width: 1120px) { .vr-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .vr-sum { grid-template-columns: 1fr; } }
        .vr-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; }
        .vr-label { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .vr-big { margin-top: .45rem; display: flex; align-items: baseline; gap: .35rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; color: var(--ink); }
        .vr-big small { font-size: .64rem; font-weight: 700; color: var(--faint); }
        .vr-big.is-good { color: #047857; }
        .vr-big.is-bad { color: #be123c; }
        .vr-note { margin-top: .3rem; font-size: .68rem; color: var(--faint); font-weight: 500; }
        .vr-pill { font-size: .6rem; font-weight: 800; padding: .12rem .45rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; }
        .vr-pill.is-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .vr-pill.is-warn { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }

        .vr-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .vr-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .vr-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .vr-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .vr-scroll { overflow-x: auto; }
        .vr-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .vr-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .vr-table td { padding: .7rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .vr-table .r { text-align: right; }
        .vr-table tbody tr:hover { background: var(--soft); }
        .vr-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .vr-table .num.strong { font-weight: 800; }
        .vr-table .num.is-bad { color: #be123c; }
        .vr-table .num.is-good { color: #047857; }
        .vr-table tfoot td { border-bottom: 0; padding: .75rem 1rem; background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .vr-foot-note { padding: .65rem 1rem; background: #f8fafc; border-top: 1px solid var(--line); font-size: .72rem; color: var(--muted); }
        .vr-empty-row { padding: 2rem 1rem !important; text-align: center; color: var(--faint) !important; }
    </style>

    {{-- Masthead + filters --}}
    <div class="vr-mast">
        <div>
            <h1 class="vr-title font-heading">VAT Return</h1>
            <p class="vr-sub">Output VAT on sales, input VAT on purchases, net payable/refundable, and GL reconciliation (OMR)</p>
        </div>

        <div class="vr-ctrls">
            <input type="date" wire:model.live="date_from" class="vr-date" aria-label="From date" title="From date">
            <span style="color: var(--faint); font-size: .75rem;">to</span>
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

            @php
                $printQuery = array_filter([
                    'date_from' => $date_from,
                    'date_to'   => $date_to,
                    'branch_id' => $branch_filter !== '' ? $branch_filter : null,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp

            <a href="{{ route('finance.reports.vat-return.print', $printQuery) }}"
               target="_blank"
               rel="noopener"
               class="vr-ghost">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Print View</span>
            </a>

            <button wire:click="exportCsv" type="button" class="vr-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export CSV</span>
            </button>
        </div>
    </div>

    @if($dateError)
        <div class="vr-err">{{ $dateError }}</div>
    @elseif($report)
        @php
            $t = $report['totals'];
            $rec = $report['reconciliation'];
        @endphp

        {{-- Summary cards --}}
        <div class="vr-sum">
            <div class="vr-card">
                <div class="vr-label"><span>Output VAT (Sales)</span></div>
                <div class="vr-big"><span>{{ number_format((float) $t['output_vat'], 3) }}</span><small>OMR</small></div>
                <div class="vr-note">Taxable sales: {{ number_format((float) $t['sales_taxable'], 3) }} OMR &middot; {{ $t['sales_doc_count'] }} docs</div>
            </div>

            <div class="vr-card">
                <div class="vr-label"><span>Input VAT (Purchases)</span></div>
                <div class="vr-big"><span>{{ number_format((float) $t['input_vat'], 3) }}</span><small>OMR</small></div>
                <div class="vr-note">Taxable purchases: {{ number_format((float) $t['purchases_taxable'], 3) }} OMR &middot; {{ $t['purchases_doc_count'] }} docs</div>
            </div>

            <div class="vr-card">
                <div class="vr-label">
                    <span>Net VAT {{ $t['net_position'] === 'REFUNDABLE' ? 'Refundable' : 'Payable' }}</span>
                </div>
                <div class="vr-big {{ (float) $t['net_vat'] < 0 ? 'is-good' : '' }}">
                    <span>{{ number_format((float) $t['net_vat'], 3) }}</span><small>OMR</small>
                </div>
                <div class="vr-note">Output VAT minus Input VAT</div>
            </div>

            <div class="vr-card">
                <div class="vr-label">
                    <span>GL Reconciliation</span>
                    <span class="vr-pill {{ $rec['is_reconciled'] ? 'is-ok' : 'is-warn' }}">
                        {{ $rec['is_reconciled'] ? 'Reconciled' : 'Variance' }}
                    </span>
                </div>
                <div class="vr-big {{ $rec['is_reconciled'] ? 'is-good' : 'is-bad' }}">
                    <span>{{ number_format((float) $rec['net_diff'], 3) }}</span><small>OMR</small>
                </div>
                <div class="vr-note">Report net vs VAT ledger accounts</div>
            </div>
        </div>

        {{-- Sales Section (Output VAT) --}}
        <div class="vr-panel">
            <div class="vr-panel-head">
                <div>
                    <h3 class="font-heading">Sales — Output VAT</h3>
                    <p>Wholesale invoices, POS &amp; grocery sales, and credit notes (negatives); cancelled/voided documents excluded</p>
                </div>
                <span class="vr-mono" style="font-size: .74rem; color: var(--muted); font-weight: 700">
                    {{ $report['date_from'] }} &rarr; {{ $report['date_to'] }}
                </span>
            </div>

            <div class="vr-scroll">
                <table class="vr-table">
                    <thead>
                        <tr>
                            <th>Tax Rate</th>
                            <th>Code</th>
                            <th class="r">Rate %</th>
                            <th class="r">Documents</th>
                            <th class="r">Taxable Value (OMR)</th>
                            <th class="r">VAT Amount (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['sales_rows'] as $row)
                            <tr>
                                <td style="font-weight: 700; color: var(--ink)">{{ $row['tax_name'] }}</td>
                                <td class="vr-mono" style="font-size: .72rem">{{ $row['tax_code'] }}</td>
                                <td class="r vr-mono">{{ number_format((float) $row['rate_percent'], 2) }}%</td>
                                <td class="r vr-mono">{{ $row['doc_count'] }}</td>
                                <td class="r num">{{ number_format((float) $row['taxable_value'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $row['vat_amount'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="vr-empty-row">No posted sales activity found for this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" style="text-transform: uppercase; font-size: .68rem; letter-spacing: .06em; color: var(--muted)">Total Output VAT</td>
                            <td class="r vr-mono">{{ $t['sales_doc_count'] }}</td>
                            <td class="r num">{{ number_format((float) $t['sales_taxable'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $t['output_vat'], 3) }} OMR</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Purchases Section (Input VAT) --}}
        <div class="vr-panel">
            <div class="vr-panel-head">
                <div>
                    <h3 class="font-heading">Purchases — Input VAT</h3>
                    <p>Grouped by tax rate from posted goods receipt and debit note VAT input ledger lines</p>
                </div>
                <span class="vr-mono" style="font-size: .74rem; color: var(--muted); font-weight: 700">
                    {{ $t['purchases_doc_count'] }} {{ \Illuminate\Support\Str::plural('document', (int) $t['purchases_doc_count']) }}
                </span>
            </div>

            <div class="vr-scroll">
                <table class="vr-table">
                    <thead>
                        <tr>
                            <th>Tax Rate</th>
                            <th>Code</th>
                            <th class="r">Rate %</th>
                            <th class="r">Documents</th>
                            <th class="r">Taxable Value (OMR)</th>
                            <th class="r">VAT Amount (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['purchase_rows'] as $row)
                            <tr>
                                <td style="font-weight: 700; color: var(--ink)">{{ $row['tax_name'] }}</td>
                                <td class="vr-mono" style="font-size: .72rem">{{ $row['tax_code'] }}</td>
                                <td class="r vr-mono">{{ number_format((float) $row['rate_percent'], 2) }}%</td>
                                <td class="r vr-mono">{{ $row['doc_count'] }}</td>
                                <td class="r num">{{ number_format((float) $row['taxable_value'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $row['vat_amount'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="vr-empty-row">No VAT input ledger lines recorded in this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" style="text-transform: uppercase; font-size: .68rem; letter-spacing: .06em; color: var(--muted)">Total Input VAT</td>
                            <td class="r vr-mono">{{ $t['purchases_doc_count'] }}</td>
                            <td class="r num">{{ number_format((float) $t['purchases_taxable'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $t['input_vat'], 3) }} OMR</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if(! $report['has_grn_vat_lines'])
                <div class="vr-foot-note">
                    Note: Goods receipt lines carry no VAT in this period; only VAT input ledger lines recorded on receipts, debit notes, or journals are included above.
                </div>
            @endif
        </div>

        {{-- Reconciliation Block --}}
        <div class="vr-panel">
            <div class="vr-panel-head">
                <div>
                    <h3 class="font-heading">VAT Ledger Reconciliation</h3>
                    <p>Compares VAT return totals against posted and reversed balances in configured VAT ledger accounts</p>
                </div>
                <span class="vr-pill {{ $rec['is_reconciled'] ? 'is-ok' : 'is-warn' }}">
                    {{ $rec['is_reconciled'] ? 'Balanced (0.000 diff)' : 'Difference detected' }}
                </span>
            </div>

            <div class="vr-scroll">
                <table class="vr-table">
                    <thead>
                        <tr>
                            <th>VAT Component</th>
                            <th class="r">Return Report (OMR)</th>
                            <th class="r">VAT Ledger Accounts (OMR)</th>
                            <th class="r">Difference (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="font-weight: 700; color: var(--ink)">Output VAT</td>
                            <td class="r num">{{ number_format((float) $t['output_vat'], 3) }}</td>
                            <td class="r num">{{ number_format((float) $rec['ledger_output_vat'], 3) }}</td>
                            <td class="r num {{ abs((float) $rec['output_diff']) >= 0.001 ? 'is-bad' : 'is-good' }}">
                                {{ number_format((float) $rec['output_diff'], 3) }}
                            </td>
                        </tr>
                        <tr>
                            <td style="font-weight: 700; color: var(--ink)">Input VAT</td>
                            <td class="r num">{{ number_format((float) $t['input_vat'], 3) }}</td>
                            <td class="r num">{{ number_format((float) $rec['ledger_input_vat'], 3) }}</td>
                            <td class="r num {{ abs((float) $rec['input_diff']) >= 0.001 ? 'is-bad' : 'is-good' }}">
                                {{ number_format((float) $rec['input_diff'], 3) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td style="text-transform: uppercase; font-size: .68rem; letter-spacing: .06em; color: var(--muted)">
                                Net VAT ({{ $t['net_position'] }})
                            </td>
                            <td class="r num strong">{{ number_format((float) $t['net_vat'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $rec['ledger_net_vat'], 3) }}</td>
                            <td class="r num strong {{ abs((float) $rec['net_diff']) >= 0.001 ? 'is-bad' : 'is-good' }}">
                                {{ number_format((float) $rec['net_diff'], 3) }} OMR
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif
</div>
