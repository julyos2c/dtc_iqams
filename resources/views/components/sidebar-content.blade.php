@props(['collapsible' => true])
@php($roleName = Auth::user()->primaryRoleName())

{{-- Logo + system name --}}
<div class="flex h-20 shrink-0 items-center border-b border-gray-200 px-4"
    @if ($collapsible) :class="{ 'justify-center': sidebarCollapsed }" @endif>
    <a href="{{ route('dashboard') }}" class="flex items-center gap-2 min-w-0"
        aria-label="{{ config('app.name', 'IQAMS') }} home">
        <x-application-logo class="h-8 w-8 fill-current text-indigo-600 shrink-0" />
        @if (!$collapsible)
            <span class="font-semibold text-gray-800 truncate">{{ config('app.name', 'IQAMS') }}</span>
        @else
            <span x-show="!sidebarCollapsed" x-cloak
                class="font-semibold text-gray-800 truncate">{{ config('app.name', 'IQAMS') }}</span>
        @endif
    </a>
</div>

{{-- Navigation links --}}
<nav data-sidebar-nav class="app-sidebar-nav flex-1 overflow-y-auto px-2 py-4 space-y-1" aria-label="Sidebar">
    <x-sidebar-link :href="route('dashboard')" :active="request()->routeIs(
        'dashboard',
        'admin.dashboard',
        'instructor.dashboard',
        'student.dashboard',
        'staff.dashboard',
    )" :collapsible="$collapsible" label="Dashboard">
        <x-slot name="icon">
            <x-heroicon-o-home class="w-5 h-5 shrink-0" aria-hidden="true" />
        </x-slot>
    </x-sidebar-link>

    @if (in_array($roleName, ['staff', 'instructor']))
        <x-sidebar-link :href="route('leave-requests.index')" :active="request()->routeIs('leave-requests.*')" :collapsible="$collapsible" label="Leave Requests">
            <x-slot name="icon"><x-heroicon-o-bookmark class="w-5 h-5" /></x-slot>
        </x-sidebar-link>
    @endif

    @if ($roleName === 'instructor')
        @foreach ([
        'instructor.attendance' => 'My Attendance',
        'instructor.schedule' => 'My Teaching Schedule',
        'instructor.summary' => 'Monthly Summary',
        'instructor.issues' => 'Attendance Issues',
        'my-profile.edit' => 'Profile',
    ] as $routeName => $label)
            <x-sidebar-link :href="route($routeName)" :active="request()->routeIs($routeName)" :collapsible="$collapsible" :label="$label">
                <x-slot name="icon"><svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4M5 5h14v14H5z" />
                    </svg></x-slot>
            </x-sidebar-link>
        @endforeach
    @endif

    @if ($roleName === 'admin')
        <x-sidebar-link :href="route('attendance-scanner.index')" :active="request()->routeIs('attendance-scanner.*')" :collapsible="$collapsible" target="_blank" rel="noopener" label="QR Scanner">
            <x-slot name="icon">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 7V5a2 2 0 012-2h2m10 0h2a2 2 0 012 2v2M3 17v2a2 2 0 002 2h2m10 0h2a2 2 0 002-2v-2M7 7h3v3H7V7zm7 0h3v3h-3V7zM7 14h3v3H7v-3zm7 0h3v3h-3v-3z" />
                </svg>
            </x-slot>
        </x-sidebar-link>


        <x-sidebar-link :href="route('attendance-logs.index')" :active="request()->routeIs('attendance-logs.*')" :collapsible="$collapsible" label="Attendance Logs">
            <x-slot name="icon">
                <x-heroicon-o-check-badge class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>
        <div class="px-3 pb-2 pt-5" @if ($collapsible) x-show="!sidebarCollapsed" x-cloak @endif>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Reports</p>
        </div>
        <x-sidebar-link :href="route('admin.reports.daily-personnel.index')" :active="request()->routeIs('admin.reports.daily-personnel.*')" :collapsible="$collapsible" label="Personnel Attendance">
            <x-slot name="icon"><x-heroicon-o-document-chart-bar class="h-5 w-5" /></x-slot>
        </x-sidebar-link>
        @php($atRiskStudents = app(\App\Services\StudentAbsenceReport::class)->summary([])->affected)
        <x-sidebar-link :href="route('admin.reports.student-absences.index')" :active="request()->routeIs('admin.reports.student-absences.*')" :collapsible="$collapsible" label="Student Absences">
            <x-slot name="icon"><x-heroicon-o-academic-cap class="h-5 w-5" /></x-slot>
            @if ($atRiskStudents)
                <x-slot name="badge">
                    <span class="grid min-h-4 min-w-4 place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-bold text-white" aria-label="{{ $atRiskStudents }} students with five or more absences in a subject">{{ $atRiskStudents > 99 ? '99+' : $atRiskStudents }}</span>
                </x-slot>
            @endif
        </x-sidebar-link>
        <div class="px-3 pt-5 pb-2" @if ($collapsible) x-show="!sidebarCollapsed" x-cloak @endif>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">User Management</p>
        </div>
        <x-sidebar-link :href="route('instructors.index')" :active="request()->routeIs('instructors.*')" :collapsible="$collapsible" label="Manage Instructor">
            <x-slot name="icon">
                <x-heroicon-o-users class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>
        @php($pendingEnrollments = Auth::user()->can('review-enrollment-requests') ? \App\Models\EnrollmentRequest::where('status', 'pending')->count() : 0)
        <x-sidebar-link :href="route('students.index')" :active="request()->routeIs('students.*', 'admin.students.submissions', 'admin.enrollment-requests.*')" :collapsible="$collapsible" label="Manage Student">
            <x-slot name="icon">
                <x-heroicon-o-academic-cap class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
            @if ($pendingEnrollments)
                <x-slot name="badge">
                    <span class="grid min-h-4 min-w-4 place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-bold text-white" aria-label="{{ $pendingEnrollments }} pending student enrollment requests">{{ $pendingEnrollments > 99 ? '99+' : $pendingEnrollments }}</span>
                </x-slot>
            @endif
        </x-sidebar-link>
        <x-sidebar-link :href="route('non-teaching-staff.index')" :active="request()->routeIs('non-teaching-staff.*')" :collapsible="$collapsible" label="Manage Staff">
            <x-slot name="icon">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8zM17 8a3 3 0 110 6" />
                </svg>
            </x-slot>
        </x-sidebar-link>

        <div class="px-3 pt-5 pb-2" @if ($collapsible) x-show="!sidebarCollapsed" x-cloak @endif>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Academic Management</p>
        </div>
        <x-sidebar-link :href="route('departments.index')" :active="request()->routeIs('departments.*')" :collapsible="$collapsible" label="Manage Department">
            <x-slot name="icon">
                <x-heroicon-o-building-office-2 class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>
        <x-sidebar-link :href="route('courses.index')" :active="request()->routeIs('courses.*')" :collapsible="$collapsible" label="Manage Course">
            <x-slot name="icon">
                <x-heroicon-o-rectangle-group class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>
        <x-sidebar-link :href="route('subjects.index')" :active="request()->routeIs('subjects.*')" :collapsible="$collapsible" label="Manage Subject">
            <x-slot name="icon">
                <x-heroicon-o-book-open class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>
        <x-sidebar-link :href="route('sections.index')" :active="request()->routeIs('sections.*')" :collapsible="$collapsible" label="Manage Section">
            <x-slot name="icon">
                <x-heroicon-o-view-columns class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>
        <x-sidebar-link :href="route('schedules.index')" :active="request()->routeIs('schedules.*')" :collapsible="$collapsible" label="Manage Schedule">
            <x-slot name="icon">
                <x-heroicon-o-calendar class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>
        @php($pendingCancellations = \App\Models\ClassCancellationRequest::where('status', 'pending')->count())
        <x-sidebar-link :href="route('admin.class-cancellations.index')" :active="request()->routeIs('admin.class-cancellations.*')" :collapsible="$collapsible" label="Class Cancellations">
            <x-slot name="icon">
                <x-heroicon-o-x-circle class="h-5 w-5 shrink-0" aria-hidden="true" />
            </x-slot>
            @if ($pendingCancellations)
                <x-slot name="badge">
                    <span class="grid min-h-4 min-w-4 place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-bold text-white" aria-label="{{ $pendingCancellations }} pending class cancellation requests">{{ $pendingCancellations > 99 ? '99+' : $pendingCancellations }}</span>
                </x-slot>
            @endif
        </x-sidebar-link>
        <div class="px-3 pt-5 pb-2" @if ($collapsible) x-show="!sidebarCollapsed" x-cloak @endif>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Administrative Management</p>
        </div>
        @php($pendingLeaves = \App\Models\LeaveRequest::pendingCount())
        <x-sidebar-link :href="route('admin.leave-requests.index')" :active="request()->routeIs('admin.leave-requests.*')" :collapsible="$collapsible" label="Leave Requests"
            x-data="{ pending: {{ $pendingLeaves }} }" x-on:pending-leaves.window="pending = $event.detail"
            aria-label="Leave Requests, {{ $pendingLeaves }} pending" x-bind:aria-label="'Leave Requests, ' + pending + ' pending'">
            <x-slot name="icon">
                <span class="relative shrink-0">
                    <x-heroicon-o-bookmark class="w-5 h-5" />
                    @if($collapsible)
                        <span x-show="sidebarCollapsed && pending > 0" x-cloak class="absolute -right-1 -top-1 h-2 w-2 rounded-full bg-rose-600"></span>
                    @endif
                </span>
            </x-slot>
            <x-slot name="badge">
                <span x-show="pending > 0" x-cloak x-text="pending > 99 ? '99+' : pending" class="grid min-h-4 min-w-4 place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-bold text-white"></span>
            </x-slot>
        </x-sidebar-link>
        <x-sidebar-link :href="route('school-events.index')" :active="request()->routeIs('school-events.*')" :collapsible="$collapsible" label="School Events">
            <x-slot name="icon"><x-heroicon-o-calendar-days class="h-5 w-5" /></x-slot>
        </x-sidebar-link>
        <x-sidebar-link :href="route('office-units.index')" :active="request()->routeIs('office-units.*')" :collapsible="$collapsible" label="Manage Offices">
            <x-slot name="icon"><x-heroicon-o-building-office class="h-5 w-5" /></x-slot>
        </x-sidebar-link>
        <x-sidebar-link :href="route('roles.index')" :active="request()->routeIs('roles.*')" :collapsible="$collapsible" label="Roles">
            <x-slot name="icon">
                <x-heroicon-o-check-circle class="w-5 h-5 shrink-0" aria-hidden="true" />
            </x-slot>
        </x-sidebar-link>

        <div class="px-3 pt-5 pb-2" @if ($collapsible) x-show="!sidebarCollapsed" x-cloak @endif>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Security Management</p>
        </div>
        @php($openSecurityFlags = \App\Models\SecurityFlag::where('status', 'open')->count())
        <x-sidebar-link :href="route('scanner-security.index')" :active="request()->routeIs('scanner-security.*')" :collapsible="$collapsible" label="Scanner Security" data-security-link aria-label="Scanner Security, {{ $openSecurityFlags }} open security flags">
            <x-slot name="icon">
                <span class="relative shrink-0">
                    <x-heroicon-o-shield-check class="h-5 w-5" />
                    @if ($collapsible)
                        <span data-security-dot @style(['visibility:hidden' => !$openSecurityFlags]) x-show="sidebarCollapsed" x-cloak class="absolute -right-1 -top-1 h-2 w-2 rounded-full bg-rose-600"></span>
                    @endif
                </span>
            </x-slot>

                <x-slot name="badge">
                    <span data-security-count @style(['display:none' => !$openSecurityFlags]) class="grid min-h-4 min-w-4 place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-bold text-white">{{ $openSecurityFlags > 99 ? '99+' : $openSecurityFlags }}</span>
                </x-slot>
        </x-sidebar-link>
        @can('view-audit-logs')
            <x-sidebar-link :href="route('admin.audit-logs.index')" :active="request()->routeIs('admin.audit-logs.*')" :collapsible="$collapsible" label="Audit Logs">
                <x-slot name="icon"><x-heroicon-o-clipboard-document-list class="h-5 w-5" /></x-slot>
            </x-sidebar-link>
        @endcan
    @endif
</nav>

@if ($roleName === 'admin')
    <div class="shrink-0 border-t border-gray-200 p-3">
        <x-sidebar-logout :collapsible="$collapsible" />
    </div>
@else
    <x-user-menu :role-name="$roleName" :collapsible="$collapsible" />
@endif
