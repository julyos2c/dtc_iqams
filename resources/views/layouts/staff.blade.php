@php
    $portalUser = Auth::user();
    $portalStaff = $portalUser->nonTeachingStaff;
    $portalName = $portalStaff?->fullName() ?? $portalUser->name;
    $initials = collect(explode(' ', $portalName))->filter()->take(2)->map(fn ($part) => strtoupper(substr($part, 0, 1)))->implode('');
    $nav = [
        ['route' => 'staff.dashboard', 'label' => 'Dashboard', 'icon' => 'M4 5a2 2 0 012-2h3a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm9 0a2 2 0 012-2h3a2 2 0 012 2v7a2 2 0 01-2 2h-3a2 2 0 01-2-2V5zM4 16a2 2 0 012-2h3a2 2 0 012 2v3a2 2 0 01-2 2H6a2 2 0 01-2-2v-3zm9 1a2 2 0 012-2h3a2 2 0 012 2v2a2 2 0 01-2 2h-3a2 2 0 01-2-2v-2z'],
        ['route' => 'staff.attendance.history', 'label' => 'Attendance History', 'icon' => 'M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['route' => 'staff.attendance.summary', 'label' => 'Monthly Summary', 'icon' => 'M4 19h16M7 16V9m5 7V5m5 11v-4'],
        ['route' => 'staff.attendance.issues', 'label' => 'Attendance Issues', 'icon' => 'M12 9v4m0 4h.01M10.3 3.6L2.6 17a2 2 0 001.7 3h15.4a2 2 0 001.7-3L13.7 3.6a2 2 0 00-3.4 0z'],
        ['route' => 'staff.leave-requests.index', 'active' => 'staff.leave-requests.*', 'label' => 'Leave Requests', 'icon' => 'M7 3h10a2 2 0 012 2v16l-7-3-7 3V5a2 2 0 012-2z'],
    ];
@endphp

<x-portal-document
    :title="$title"
    body-class="bg-[#f5f7fb] font-sans text-slate-800 antialiased"
    alpine-data="{ sidebarOpen: false, userMenuOpen: false }"
    x-on:keydown.escape.window="sidebarOpen=false;userMenuOpen=false"
>
    <x-toast-notifications />
    <div class="min-h-screen lg:flex">
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen=false" class="fixed inset-0 z-40 bg-slate-950/50 lg:hidden"></div>
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex h-screen w-[218px] flex-col bg-[#10294b] text-white shadow-2xl transition-transform lg:translate-x-0">
            <div class="flex h-[92px] items-center gap-3 px-5">
                <x-application-logo class="h-8 w-8 shrink-0 text-indigo-600" />
                <div><p class="text-[26px] font-extrabold leading-none tracking-tight">IQAMS</p><p class="mt-1 text-xs font-medium text-blue-100">Staff Portal</p></div>
                <button type="button" @click="sidebarOpen=false" class="ml-auto text-2xl lg:hidden" aria-label="Close navigation">&times;</button>
            </div>

            <nav data-sidebar-nav class="flex-1 space-y-2 overflow-y-auto px-3 py-3" aria-label="Staff navigation">
                @foreach ($nav as $item)
                    @php
                        $routeName = $item['route'];
                        $active = request()->routeIs($item['active'] ?? $routeName);
                    @endphp
                    <a data-sidebar-link href="{{ route($routeName) }}" @class(['flex items-center gap-3 rounded-xl px-3 py-3.5 text-[13px] font-semibold transition', 'bg-blue-600 text-white shadow-lg shadow-blue-950/25' => $active, 'text-blue-50/90 hover:bg-white/10' => ! $active])>
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] }}"/></svg>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="px-6 pb-3 text-center text-xs italic leading-5 text-blue-100/65">Consistency is the key<br>to excellence.</div>
            <form method="POST" action="{{ route('logout') }}" class="border-t border-white/10 p-3">
                @csrf
                <button class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-sm text-blue-50/85 hover:bg-white/10"><x-heroicon-o-arrow-right-start-on-rectangle class="h-5 w-5" />Logout</button>
            </form>
        </aside>

        <div class="min-w-0 flex-1 lg:ml-[218px]">
            <header class="sticky top-0 z-30 flex min-h-[76px] items-center gap-3 border-b border-slate-200 bg-white px-4 sm:min-h-[92px] sm:gap-5 sm:px-7 lg:px-8">
                <button type="button" @click="sidebarOpen=true" class="shrink-0 rounded-xl border border-slate-200 bg-white p-2.5 text-[#15355e] shadow-sm transition hover:bg-slate-50 lg:hidden" aria-label="Open navigation"><x-heroicon-o-bars-3 class="h-5 w-5" /></button>
                <div class="min-w-0"><h1 class="truncate text-lg font-extrabold text-slate-950 sm:text-xl">{{ $title }}</h1><p class="mt-1 text-xs text-slate-500 sm:text-sm">{{ $title === 'Dashboard' ? 'Overview of your attendance and class schedule' : 'Non-Teaching Personnel • '.($portalStaff?->officeUnit?->name ?? 'Office/unit not assigned') }}</p></div>
                <div class="ml-auto flex shrink-0 items-center gap-2 sm:gap-4">
                    <x-leave-notification-bell />
                    <span class="hidden h-10 w-px bg-slate-200 sm:block" aria-hidden="true"></span>
                    <div class="relative" @click.outside="userMenuOpen = false">
                        <button type="button" @click="userMenuOpen = !userMenuOpen" :aria-expanded="userMenuOpen.toString()" aria-haspopup="true" aria-label="Open account menu for {{ $portalName }}" class="flex items-center gap-3 rounded-full text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2">
                            <span class="h-10 w-10 shrink-0 overflow-hidden rounded-full bg-blue-100 text-blue-800 ring-1 ring-slate-200">@if($portalUser->avatar_thumbnail_url)<img loading="lazy" width="40" height="40" src="{{ $portalUser->avatar_thumbnail_url }}" class="h-full w-full object-cover" alt="">@else<span class="grid h-full place-items-center text-sm font-bold">{{ $initials }}</span>@endif</span>
                            <span class="hidden max-w-48 text-left sm:block"><span class="block truncate text-sm font-semibold text-slate-800">{{ $portalName }}</span><span class="block text-xs text-slate-500">Staff</span></span>
                            <x-heroicon-o-chevron-down class="hidden h-4 w-4 shrink-0 text-slate-400 sm:block" aria-hidden="true" />
                        </button>
                        <div x-show="userMenuOpen" x-cloak x-transition class="absolute right-0 z-50 mt-2 w-48 rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200" aria-label="Account menu">
                            <a href="{{ route('staff.profile.edit') }}" class="flex items-center gap-3 px-4 py-3 text-sm text-slate-700 hover:bg-slate-50"><x-heroicon-o-user-circle class="h-5 w-5" /> Profile</a>
                            <a href="{{ route('staff.settings') }}" class="flex items-center gap-3 px-4 py-3 text-sm text-slate-700 hover:bg-slate-50"><x-heroicon-o-cog-6-tooth class="h-5 w-5" /> Settings</a>
                        </div>
                    </div>
                </div>
            </header>
            <main id="app-content" class="p-3 sm:p-5 lg:p-6">{{ $slot }}</main>
        </div>
    </div>
</x-portal-document>
