@php
    $today      = now();
    $yearList   = collect($fiscalYears)->values();
    $yearCount  = $yearList->count();
    $startPage  = 1; // start on page 1 by default
@endphp

<div class="fp" x-data="{
        size: 1,
        page: {{ $startPage }},
        total: {{ $yearCount }},
        get last() { return Math.max(1, Math.ceil(this.total / this.size)); },
        get from() { return this.total ? (this.page - 1) * this.size + 1 : 0; },
        get to() { return Math.min(this.total, this.page * this.size); },
        go(p) { this.page = Math.min(Math.max(1, p), this.last); },
        setSize(n) { const first = (this.page - 1) * this.size; this.size = n; this.page = Math.floor(first / n) + 1; },
        get pages() {
            const l = this.last, p = this.page;
            if (l <= 7) { return Array.from({ length: l }, (_, i) => i + 1); }
            const arr = [...new Set([1, l, p - 1, p, p + 1])].filter(n => n >= 1 && n <= l).sort((a, b) => a - b);
            const out = [];
            arr.forEach((n, i) => { if (i && n - arr[i - 1] > 1) { out.push('…'); } out.push(n); });
            return out;
        }
     }">

    <style>
        .fp { --red: #e11d2e; --ink: #0f172a; --muted: #64748b; --faint: #94a3b8; --line: #e2e8f0; --soft: #f8fafc;
              display: flex; flex-direction: column; gap: 1.25rem; color: var(--ink); margin-top: -.75rem; padding-bottom: 5rem; }
        .fp *, .fp *::before, .fp *::after { box-sizing: border-box; }
        .fp button, .fp input, .fp textarea { font-family: inherit; }
        .fp svg { display: block; }
        .fp .mono, .fp-modal .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        /* header */
        .fp-mast { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .fp-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
        .fp-sub { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); font-weight: 500; }
        .fp-btn { display: inline-flex; align-items: center; gap: .4rem; height: 2.4rem; padding: 0 1rem; border: 1px solid var(--red); border-radius: .6rem; background: var(--red); font-size: .75rem; font-weight: 700; color: #fff; cursor: pointer; transition: filter .15s ease; }
        .fp-btn:hover { filter: brightness(.93); }
        .fp-btn svg { width: .85rem; height: .85rem; }
        .fp-err { padding: .85rem 1rem; border-radius: .75rem; border: 1px solid #fecdd3; background: #fff1f2; color: #be123c; font-size: .8rem; font-weight: 700; }

        /* year card */
        .fp-panel { background: #fff; border: 1px solid var(--line); border-radius: .9rem; overflow: hidden; }
        .fp-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .85rem 1.1rem; border-bottom: 1px solid var(--line); background: var(--soft); }
        .fp-panel-head .id { display: flex; align-items: center; flex-wrap: wrap; gap: .7rem; }
        .fp-panel-head h2 { margin: 0; font-size: .95rem; font-weight: 800; }
        .fp-panel-head .rng { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .72rem; color: var(--muted); font-weight: 600; }
        .fp-panel-head .cnt { font-size: .72rem; font-weight: 700; color: var(--muted); }
        .fp-panel-head .cnt b { font-weight: 800; }
        .fp-panel-head .cnt .o { color: #047857; }
        .fp-pill { font-size: .62rem; font-weight: 800; padding: .16rem .55rem; border-radius: .4rem; text-transform: uppercase; letter-spacing: .05em; display: inline-block; }
        .fp-pill.ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .fp-pill.bad { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
        .fp-pill.off { background: #f1f5f9; color: #475569; border: 1px solid var(--line); }

        /* table (fits the width, no scrolling) */
        .fp-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .fp-table th { padding: .65rem 1rem; text-align: left; font-size: .64rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); background: #fff; border-bottom: 1px solid var(--line); }
        .fp-table td { padding: .7rem 1rem; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .fp-table tbody tr:last-child td { border-bottom: 0; }
        .fp-table tbody tr:hover { background: var(--soft); }
        .fp-table .c { text-align: center; }
        .fp-table .r { text-align: right; }
        .fp-table .name { font-weight: 700; color: var(--ink); }
        .fp-table .date { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .76rem; color: var(--muted); }
        .fp-now { display: inline-block; margin-left: .5rem; font-size: .58rem; font-weight: 800; padding: .1rem .4rem; border-radius: .3rem; background: var(--ink); color: #fff; letter-spacing: .06em; text-transform: uppercase; vertical-align: middle; }
        .fp-draft { display: inline-block; min-width: 1.6rem; padding: .1rem .5rem; border-radius: 9999px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .7rem; font-weight: 800; background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .fp-zero { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--faint); }
        .fp-dot { display: inline-flex; align-items: center; gap: .4rem; font-size: .7rem; font-weight: 800; }
        .fp-dot i { width: .5rem; height: .5rem; border-radius: 50%; background: currentColor; }
        .fp-dot.ok { color: #047857; } .fp-dot.bad { color: #be123c; }

        /* icon buttons */
        .fp-iconbtn { width: 2rem; height: 2rem; display: inline-grid; place-items: center; border-radius: .55rem; border: 1px solid var(--line); background: #fff; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .fp-iconbtn svg { width: 1rem; height: 1rem; }
        .fp-iconbtn.close { color: #be123c; border-color: #fecdd3; background: #fff1f2; }
        .fp-iconbtn.close:hover { background: #ffe4e6; }
        .fp-iconbtn.reopen { color: #047857; border-color: #a7f3d0; background: #ecfdf5; }
        .fp-iconbtn.reopen:hover { background: #d1fae5; }
        .fp-iconbtn.locked { color: var(--faint); background: var(--soft); cursor: not-allowed; }

        /* pagination */
        .fp-pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .7rem 1rem; background: #fff; border: 1px solid var(--line); border-radius: .9rem; }
        .fp-pager .info { font-size: .74rem; font-weight: 600; color: var(--muted); }
        .fp-pager .info b { color: var(--ink); font-weight: 800; }
        .fp-pager .nav { display: flex; align-items: center; gap: .3rem; }
        .fp-pager .nav > span { display: inline-flex; }
        .fp-pg { min-width: 2rem; height: 2rem; padding: 0 .55rem; display: inline-grid; place-items: center; border: 1px solid var(--line); border-radius: .55rem; background: #fff; font-size: .75rem; font-weight: 700; color: var(--muted); cursor: pointer; transition: all .15s ease; }
        .fp-pg svg { width: .85rem; height: .85rem; }
        .fp-pg:hover:not([disabled]):not(.is-on) { color: var(--red); border-color: var(--red); }
        .fp-pg.is-on { background: var(--ink); border-color: var(--ink); color: #fff; }
        .fp-pg[disabled] { opacity: .4; cursor: not-allowed; }
        .fp-gap { display: inline-grid; place-items: center; min-width: 1.4rem; color: var(--faint); font-weight: 700; }
        .fp-pager .per { display: flex; align-items: center; gap: .5rem; font-size: .72rem; font-weight: 600; color: var(--muted); }
        .fp-pager .per select { height: 2rem; padding: 0 .5rem; border: 1px solid var(--line); border-radius: .55rem; background: var(--soft); font-size: .75rem; font-weight: 700; color: var(--ink); outline: none; cursor: pointer; }
        .fp-pager .per select:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(225,29,46,.1); }

        .fp-empty { background: #fff; border: 1px solid var(--line); border-radius: .9rem; padding: 3rem 1.5rem; text-align: center; font-size: .8rem; color: var(--muted); font-weight: 500; }

        /* modals (teleported to body) */
        .fp-modal { position: fixed; inset: 0; z-index: 50; overflow-y: auto; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(15,23,42,.55); }
        .fp-modal-card { width: 100%; max-width: 26rem; background: #fff; border-radius: 1rem; border: 1px solid #e2e8f0; box-shadow: 0 25px 50px -20px rgba(15,23,42,.45); overflow: hidden; color: #0f172a; }
        .fp-modal-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: 1rem 1.25rem; border-bottom: 1px solid #f1f5f9; background: #f8fafc; }
        .fp-modal-head h3 { margin: 0; font-size: .95rem; font-weight: 800; }
        .fp-modal-x { flex: none; width: 1.9rem; height: 1.9rem; display: grid; place-items: center; border: 0; background: transparent; border-radius: .5rem; color: #94a3b8; cursor: pointer; }
        .fp-modal-x:hover { background: #e2e8f0; color: #475569; }
        .fp-modal-x svg { width: 1rem; height: 1rem; }
        .fp-modal-body { padding: 1.1rem 1.25rem; display: flex; flex-direction: column; gap: .85rem; }
        .fp-label { display: block; margin-bottom: .35rem; font-size: .66rem; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; color: #475569; }
        .fp-input, .fp-area { width: 100%; border: 1px solid #e2e8f0; border-radius: .6rem; background: #f8fafc; color: #0f172a; outline: none; font-family: inherit; transition: all .15s ease; }
        .fp-input { height: 2.6rem; padding: 0 .85rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .95rem; font-weight: 800; }
        .fp-area { padding: .65rem .85rem; font-size: .78rem; font-weight: 500; resize: vertical; }
        .fp-input:focus, .fp-area:focus { background: #fff; border-color: #e11d2e; box-shadow: 0 0 0 3px rgba(225,29,46,.1); }
        .fp-help { margin: 0; font-size: .72rem; color: #64748b; font-weight: 500; line-height: 1.5; }
        .fp-error { display: block; margin-top: .35rem; font-size: .72rem; font-weight: 700; color: #e11d48; }
        .fp-sub2 { margin: 0; font-size: .72rem; color: #64748b; font-weight: 600; }
        .fp-warn { padding: .7rem .85rem; border-radius: .6rem; border: 1px solid #fde68a; background: #fffbeb; color: #92400e; font-size: .74rem; font-weight: 600; line-height: 1.5; }
        .fp-modal-act { display: flex; justify-content: flex-end; gap: .6rem; padding: .9rem 1.25rem 1.1rem; border-top: 1px solid #f1f5f9; }
        .fp-modal-act button { height: 2.4rem; padding: 0 1.1rem; border-radius: .6rem; font-size: .76rem; font-weight: 700; cursor: pointer; font-family: inherit; transition: all .15s ease; }
        .fp-modal-act .cancel { background: #fff; border: 1px solid #e2e8f0; color: #334155; }
        .fp-modal-act .cancel:hover { background: #f8fafc; }
        .fp-modal-act .go { border: 1px solid transparent; color: #fff; }
        .fp-modal-act .go:hover { filter: brightness(.93); }
        .fp-modal-act .go.red { background: #e11d2e; }
        .fp-modal-act .go.rose { background: #e11d48; }
        .fp-modal-act .go.green { background: #059669; }
    </style>

    {{-- Header --}}
    <div class="fp-mast">
        <div>
            <h1 class="fp-title font-heading">Fiscal Periods</h1>
            <p class="fp-sub">Manage accounting fiscal years and open or close monthly posting periods</p>
        </div>

        @if($this->canCreate)
            <button wire:click="openCreateYearModal" type="button" class="fp-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>Create Fiscal Year</span>
            </button>
        @endif
    </div>

    @if($actionError)
        <div class="fp-err">{{ $actionError }}</div>
    @endif

    {{-- Fiscal years --}}
    @forelse($fiscalYears as $fy)
        @php
            $openCount   = $fy->periods->where('status', 'OPEN')->count();
            $closedCount = $fy->periods->where('status', 'CLOSED')->count();
            $fyOpen      = strtoupper((string) $fy->status) === 'OPEN';
        @endphp

        <section wire:key="fy-{{ $fy->fiscal_year_id }}" class="fp-panel"
                 x-show="{{ $loop->index }} >= (page - 1) * size && {{ $loop->index }} < page * size">
            <div class="fp-panel-head">
                <div class="id">
                    <h2 class="font-heading">{{ $fy->year_name }}</h2>
                    <span class="rng">{{ $fy->start_date?->format('d M Y') }} &mdash; {{ $fy->end_date?->format('d M Y') }}</span>
                    <span class="fp-pill {{ $fyOpen ? 'ok' : 'off' }}">{{ strtoupper((string) $fy->status) }}</span>
                </div>
                <div class="cnt"><b class="o">{{ $openCount }}</b> open &middot; <b>{{ $closedCount }}</b> closed</div>
            </div>

            <table class="fp-table">
                <thead>
                    <tr>
                        <th>Period</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th class="c">Draft Journals</th>
                        <th class="c">Status</th>
                        <th class="r">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($fy->periods as $period)
                        @php
                            $isOpen = strtoupper((string) $period->status) === 'OPEN';
                            $drafts = (int) ($draftCounts->get($period->fiscal_period_id) ?? 0);
                            $isNow  = $period->start_date && $period->end_date
                                && $today->between($period->start_date->copy()->startOfDay(), $period->end_date->copy()->endOfDay());
                        @endphp
                        <tr wire:key="fp-{{ $period->fiscal_period_id }}">
                            <td class="name">{{ $period->period_name }}@if($isNow)<span class="fp-now">Today</span>@endif</td>
                            <td class="date">{{ $period->start_date?->format('Y-m-d') }}</td>
                            <td class="date">{{ $period->end_date?->format('Y-m-d') }}</td>
                            <td class="c">
                                @if($drafts > 0)
                                    <span class="fp-draft">{{ $drafts }}</span>
                                @else
                                    <span class="fp-zero">0</span>
                                @endif
                            </td>
                            <td class="c">
                                <span class="fp-dot {{ $isOpen ? 'ok' : 'bad' }}"><i></i>{{ $isOpen ? 'OPEN' : 'CLOSED' }}</span>
                            </td>
                            <td class="r">
                                @if($isOpen)
                                    @if($this->canEdit)
                                        <button type="button" wire:click="openCloseModal({{ $period->fiscal_period_id }})" class="fp-iconbtn close" title="Close period" aria-label="Close period {{ $period->period_name }}">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                        </button>
                                    @else
                                        <span class="fp-iconbtn locked" title="EDIT permission required" aria-label="EDIT permission required">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                        </span>
                                    @endif
                                @else
                                    @if($this->canApprove)
                                        <button type="button" wire:click="openReopenModal({{ $period->fiscal_period_id }})" class="fp-iconbtn reopen" title="Reopen period" aria-label="Reopen period {{ $period->period_name }}">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                                        </button>
                                    @else
                                        <span class="fp-iconbtn locked" title="APPROVE permission required" aria-label="APPROVE permission required">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                        </span>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @empty
        <div class="fp-empty">No fiscal years configured yet.</div>
    @endforelse

    {{-- Pagination --}}
    @if($yearCount > 1)
        <nav class="fp-pager" aria-label="Fiscal year pages">
            <div class="info">
                Showing <b x-text="from"></b>&ndash;<b x-text="to"></b> of <b>{{ $yearCount }}</b> fiscal years
            </div>

            <div class="nav">
                <button type="button" class="fp-pg" @click="go(page - 1)" :disabled="page <= 1" aria-label="Previous page">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                </button>

                <template x-for="(n, i) in pages" :key="i">
                    <span>
                        <button type="button" class="fp-pg" x-show="n !== '…'" :class="n === page ? 'is-on' : ''" @click="go(n)" x-text="n"></button>
                        <span class="fp-gap" x-show="n === '…'">&hellip;</span>
                    </span>
                </template>

                <button type="button" class="fp-pg" @click="go(page + 1)" :disabled="page >= last" aria-label="Next page">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                </button>
            </div>

            <label class="per">
                <span>Years per page</span>
                <select @change="setSize(parseInt($event.target.value))">
                    <option value="1" selected>1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="5">5</option>
                </select>
            </label>
        </nav>
    @endif

    @if(is_object($fiscalYears) && method_exists($fiscalYears, 'links'))
        <div>{{ $fiscalYears->links() }}</div>
    @endif

    {{-- Create Fiscal Year modal --}}
    <template x-teleport="body">
        <div x-show="$wire.showCreateYearModal" x-transition.opacity.duration.150ms class="fp-modal" style="display: none;">
            <div class="fp-modal-card">
                <div class="fp-modal-head">
                    <h3 class="font-heading">Create Fiscal Year</h3>
                    <button type="button" wire:click="closeCreateYearModal" class="fp-modal-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="createFiscalYear">
                    <div class="fp-modal-body">
                        <div>
                            <label class="fp-label" for="fp-new-year">Calendar Year *</label>
                            <input id="fp-new-year" type="number" min="2000" max="2100" wire:model="newYear" placeholder="e.g. 2028" class="fp-input">
                            @error('newYear') <span class="fp-error">{{ $message }}</span> @enderror
                        </div>
                        <p class="fp-help">Generates 12 monthly periods (January through December). Only the first month is set to <strong>OPEN</strong>; the remaining months start <strong>CLOSED</strong>.</p>
                    </div>

                    <div class="fp-modal-act">
                        <button type="button" class="cancel" wire:click="closeCreateYearModal">Cancel</button>
                        <button type="submit" class="go red">Create Fiscal Year</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Reopen Period modal --}}
    <template x-teleport="body">
        <div x-show="$wire.showReopenModal" x-transition.opacity.duration.150ms class="fp-modal" style="display: none;">
            <div class="fp-modal-card">
                <div class="fp-modal-head">
                    <h3 class="font-heading">Reopen Period: {{ $reopeningPeriodName }}</h3>
                    <button type="button" wire:click="closeReopenModal" class="fp-modal-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="reopenPeriod">
                    <div class="fp-modal-body">
                        <div>
                            <label class="fp-label" for="fp-reopen-reason">Reopen Reason *</label>
                            <textarea id="fp-reopen-reason" rows="3" wire:model="reopenReason" placeholder="Provide an audit reason for reopening this closed period..." class="fp-area"></textarea>
                            @error('reopenReason') <span class="fp-error">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="fp-modal-act">
                        <button type="button" class="cancel" wire:click="closeReopenModal">Cancel</button>
                        <button type="submit" class="go green">Confirm Reopen</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Close Period modal --}}
    <template x-teleport="body">
        <div x-show="$wire.showCloseModal" x-transition.opacity.duration.150ms class="fp-modal" style="display: none;">
            <div class="fp-modal-card">
                <div class="fp-modal-head">
                    <h3 class="font-heading">Close Fiscal Period</h3>
                    <button type="button" wire:click="closeCloseModal" class="fp-modal-x" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="fp-modal-body">
                    <div>
                        <p style="margin: 0; font-size: .88rem; font-weight: 700;">Close <span style="color: #be123c">{{ $closingPeriodName }}</span>?</p>
                        @if($closingPeriodDates)
                            <p class="fp-sub2 mono" style="margin-top: .2rem">{{ $closingPeriodDates }}</p>
                        @endif
                    </div>
                    <p class="fp-help">Once closed, no vouchers or journal entries can be posted or reversed into this period unless reopened by an approver.</p>

                    @if($closingDraftCount > 0)
                        <div class="fp-warn">
                            Warning: {{ $closingDraftCount }} {{ \Illuminate\Support\Str::plural('draft journal', $closingDraftCount) }} currently exists in this period and must be posted or deleted before closing.
                        </div>
                    @endif
                </div>

                <div class="fp-modal-act">
                    <button type="button" class="cancel" wire:click="closeCloseModal">Cancel</button>
                    <button type="button" class="go rose" wire:click="closePeriod">Confirm Close</button>
                </div>
            </div>
        </div>
    </template>
</div>