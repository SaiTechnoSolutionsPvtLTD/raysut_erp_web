<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'RMSC ERP') }} — Enterprise Core</title>

        <!-- Favicon -->
        <link rel="icon" type="image/png" href="{{ asset('images/rmsc-logo-mark-square.png') }}">

        @auth
            <link rel="prefetch" href="{{ route('pos.terminal') }}">
        @endauth

        <!-- Scripts & Styles -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- FIX: Livewire styles are now loaded on every page, including the POS terminal. --}}
        @livewireStyles
        <style>
            [x-cloak] { display: none !important; }
            input[type=number]::-webkit-inner-spin-button, 
            input[type=number]::-webkit-outer-spin-button { 
                -webkit-appearance: none; 
                margin: 0; 
            }
            input[type=number] { 
                -moz-appearance: textfield; 
            }
        </style>
        <link rel="stylesheet" href="{{ asset('css/app-shell.css') }}?v={{ filemtime(public_path('css/app-shell.css')) }}">
        <script src="{{ asset('js/app-shell.js') }}?v={{ filemtime(public_path('js/app-shell.js')) }}"></script>
    </head>
    <body class="h-full font-sans antialiased bg-slate-50 text-slate-800 overflow-hidden" x-data="{ mobileSidebarOpen: false }">
        <div class="h-full flex flex-col lg:flex-row overflow-hidden">
            <!-- Left Sidebar Navigation -->
            <x-sidebar />

            <!-- Main App Area -->
            <div class="flex-1 flex flex-col min-w-0 h-full overflow-hidden">
                <!-- Top Header Navigation -->
                <x-topbar />

                <!-- Page Header (Optional) -->
                @if (isset($header))
                    <div class="bg-white/90 backdrop-blur-xs border-b border-slate-200/80 py-4 px-4 sm:px-6 shadow-2xs shrink-0">
                        <div class="w-full">
                            {{ $header }}
                        </div>
                    </div>
                @endif

                <!-- Main Content Area -->
                <main class="flex-1 p-3 sm:p-4 lg:p-5 xl:p-6 min-w-0 overflow-y-auto">
                    <div class="w-full">
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>

        <!-- Global Creative Toast Notifications -->
        {{-- FIX: Livewire scripts bundle and start Alpine. They were skipped on pos.terminal,
             so Alpine never loaded there and every x-data / @click on the POS screen was dead. --}}
        <x-toast-notification />
        @livewireScripts
        <script>
            document.addEventListener('keydown', function (e) {
                const el = e.target;
                if (el && el.tagName === 'INPUT' && (el.dataset.wholeNumber !== undefined || el.getAttribute('inputmode') === 'numeric' || (el.getAttribute('step') === '1' && el.getAttribute('pattern') === '[0-9]*'))) {
                    if (['.', ',', 'e', 'E', '-', '+'].includes(e.key)) {
                        e.preventDefault();
                    }
                }
            });
            document.addEventListener('input', function (e) {
                const el = e.target;
                if (el && el.tagName === 'INPUT' && (el.dataset.wholeNumber !== undefined || (el.getAttribute('step') === '1' && el.getAttribute('pattern') === '[0-9]*'))) {
                    const raw = String(el.value || '');
                    if (raw.includes('.') || raw.includes(',') || /[^0-9]/.test(raw)) {
                        const cleaned = raw.split(/[.,]/)[0].replace(/[^0-9]/g, '');
                        if (el.value !== cleaned) {
                            el.value = cleaned;
                            el.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                    }
                }
            });

        </script>
    </body>
</html>