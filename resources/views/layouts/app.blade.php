<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'IQAMS') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <!-- Fonts -->
    <link rel="stylesheet" href="{{ asset('fonts/poppins/fonts.css') }}">

    @auth<script src="{{ asset('offline/iqams-offline-core.js') }}?v=1"></script>@endauth
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-admin-shell class="h-screen overflow-hidden font-sans antialiased bg-gray-50"
      x-data="{
          sidebarCollapsed: localStorage.getItem('sidebarCollapsed') === 'true',
          mobileOpen: false
      }"
      x-init="$watch('sidebarCollapsed', value => localStorage.setItem('sidebarCollapsed', value))"
      @keydown.escape.window="mobileOpen = false"
>
    <x-toast-notifications />
    <div class="h-screen overflow-hidden">

        @php($isAdmin = Auth::user()->primaryRoleName() === 'admin')
        <x-sidebar />

        {{-- Mobile top bar: only visible below lg, gives access to the drawer toggle --}}
        <div class="h-16 lg:hidden flex items-center justify-between bg-white border-b border-gray-200 px-4">
            <span class="font-semibold text-gray-800">{{ config('app.name', 'IQAMS') }}</span>
            <div class="relative z-40 ml-auto mr-2 flex items-center gap-2">
                <x-leave-notification-bell />
                @if ($isAdmin)
                    <hr aria-hidden="true" class="h-6 shrink-0 border-0 border-l border-gray-300">
                    <x-user-menu role-name="admin" :in-header="true" />
                @endif
            </div>
            <button
                @click="mobileOpen = true"
                type="button"
                class="p-2 rounded-md text-gray-500 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                aria-label="Open navigation menu"
            >
                <x-heroicon-o-bars-3 class="w-6 h-6" aria-hidden="true" />
            </button>
        </div>

        {{-- Main content: left margin reacts to sidebar width on desktop, no margin on mobile --}}
        <div
            id="app-content"
            class="flex h-[calc(100vh-4rem)] min-h-0 flex-col transition-[margin-left] duration-200 ease-in-out lg:h-screen"
            :class="sidebarCollapsed ? 'lg:ml-[80px]' : 'lg:ml-[260px]'"
        >
                <header class="iqams-shell-header relative z-30 {{ isset($header) ? 'flex' : 'hidden lg:flex' }} h-20 shrink-0 items-center border-b border-gray-200 bg-white">
                    <div class="flex h-full w-full items-center gap-4 px-4 sm:px-6 lg:pl-1 lg:pr-8">
                        <button type="button" @click="sidebarCollapsed = !sidebarCollapsed"
                            aria-controls="desktop-sidebar" :aria-expanded="String(!sidebarCollapsed)"
                            :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                            :title="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                            class="hidden shrink-0 items-center justify-center rounded-md p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-indigo-500 lg:inline-flex">
                            <x-heroicon-o-bars-3-bottom-left class="h-5 w-5" aria-hidden="true" />
                        </button>
                        <div class="min-w-0 flex-1">{{ $header ?? '' }}</div>
                        <x-leave-notification-bell class="hidden lg:block" />
                        @if ($isAdmin)
                            <hr aria-hidden="true" class="hidden h-6 shrink-0 border-0 border-l border-gray-300 lg:block">
                            <x-user-menu role-name="admin" :in-header="true" class="hidden lg:block" />
                        @endif
                    </div>
                </header>

            <main class="app-main-scroll min-h-0 flex-1 overflow-y-auto">
                {{ $slot }}
            </main>
        </div>
    </div>
    <x-password-confirmation-modal />
    <x-logout-confirmation />
    @stack('scripts')
    <x-offline-sync />
    <x-service-worker />
</body>
</html>
