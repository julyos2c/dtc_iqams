@php
    $portalUser = Auth::user();
    $portalInstructor = $portalUser->instructor;
    $portalName = $portalInstructor?->fullName() ?? $portalUser->name;
    $initials = collect(explode(' ', $portalName))->filter()->take(2)->map(fn ($part) => strtoupper(substr($part, 0, 1)))->implode('');
    $nav = [
        ' ' => [
            ['route'=>'instructor.dashboard','label'=>'Dashboard','icon'=>'M4 5a2 2 0 012-2h3a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm9 0a2 2 0 012-2h3a2 2 0 012 2v7a2 2 0 01-2 2h-3a2 2 0 01-2-2V5zM4 16a2 2 0 012-2h3a2 2 0 012 2v3a2 2 0 01-2 2H6a2 2 0 01-2-2v-3zm9 1a2 2 0 012-2h3a2 2 0 012 2v2a2 2 0 01-2 2h-3a2 2 0 01-2-2v-2z'],
        ],
        'Teaching' => [
            ['route'=>'instructor.schedule','active'=>['instructor.schedule','instructor.subjects.*','instructor.enrollment-requests.*'],'label'=>'My Teaching Schedule','icon'=>'M8 7V3m8 4V3M5 11h14M5 5h14v16H5z'],
            ['route'=>'instructor.excuses.index','label'=>'Student Excuse Requests','icon'=>'M7 3h10a2 2 0 012 2v16l-7-3-7 3V5a2 2 0 012-2z'],
        ],
        'Personal attendance' => [
            ['route'=>'instructor.attendance','label'=>'My Attendance','icon'=>'M9 12l2 2 4-4m5-4v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h2m4-1h4a1 1 0 011 1v2H9V4a1 1 0 011-1h2z'],
            ['route'=>'instructor.summary','label'=>'Monthly Summary','icon'=>'M4 19h16M7 16V9m5 7V5m5 11v-4'],
            ['route'=>'instructor.issues','label'=>'Attendance Issues','icon'=>'M12 9v4m0 4h.01M10.3 3.6L2.6 17a2 2 0 001.7 3h15.4a2 2 0 001.7-3L13.7 3.6a2 2 0 00-3.4 0z'],
            ['route'=>'leave-requests.index','label'=>'Leave Requests','icon'=>'M7 3h10a2 2 0 012 2v16l-7-3-7 3V5a2 2 0 012-2z'],
        ],
    ];
@endphp
<x-portal-document
    :title="$title"
    body-class="bg-[#f5f7fb] font-sans text-slate-800 antialiased"
    alpine-data="{ sidebarOpen: false, userMenuOpen: false }"
    x-on:keydown.escape.window="sidebarOpen=false;userMenuOpen=false"
