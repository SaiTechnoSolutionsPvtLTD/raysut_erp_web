@php
    $supplierOptions = $suppliers->map(fn ($s) => [
        'id'   => (string) $s->supplier_id,
        'code' => (string) ($s->supplier_code ?? ''),
        'name' => (string) $s->supplier_name,
    ])->values();

    $selectedSupplier = ($supplierFilter ?? '') !== ''
        ? $suppliers->first(fn ($s) => (string) $s->supplier_id === (string) $supplierFilter)
        : null;
@endphp

<div class="apb"
     x-data="{
        open: false, q: '',
        suppliers: @js($supplierOptions),
        get filtered() {
            const s = this.q.trim().toLowerCase();
            if (!s) return this.suppliers;
            return this.suppliers.filter(c => c.code.toLowerCase().includes(s) || c.name.toLowerCase().includes(s));
        },
        pick(id) { this.open = false; this.q = ''; $wire.set('supplierFilter', id); }
     }"
     @keydown.escape.window="open = false">

    <style>
        [x-cloak] { display: none !important; }
        .apb { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
               display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .apb *, .apb *::before, .apb *::after { box-sizing: border-box; }
        .apb button, .apb input, .apb select, .apb textarea { font-family: inherit; }
        .apb svg { display: block; }
        .apb-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        @keyframes apb-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        /* ---------- Masthead ---------- */
        .apb-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .apb-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .apb-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; max-width: 46rem; }
        .apb-btn { display: inline-flex; align-items: center; gap: .45rem; height: 2.4rem; padding: 0 1.05rem; border: 0; border-radius: .6rem; background: var(--red); color: #fff; font-size: .75rem; font-weight: 700; cursor: pointer; transition: filter .15s ease, transform .15s ease; }
        .apb-btn:hover { filter: brightness(.93); }
        .apb-btn:active { transform: scale(.97); }
        .apb-btn:disabled { opacity: .6; cursor: not-allowed; }
        .apb-btn svg { width: .9rem; height: .9rem; }
        .apb-btn.is-danger { background: #e11d48; }
        .apb-btn.is-pay { background: #047857; }
        .apb-ghost { display: inline-flex; align-items: center; gap: .35rem; height: 2.4rem; padding: 0 .85rem; border: 1px solid var(--line); border-radius: .6rem; background: #fff; font-size: .75rem; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .apb-ghost:hover { color: var(--red); border-color: var(--red); }
        .apb-ghost svg { width: .75rem; height: .75rem; }

        /* ---------- Summary strip ---------- */
        .apb-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; animation: apb-rise .4s ease both; }
        @media (max-width: 1024px) { .apb-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 560px) { .apb-sum { grid-template-columns: 1fr; } }
        .apb-card { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 1rem 1.1rem; overflow: hidden; }
        .apb-label { font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--faint); }
        .apb-big { margin-top: .5rem; display: flex; align-items: baseline; gap: .4rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 800; letter-spacing: -.01em; color: var(--c, var(--ink)); }
        .apb-big small { font-family: inherit; font-size: .65rem; font-weight: 700; color: var(--faint); }
        .apb-note { margin-top: .35rem; font-size: .7rem; color: var(--faint); font-weight: 500; }
        .apb-note.is-bad { color: #e11d48; font-weight: 700; }

        /* ---------- Filters ---------- */
        .apb-filters { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: .9rem 1.1rem; display: flex; flex-wrap: wrap; align-items: flex-end; gap: .75rem; animation: apb-rise .42s ease both .03s; }
        .apb-f { display: flex; flex-direction: column; gap: .3rem; min-width: 0; }
        .apb-f.grow { flex: 1 1 15rem; }
        .apb-lbl { font-size: .62rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); }
        .apb-in, .apb-sel { height: 2.4rem; padding: 0 .75rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); outline: none; width: 100%; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .apb-in:hover, .apb-sel:hover { background: #fff; }
        .apb-in:focus, .apb-sel:focus { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apb-in::placeholder { color: var(--faint); }
        .apb-in.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .apb-in[readonly], .apb-sel:disabled { background: #f1f5f9; color: var(--muted); cursor: not-allowed; }
        textarea.apb-in { height: auto; padding: .6rem .75rem; resize: vertical; }
        .apb-search { position: relative; }
        .apb-search svg { position: absolute; left: .75rem; top: 50%; width: .9rem; height: .9rem; transform: translateY(-50%); color: var(--faint); pointer-events: none; }
        .apb-search .apb-in { padding-left: 2.15rem; }

        .apb-pick { position: relative; width: 15rem; max-width: 100%; }
        .apb-pick-btn { width: 100%; height: 2.4rem; padding: 0 .85rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-size: .78rem; font-weight: 500; color: var(--ink); cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
        .apb-pick-btn:hover { background: #fff; }
        .apb-pick-btn.is-open { background: #fff; border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apb-pick-btn .t { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .apb-pick-btn svg { width: .9rem; height: .9rem; color: var(--faint); flex: none; transition: transform .2s ease; }
        .apb-pick-btn.is-open svg { transform: rotate(180deg); }
        .apb-menu { position: absolute; left: 0; top: calc(100% + .4rem); width: 24rem; max-width: calc(100vw - 2rem); z-index: 40; background: #fff; border: 1px solid var(--line); border-radius: .8rem; box-shadow: 0 20px 40px -12px rgba(15,23,42,.3); overflow: hidden; }
        .apb-menu-search { padding: .5rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .apb-menu-search input { width: 100%; height: 2.1rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .75rem; color: var(--ink); outline: none; }
        .apb-menu-search input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .apb-menu-list { max-height: 16rem; overflow-y: auto; }
        .apb-opt { width: 100%; display: flex; align-items: center; gap: .6rem; padding: .55rem .8rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: .75rem; cursor: pointer; color: #334155; transition: background-color .12s ease; }
        .apb-opt:hover { background: var(--soft); }
        .apb-opt .cd { font-weight: 700; color: var(--ink); margin-right: .35rem; }
        .apb-opt .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .apb-none { padding: 1rem; text-align: center; font-size: .75rem; color: var(--faint); }

        /* ---------- Table panel ---------- */
        .apb-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; animation: apb-rise .45s ease both .06s; }
        .apb-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); }
        .apb-panel-head h3 { margin: 0; font-size: .9rem; font-weight: 800; }
        .apb-panel-head p { margin: .15rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .apb-panel-head .meta { font-size: .72rem; color: var(--muted); font-weight: 600; }
        .apb-scroll { overflow-x: auto; }
        .apb-table { width: 100%; border-collapse: collapse; font-size: .78rem; }
        .apb-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: var(--soft); border-bottom: 1px solid var(--line); white-space: nowrap; }
        .apb-table td { padding: .75rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: top; }
        .apb-table .r { text-align: right; }
        .apb-table .c { text-align: center; }
        .apb-table tbody tr { transition: background-color .12s ease; }
        .apb-table tbody tr:hover { background: var(--soft); }
        .apb-table .num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .apb-table .num.strong { font-weight: 800; }
        .apb-table .num.void { color: var(--faint); text-decoration: line-through; }
        .apb-table .dash { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #cbd5e1; }
        .apb-sub2 { margin-top: .2rem; font-size: .68rem; color: var(--faint); font-weight: 500; }
        .apb-sub2.is-late { color: #e11d48; font-weight: 700; }
        .apb-strong { font-weight: 600; color: var(--ink); }
        .apb-ref { display: inline-block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 700; padding: .12rem .5rem; border-radius: .4rem; background: #f1f5f9; border: 1px solid var(--line); color: #334155; white-space: nowrap; }
        .apb-ref.is-grn { background: #f0f9ff; border-color: #bae6fd; color: #0369a1; }
        .apb-ref.is-jv { background: #f8fafc; border-color: #cbd5e1; color: #1e293b; text-decoration: none; }
        .apb-ref.is-jv:hover { border-color: var(--red); color: var(--red); }
        .apb-pills { display: flex; flex-direction: column; align-items: flex-start; gap: .3rem; }
        .apb-tag { display: inline-block; font-size: .6rem; font-weight: 800; padding: .14rem .5rem; border-radius: .35rem; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; }
        .apb-tag.is-open { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
        .apb-tag.is-draft { background: #f1f5f9; color: var(--muted); border: 1px solid var(--line); }
        .apb-tag.is-part { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .apb-tag.is-paid { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .apb-tag.is-void { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .apb-void-note { margin: .3rem auto 0; max-width: 9rem; font-size: .66rem; color: #e11d48; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .apb-acts { display: inline-flex; align-items: center; justify-content: flex-end; flex-wrap: wrap; gap: .3rem; }
        .apb-act { padding: .3rem .7rem; border: 1px solid var(--line); border-radius: .5rem; background: #fff; font-size: .7rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .apb-act:hover { color: var(--ink); border-color: #cbd5e1; background: var(--soft); }
        .apb-act.is-pay { color: #047857; border-color: #a7f3d0; background: #ecfdf5; }
        .apb-act.is-pay:hover { background: #d1fae5; border-color: #34d399; color: #065f46; }
        .apb-act.is-danger:hover { color: #be123c; border-color: #fecdd3; background: #fff1f2; }

        /* Icon action buttons */
        .apb-ico { display: inline-flex; align-items: center; justify-content: center; width: 1.9rem; height: 1.9rem; padding: 0; border: 1px solid var(--line); border-radius: .5rem; background: #fff; color: var(--muted); cursor: pointer; transition: all .15s ease; flex: none; }
        .apb-ico svg { width: 1rem; height: 1rem; }
        .apb-ico:hover { color: var(--ink); border-color: #cbd5e1; background: var(--soft); }
        .apb-ico:active { transform: scale(.93); }
        .apb-ico:focus-visible { outline: 2px solid var(--red); outline-offset: 2px; }
        .apb-ico.is-view:hover { color: #0369a1; border-color: #bae6fd; background: #f0f9ff; }
        .apb-ico.is-pay { color: #047857; border-color: #a7f3d0; background: #ecfdf5; }
        .apb-ico.is-pay:hover { background: #d1fae5; border-color: #34d399; color: #065f46; }
        .apb-ico.is-edit:hover { color: #b45309; border-color: #fde68a; background: #fffbeb; }
        .apb-ico.is-danger:hover { color: #be123c; border-color: #fecdd3; background: #fff1f2; }

        /* Fit-to-screen list: fixed layout, wrapping cells, no horizontal scroll */
        .apb-fit { table-layout: fixed; width: 100%; }
        .apb-fit th, .apb-fit td { padding: .7rem .6rem; overflow-wrap: anywhere; }
        .apb-fit th { white-space: normal; }
        .apb-fit th:first-child, .apb-fit td:first-child { padding-left: 1rem; }
        .apb-fit th:last-child, .apb-fit td:last-child { padding-right: 1rem; }
        .apb-fit .apb-ref { white-space: normal; word-break: break-all; }
        .apb-fit .num { white-space: normal; word-break: break-word; }
        .apb-fit .apb-void-note { max-width: 100%; }
        @media (max-width: 900px) {
            .apb-fit-scroll { overflow-x: auto; }
            .apb-fit { min-width: 58rem; }
        }
        .apb-empty-row { padding: 2.5rem 1rem !important; text-align: center; color: var(--faint) !important; }
        .apb-pages { padding: .75rem 1.1rem; border-top: 1px solid var(--line); background: var(--soft); }

        /* ---------- Modals ---------- */
        .apb-modal { position: fixed; inset: 0; z-index: 50; overflow-y: auto; }
        .apb-modal-wrap { display: flex; align-items: center; justify-content: center; min-height: 100%; padding: 1.5rem 1rem; }
        .apb-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,.5); }
        .apb-dialog { position: relative; z-index: 1; width: 100%; max-width: 42rem; background: #fff; border: 1px solid var(--line); border-radius: 1rem; box-shadow: 0 30px 60px -20px rgba(15,23,42,.45); overflow: hidden; }
        .apb-dialog.is-sm { max-width: 28rem; }
        .apb-dialog.is-lg { max-width: 58rem; }
        .apb-dialog-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 1rem 1.25rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .apb-dialog-head h2 { margin: 0; font-size: 1rem; font-weight: 800; }
        .apb-dialog-head p { margin: .2rem 0 0; font-size: .72rem; color: var(--muted); font-weight: 500; }
        .apb-dialog-head.is-void { background: #fff1f2; border-bottom-color: #fecdd3; }
        .apb-dialog-head.is-void h2 { color: #9f1239; }
        .apb-dialog-head.is-pay { background: #ecfdf5; border-bottom-color: #a7f3d0; }
        .apb-dialog-head.is-pay h2 { color: #065f46; }
        .apb-x { flex: none; padding: .25rem; border: 0; background: transparent; color: var(--faint); cursor: pointer; border-radius: .4rem; transition: color .15s ease; }
        .apb-x:hover { color: var(--ink); }
        .apb-x svg { width: 1.1rem; height: 1.1rem; }
        .apb-form { padding: 1.25rem; display: flex; flex-direction: column; gap: 1rem; font-size: .78rem; }
        .apb-grid2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
        .apb-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; }
        @media (max-width: 640px) { .apb-grid2, .apb-grid3 { grid-template-columns: 1fr; } }
        .apb-req { color: #e11d48; }
        .apb-err { margin: .25rem 0 0; font-size: .7rem; color: #e11d48; font-weight: 600; }
        .apb-preview { height: 2.4rem; padding: 0 .75rem; display: flex; align-items: center; justify-content: space-between; border: 1px solid var(--line); border-radius: .6rem; background: var(--soft); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8rem; font-weight: 800; color: var(--ink); }
        .apb-stat-box { background: var(--soft); border: 1px solid var(--line); border-radius: .75rem; padding: .75rem .9rem; }
        .apb-stat-box .k { font-size: .62rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); }
        .apb-stat-box .v { margin-top: .25rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .92rem; font-weight: 800; color: var(--ink); }
        .apb-stat-box .v.is-gain { color: #047857; }
        .apb-stat-box .v.is-loss { color: #be123c; }
        .apb-dialog-foot { display: flex; align-items: center; justify-content: flex-end; gap: .5rem; padding-top: 1rem; border-top: 1px solid var(--line); }
        .apb-text { margin: 0; font-size: .78rem; color: var(--muted); line-height: 1.55; }
        .apb-text b { color: #be123c; }

        @media (max-width: 640px) { .apb-pick { width: 100%; } .apb-f { flex: 1 1 100%; } }
        @media (prefers-reduced-motion: reduce) { .apb *, .apb *::before, .apb *::after { animation: none !important; transition: none !important; } }
    </style>

    {{-- ============ Masthead ============ --}}
    <div class="apb-mast">
        <div>
            <h1 class="apb-title font-heading">Supplier bills (AP)</h1>
            <p class="apb-sub">Vendor invoices, GRN variance reconciliation, multi-currency AP accrual, payments, and void tracking in {{ $baseCurrencyCode }}</p>
        </div>

        @can('create', \App\Models\SupplierBill::class)
            <button type="button" wire:click="openCreateModal" class="apb-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>New supplier bill</span>
            </button>
        @endcan
    </div>

    {{-- ============ Summary strip ============ --}}
    <div class="apb-sum">
        <div class="apb-card">
            <div class="apb-label">Open payables</div>
            <div class="apb-big"><span>{{ number_format($metrics['openBalance'], 3) }}</span><small>{{ $baseCurrencyCode }}</small></div>
            <div class="apb-note">Outstanding OPEN &amp; PARTIALLY_PAID balance</div>
        </div>

        <div class="apb-card" style="--c: #be123c">
            <div class="apb-label">Overdue payables</div>
            <div class="apb-big"><span>{{ number_format($metrics['overdueBalance'], 3) }}</span><small>{{ $baseCurrencyCode }}</small></div>
            <div class="apb-note {{ $metrics['overdueCount'] > 0 ? 'is-bad' : '' }}">{{ $metrics['overdueCount'] }} {{ $metrics['overdueCount'] === 1 ? 'bill' : 'bills' }} past due</div>
        </div>

        <div class="apb-card">
            <div class="apb-label">Total billed (active)</div>
            <div class="apb-big"><span>{{ number_format($metrics['totalBilled'], 3) }}</span><small>{{ $baseCurrencyCode }}</small></div>
            <div class="apb-note">Excludes voided bills in current filter</div>
        </div>

        <div class="apb-card" style="--c: #047857">
            <div class="apb-label">Paid total</div>
            <div class="apb-big"><span>{{ number_format($metrics['totalPaid'], 3) }}</span><small>{{ $baseCurrencyCode }}</small></div>
            <div class="apb-note">Settled against matching bills</div>
        </div>
    </div>

    {{-- ============ Filters ============ --}}
    <div class="apb-filters">
        <div class="apb-f grow">
            <label class="apb-lbl">Search</label>
            <div class="apb-search">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Bill #, supplier ref, supplier, PO or GRN..." class="apb-in">
            </div>
        </div>

        <div class="apb-f" style="width: 10.5rem">
            <label class="apb-lbl">Status</label>
            <select wire:model.live="statusFilter" class="apb-sel">
                <option value="">All Statuses</option>
                <option value="OPEN">OPEN</option>
                <option value="DRAFT">DRAFT</option>
                <option value="PARTIALLY_PAID">PARTIALLY_PAID</option>
                <option value="PAID">PAID</option>
                <option value="VOID">VOID</option>
            </select>
        </div>

        <div class="apb-f">
            <label class="apb-lbl">Supplier</label>
            <div class="apb-pick" @click.outside="open = false">
                <button type="button" class="apb-pick-btn" :class="open ? 'is-open' : ''"
                        @click="open = !open; if (open) $nextTick(() => $refs.supSearch.focus())">
                    <span class="t">
                        @if($selectedSupplier)
                            <span class="apb-mono" style="font-weight: 700">{{ $selectedSupplier->supplier_code }}</span>
                            <span style="color: #475569; margin-left: .25rem">{{ $selectedSupplier->supplier_name }}</span>
                        @else
                            <span>All suppliers</span>
                        @endif
                    </span>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="apb-menu" x-show="open" style="display: none;" x-transition.opacity.duration.120ms>
                    <div class="apb-menu-search">
                        <input x-ref="supSearch" x-model="q" type="text" placeholder="Type code or supplier name...">
                    </div>
                    <div class="apb-menu-list">
                        <button type="button" class="apb-opt" @click="pick('')">
                            <span class="nm" style="font-weight: 700; color: var(--ink)">All suppliers</span>
                        </button>
                        <template x-for="c in filtered" :key="c.id">
                            <button type="button" class="apb-opt" @click="pick(c.id)">
                                <span class="nm"><span class="cd apb-mono" x-text="c.code"></span><span x-text="c.name"></span></span>
                            </button>
                        </template>
                        <div class="apb-none" x-show="filtered.length === 0">No matching suppliers found.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="apb-f" style="width: 9.5rem">
            <label class="apb-lbl">From date</label>
            <input type="date" wire:model.live="dateFrom" class="apb-in">
        </div>

        <div class="apb-f" style="width: 9.5rem">
            <label class="apb-lbl">To date</label>
            <input type="date" wire:model.live="dateTo" class="apb-in">
        </div>

        @if($isHq || $branches->count() > 1)
            <div class="apb-f" style="width: 13rem">
                <label class="apb-lbl">Branch</label>
                <select wire:model.live="branchFilter" class="apb-sel">
                    <option value="">All Accessible Branches</option>
                    @foreach($branches as $br)
                        <option value="{{ $br->branch_id }}">{{ $br->branch_code }} — {{ $br->branch_name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <button type="button" wire:click="clearFilters" class="apb-ghost" title="Reset filters">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
            <span>Reset</span>
        </button>
    </div>

    {{-- ============ Bills table ============ --}}
    <div class="apb-panel">
        <div class="apb-panel-head">
            <div>
                <h3 class="font-heading">Bills</h3>
                <p>Vendor bills with PO / GRN links, foreign amounts, and remaining balance</p>
            </div>
            <span class="meta">{{ $bills->total() }} {{ \Illuminate\Support\Str::plural('bill', $bills->total()) }}</span>
        </div>

        <div class="apb-fit-scroll">
            <table class="apb-table apb-fit">
                <colgroup>
                    <col style="width: 15%">
                    <col style="width: 16%">
                    <col style="width: 14%">
                    <col style="width: 12%">
                    <col style="width: 14%">
                    <col style="width: 10%">
                    <col style="width: 9%">
                    <col style="width: 10%">
                </colgroup>
                <thead>
                    <tr>
                        <th>Bill / vendor ref</th>
                        <th>Supplier</th>
                        <th>PO / GRN</th>
                        <th>Dates</th>
                        <th class="r">Amount ({{ $baseCurrencyCode }})</th>
                        <th class="r">Balance</th>
                        <th class="c">Status</th>
                        <th class="r">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bills as $bill)
                        @php
                            $today = now()->toDateString();
                            $isOverdue = in_array($bill->status, ['OPEN', 'PARTIALLY_PAID'], true)
                                && $bill->due_date
                                && $bill->due_date->toDateString() < $today;
                            $tagClass = match ($bill->status) {
                                'OPEN' => 'is-open',
                                'DRAFT' => 'is-draft',
                                'PARTIALLY_PAID' => 'is-part',
                                'PAID' => 'is-paid',
                                'VOID' => 'is-void',
                                default => 'is-draft',
                            };
                        @endphp
                        <tr>
                            <td>
                                <span class="apb-ref">{{ $bill->bill_no }}</span>
                                <div class="apb-sub2">Ref: <span class="apb-strong">{{ $bill->supplier_bill_ref }}</span></div>
                                @if($bill->branch?->branch_code)
                                    <div class="apb-sub2">Branch: <span class="apb-strong">{{ $bill->branch->branch_code }}</span></div>
                                @endif
                            </td>
                            <td>
                                <div class="apb-strong">{{ $bill->supplier?->supplier_name ?? '—' }}</div>
                                <div class="apb-sub2 apb-mono">{{ $bill->supplier?->supplier_code }}</div>
                            </td>
                            <td>
                                @if($bill->purchaseOrder || $bill->goodsReceiptNote)
                                    <div class="apb-pills">
                                        @if($bill->purchaseOrder)
                                            <span class="apb-ref">PO: {{ $bill->purchaseOrder->po_number }}</span>
                                        @endif
                                        @if($bill->goodsReceiptNote)
                                            <span class="apb-ref is-grn">GRN: {{ $bill->goodsReceiptNote->grn_number }}</span>
                                        @endif
                                    </div>
                                @else
                                    <span style="color: var(--faint)">Direct / No GRN</span>
                                @endif
                            </td>
                            <td>
                                <div style="color: #334155">{{ $bill->bill_date?->format('d M Y') }}</div>
                                <div class="apb-sub2 {{ $isOverdue ? 'is-late' : '' }}">
                                    Due: {{ $bill->due_date?->format('d M Y') }}@if($isOverdue) (Overdue)@endif
                                </div>
                            </td>
                            <td class="r">
                                <div class="num">{{ number_format((float) $bill->base_amount, 3) }}</div>
                                @if(strtoupper((string) $bill->currency_code) !== $baseCurrencyCode)
                                    <div class="apb-sub2 apb-mono">{{ $bill->currency_code }} {{ number_format((float) $bill->foreign_amount, 3) }}</div>
                                    <div class="apb-sub2 apb-mono">@ {{ number_format((float) $bill->exchange_rate, 6) }}</div>
                                @endif
                            </td>
                            <td class="r num strong {{ $bill->status === 'VOID' ? 'void' : '' }}">{{ number_format($bill->balance_amount, 3) }}</td>
                            <td class="c">
                                <span class="apb-tag {{ $tagClass }}">{{ str_replace('_', ' ', $bill->status) }}</span>
                                @if($bill->status === 'VOID' && $bill->void_reason)
                                    <div class="apb-void-note" title="{{ $bill->void_reason }}">{{ $bill->void_reason }}</div>
                                @endif
                            </td>
                            <td class="r">
                                <div class="apb-acts">
                                    @can('view', $bill)
                                        <button type="button" wire:click="openViewModal({{ $bill->bill_id }})" class="apb-ico is-view" title="View" aria-label="View bill {{ $bill->bill_no }}">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                    @endcan

                                    @if($bill->isPayable() && auth()->user()?->can('create', \App\Models\SupplierPayment::class))
                                        <button type="button" wire:click="openPayModal({{ $bill->bill_id }})" class="apb-ico is-pay" title="Record payment" aria-label="Record payment for bill {{ $bill->bill_no }}">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                        </button>
                                    @endif

                                    @if($bill->isEditable() && auth()->user()?->can('update', $bill))
                                        <button type="button" wire:click="openEditModal({{ $bill->bill_id }})" class="apb-ico is-edit" title="Edit" aria-label="Edit bill {{ $bill->bill_no }}">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                    @endif

                                    @if($bill->isVoidable() && auth()->user()?->can('void', $bill))
                                        <button type="button" wire:click="openVoidModal({{ $bill->bill_id }})" class="apb-ico is-danger" title="Void" aria-label="Void bill {{ $bill->bill_no }}">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="apb-empty-row">No supplier bills found matching your criteria.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($bills->hasPages())
            <div class="apb-pages">
                {{ $bills->links() }}
            </div>
        @endif
    </div>

    {{-- ============ Create / Edit modal ============ --}}
    <div x-data="{ open: @entangle('showModal') }"
         x-show="open"
         x-cloak
         @keydown.escape.window="if (open) $wire.closeModal()"
         class="apb-modal">
        <div class="apb-modal-wrap">
            <div class="apb-backdrop" @click="$wire.closeModal()"></div>

            <div class="apb-dialog">
                <div class="apb-dialog-head">
                    <div>
                        <h2 class="font-heading">{{ $isEdit ? "Edit supplier bill ({$editingBillNo})" : 'New supplier bill' }}</h2>
                        <p>Record vendor bill with optional PO / GRN reconciliation and auto GL posting</p>
                    </div>
                    <button type="button" wire:click="closeModal" class="apb-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit="save" class="apb-form">
                    <div class="apb-grid2">
                        <div class="apb-f">
                            <label class="apb-lbl">Supplier <span class="apb-req">*</span></label>
                            <select wire:model.live="supplier_id" class="apb-sel">
                                <option value="">Select supplier...</option>
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->supplier_id }}">{{ $s->supplier_name }} ({{ $s->supplier_code }} — {{ $s->currency_code }})</option>
                                @endforeach
                            </select>
                            @error('supplier_id') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">Branch <span class="apb-req">*</span></label>
                            <select wire:model="branch_id" class="apb-sel">
                                <option value="">Select branch...</option>
                                @foreach($branches as $br)
                                    <option value="{{ $br->branch_id }}">{{ $br->branch_code }} — {{ $br->branch_name }}</option>
                                @endforeach
                            </select>
                            @error('branch_id') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">Purchase order (optional)</label>
                            <select wire:model.live="po_id" @disabled($supplier_id === '') class="apb-sel">
                                <option value="">No Purchase Order</option>
                                @foreach($poOptions as $po)
                                    <option value="{{ $po->po_id }}">{{ $po->po_number }} ({{ $po->currency_code }})</option>
                                @endforeach
                            </select>
                            @error('po_id') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">Goods receipt note (optional)</label>
                            <select wire:model.live="grn_id" @disabled($supplier_id === '') class="apb-sel">
                                <option value="">No GRN (Direct Bill)</option>
                                @foreach($grnOptions as $grn)
                                    <option value="{{ $grn->grn_id }}">{{ $grn->grn_number }} — {{ $grn->received_date?->format('d M Y') }} (PO {{ $grn->purchaseOrder?->po_number }})</option>
                                @endforeach
                            </select>
                            @error('grn_id') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">Supplier invoice ref <span class="apb-req">*</span></label>
                            <input type="text" wire:model="supplier_bill_ref" placeholder="Vendor invoice number" class="apb-in">
                            @error('supplier_bill_ref') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-grid2" style="gap: .5rem">
                            <div class="apb-f">
                                <label class="apb-lbl">Bill date <span class="apb-req">*</span></label>
                                <input type="date" wire:model.live="bill_date" class="apb-in">
                                @error('bill_date') <p class="apb-err">{{ $message }}</p> @enderror
                            </div>

                            <div class="apb-f">
                                <label class="apb-lbl">Due date <span class="apb-req">*</span></label>
                                <input type="date" wire:model="due_date" class="apb-in">
                                @error('due_date') <p class="apb-err">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">Currency <span class="apb-req">*</span></label>
                            <select wire:model.live="currency_code" class="apb-sel">
                                @foreach($currencies as $cur)
                                    <option value="{{ $cur->currency_code }}">{{ $cur->currency_code }} — {{ $cur->currency_name }}</option>
                                @endforeach
                            </select>
                            @error('currency_code') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">Exchange rate to {{ $baseCurrencyCode }} <span class="apb-req">*</span></label>
                            <input type="number" step="0.000001" wire:model.live="exchange_rate"
                                   @readonly(strtoupper($currency_code) === $baseCurrencyCode)
                                   class="apb-in mono">
                            @error('exchange_rate') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">Bill amount ({{ strtoupper($currency_code) }}) <span class="apb-req">*</span></label>
                            <input type="number" step="0.001" min="0.001" wire:model.live="foreign_amount" placeholder="0.000" class="apb-in mono">
                            @error('foreign_amount') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-f">
                            <label class="apb-lbl">{{ $baseCurrencyCode }} equivalent preview</label>
                            <div class="apb-preview">
                                <span>{{ $baseCurrencyCode }}</span>
                                <span>{{ number_format($this->baseEquivalent, 3) }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="apb-f">
                        <label class="apb-lbl">Notes</label>
                        <textarea wire:model="notes" rows="2" placeholder="Optional notes..." class="apb-in"></textarea>
                        @error('notes') <p class="apb-err">{{ $message }}</p> @enderror
                    </div>

                    <div class="apb-dialog-foot">
                        <button type="button" wire:click="closeModal" class="apb-ghost">Cancel</button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="save"
                                class="apb-btn">
                            <span wire:loading.remove wire:target="save">{{ $isEdit ? 'Update bill' : 'Create bill' }}</span>
                            <span wire:loading wire:target="save">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ============ Void bill modal ============ --}}
    <div x-data="{ open: @entangle('showVoidModal') }"
         x-show="open"
         x-cloak
         @keydown.escape.window="if (open) $wire.closeVoidModal()"
         class="apb-modal">
        <div class="apb-modal-wrap">
            <div class="apb-backdrop" @click="$wire.closeVoidModal()"></div>

            <div class="apb-dialog is-sm">
                <div class="apb-dialog-head is-void">
                    <div>
                        <h2 class="font-heading">Void supplier bill ({{ $voidingBillNo }})</h2>
                    </div>
                    <button type="button" wire:click="closeVoidModal" class="apb-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit="confirmVoid" class="apb-form">
                    <p class="apb-text">
                        Voiding this bill marks it <b>VOID</b> and automatically reverses any posted GL journal entry for the bill.
                    </p>

                    <div class="apb-f">
                        <label class="apb-lbl">Void reason <span class="apb-req">*</span></label>
                        <textarea wire:model="void_reason" rows="3" placeholder="Explain why this supplier bill is being voided..." class="apb-in"></textarea>
                        @error('void_reason') <p class="apb-err">{{ $message }}</p> @enderror
                    </div>

                    <div class="apb-dialog-foot">
                        <button type="button" wire:click="closeVoidModal" class="apb-ghost">Cancel</button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="confirmVoid"
                                class="apb-btn is-danger">
                            <span wire:loading.remove wire:target="confirmVoid">Confirm void</span>
                            <span wire:loading wire:target="confirmVoid">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ============ Record payment modal ============ --}}
    <div x-data="{ open: @entangle('showPayModal') }"
         x-show="open"
         x-cloak
         @keydown.escape.window="if (open) $wire.closePayModal()"
         class="apb-modal"
         style="z-index: 60;">
        <div class="apb-modal-wrap">
            <div class="apb-backdrop" @click="$wire.closePayModal()"></div>

            <div class="apb-dialog">
                <div class="apb-dialog-head is-pay">
                    <div>
                        <h2 class="font-heading">Record payment ({{ $payingBill?->bill_no }})</h2>
                        <p>
                            {{ $payingBill?->supplier?->supplier_name }}
                            @if($payingBill)
                                &middot; Outstanding:
                                {{ number_format($paymentPreview['remaining_foreign'], 3) }} {{ $paymentPreview['bill_currency'] }}
                                @if($paymentPreview['is_foreign'])
                                    ({{ number_format($paymentPreview['remaining_base'], 3) }} {{ $baseCurrencyCode }} @ {{ number_format($paymentPreview['bill_rate'], 6) }})
                                @endif
                            @endif
                        </p>
                    </div>
                    <button type="button" wire:click="closePayModal" class="apb-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                @if($payingBill)
                    <form wire:submit="recordPayment" class="apb-form">
                        <div class="apb-grid2">
                            <div class="apb-f">
                                <label class="apb-lbl">Payment date <span class="apb-req">*</span></label>
                                <input type="date" wire:model.live="pay_payment_date" class="apb-in">
                                @error('pay_payment_date') <p class="apb-err">{{ $message }}</p> @enderror
                            </div>

                            <div class="apb-f">
                                <label class="apb-lbl">Payment method <span class="apb-req">*</span></label>
                                <select wire:model="pay_method" class="apb-sel">
                                    <option value="CASH">CASH</option>
                                    <option value="BANK_TRANSFER">BANK_TRANSFER</option>
                                    <option value="CHEQUE">CHEQUE</option>
                                </select>
                                @error('pay_method') <p class="apb-err">{{ $message }}</p> @enderror
                            </div>

                            <div class="apb-f">
                                <label class="apb-lbl">Amount ({{ $paymentPreview['bill_currency'] }}) <span class="apb-req">*</span></label>
                                <input type="number" step="0.001" min="0.001" wire:model.live="pay_foreign_amount" placeholder="0.000" class="apb-in mono">
                                @error('pay_foreign_amount') <p class="apb-err">{{ $message }}</p> @enderror
                            </div>

                            @if($paymentPreview['is_foreign'])
                                <div class="apb-f">
                                    <label class="apb-lbl">Settlement rate (1 {{ $paymentPreview['bill_currency'] }} = {{ $baseCurrencyCode }}) <span class="apb-req">*</span></label>
                                    <input type="number" step="0.000001" wire:model.live="pay_exchange_rate" class="apb-in mono">
                                    @error('pay_exchange_rate') <p class="apb-err">{{ $message }}</p> @enderror
                                </div>
                            @else
                                <div class="apb-f">
                                    <label class="apb-lbl">Reference</label>
                                    <input type="text" wire:model="pay_reference" placeholder="Receipt / cheque / transfer ref" class="apb-in">
                                    @error('pay_reference') <p class="apb-err">{{ $message }}</p> @enderror
                                </div>
                            @endif
                        </div>

                        @if($paymentPreview['is_foreign'])
                            <div class="apb-grid3">
                                <div class="apb-stat-box">
                                    <div class="k">{{ $baseCurrencyCode }} paid</div>
                                    <div class="v">{{ number_format($paymentPreview['base_paid'], 3) }} {{ $baseCurrencyCode }}</div>
                                </div>
                                <div class="apb-stat-box">
                                    <div class="k">{{ $baseCurrencyCode }} cleared</div>
                                    <div class="v">{{ number_format($paymentPreview['settled_base'], 3) }} {{ $baseCurrencyCode }}</div>
                                </div>
                                <div class="apb-stat-box">
                                    <div class="k">Exchange gain / loss</div>
                                    <div class="v {{ $paymentPreview['fx_gain_loss'] > 0 ? 'is-gain' : ($paymentPreview['fx_gain_loss'] < 0 ? 'is-loss' : '') }}">
                                        @if($paymentPreview['fx_gain_loss'] > 0)
                                            +{{ number_format($paymentPreview['fx_gain_loss'], 3) }} (Gain)
                                        @elseif($paymentPreview['fx_gain_loss'] < 0)
                                            {{ number_format($paymentPreview['fx_gain_loss'], 3) }} (Loss)
                                        @else
                                            0.000
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="apb-f">
                                <label class="apb-lbl">Reference</label>
                                <input type="text" wire:model="pay_reference" placeholder="Receipt / cheque / transfer ref" class="apb-in">
                                @error('pay_reference') <p class="apb-err">{{ $message }}</p> @enderror
                            </div>
                        @else
                            <div class="apb-stat-box">
                                <div class="k">{{ $baseCurrencyCode }} paid &amp; cleared</div>
                                <div class="v">{{ number_format($paymentPreview['settled_base'], 3) }} {{ $baseCurrencyCode }}</div>
                            </div>
                        @endif

                        <div class="apb-f">
                            <label class="apb-lbl">Notes</label>
                            <textarea wire:model="pay_notes" rows="2" placeholder="Optional payment notes..." class="apb-in"></textarea>
                            @error('pay_notes') <p class="apb-err">{{ $message }}</p> @enderror
                        </div>

                        <div class="apb-dialog-foot">
                            <button type="button" wire:click="closePayModal" class="apb-ghost">Cancel</button>
                            <button type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="recordPayment"
                                    class="apb-btn is-pay">
                                <span wire:loading.remove wire:target="recordPayment">Save payment</span>
                                <span wire:loading wire:target="recordPayment">Saving...</span>
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- ============ Void payment modal ============ --}}
    <div x-data="{ open: @entangle('showVoidPaymentModal') }"
         x-show="open"
         x-cloak
         @keydown.escape.window="if (open) $wire.closeVoidPaymentModal()"
         class="apb-modal"
         style="z-index: 60;">
        <div class="apb-modal-wrap">
            <div class="apb-backdrop" @click="$wire.closeVoidPaymentModal()"></div>

            <div class="apb-dialog is-sm">
                <div class="apb-dialog-head is-void">
                    <div>
                        <h2 class="font-heading">Void payment ({{ $voidingPaymentNo }})</h2>
                    </div>
                    <button type="button" wire:click="closeVoidPaymentModal" class="apb-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit="confirmVoidPayment" class="apb-form">
                    <p class="apb-text">
                        Voiding this payment reverses its GL journal entry and restores the unpaid balance on the supplier bill.
                    </p>

                    <div class="apb-f">
                        <label class="apb-lbl">Void reason <span class="apb-req">*</span></label>
                        <textarea wire:model="void_payment_reason" rows="3" placeholder="Explain why this payment is being voided..." class="apb-in"></textarea>
                        @error('void_payment_reason') <p class="apb-err">{{ $message }}</p> @enderror
                    </div>

                    <div class="apb-dialog-foot">
                        <button type="button" wire:click="closeVoidPaymentModal" class="apb-ghost">Cancel</button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="confirmVoidPayment"
                                class="apb-btn is-danger">
                            <span wire:loading.remove wire:target="confirmVoidPayment">Confirm void payment</span>
                            <span wire:loading wire:target="confirmVoidPayment">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ============ View bill modal ============ --}}
    <div x-data="{ open: @entangle('showViewModal') }"
         x-show="open"
         x-cloak
         @keydown.escape.window="if (open) $wire.closeViewModal()"
         class="apb-modal">
        <div class="apb-modal-wrap">
            <div class="apb-backdrop" @click="$wire.closeViewModal()"></div>

            <div class="apb-dialog is-lg">
                <div class="apb-dialog-head">
                    <div>
                        <h2 class="font-heading">Supplier bill ({{ $viewingBill?->bill_no }})</h2>
                        <p>
                            {{ $viewingBill?->supplier?->supplier_name }}
                            @if($viewingBill?->supplier_bill_ref)
                                &middot; Vendor Ref: {{ $viewingBill->supplier_bill_ref }}
                            @endif
                        </p>
                    </div>
                    <button type="button" wire:click="closeViewModal" class="apb-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                @if($viewingBill)
                    @php
                        $vbForeign = strtoupper((string) $viewingBill->currency_code) !== $baseCurrencyCode;
                        $vbTagClass = match ($viewingBill->status) {
                            'OPEN' => 'is-open',
                            'DRAFT' => 'is-draft',
                            'PARTIALLY_PAID' => 'is-part',
                            'PAID' => 'is-paid',
                            'VOID' => 'is-void',
                            default => 'is-draft',
                        };
                    @endphp
                    <div class="apb-form">
                        <div class="apb-grid3">
                            <div class="apb-stat-box">
                                <div class="k">Branch &amp; Dates</div>
                                <div class="v" style="font-size: .8rem; font-family: inherit;">
                                    {{ $viewingBill->branch?->branch_code ?? '—' }} &middot;
                                    {{ $viewingBill->bill_date?->format('d M Y') }} (Due {{ $viewingBill->due_date?->format('d M Y') }})
                                </div>
                            </div>
                            <div class="apb-stat-box">
                                <div class="k">PO / GRN Reference</div>
                                <div class="v" style="font-size: .8rem;">
                                    @if($viewingBill->purchaseOrder || $viewingBill->goodsReceiptNote)
                                        {{ $viewingBill->purchaseOrder?->po_number ?? '—' }} / {{ $viewingBill->goodsReceiptNote?->grn_number ?? '—' }}
                                    @else
                                        Direct Bill
                                    @endif
                                </div>
                            </div>
                            <div class="apb-stat-box">
                                <div class="k">Status</div>
                                <div style="margin-top: .3rem;">
                                    <span class="apb-tag {{ $vbTagClass }}">{{ str_replace('_', ' ', $viewingBill->status) }}</span>
                                    @if($viewingBill->status === 'VOID' && $viewingBill->void_reason)
                                        <span class="apb-sub2" style="color: #be123c; display: block;">{{ $viewingBill->void_reason }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="apb-grid3">
                            <div class="apb-stat-box">
                                <div class="k">Bill total</div>
                                <div class="v">
                                    {{ number_format((float) $viewingBill->base_amount, 3) }} {{ $baseCurrencyCode }}
                                    @if($vbForeign)
                                        <div class="apb-sub2 apb-mono">{{ $viewingBill->currency_code }} {{ number_format((float) $viewingBill->foreign_amount, 3) }} @ {{ number_format((float) $viewingBill->exchange_rate, 6) }}</div>
                                    @endif
                                </div>
                            </div>
                            <div class="apb-stat-box">
                                <div class="k">Paid amount</div>
                                <div class="v is-gain">
                                    {{ number_format((float) $viewingBill->paid_amount, 3) }} {{ $baseCurrencyCode }}
                                    @if($vbForeign)
                                        <div class="apb-sub2 apb-mono">{{ $viewingBill->currency_code }} {{ number_format((float) $viewingBill->paid_foreign_amount, 3) }}</div>
                                    @endif
                                </div>
                            </div>
                            <div class="apb-stat-box">
                                <div class="k">Remaining balance</div>
                                <div class="v">
                                    {{ number_format($viewingBill->balance_amount, 3) }} {{ $baseCurrencyCode }}
                                    @if($vbForeign)
                                        <div class="apb-sub2 apb-mono">{{ $viewingBill->currency_code }} {{ number_format($viewingBill->foreign_balance_amount, 3) }}</div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="apb-stat-box">
                            <div class="k">Posted GL journals for bill</div>
                            <div style="margin-top: .35rem; display: flex; flex-wrap: wrap; gap: .4rem; align-items: center;">
                                @forelse($viewingBillJournals['bill'] as $bj)
                                    <a href="{{ route('finance.journal-entries', ['search' => $bj->journal_number]) }}" class="apb-ref is-jv">
                                        {{ $bj->journal_number }} ({{ $bj->status }})
                                    </a>
                                    @if($bj->reversingEntry)
                                        <a href="{{ route('finance.journal-entries', ['search' => $bj->reversingEntry->journal_number]) }}" class="apb-ref is-jv">
                                            Rev: {{ $bj->reversingEntry->journal_number }}
                                        </a>
                                    @endif
                                @empty
                                    @if($viewingBill->goodsReceiptNote && $viewingBillJournals['grn']->isNotEmpty())
                                        @foreach($viewingBillJournals['grn'] as $gj)
                                            <a href="{{ route('finance.journal-entries', ['search' => $gj->journal_number]) }}" class="apb-ref is-jv">
                                                GRN Accrual: {{ $gj->journal_number }} ({{ $gj->status }})
                                            </a>
                                        @endforeach
                                    @else
                                        <span class="apb-sub2">No GL journal posted for this bill.</span>
                                    @endif
                                @endforelse
                            </div>
                        </div>

                        <div>
                            <div class="apb-lbl" style="margin-bottom: .4rem;">Payment history</div>
                            <div class="apb-scroll" style="border: 1px solid var(--line); border-radius: .75rem;">
                                <table class="apb-table apb-fit">
                                    <colgroup>
                                        <col style="width: 15%">
                                        <col style="width: 10%">
                                        <col style="width: 12%">
                                        <col style="width: 15%">
                                        <col style="width: 17%">
                                        <col style="width: 15%">
                                        <col style="width: 9%">
                                        <col style="width: 7%">
                                    </colgroup>
                                    <thead>
                                        <tr>
                                            <th>Payment #</th>
                                            <th>Date</th>
                                            <th>Method / Ref</th>
                                            <th class="r">Paid ({{ $viewingBill->currency_code }})</th>
                                            <th class="r">{{ $baseCurrencyCode }} Paid / Cleared</th>
                                            <th>GL Journal</th>
                                            <th class="c">Status</th>
                                            <th class="r">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($viewingBill->payments as $pmt)
                                            @php
                                                $pmtJournals = $viewingBillJournals['payments']->get($pmt->payment_id) ?? collect();
                                            @endphp
                                            <tr>
                                                <td><span class="apb-ref">{{ $pmt->payment_no }}</span></td>
                                                <td>{{ $pmt->payment_date?->format('d M Y') }}</td>
                                                <td>
                                                    <div class="apb-strong">{{ str_replace('_', ' ', $pmt->method) }}</div>
                                                    @if($pmt->reference)
                                                        <div class="apb-sub2 apb-mono">{{ $pmt->reference }}</div>
                                                    @endif
                                                </td>
                                                <td class="r num">
                                                    {{ number_format((float) $pmt->foreign_amount, 3) }} {{ $pmt->currency_code }}
                                                    @if(strtoupper((string) $pmt->currency_code) !== $baseCurrencyCode)
                                                        <div class="apb-sub2 apb-mono">@ {{ number_format((float) $pmt->exchange_rate, 6) }}</div>
                                                    @endif
                                                </td>
                                                <td class="r num">
                                                    {{ number_format((float) $pmt->base_amount, 3) }}
                                                    @if(abs((float) $pmt->fx_gain_loss) >= 0.0005)
                                                        <div class="apb-sub2 apb-mono">
                                                            Cleared {{ number_format((float) $pmt->settled_base_amount, 3) }}
                                                            ({{ $pmt->fx_gain_loss > 0 ? 'FX Gain +' : 'FX Loss ' }}{{ number_format((float) $pmt->fx_gain_loss, 3) }})
                                                        </div>
                                                    @endif
                                                </td>
                                                <td>
                                                    @forelse($pmtJournals as $pj)
                                                        <div style="display: flex; flex-direction: column; gap: .25rem; align-items: flex-start;">
                                                            <a href="{{ route('finance.journal-entries', ['search' => $pj->journal_number]) }}" class="apb-ref is-jv">
                                                                {{ $pj->journal_number }}
                                                            </a>
                                                            @if($pj->reversingEntry)
                                                                <a href="{{ route('finance.journal-entries', ['search' => $pj->reversingEntry->journal_number]) }}" class="apb-ref is-jv">
                                                                    Rev: {{ $pj->reversingEntry->journal_number }}
                                                                </a>
                                                            @endif
                                                        </div>
                                                    @empty
                                                        <span class="dash">—</span>
                                                    @endforelse
                                                </td>
                                                <td class="c">
                                                    <span class="apb-tag {{ $pmt->status === 'VOID' ? 'is-void' : 'is-paid' }}">{{ $pmt->status }}</span>
                                                    @if($pmt->status === 'VOID' && $pmt->void_reason)
                                                        <div class="apb-void-note" title="{{ $pmt->void_reason }}">{{ $pmt->void_reason }}</div>
                                                    @endif
                                                </td>
                                                <td class="r">
                                                    @if($pmt->isVoidable() && auth()->user()?->can('void', $pmt))
                                                        <button type="button" wire:click="openVoidPaymentModal({{ $pmt->payment_id }})" class="apb-ico is-danger" title="Void payment" aria-label="Void payment {{ $pmt->payment_no }}">
                                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                                        </button>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="apb-empty-row" style="padding: 1.25rem !important;">No payments recorded for this bill yet.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        @if($viewingBill->notes)
                            <div class="apb-stat-box">
                                <div class="k">Notes</div>
                                <div style="margin-top: .25rem; font-size: .78rem; color: #334155;">{{ $viewingBill->notes }}</div>
                            </div>
                        @endif

                        <div class="apb-dialog-foot">
                            @if($viewingBill->isPayable() && auth()->user()?->can('create', \App\Models\SupplierPayment::class))
                                <button type="button" wire:click="openPayModal({{ $viewingBill->bill_id }})" class="apb-btn is-pay">Record Payment</button>
                            @endif
                            <button type="button" wire:click="closeViewModal" class="apb-ghost">Close</button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>