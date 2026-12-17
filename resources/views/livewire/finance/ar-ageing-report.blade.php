@php
    $customerOptions = $customers->map(fn ($c) => [
        'id'   => (string) $c->customer_id,
        'code' => (string) ($c->customer_code ?? ''),
        'name' => (string) $c->customer_name,
    ])->values();

    $selectedCust = $customer_id !== '' && $customer_id !== null
        ? $customers->firstWhere('customer_id', $customer_id)
        : null;

    $t      = $report['totals'];
    $grand  = (float) $t['total'];
    $pct    = fn ($v) => $grand > 0 ? min(100, round(((float) $v / $grand) * 100)) : 0;
    $rowCnt = count($report['rows']);
@endphp

<div class="ara"
     x-data="{
        open: false, q: '',
        customers: @js($customerOptions),
        get filtered() {
            const s = this.q.trim().toLowerCase();
            if (!s) return this.customers;
            return this.customers.filter(c => c.code.toLowerCase().includes(s) || c.name.toLowerCase().includes(s));
        },
        pick(id) { this.open = false; this.q = ''; $wire.set('customer_id', id); }
     }"
     @keydown.escape.window="open = false">

    <style>
        .ara { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .ara *, .ara *::before, .ara *::after { box-sizing: border-box; }
        .ara button, .ara input, .ara select { font-family: inherit; }
        .ara svg { display: block; }
        .ara-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        @keyframes ara-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        /* ---------- Masthead + controls ---------- */
        .ara-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .ara-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .ara-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .ara-ctrls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .ara-pick { position: relative; width: 18rem; }
        .ara-pick-btn { width: 100%; height: 2.4rem; padding: 0 .85rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .ara-pick-btn:hover { background: #fff; }
        .ara-pick-btn.is-open { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .ara-pick-btn .t { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ara-pick-btn svg { width: .9rem; height: .9rem; color: var(--faint); flex: none; transition: transform .2s ease; }
        .ara-pick-btn.is-open svg { transform: rotate(180deg); }

        .ara-menu { position: absolute; left: 0; top: calc(100% + .4rem); width: 24rem; max-width: calc(100vw - 2rem); z-index: 40; background: #fff; border: 1px solid var(--line); border-radius: .8rem; box-shadow: 0 20px 40px -12px rgba(15,23,42,.3); overflow: hidden; }
        .ara-menu-search { padding: .5rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .ara-menu-search input { width: 100%; height: 2.1rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .75rem; color: var(--ink); outline: none; }
        .ara-menu-search input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .ara-menu-list { max-height: 16rem; overflow-y: auto; }
        .ara-opt { width: 100%; display: flex; align-items: center; gap: .6rem; padding: .55rem .8rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: .75rem; cursor: pointer; color: #334155; transition: background-color .12s ease; }
        .ara-opt:hover { background: var(--soft); }
        .ara-opt .cd { font-weight: 700; color: var(--ink); margin-right: .35rem; }
        .ara-opt .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ara-none { padding: 1rem; text-align: center; font-size: .75rem; color: var(--faint); }

        .ara-sel, .ara-date { height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .6rem; background-color: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .ara-sel:hover, .ara-date:hover { background-color: #fff; }
        .ara-sel:focus, .ara-date:focus { background-color: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .ara-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .ara-ghost:hover { color: var(--red); border-color: var(--red); }
        .ara-ghost svg { width: .75rem; height: .75rem; }
        .ara-btn { display: inline-flex; align-items: center; gap: .45rem; height: 2.4rem; padding: 0 1.05rem; border: 0; border-radius: .6rem; background: var(--red); color: #fff; font-size: .75rem; font-weight: 700; text-decoration: none; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .ara-btn:hover { filter: brightness(.93); }
        .ara-btn:active { transform: scale(.97); }
        .ara-btn svg { width: .9rem; height: .9rem; }
        .ara-btn-excel { display: inline-flex; align-items: center; gap: .45rem; height: 2.4rem; padding: 0 1.05rem; border: 1px solid #047857; border-radius: .6rem; background: #047857; color: #fff; font-size: .75rem; font-weight: 700; text-decoration: none; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .ara-btn-excel:hover { filter: brightness(.93); }
        .ara-btn-excel:active { transform: scale(.97); }
        .ara-btn-excel svg { width: .9rem; height: .9rem; }

        /* ---------- Summary strip ---------- */
        .ara-sum { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 1rem; animation: ara-rise .4s ease both; }
        @media (max-width: 1280px) { .ara-sum { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 860px) { .ara-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .ara-sum { grid-template-columns: 1fr; } }
        .ara-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; overflow: hidden; }
        .ara-label { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .ara-big { margin-top: .5rem; display: flex; align-items: baseline; gap: .4rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; letter-spacing: -.01em; color: var(--c, var(--ink)); }
        .ara-big small { font-family: inherit; font-size: .65rem; font-weight: 700; color: var(--faint); }
        .ara-track { margin-top: .65rem; height: 4px; border-radius: 4px; background: #f1f5f9; overflow: hidden; }
        .ara-track i { display: block; height: 100%; border-radius: 4px; background: var(--c, var(--ink)); }
        .ara-note { margin-top: .35rem; font-size: .7rem; color: var(--faint); font-weight: 500; }

        /* ---------- Table panel ---------- */
        .ara-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: ara-rise .45s ease both .06s; }
        .ara-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .ara-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .ara-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .ara-panel-head .meta { font-size: .72rem; color: var(--muted); font-weight: 600; }
        .ara-scroll { overflow-x: auto; }
        .ara-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .ara-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .ara-table td { padding: .7rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .ara-table .r { text-align: right; }
        .ara-table tbody tr { transition: background-color .12s ease; }
        .ara-table tbody tr:hover { background: var(--soft); }
        .ara-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; white-space: nowrap; }
        .ara-table .strong { font-weight: 800; color: var(--ink); }
        .ara-table .dash { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #cbd5e1; }
        .ara-table .c-cur { color: #047857; }
        .ara-table .c-30 { color: #0369a1; }
        .ara-table .c-60 { color: #b45309; }
        .ara-table .c-90 { color: #be123c; }
        .ara-table tfoot td { border-bottom: 0; padding: .75rem 1rem; background: var(--soft); border-top: 1px solid var(--line); font-weight: 700; }
        .ara-table tfoot .cap { text-align: right; font-size: .64rem; font-weight: 800; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
        .ara-empty-row { padding: 2.5rem 1rem !important; text-align: center; color: var(--faint) !important; }
        .ara-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; white-space: nowrap; }
        .ara-link { font-weight: 600; color: var(--ink); text-decoration: none; transition: color .15s ease; }
        .ara-link:hover { color: var(--red); text-decoration: underline; }
        .ara-count { display: inline-block; min-width: 1.8rem; text-align: center; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .72rem; font-weight: 700; padding: .1rem .45rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: var(--muted); }

        @media (max-width: 640px) { .ara-pick { width: 100%; } .ara-ctrls { width: 100%; } }
        @media (prefers-reduced-motion: reduce) { .ara *, .ara *::before, .ara *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead + controls ============ --}}
    <div class="ara-mast">
        <div>
            <h1 class="ara-title font-heading">AR ageing report</h1>
            <p class="ara-sub">Open customer receivables aged by days past due date as of {{ $report['as_of'] }}</p>
        </div>

        <div class="ara-ctrls">
            <input type="date" wire:model.live="as_of_date" aria-label="As of date" title="As of date" class="ara-date">

            {{-- Searchable customer picker --}}
            <div class="ara-pick" @click.outside="open = false">
                <button type="button" class="ara-pick-btn" :class="open ? 'is-open' : ''"
                        @click="open = !open; if (open) $nextTick(() => $refs.custSearch.focus())">
                    <span class="t">
                        @if($selectedCust)
                            <span class="ara-mono" style="font-weight: 700">{{ $selectedCust->customer_code }}</span>
                            <span style="color: #475569; margin-left: .25rem">{{ $selectedCust->customer_name }}</span>
                        @else
                            <span>All customers</span>
                        @endif
                    </span>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="ara-menu" x-show="open" style="display: none;" x-transition.opacity.duration.120ms>
                    <div class="ara-menu-search">
                        <input x-ref="custSearch" x-model="q" type="text" placeholder="Type code or customer name...">
                    </div>
                    <div class="ara-menu-list">
                        <button type="button" class="ara-opt" @click="pick('')">
                            <span class="nm" style="font-weight: 700; color: var(--ink)">All customers</span>
                        </button>
                        <template x-for="c in filtered" :key="c.id">
                            <button type="button" class="ara-opt" @click="pick(c.id)">
                                <span class="nm">
                                    <span class="cd ara-mono" x-text="c.code"></span><span x-text="c.name"></span>
                                </span>
                            </button>
                        </template>
                        <div class="ara-none" x-show="filtered.length === 0">No matching customers found.</div>
                    </div>
                </div>
            </div>

            @if($branches->count() > 0)
                <select wire:model.live="branch_id" aria-label="Branch filter" title="Branch" class="ara-sel min-w-[11rem]" style="min-width: 11rem;">
                    @if($isHq)
                        <option value="">All Branches</option>
                    @endif
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
            @endif

            <select wire:model.live="channel" aria-label="Channel filter" title="Sales Channel" class="ara-sel">
                <option value="ALL">All Channels</option>
                <option value="WHOLESALE">Wholesale</option>
                <option value="RETAIL">Retail</option>
            </select>

            @if($customer_id !== '' || $branch_id !== '' || $channel !== 'ALL' || $as_of_date !== now()->toDateString())
                <button type="button" wire:click="clearFilters" class="ara-ghost" title="Reset filters">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Reset</span>
                </button>
            @endif

            @php
                $exportQuery = array_filter([
                    'as_of_date'  => $as_of_date !== '' ? $as_of_date : $report['as_of'],
                    'customer_id' => $customer_id !== '' ? $customer_id : null,
                    'branch_id'   => $branch_id !== '' ? $branch_id : null,
                    'channel'     => $channel !== 'ALL' ? $channel : null,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp

            <a href="{{ route('finance.ar-ageing.pdf', $exportQuery) }}"
               target="_blank"
               rel="noopener"
               class="ara-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Export PDF</span>
            </a>

            <a href="{{ route('finance.ar-ageing.excel', $exportQuery) }}"
               class="ara-btn-excel">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </a>
        </div>
    </div>

    {{-- ============ Summary strip ============ --}}
    <div class="ara-sum">
        <div class="ara-card" style="--c: #047857">
            <div class="ara-label"><span>Current (not due)</span></div>
            <div class="ara-big"><span>{{ number_format((float) $t['current'], 3) }}</span><small>OMR</small></div>
            <div class="ara-track"><i style="width: {{ $pct($t['current']) }}%"></i></div>
            <div class="ara-note">{{ $pct($t['current']) }}% of total</div>
        </div>

        <div class="ara-card" style="--c: #0369a1">
            <div class="ara-label"><span>1–30 days overdue</span></div>
            <div class="ara-big"><span>{{ number_format((float) $t['days_1_30'], 3) }}</span><small>OMR</small></div>
            <div class="ara-track"><i style="width: {{ $pct($t['days_1_30']) }}%"></i></div>
            <div class="ara-note">{{ $pct($t['days_1_30']) }}% of total</div>
        </div>

        <div class="ara-card" style="--c: #b45309">
            <div class="ara-label"><span>31–60 days overdue</span></div>
            <div class="ara-big"><span>{{ number_format((float) $t['days_31_60'], 3) }}</span><small>OMR</small></div>
            <div class="ara-track"><i style="width: {{ $pct($t['days_31_60']) }}%"></i></div>
            <div class="ara-note">{{ $pct($t['days_31_60']) }}% of total</div>
        </div>

        <div class="ara-card" style="--c: #be123c">
            <div class="ara-label"><span>60+ days overdue</span></div>
            <div class="ara-big"><span>{{ number_format((float) $t['days_60_plus'], 3) }}</span><small>OMR</small></div>
            <div class="ara-track"><i style="width: {{ $pct($t['days_60_plus']) }}%"></i></div>
            <div class="ara-note">{{ $pct($t['days_60_plus']) }}% of total</div>
        </div>

        <div class="ara-card">
            <div class="ara-label"><span>Total AR ageing</span></div>
            <div class="ara-big"><span>{{ number_format($grand, 3) }}</span><small>OMR</small></div>
            <div class="ara-note">{{ (int) $t['invoice_count'] }} open {{ \Illuminate\Support\Str::plural('invoice', (int) $t['invoice_count']) }}</div>
        </div>
    </div>

    {{-- ============ Channel-split ageing tables ============ --}}
    @php
        $sectionsToShow = $channel === 'ALL' ? ['WHOLESALE', 'RETAIL'] : [$channel];
    @endphp

    @foreach($sectionsToShow as $secKey)
        @php
            $sec = $report['channels'][$secKey] ?? ['label' => ucfirst(strtolower($secKey)), 'rows' => [], 'totals' => ['current' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_60_plus' => 0, 'total' => 0, 'invoice_count' => 0]];
            $st = $sec['totals'];
            $secCount = count($sec['rows']);
        @endphp
        <div class="ara-panel">
            <div class="ara-panel-head">
                <div>
                    <h3 class="font-heading">{{ $sec['label'] }} receivables ageing</h3>
                    <p>Net remaining {{ strtolower($sec['label']) }} invoice balances grouped by customer as of {{ $report['as_of'] }}</p>
                </div>
                <span class="meta">{{ $secCount }} {{ \Illuminate\Support\Str::plural('customer', $secCount) }}</span>
            </div>

            <div class="ara-scroll">
                <table class="ara-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Customer name</th>
                            <th class="r">Invoices</th>
                            <th class="r">Current</th>
                            <th class="r">1–30 days</th>
                            <th class="r">31–60 days</th>
                            <th class="r">60+ days</th>
                            <th class="r">Total (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($sec['rows'] as $row)
                            <tr>
                                <td><span class="ara-ref">{{ $row['customer_code'] }}</span></td>
                                <td>
                                    <a href="{{ route('finance.customer-ledger', ['customer_id' => $row['customer_id']]) }}" class="ara-link">
                                        {{ $row['customer_name'] }}
                                    </a>
                                </td>
                                <td class="r"><span class="ara-count">{{ $row['invoice_count'] }}</span></td>
                                <td class="r">
                                    @if((float) $row['current'] != 0)
                                        <span class="num c-cur">{{ number_format((float) $row['current'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if((float) $row['days_1_30'] != 0)
                                        <span class="num c-30">{{ number_format((float) $row['days_1_30'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if((float) $row['days_31_60'] != 0)
                                        <span class="num c-60">{{ number_format((float) $row['days_31_60'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r">
                                    @if((float) $row['days_60_plus'] != 0)
                                        <span class="num c-90" style="font-weight: 800">{{ number_format((float) $row['days_60_plus'], 3) }}</span>
                                    @else
                                        <span class="dash">—</span>
                                    @endif
                                </td>
                                <td class="r num strong">{{ number_format((float) $row['total'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="ara-empty-row">No open {{ strtolower($sec['label']) }} receivables match the selected filters as of {{ $report['as_of'] }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" class="cap">{{ $sec['label'] }} Subtotal</td>
                            <td class="r num">{{ (int) $st['invoice_count'] }}</td>
                            <td class="r num c-cur">{{ number_format((float) $st['current'], 3) }}</td>
                            <td class="r num c-30">{{ number_format((float) $st['days_1_30'], 3) }}</td>
                            <td class="r num c-60">{{ number_format((float) $st['days_31_60'], 3) }}</td>
                            <td class="r num c-90">{{ number_format((float) $st['days_60_plus'], 3) }}</td>
                            <td class="r num strong">{{ number_format((float) $st['total'], 3) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endforeach

    @if($channel === 'ALL')
        <div class="ara-panel">
            <div class="ara-panel-head">
                <div>
                    <h3 class="font-heading">Grand total summary</h3>
                    <p>Wholesale + Retail combined receivables reconciling to GL Receivable Control</p>
                </div>
                <span class="meta">{{ $rowCnt }} {{ \Illuminate\Support\Str::plural('customer', $rowCnt) }}</span>
            </div>
            <div class="ara-scroll">
                <table class="ara-table">
                    <thead>
                        <tr>
                            <th colspan="2">Channel</th>
                            <th class="r">Invoices</th>
                            <th class="r">Current</th>
                            <th class="r">1–30 days</th>
                            <th class="r">31–60 days</th>
                            <th class="r">60+ days</th>
                            <th class="r">Total (OMR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(['WHOLESALE', 'RETAIL'] as $sumKey)
                            @php $sumSec = $report['channels'][$sumKey]; $sumT = $sumSec['totals']; @endphp
                            <tr>
                                <td colspan="2" class="strong">{{ $sumSec['label'] }} Subtotal</td>
                                <td class="r num">{{ (int) $sumT['invoice_count'] }}</td>
                                <td class="r num c-cur">{{ number_format((float) $sumT['current'], 3) }}</td>
                                <td class="r num c-30">{{ number_format((float) $sumT['days_1_30'], 3) }}</td>
                                <td class="r num c-60">{{ number_format((float) $sumT['days_31_60'], 3) }}</td>
                                <td class="r num c-90">{{ number_format((float) $sumT['days_60_plus'], 3) }}</td>
                                <td class="r num strong">{{ number_format((float) $sumT['total'], 3) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" class="cap">Grand Total</td>
                            <td class="r num">{{ (int) $t['invoice_count'] }}</td>
                            <td class="r num c-cur">{{ number_format((float) $t['current'], 3) }}</td>
                            <td class="r num c-30">{{ number_format((float) $t['days_1_30'], 3) }}</td>
                            <td class="r num c-60">{{ number_format((float) $t['days_31_60'], 3) }}</td>
                            <td class="r num c-90">{{ number_format((float) $t['days_60_plus'], 3) }}</td>
                            <td class="r num strong">{{ number_format($grand, 3) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif
</div>