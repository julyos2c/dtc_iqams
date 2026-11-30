@props(['roleName', 'collapsible' => false, 'inHeader' => false])
<div {{ $attributes->class($inHeader ? 'relative shrink-0' : 'border-t border-gray-200 p-3 shrink-0') }} @click.outside="userMenuOpen = false" @keydown.escape="userMenuOpen = false" x-data="{ userMenuOpen: false }">
    <button type="button" @click="userMenuOpen = !userMenuOpen"
        class="w-full flex items-center gap-3 px-1 py-2 rounded-md hover:bg-gray-50 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        @if ($collapsible) :class="sidebarCollapsed ? 'justify-center' : ''" @endif
        aria-label="Open user menu" :aria-expanded="userMenuOpen">
        @if (Auth::user()->avatar_url)
            <img loading="lazy" width="32" height="32" src="{{ Auth::user()->avatar_thumbnail_url }}"
                alt="" class="w-8 h-8 rounded-full object-cover shrink-0">
        @else
            <div
                class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center text-sm font-medium shrink-0">
                {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
            </div>
        @endif

        @if (!$collapsible)
            <div @class(['min-w-0 text-left flex-1', 'hidden lg:block max-w-48' => $inHeader])>
                <div class="text-sm font-medium text-gray-800 truncate">{{ Auth::user()->name }}</div>
                <div class="text-xs text-gray-400 truncate">{{ ucfirst($roleName ?? 'No role') }}</div>
            </div>
            <x-heroicon-o-chevron-down class="w-4 h-4 text-gray-400 shrink-0 transition-transform"
                x-bind:class="userMenuOpen ? 'rotate-180' : ''" aria-hidden="true" />
        @else
            <div x-show="!sidebarCollapsed" x-cloak class="min-w-0 text-left flex-1">
                <div class="text-sm font-medium text-gray-800 truncate">{{ Auth::user()->name }}</div>
                <div class="text-xs text-gray-400 truncate">{{ ucfirst($roleName ?? 'No role') }}</div>
            </div>
            <x-heroicon-o-chevron-down x-show="!sidebarCollapsed" x-cloak
                class="w-4 h-4 text-gray-400 shrink-0 transition-transform"
                x-bind:class="userMenuOpen ? 'rotate-180' : ''" aria-hidden="true" />
        @endif
    </button>

    <div x-show="userMenuOpen" x-cloak x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0" @class(['mt-1 space-y-1', 'absolute right-0 top-full z-50 w-44 rounded-md border border-gray-200 bg-white p-1 shadow-lg' => $inHeader])>
        <x-sidebar-link :href="route($roleName === 'admin' ? 'profile.edit' : 'my-profile.edit')" :active="request()->routeIs($roleName === 'admin' ? 'profile.edit' : 'my-profile.edit')" :collapsible="$collapsible" label="Profile">
            <x-slot name="icon">
                <x-heroicon-o-user class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>

        @if ($roleName === 'admin')
            <x-sidebar-link :href="route('admin.settings')" :active="request()->routeIs('admin.settings')" :collapsible="$collapsible" label="Settings">
                <x-slot name="icon"><x-heroicon-o-cog-6-tooth class="w-5 h-5 shrink-0" aria-hidden="true" /></x-slot>
            </x-sidebar-link>
        @endif

        @unless ($inHeader)
            <x-sidebar-logout :collapsible="$collapsible" />
        @endunless
    </div>
</div>
