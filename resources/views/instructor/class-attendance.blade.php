<x-instructor-layout title="Class Attendance">
    <div x-data="classAttendanceBrowser()" x-init="openGroup(@js($group))" data-today="{{ now()->toDateString() }}"
        data-attendance-endpoint="{{ url('/instructor/schedule/__SCHEDULE__/attendance') }}"
        data-download-endpoint="{{ url('/instructor/schedule/__SCHEDULE__/attendance/download') }}"
        class="mx-auto max-w-7xl space-y-3">
        <a href="{{ route('instructor.schedule') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-700 hover:text-blue-900">
            <x-heroicon-o-arrow-left class="h-4 w-4" /> Back to Teaching Schedule
        </a>
            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <header class="flex flex-wrap items-baseline gap-x-3 gap-y-1 rounded-t-2xl bg-[#10294b] px-4 py-3 text-white">
                    <p class="text-sm font-semibold text-blue-200">{{ $group['subject_code'] }}</p>
                    <h2 class="text-lg font-bold leading-tight">{{ $group['subject_name'] }}</h2>
                    <p class="text-sm text-blue-100 sm:ml-auto">{{ $group['section'] }} · Room {{ $group['room'] }}</p>
                </header>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Class day</p>
                        <div class="flex flex-wrap gap-1">
                            <template x-for="day in selectedGroup?.days || []" :key="day.schedule_id"><button
                                    type="button" @click="selectDay(day)" :aria-pressed="selectedDay?.schedule_id === day.schedule_id"
                                    :class="selectedDay?.schedule_id === day.schedule_id ?
                                        'border-blue-600 bg-blue-600 text-white' :
                                        'border-slate-200 bg-white text-slate-600 hover:border-blue-300'"
                                    class="min-h-9 rounded-lg border px-2 py-1 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                                    x-text="day.label"></button></template>
                        </div>
                    </div>

                    <div x-show="selectedDay" class="flex flex-wrap items-center gap-2">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Meeting date · <span
                                x-text="monthLabel"></span></p>
                        <div class="flex flex-wrap gap-1">
                            <template x-for="date in availableDates" :key="date.value"><button type="button"
                                    @click="selectDate(date.value)" :aria-pressed="selectedDate === date.value" :aria-label="date.value"
                                    :class="selectedDate === date.value ? 'border-[#10294b] bg-[#10294b] text-white' :
                                        'border-slate-200 bg-slate-50 text-slate-700 hover:border-blue-300'"
                                    class="min-h-9 min-w-9 rounded-lg border px-2 text-sm font-bold focus-visible:outline-blue-600" x-text="date.dayNumber"></button></template>
                        </div>
                    </div>
                </div>

                </section>
            <section class="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
                    <div x-show="loading" role="status" class="grid min-h-52 place-items-center">
                        <div class="text-center">
                            <div
                                class="mx-auto h-9 w-9 animate-spin rounded-full border-4 border-slate-200 border-t-blue-600">
                            </div>
                            <p class="mt-3 text-sm font-semibold text-slate-500">Loading class attendance…</p>
                        </div>
                    </div>
                    <div role="alert" x-show="error && !loading"
                        class="rounded-xl border border-red-200 bg-red-50 p-5 text-sm font-semibold text-red-700"
                        x-text="error"></div>

                    <div x-show="attendance && !loading && !error" x-cloak>
                        <p x-show="attendance?.class.cancellation_status" class="mb-4 rounded bg-amber-50 p-3 font-semibold" x-text="attendance?.class.cancellation_status === 'approved' ? 'Class Cancelled' : 'Cancellation request pending'"></p>
                        <div>
                            <h2 class="text-xl font-bold text-slate-950" x-text="attendance?.class.date_label"></h2>
                            <p class="mb-2 text-sm text-slate-600" x-text="attendance?.class.time_label"></p>
                            <div class="flex flex-wrap gap-2">
                                <div class="rounded-xl bg-emerald-50 inline-flex items-center gap-2 px-3 py-1">
                                    <p class="text-[10px] font-bold uppercase text-emerald-700">Present / Late</p>
                                    <p class="text-base font-bold tabular-nums text-emerald-700"
                                        x-text="attendance?.summary.present"></p>
                                </div>
                                <div class="rounded-xl bg-rose-50 inline-flex items-center gap-2 px-3 py-1">
                                    <p class="text-[10px] font-bold uppercase text-rose-700">Absent</p>
                                    <p class="text-base font-bold tabular-nums text-rose-700"
                                        x-text="attendance?.summary.absent"></p>
                                </div>
                                <div class="rounded-xl bg-violet-50 inline-flex items-center gap-2 px-3 py-1">
                                    <p class="text-[10px] font-bold uppercase text-violet-700">Excused</p>
                                    <p class="text-base font-bold tabular-nums text-violet-700"
                                        x-text="attendance?.summary.excused"></p>
                                </div>
                                <div class="rounded-xl bg-amber-50 inline-flex items-center gap-2 px-3 py-1">
                                    <p class="text-[10px] font-bold uppercase text-amber-700">Pending</p>
                                    <p class="text-base font-bold tabular-nums text-amber-700"
                                        x-text="attendance?.summary.pending"></p>
                                </div>
                            </div>
                        </div>
                        {{-- Attachment downloads keep this page open. Skip the document-level navigation and submit loaders. --}}
                        <form method="GET" @submit.stop :action="downloadUrl.split('?')[0]" x-data="{ range: false, start: '' }"
                            class="mt-3 flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <label class="text-sm font-normal">Coverage
                                <select @change="range = $el.value === 'range'" class="block rounded-lg text-sm">
                                    <option value="meeting">Selected meeting</option>
                                    <option value="range">Custom date range</option>
                                </select>
                            </label>
                            <input type="hidden" name="date" :value="selectedDate" :disabled="range">
                            <label x-show="range" x-cloak class="text-sm font-normal">Start date
                                <input type="date" name="start" x-model="start" :disabled="!range" required class="block rounded-lg text-sm">
                            </label>
                            <label x-show="range" x-cloak class="text-sm font-normal">End date
                                <input type="date" name="end" :min="start" :disabled="!range" required class="block rounded-lg text-sm">
                            </label>
                            <label x-show="range" x-cloak class="text-sm font-normal">Grading period (optional)
                                <input name="grading_period" :disabled="!range" maxlength="50" placeholder="e.g. Final" class="block rounded-lg text-sm placeholder:font-normal">
                            </label>
                            <label class="text-sm font-normal">Format
                                <select name="format" class="block rounded-lg text-sm">
                                    <option value="pdf">PDF</option>
                                    <option value="xlsx">Excel (.xlsx)</option>
                                </select>
                            </label>
                            <button :disabled="!downloadUrl" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-normal text-white">Export attendance</button>
                        </form>

                        <div x-show="attendance && !attendance.has_students"
                            class="mt-3 rounded-xl bg-slate-50 p-8 text-center">
                            <p class="font-semibold text-slate-700">No students are enrolled in this section.</p>
                        </div>
                        <div x-show="attendance?.has_students && !attendance?.has_records && !attendance?.class.cancellation_status"
                            class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            No attendance recorded for this class yet. Students remain Pending until the attendance
                            cutoff, then appear as Absent.</div>

                        <div x-show="attendance?.has_students"
                            class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                            <table aria-label="Student attendance roster" class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                                    <tr>
                                        <th class="px-3 py-2">Student ID</th>
                                        <th class="px-3 py-2">Student Name</th>
                                        <th class="px-3 py-2">Time In</th>
                                        <th class="px-3 py-2">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100"><template
                                        x-for="student in attendance?.students || []" :key="student.student_no">
                                        <tr class="hover:bg-slate-50">
                                            <td class="whitespace-nowrap px-3 py-2 font-mono text-xs text-slate-500"
                                                x-text="student.student_no"></td>
                                            <td class="px-3 py-2 font-semibold text-slate-900" x-text="student.name">
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2 tabular-nums text-slate-600"
                                                x-text="student.status === 'absent' ? 'No scan recorded' : (student.time_in || '—')">
                                            </td>
                                            <td class="px-3 py-2"><span :class="statusClass(student.status)"
                                                    class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold uppercase"
                                                    x-text="student.status"></span></td>
                                        </tr>
                                    </template></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
    </div>
</x-instructor-layout>