>
<x-toast-notifications />
<div class="min-h-screen lg:flex lg:pl-[218px]">
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen=false" class="fixed inset-0 z-40 bg-slate-950/50 lg:hidden"></div>
    <aside :class="sidebarOpen?'translate-x-0':'-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-[218px] flex-col bg-[#10294b] text-white shadow-2xl transition-transform lg:translate-x-0">
        <div class="flex h-[92px] items-center gap-3 px-5">
            <x-application-logo class="h-8 w-8 shrink-0 text-indigo-600" />
            <div><p class="text-[26px] font-extrabold leading-none tracking-tight">IQAMS</p><p class="mt-1 text-xs font-medium text-blue-100">Instructor Portal</p></div>
            <button @click="sidebarOpen=false" class="ml-auto text-2xl lg:hidden" aria-label="Close navigation">&times;</button>
        </div>
        <nav data-sidebar-nav class="app-sidebar-nav flex-1 space-y-2 overflow-y-auto px-3 py-3" aria-label="Instructor navigation">
            @foreach($nav as $group => $items)
                <section aria-labelledby="instructor-nav-{{ $loop->index }}">
                    @if (trim($group) !== '')
                        <h2 id="instructor-nav-{{ $loop->index }}" class="px-3 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-blue-200">{{ $group }}</h2>
                    @endif
                    @foreach($items as $item)
                        @php
                            $routeName = $item['route'];
                            $isActive = request()->routeIs(...(array) ($item['active'] ?? $routeName));
                        @endphp
                        <a data-sidebar-link href="{{ route($routeName) }}" @class(['flex items-center gap-3 rounded-xl px-3 py-3.5 text-[13px] font-semibold transition','bg-blue-600 text-white shadow-lg shadow-blue-950/25'=>$isActive,'text-blue-50/90 hover:bg-white/10'=>!$isActive])>
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] }}"/></svg>{{ $item['label'] }}
                        </a>
                    @endforeach
                </section>
            @endforeach
        </nav>
        <div class="px-6 pb-3 text-center text-xs italic leading-5 text-blue-100/65">“Consistency is the key<br>to excellence.”</div>
        <form method="POST" action="{{ route('logout') }}" class="border-t border-white/10 p-3">@csrf<button class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-sm text-blue-50/85 hover:bg-white/10"><x-heroicon-o-arrow-right-start-on-rectangle class="h-5 w-5" />Logout</button></form>
    </aside>
    <div class="min-w-0 flex-1">
        <header @class(['sticky top-0 z-30 flex min-w-0 items-center border-b border-slate-200 bg-white px-3 sm:px-7 lg:px-8', 'min-h-[64px]' => request()->routeIs('instructor.schedule'), 'min-h-[64px] sm:min-h-[72px]' => !request()->routeIs('instructor.schedule')])>
            <button @click="sidebarOpen=true" class="mr-4 rounded-lg bg-slate-50 p-2.5 text-[#15355e] hover:bg-slate-100 lg:hidden" aria-label="Open navigation"><x-heroicon-o-bars-3 class="h-6 w-6" /></button>
            <div class="min-w-0"><h1 class="truncate text-lg font-extrabold text-slate-950 sm:text-xl">{{ $title }}</h1><p class="mt-1 text-xs text-slate-500 sm:text-sm">{{ $title === 'Dashboard' ? 'Overview of your attendance and class schedule' : 'Teaching Personnel • '.($portalInstructor?->department?->department_name ?? 'Department not assigned') }}</p></div>
            <div class="ml-2 flex shrink-0 items-center gap-2 sm:ml-auto sm:gap-6">
                <x-leave-notification-bell />
                <span class="hidden h-10 w-px bg-slate-200 sm:block" aria-hidden="true"></span>
                <div class="relative" @click.outside="userMenuOpen = false">
                    <button type="button" @click="userMenuOpen = !userMenuOpen" :aria-expanded="userMenuOpen.toString()" aria-haspopup="true" aria-label="Open account menu for {{ $portalName }}" class="flex items-center gap-3 rounded-full text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2">
                        <span class="h-10 w-10 shrink-0 overflow-hidden rounded-full bg-blue-100 text-blue-800 ring-1 ring-slate-200">@if($portalUser->avatar_thumbnail_url)<img loading="lazy" width="40" height="40" src="{{ $portalUser->avatar_thumbnail_url }}" class="h-full w-full object-cover" alt="">@else<span class="grid h-full place-items-center text-sm font-bold">{{ $initials }}</span>@endif</span>
                        <span class="hidden max-w-48 text-left sm:block"><span class="block truncate text-sm font-semibold text-slate-800">{{ $portalName }}</span><span class="block text-xs text-slate-500">Instructor</span></span>
                        <x-heroicon-o-chevron-down class="hidden h-4 w-4 shrink-0 text-slate-400 sm:block" aria-hidden="true" />
                    </button>
                    <div x-show="userMenuOpen" x-cloak x-transition class="absolute right-0 z-50 mt-2 w-48 rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200" aria-label="Account menu">
                        <a href="{{ route('my-profile.edit') }}" class="flex items-center gap-3 px-4 py-3 text-sm text-slate-700 hover:bg-slate-50"><x-heroicon-o-user-circle class="h-5 w-5" /> Profile</a>
                        <a href="{{ route('instructor.settings') }}" class="flex items-center gap-3 px-4 py-3 text-sm text-slate-700 hover:bg-slate-50"><x-heroicon-o-cog-6-tooth class="h-5 w-5" /> Settings</a>
                    </div>
                </div>
            </div>
        </header>
        <main id="app-content" class="p-3 sm:p-5 lg:p-6">{{ $slot }}</main>
    </div>
</div>
</x-portal-document>
