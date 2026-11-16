<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'RMSC ERP') }} — Enterprise Core</title>

        <!-- Favicon -->
        <link rel="icon" type="image/png" href="{{ asset('images/rmsc-logo-mark-square.png') }}">

        <!-- Scripts & Styles -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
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
        <x-toast-notification />

        @livewireScripts
    </body>
</html>
