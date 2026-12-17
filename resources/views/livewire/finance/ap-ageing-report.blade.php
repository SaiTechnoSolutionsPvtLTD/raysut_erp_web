@php
    $supplierOptions = $suppliers->map(fn ($s) => [
        'id'       => $s->supplier_id,
        'code'     => (string) ($s->supplier_code ?? ''),
        'name'     => (string) $s->supplier_name,
        'currency' => strtoupper((string) ($s->currency_code ?: 'OMR')),
    ])->values();

    $totals = $report['totals'];
    $rows = $report['rows'];
@endphp

<div class="apa"
     x-data="{
        open: false, q: '',
        suppliers: @js($supplierOptions),
        get filtered() {
            const s = this.q.trim().toLowerCase();
            if (!s) return this.suppliers;
            return this.suppliers.filter(v =>
                v.code.toLowerCase().includes(s)
                || v.name.toLowerCase().includes(s)
                || v.currency.toLowerCase().includes(s)
            );
        },
        pick(id) { this.open = false; this.q = ''; $wire.selectSupplier(id); }
     }"
     @keydown.escape.window="open = false">

    <style>
        .apa { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .apa *, .apa *::before, .apa *::after { box-sizing: border-box; }
        .apa button, .apa input, .apa select { font-family: inherit; }
        .apa svg { display: block; }
        .apa-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        @keyframes apa-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        .apa-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .apa-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .apa-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .apa-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .apa-date { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 600; color: var(--ink); outline: none; }
        .apa-date:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }

        .apa-pick { position: relative; width: 17rem; }
        .apa-pick-btn { width: 100%; height: 2.4rem; padding: 0 .85rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); cursor: pointer; transition: border-color .15s ease, background-color .15s ease; }
        .apa-pick-btn:hover { background: #fff; }
        .apa-pick-btn.is-open { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apa-pick-btn .t { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .apa-pick-btn .ph { color: var(--faint); }
        .apa-pick-btn svg { width: .9rem; height: .9rem; color: var(--faint); flex: none; }
        .apa-menu { position: absolute; left: 0; top: calc(100% + .4rem); width: 22rem; max-width: calc(100vw - 2rem); z-index: 40; background: #fff; border: 1px solid var(--line); border-radius: .8rem; box-shadow: 0 20px 40px -12px rgba(15,23,42,.3); overflow: hidden; }
        .apa-menu-search { padding: .5rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .apa-menu-search input { width: 100%; height: 2.1rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .75rem; color: var(--ink); outline: none; }
        .apa-menu-list { max-height: 15rem; overflow-y: auto; }
        .apa-opt { width: 100%; display: flex; align-items: center; justify-content: space-between; gap: .6rem; padding: .55rem .8rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: .75rem; cursor: pointer; }
        .apa-opt:hover { background: var(--soft); }

        .apa-sel { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; cursor: pointer; }
        .apa-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); cursor: pointer; }
        .apa-ghost:hover { color: var(--red); border-color: var(--red); }
        .apa-btn { display: inline-flex; align-items: center; gap: .45rem; height: 2.4rem; padding: 0 1.05rem; border: 0; border-radius: .6rem; background: var(--red); color: #fff; font-size: .75rem; font-weight: 700; text-decoration: none; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .apa-btn:hover { filter: brightness(.93); }
        .apa-btn:active { transform: scale(.97); }
        .apa-btn svg { width: .9rem; height: .9rem; }
        .apa-btn-excel { display: inline-flex; align-items: center; gap: .45rem; height: 2.4rem; padding: 0 1.05rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; color: #fff; font-size: .75rem; font-weight: 700; text-decoration: none; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .apa-btn-excel:hover { filter: brightness(.93); }
        .apa-btn-excel:active { transform: scale(.97); }
        .apa-btn-excel svg { width: .9rem; height: .9rem; }
        .apa-ghost svg { width: .85rem; height: .85rem; }
        .apa-seg { display: inline-flex; padding: .18rem; gap: .15rem; background: #f1f5f9; border: 1px solid var(--line); border-radius: .6rem; }
        .apa-seg button { height: 1.95rem; padding: 0 .7rem; border: 0; border-radius: .45rem; background: transparent; font-size: .72rem; font-weight: 700; color: var(--muted); cursor: pointer; }
        .apa-seg button.is-on { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgba(15,23,42,.08); }

        .apa-sum { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 1rem; animation: apa-rise .4s ease both; }
        @media (max-width: 1200px) { .apa-sum { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 680px) { .apa-sum { grid-template-columns: 1fr; } }
        .apa-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: .95rem 1.05rem; }
        .apa-label { font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .apa-big { margin-top: .45rem; display: flex; align-items: baseline; gap: .35rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.15rem; font-weight: 800; color: var(--ink); }
        .apa-big small { font-size: .64rem; font-weight: 700; color: var(--faint); }
        .apa-big.is-warn { color: #b45309; }
        .apa-big.is-bad { color: #be123c; }
        .apa-note { margin-top: .25rem; font-size: .68rem; color: var(--faint); font-weight: 500; }

        .apa-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: apa-rise .45s ease both .06s; }
        .apa-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .apa-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .apa-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .apa-scroll { overflow-x: auto; }
        .apa-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .apa-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .apa-table td { padding: .7rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .apa-table .r { text-align: right; }
        .apa-table tbody tr:hover { background: var(--soft); }
        .apa-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .apa-table .num.strong { font-weight: 800; }
        .apa-table .num.is-late { color: #be123c; }
        .apa-table tfoot td { border-bottom: 0; padding: .75rem 1rem; background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .apa-link { color: var(--ink); font-weight: 700; text-decoration: none; }
        .apa-link:hover { color: var(--red); text-decoration: underline; }
        .apa-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; color: var(--muted); }
        .apa-empty-row { padding: 2.25rem 1rem !important; text-align: center; color: var(--faint) !important; }
    </style>

    {{-- Masthead + controls --}}
    <div class="apa-mast">
        <div>
            <h1 class="apa-title font-heading">AP ageing report</h1>
            <p class="apa-sub">Outstanding supplier payable balances grouped by days overdue as of {{ $report['as_of_date'] }} (OMR)</p>
        </div>

        <div class="apa-ctrls">
            <div class="apa-seg">
                <button type="button" wire:click="setTab('summary')" class="{{ $tab === 'summary' ? 'is-on' : '' }}">Ageing Summary</button>
                <button type="button" wire:click="setTab('detail')" class="{{ $tab === 'detail' ? 'is-on' : '' }}">Ageing Detail</button>
            </div>
            <input type="date" wire:model.live="as_of_date" class="apa-date" aria-label="As of date" title="As of date">

            <div class="apa-pick" @click.outside="open = false">
                <button type="button" class="apa-pick-btn" :class="open ? 'is-open' : ''"
                        @click="open = !open; if (open) $nextTick(() => $refs.supFilterSearch.focus())">
                    <span class="t">
                        @if($selectedSupplier)
                            <span class="apa-mono" style="font-weight: 700">{{ $selectedSupplier->supplier_code }}</span>
                            <span style="color: #475569; margin-left: .25rem">{{ $selectedSupplier->supplier_name }}</span>
                        @else
                            <span class="ph">All suppliers</span>
                        @endif
                    </span>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="apa-menu" x-show="open" style="display: none;" x-transition.opacity.duration.120ms>
                    <div class="apa-menu-search">
                        <input x-ref="supFilterSearch" x-model="q" type="text" placeholder="Search supplier...">
                    </div>
                    <div class="apa-menu-list">
                        <button type="button" class="apa-opt" @click="pick(null)">
                            <span style="font-weight: 600; color: var(--ink)">All suppliers</span>
                        </button>
                        <template x-for="s in filtered" :key="s.id">
                            <button type="button" class="apa-opt" @click="pick(s.id)">
                                <span><span class="apa-mono" style="font-weight:700; margin-right:.35rem" x-text="s.code"></span><span x-text="s.name"></span></span>
                                <span style="font-size:.65rem; color:var(--faint); font-weight:700" x-text="s.currency"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            @if($branches->count() > 0)
                <select wire:model.live="branch_filter" class="apa-sel" title="Branch">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            @if($supplier_id || $branch_filter !== '')
                <button wire:click="clearFilters" type="button" class="apa-ghost">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Reset</span>
                </button>
            @endif

            @php
                $exportQuery = array_filter([
                    'as_of_date'  => $as_of_date !== '' ? $as_of_date : $report['as_of_date'],
                    'supplier_id' => $supplier_id ?: null,
                    'branch_id'   => $branch_filter !== '' ? $branch_filter : null,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp

            @if($tab === 'detail')
                <a href="{{ route('finance.ap-ageing.pdf', array_merge($exportQuery, ['tab' => 'detail'])) }}"
                   target="_blank"
                   rel="noopener"
                   class="apa-btn">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    <span>Export PDF</span>
                </a>

                <a href="{{ route('finance.ap-ageing.excel', array_merge($exportQuery, ['tab' => 'detail'])) }}"
                   class="apa-btn-excel">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>Export Excel</span>
                </a>
            @else
                <a href="{{ route('finance.ap-ageing.pdf', $exportQuery) }}"
                   target="_blank"
                   rel="noopener"
                   class="apa-btn">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    <span>Export PDF</span>
                </a>

                <a href="{{ route('finance.ap-ageing.excel', $exportQuery) }}"
                   class="apa-btn-excel">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>Export Excel</span>
                </a>
            @endif
        </div>
    </div>

    {{-- Bucket summary strip --}}
    <div class="apa-sum">
        <div class="apa-card">
            <div class="apa-label">Total payable</div>
            <div class="apa-big"><span>{{ number_format((float) $totals['total'], 3) }}</span><small>OMR</small></div>
            <div class="apa-note">{{ $totals['supplier_count'] }} suppliers &middot; {{ $totals['bill_count'] }} bills</div>
        </div>
        <div class="apa-card">
            <div class="apa-label">Current (not due)</div>
            <div class="apa-big"><span>{{ number_format((float) $totals['current'], 3) }}</span><small>OMR</small></div>
            <div class="apa-note">Due on or after {{ $report['as_of_date'] }}</div>
        </div>
        <div class="apa-card">
            <div class="apa-label">1-30 days</div>
            <div class="apa-big {{ $totals['days_1_30'] > 0 ? 'is-warn' : '' }}"><span>{{ number_format((float) $totals['days_1_30'], 3) }}</span><small>OMR</small></div>
            <div class="apa-note">Slightly past due</div>
        </div>
        <div class="apa-card">
            <div class="apa-label">31-60 days</div>
            <div class="apa-big {{ $totals['days_31_60'] > 0 ? 'is-warn' : '' }}"><span>{{ number_format((float) $totals['days_31_60'], 3) }}</span><small>OMR</small></div>
            <div class="apa-note">Requires follow-up</div>
        </div>
        <div class="apa-card">
            <div class="apa-label">60+ days</div>
            <div class="apa-big {{ $totals['days_60_plus'] > 0 ? 'is-bad' : '' }}"><span>{{ number_format((float) $totals['days_60_plus'], 3) }}</span><small>OMR</small></div>
            <div class="apa-note">Long overdue balance</div>
        </div>
    </div>

    {{-- Supplier ageing breakdown (Summary vs Bill Detail) --}}
    @if($tab === 'detail' && $detailReport)
        @php $dt = $detailReport['totals']; @endphp
        <div class="apa-panel">
            <div class="apa-panel-head">
                <div>
                    <h3 class="font-heading">AP ageing detail (bill-level)</h3>
                    <p>Individual unpaid posted supplier bills allocated by due date as of {{ $detailReport['as_of_date'] }}</p>
                </div>
                <span class="apa-mono" style="font-size: .74rem; font-weight: 700; color: var(--muted)">{{ $dt['bill_count'] }} bills</span>
            </div>
            <div class="apa-scroll">
                <table class="apa-table">
                    <thead>
                        <tr><th>Bill No</th><th>Supplier</th><th>Bill Date</th><th>Due Date</th><th class="r">Days</th><th class="r">Current</th><th class="r">1-30</th><th class="r">31-60</th><th class="r">60+</th><th class="r">Balance (OMR)</th></tr>
                    </thead>
                    <tbody>
                        @forelse($detailReport['rows'] as $row)
                            <tr>
                                <td class="apa-mono">{{ $row['bill_no'] }}</td>
                                <td><a href="{{ route('finance.supplier-ledger', ['supplier_id' => $row['supplier_id']]) }}" class="apa-link">{{ $row['supplier_name'] }}</a><div class="apa-code">{{ $row['supplier_code'] }}</div></td>
                                <td class="apa-mono">{{ $row['bill_date'] }}</td>
                                <td class="apa-mono">{{ $row['due_date'] }}</td>
                                <td class="r apa-mono">{{ $row['days_overdue'] }}</td>
                                <td class="r num">{{ number_format((float) $row['current'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $row['days_1_30'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $row['days_31_60'], 3) }}</td>
                                <td class="r num {{ $row['days_60_plus'] > 0 ? 'is-late' : '' }}">{{ number_format((float) $row['days_60_plus'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $row['balance'], 3) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="apa-empty-row">No unpaid supplier bills as of {{ $detailReport['as_of_date'] }}.</td></tr>
                        @endforelse
                    </tbody>
                    @if($detailReport['rows']->isNotEmpty())
                        <tfoot>
                            <tr>
                                <td colspan="5" style="text-transform:uppercase;font-size:.68rem;letter-spacing:.06em;color:var(--muted)">Totals ({{ $dt['bill_count'] }} bills)</td>
                                <td class="r num">{{ number_format((float) $dt['current'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $dt['days_1_30'], 3) }}</td>
                                <td class="r num">{{ number_format((float) $dt['days_31_60'], 3) }}</td>
                                <td class="r num {{ $dt['days_60_plus'] > 0 ? 'is-late' : '' }}">{{ number_format((float) $dt['days_60_plus'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $dt['total'], 3) }} OMR</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @else
        <div class="apa-panel">
        <div class="apa-panel-head">
            <div>
                <h3 class="font-heading">Supplier payable ageing breakdown</h3>
                <p>Void and draft bills are excluded; partial payments are netted against each bill</p>
            </div>
            <span class="apa-mono" style="font-size: .74rem; font-weight: 700; color: var(--muted)">
                As of {{ $report['as_of_date'] }}
            </span>
        </div>

        <div class="apa-scroll">
            <table class="apa-table">
                <thead>
                    <tr>
                        <th>Supplier</th>
                        <th>Currency</th>
                        <th class="r">Bills</th>
                        <th class="r">Current (OMR)</th>
                        <th class="r">1-30 (OMR)</th>
                        <th class="r">31-60 (OMR)</th>
                        <th class="r">60+ (OMR)</th>
                        <th class="r">Total (OMR)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>
                                <a href="{{ route('finance.supplier-ledger', ['supplier_id' => $row['supplier_id']]) }}" class="apa-link">
                                    {{ $row['supplier_name'] }}
                                </a>
                                <div class="apa-code">{{ $row['supplier_code'] }}</div>
                            </td>
                            <td class="apa-mono">{{ $row['currency_code'] }}</td>
                            <td class="r apa-mono">{{ $row['bill_count'] }}</td>
                            <td class="r num">{{ number_format((float) $row['current'], 3) }}</td>
                            <td class="r num">{{ number_format((float) $row['days_1_30'], 3) }}</td>
                            <td class="r num">{{ number_format((float) $row['days_31_60'], 3) }}</td>
                            <td class="r num {{ $row['days_60_plus'] > 0 ? 'is-late' : '' }}">{{ number_format((float) $row['days_60_plus'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $row['total'], 3) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="apa-empty-row">No unpaid supplier payable balances as of {{ $report['as_of_date'] }}.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($rows->isNotEmpty())
                    <tfoot>
                        <tr>
                            <td colspan="2" style="text-transform: uppercase; font-size: .68rem; letter-spacing: .06em; color: var(--muted)">Totals ({{ $totals['supplier_count'] }} suppliers)</td>
                            <td class="r apa-mono">{{ $totals['bill_count'] }}</td>
                            <td class="r num">{{ number_format((float) $totals['current'], 3) }}</td>
                            <td class="r num">{{ number_format((float) $totals['days_1_30'], 3) }}</td>
                            <td class="r num">{{ number_format((float) $totals['days_31_60'], 3) }}</td>
                            <td class="r num {{ $totals['days_60_plus'] > 0 ? 'is-late' : '' }}">{{ number_format((float) $totals['days_60_plus'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $totals['total'], 3) }} OMR</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
    @endif
</div>
