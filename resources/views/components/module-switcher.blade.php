@props([
    'activeSuite' => 'sales',
    'salesRoute' => 'dashboard',
    'accountsRoute' => null,
    'canAccessAccounts' => false,
])

@if($canAccessAccounts && $accountsRoute)
    @php
        $modules = [
            'sales' => [
                'label' => 'Sales',
                'hint' => 'Retail, wholesale, procurement, inventory',
                'href' => route($salesRoute),
                'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
            ],
            'accounts' => [
                'label' => 'Accounts',
                'hint' => 'Ledger, journals, currency',
                'href' => route($accountsRoute),
                'icon' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
            ],
            'hrms' => [
                'label' => 'HRMS',
                'hint' => 'Staff, attendance, payroll',
                'href' => null,
                'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
            ],
        ];
        $keys = array_keys($modules);
        $activeKey = (isset($modules[$activeSuite]) && $modules[$activeSuite]['href']) ? $activeSuite : 'sales';
        $activeIndex = array_search($activeKey, $keys);
        $current = $modules[$activeKey];
        $lastIndex = count($keys) - 1;
    @endphp

    <style>
        [data-module-switcher="true"] [x-cloak] { display: none !important; }

        /* ---------- Layout ---------- */
        [data-module-switcher="true"] {
            position: fixed;
            right: 1.25rem;
            bottom: 1.25rem;
            z-index: 40;
            font-family: inherit;
        }
        [data-module-switcher="true"] *,
        [data-module-switcher="true"] *::before,
        [data-module-switcher="true"] *::after { box-sizing: border-box; }

        /* ---------- Menu panel ---------- */
        [data-module-switcher="true"] .ms-panel {
            position: absolute;
            right: 0;
            bottom: 100%;
            margin-bottom: 0.875rem;
            width: 19rem;
            max-width: calc(100vw - 2.5rem);
            border-radius: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.09);
            box-shadow: 0 30px 60px -12px rgba(2, 6, 23, 0.55), 0 0 0 1px rgba(2, 6, 23, 0.2);
            overflow: hidden;
            transform-origin: 100% 100%;
            color: #e2e8f0;
            outline: none;
        }
        [data-module-switcher="true"] .ms-t-enter { transition: opacity .2s ease, transform .38s cubic-bezier(.2, 1.25, .35, 1); }
        [data-module-switcher="true"] .ms-t-enter-start { opacity: 0; transform: translateY(14px) scale(.86); }
        [data-module-switcher="true"] .ms-t-enter-end { opacity: 1; transform: none; }
        [data-module-switcher="true"] .ms-t-leave { transition: opacity .14s ease, transform .16s ease-in; }
        [data-module-switcher="true"] .ms-t-leave-start { opacity: 1; transform: none; }
        [data-module-switcher="true"] .ms-t-leave-end { opacity: 0; transform: translateY(8px) scale(.94); }

        [data-module-switcher="true"] .ms-head { padding: 1.1rem 1.25rem 0.35rem; animation: ms-fade .4s ease both .08s; }
        [data-module-switcher="true"] .ms-title { margin: 0; font-size: .9375rem; font-weight: 600; color: #fff; line-height: 1.2; }
        [data-module-switcher="true"] .ms-sub { margin: .25rem 0 0; font-size: .75rem; color: #94a3b8; line-height: 1.3; }

        /* ---------- Route line ---------- */
        [data-module-switcher="true"] .ms-stops { position: relative; padding: .5rem .75rem .75rem; }
        [data-module-switcher="true"] .ms-track,
        [data-module-switcher="true"] .ms-fill {
            position: absolute;
            left: calc(2.25rem - 1px);
            top: 2.75rem;
            width: 2px;
            border-radius: 2px;
            transform-origin: top;
        }
        [data-module-switcher="true"] .ms-track {
            height: calc({{ $lastIndex }} * 4.5rem);
            background: repeating-linear-gradient(to bottom, rgba(148,163,184,.35) 0 4px, transparent 4px 8px);
            animation: ms-draw .6s cubic-bezier(.3, .9, .3, 1) both .12s;
        }
        [data-module-switcher="true"] .ms-fill {
            background: linear-gradient(to bottom, currentColor, currentColor);
            box-shadow: 0 0 10px currentColor;
            transition: height .5s cubic-bezier(.3, 1.15, .4, 1);
            animation: ms-draw .6s cubic-bezier(.3, .9, .3, 1) both .2s;
        }
        [data-module-switcher="true"] .ms-ghost {
            position: absolute;
            left: calc(2.25rem - .9375rem);
            width: 1.875rem;
            height: 1.875rem;
            border-radius: 50%;
            border: 2px solid currentColor;
            opacity: 0;
            transform: scale(.5);
            pointer-events: none;
            z-index: 1;
            transition: top .5s cubic-bezier(.3, 1.15, .4, 1), opacity .2s ease, transform .35s cubic-bezier(.3, 1.4, .5, 1);
        }
        [data-module-switcher="true"] .ms-ghost.is-on { opacity: .85; transform: scale(1); }

        /* ---------- Rows ---------- */
        [data-module-switcher="true"] .ms-row {
            position: relative;
            display: grid;
            grid-template-columns: 2rem 1fr;
            column-gap: .75rem;
            align-items: center;
            height: 4.5rem;
            padding: 0 .75rem 0 .5rem;
            border-radius: 1rem;
            text-decoration: none;
            color: #cbd5e1;
            outline: none;
            transition: background-color .2s ease, color .2s ease;
            animation: ms-rise .5s cubic-bezier(.2, 1, .3, 1) both;
            animation-delay: calc(var(--i) * 80ms + 140ms);
        }
        [data-module-switcher="true"] a.ms-row:hover,
        [data-module-switcher="true"] a.ms-row:focus-visible { background: rgba(255, 255, 255, .06); color: #fff; }
        [data-module-switcher="true"] a.ms-row:focus-visible { box-shadow: inset 0 0 0 2px rgba(255, 255, 255, .55); }
        [data-module-switcher="true"] .ms-row.is-active { color: #fff; background: rgba(255, 255, 255, .04); }
        [data-module-switcher="true"] .ms-row.is-disabled { cursor: not-allowed; opacity: .55; }

        [data-module-switcher="true"] .ms-node-wrap { position: relative; display: flex; justify-content: center; align-items: center; z-index: 2; }
        [data-module-switcher="true"] .ms-node {
            position: relative;
            width: .875rem;
            height: .875rem;
            border-radius: 50%;
            border: 2px solid rgba(203, 213, 225, .55);
            transition: transform .3s cubic-bezier(.3, 1.6, .5, 1), border-color .2s ease;
        }
        [data-module-switcher="true"] a.ms-row:hover .ms-node { transform: scale(1.35); border-color: #fff; }
        [data-module-switcher="true"] .ms-row.is-active .ms-node { width: 1rem; height: 1rem; border-color: transparent; animation: ms-pop .55s cubic-bezier(.3, 1.8, .5, 1) both .35s; }
        [data-module-switcher="true"] .ms-row.is-active .ms-node::after {
            content: "";
            position: absolute;
            inset: -2px;
            border-radius: 50%;
            background: currentColor;
            animation: ms-ping 2.2s ease-out infinite .8s;
        }
        [data-module-switcher="true"] .ms-row.is-disabled .ms-node { border-style: dashed; border-color: rgba(148, 163, 184, .6); }

        [data-module-switcher="true"] .ms-text { min-width: 0; transition: transform .25s cubic-bezier(.3, 1.4, .5, 1); }
        [data-module-switcher="true"] a.ms-row:hover .ms-text { transform: translateX(4px); }
        [data-module-switcher="true"] .ms-name { display: flex; align-items: center; gap: .5rem; font-size: .84375rem; font-weight: 600; line-height: 1.2; }
        [data-module-switcher="true"] .ms-name svg { width: 1rem; height: 1rem; flex-shrink: 0; transition: transform .3s cubic-bezier(.3, 1.6, .5, 1); }
        [data-module-switcher="true"] a.ms-row:hover .ms-name svg { transform: scale(1.2) rotate(-6deg); }
        [data-module-switcher="true"] .ms-hint { display: block; margin-top: .3rem; font-size: .71875rem; line-height: 1.35; color: #94a3b8; }
        [data-module-switcher="true"] .ms-row.is-active .ms-hint { color: #cbd5e1; }
        [data-module-switcher="true"] .ms-chip {
            font-size: .625rem;
            font-weight: 600;
            line-height: 1;
            padding: .2rem .45rem;
            border-radius: 9999px;
            white-space: nowrap;
        }
        [data-module-switcher="true"] .ms-chip-here { background: rgba(239, 68, 68, .14); box-shadow: inset 0 0 0 1px rgba(239, 68, 68, .35); }
        [data-module-switcher="true"] .ms-chip-soon { background: rgba(255, 255, 255, .08); color: #94a3b8; }

        /* ---------- Trigger ---------- */
        [data-module-switcher="true"] .ms-trigger {
            display: flex;
            align-items: center;
            gap: .75rem;
            padding: .375rem .25rem .375rem .375rem;
            border-radius: 9999px;
            border: 1px solid rgba(255, 255, 255, .1);
            color: #fff;
            cursor: pointer;
            box-shadow: 0 14px 28px -8px rgba(2, 6, 23, .55);
            transition: transform .25s cubic-bezier(.3, 1.5, .5, 1), border-color .2s ease, box-shadow .2s ease;
            outline: none;
            font-family: inherit;
        }
        [data-module-switcher="true"] .ms-trigger:hover { transform: translateY(-2px); border-color: rgba(255, 255, 255, .28); box-shadow: 0 18px 32px -8px rgba(2, 6, 23, .6); }
        [data-module-switcher="true"] .ms-trigger:active { transform: scale(.96); }
        [data-module-switcher="true"] .ms-trigger:focus-visible { box-shadow: 0 0 0 3px rgba(255, 255, 255, .5); }

        [data-module-switcher="true"] .ms-ring { position: relative; width: 2.75rem; height: 2.75rem; flex-shrink: 0; }
        [data-module-switcher="true"] .ms-glow {
            position: absolute;
            inset: -3px;
            border-radius: 50%;
            background: radial-gradient(circle, currentColor 0%, transparent 68%);
            opacity: .22;
            animation: ms-breathe 3.2s ease-in-out infinite;
        }
        [data-module-switcher="true"] .ms-trigger.is-open .ms-glow { animation: none; opacity: 0; }
        [data-module-switcher="true"] .ms-ring svg.ms-arcs {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            transition: transform .8s cubic-bezier(.34, 1.45, .55, 1);
        }
        [data-module-switcher="true"] .ms-trigger:hover .ms-arcs { transform: rotate(120deg); }
        [data-module-switcher="true"] .ms-trigger.is-open .ms-arcs { transform: rotate(360deg); }
        [data-module-switcher="true"] .ms-arc {
            fill: none;
            stroke: rgba(255, 255, 255, .16);
            stroke-width: 3;
            stroke-linecap: round;
            stroke-dasharray: 26 74;
            animation: ms-arc-in .9s cubic-bezier(.3, .9, .3, 1) both;
            animation-delay: calc(var(--i) * 140ms + 150ms);
        }
        [data-module-switcher="true"] .ms-arc.on { stroke: currentColor; }
        [data-module-switcher="true"] .ms-center { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; }
        [data-module-switcher="true"] .ms-center svg { width: 1.125rem; height: 1.125rem; animation: ms-pop .6s cubic-bezier(.3, 1.8, .5, 1) both .5s; transition: transform .4s cubic-bezier(.3, 1.6, .5, 1); }
        [data-module-switcher="true"] .ms-trigger:hover .ms-center svg { transform: scale(1.15); }

        [data-module-switcher="true"] .ms-label { display: none; text-align: left; line-height: 1.15; }
        [data-module-switcher="true"] .ms-label small { display: block; font-size: .625rem; color: #94a3b8; }
        [data-module-switcher="true"] .ms-label strong { display: block; font-size: .8125rem; font-weight: 600; margin-top: .1rem; }
        [data-module-switcher="true"] .ms-chev { display: none; width: 2rem; height: 2rem; border-radius: 50%; align-items: center; justify-content: center; color: #94a3b8; flex-shrink: 0; transition: background-color .2s ease, color .2s ease; }
        [data-module-switcher="true"] .ms-chev svg { width: .875rem; height: .875rem; transition: transform .4s cubic-bezier(.3, 1.5, .5, 1); }
        [data-module-switcher="true"] .ms-trigger:hover .ms-chev { background: rgba(255, 255, 255, .08); color: #fff; }
        [data-module-switcher="true"] .ms-trigger.is-open .ms-chev svg { transform: rotate(180deg); }
        @media (min-width: 480px) {
            [data-module-switcher="true"] .ms-label { display: block; }
            [data-module-switcher="true"] .ms-chev { display: flex; }
        }
        @media (max-width: 479px) {
            [data-module-switcher="true"] .ms-trigger { padding-right: .375rem; }
        }

        /* ---------- Keyframes ---------- */
        @keyframes ms-rise  { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
        @keyframes ms-fade  { from { opacity: 0; transform: translateY(6px); }  to { opacity: 1; transform: none; } }
        @keyframes ms-draw  { from { transform: scaleY(0); } to { transform: scaleY(1); } }
        @keyframes ms-pop   { 0% { transform: scale(0); } 100% { transform: scale(1); } }
        @keyframes ms-ping  { 0% { transform: scale(1); opacity: .5; } 80%, 100% { transform: scale(2.6); opacity: 0; } }
        @keyframes ms-breathe { 0%, 100% { transform: scale(.92); opacity: .12; } 50% { transform: scale(1.12); opacity: .3; } }
        @keyframes ms-arc-in { from { stroke-dashoffset: 26; } to { stroke-dashoffset: 0; } }

        @media print { [data-module-switcher="true"] { display: none !important; } }
        @media (prefers-reduced-motion: reduce) {
            [data-module-switcher="true"] *,
            [data-module-switcher="true"] *::before,
            [data-module-switcher="true"] *::after { animation: none !important; transition: none !important; }
        }
    </style>

    <div x-data="{ open: false, hover: null, base: {{ $activeIndex }} }"
         @keydown.escape.window="open = false"
         @click.outside="open = false"
         data-module-switcher="true"
         class="print:hidden">

        {{-- Menu --}}
        <div x-show="open"
             x-cloak
             x-transition:enter="ms-t-enter"
             x-transition:enter-start="ms-t-enter-start"
             x-transition:enter-end="ms-t-enter-end"
             x-transition:leave="ms-t-leave"
             x-transition:leave-start="ms-t-leave-start"
             x-transition:leave-end="ms-t-leave-end"
             role="menu"
             aria-label="Modules"
             class="ms-panel bg-rmsc-slate">

            <div class="ms-head">
                <p class="ms-title">Switch module</p>
                <p class="ms-sub">Pick where you want to work next.</p>
            </div>

            <div class="ms-stops">
                <div class="ms-track"></div>
                <div class="ms-fill text-rmsc-red"
                     :style="'height:' + ((hover === null ? base : hover) * 4.5) + 'rem'"></div>
                <div class="ms-ghost text-rmsc-red"
                     :class="hover !== null && hover !== base ? 'is-on' : ''"
                     :style="'top: calc(2.75rem + ' + ((hover === null ? base : hover) * 4.5) + 'rem - 0.9375rem)'"></div>

                @foreach($modules as $key => $module)
                    @php
                        $isActive = $key === $activeKey;
                        $isDisabled = !$module['href'];
                        $rowClass = 'ms-row' . ($isActive ? ' is-active' : '') . ($isDisabled ? ' is-disabled' : '');
                    @endphp

                    @if($isDisabled)
                        <div role="menuitem" aria-disabled="true" title="Coming soon"
                             class="{{ $rowClass }}" style="--i: {{ $loop->index }}">
                    @else
                        <a href="{{ $module['href'] }}"
                           role="menuitem"
                           @click="open = false"
                           @mouseenter="hover = {{ $loop->index }}"
                           @mouseleave="hover = null"
                           @focus="hover = {{ $loop->index }}"
                           @blur="hover = null"
                           @if($isActive) aria-current="page" @endif
                           class="{{ $rowClass }}" style="--i: {{ $loop->index }}">
                    @endif

                        <span class="ms-node-wrap">
                            <span class="ms-node {{ $isActive ? 'bg-rmsc-red text-rmsc-red' : 'bg-rmsc-slate' }}"></span>
                        </span>

                        <span class="ms-text">
                            <span class="ms-name">
                                <svg class="{{ $isActive ? 'text-rmsc-red' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="{{ $module['icon'] }}"/>
                                </svg>
                                {{ $module['label'] }}
                                @if($isActive)
                                    <span class="ms-chip ms-chip-here text-rmsc-red">You are here</span>
                                @elseif($isDisabled)
                                    <span class="ms-chip ms-chip-soon">Soon</span>
                                @endif
                            </span>
                            <span class="ms-hint">{{ $module['hint'] }}</span>
                        </span>

                    @if($isDisabled)
                        </div>
                    @else
                        </a>
                    @endif
                @endforeach
            </div>
        </div>

        {{-- Trigger --}}
        <button type="button"
                @click="open = !open"
                aria-haspopup="menu"
                :aria-expanded="open.toString()"
                aria-label="Switch module. Current module: {{ $current['label'] }}"
                :class="open ? 'is-open' : ''"
                class="ms-trigger bg-rmsc-slate">
            <span class="ms-ring text-rmsc-red">
                <span class="ms-glow"></span>
                <svg class="ms-arcs" viewBox="0 0 44 44" aria-hidden="true">
                    @foreach($keys as $i => $key)
                        <circle class="ms-arc {{ $key === $activeKey ? 'on' : '' }}"
                                style="--i: {{ $i }}"
                                cx="22" cy="22" r="19" pathLength="100"
                                transform="rotate({{ -90 + $i * 120 + 6 }} 22 22)"/>
                    @endforeach
                </svg>
                <span class="ms-center" style="color:#fff">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="{{ $current['icon'] }}"/>
                    </svg>
                </span>
            </span>

            <span class="ms-label">
                <small>Working in</small>
                <strong>{{ $current['label'] }}</strong>
            </span>

            <span class="ms-chev">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M5 15l7-7 7 7"/>
                </svg>
            </span>
        </button>
    </div>
@endif