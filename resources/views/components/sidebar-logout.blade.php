@props(['collapsible' => false])
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <div class="relative group">
        <button type="submit"
            class="w-full flex items-center gap-3 px-3 py-2 rounded-md text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            @if ($collapsible) :class="sidebarCollapsed ? 'justify-center' : ''" @endif
            aria-label="Log out">
            <x-heroicon-o-arrow-right-start-on-rectangle class="w-5 h-5 shrink-0" aria-hidden="true" />
            @if (!$collapsible)
                <span>Log Out</span>
            @else
                <span x-show="!sidebarCollapsed" x-cloak>Log Out</span>
            @endif
        </button>

        @if ($collapsible)
            <span x-show="sidebarCollapsed" x-cloak
                class="pointer-events-none absolute left-full top-1/2 -translate-y-1/2 ml-2 whitespace-nowrap rounded-md bg-gray-900 px-2 py-1 text-xs text-white opacity-0 group-hover:opacity-100 transition-opacity"
                role="tooltip">
                Log Out
            </span>
        @endif
    </div>
</form>
