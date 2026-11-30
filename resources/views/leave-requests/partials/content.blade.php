<div class="mx-auto max-w-7xl space-y-6">
    <form method="POST" action="{{ route($storeRoute ?? 'leave-requests.store') }}" enctype="multipart/form-data"
        class="grid gap-5 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 sm:grid-cols-2 sm:p-6">
        @csrf
        <h3 class="text-lg font-bold text-slate-900 sm:col-span-2">Request leave</h3>
        <div x-data="leaveTypeSelect" class="relative min-w-0">
            <x-input-label id="leave_type_label" for="leave_type" value="Leave type" />
            <select x-ref="native" id="leave_type" name="leave_type" class="sr-only" tabindex="-1" aria-hidden="true" required>
                @foreach (['vacation' => 'Vacation Leave', 'sick' => 'Sick Leave', 'emergency' => 'Emergency Leave', 'other' => 'Other Leave'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('leave_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="button" @click="open = !open" @keydown.escape="open = false" @click.outside="open = false"
                :aria-expanded="open.toString()" aria-haspopup="listbox" aria-labelledby="leave_type_label"
                class="mt-1 flex h-10 w-full min-w-0 items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 text-left text-sm text-slate-700 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                <span class="truncate" x-text="labels[$refs.native.value] || labels.vacation"></span>
                <svg class="h-4 w-4 shrink-0 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 011.06 0L10 10.94l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 8.28a.75.75 0 010-1.06z" clip-rule="evenodd" /></svg>
            </button>
            <ul x-show="open" x-cloak role="listbox" aria-labelledby="leave_type_label"
                class="absolute left-0 right-0 z-30 mt-1 max-h-48 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                <template x-for="(label, value) in labels" :key="value">
                    <li role="option" :aria-selected="($refs.native.value === value).toString()">
                        <button type="button" @click="select(value)" class="w-full truncate px-3 py-2 text-left text-sm text-slate-700 hover:bg-blue-50 focus:bg-blue-50 focus:outline-none" x-text="label"></button>
                    </li>
                </template>
            </ul>
            <x-input-error :messages="$errors->get('leave_type')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="attachment" value="Supporting document (optional)" />
            <input id="attachment" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png"
                class="mt-2 block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:font-semibold file:text-blue-700 hover:file:bg-blue-100">
            <x-input-error :messages="$errors->get('attachment')" class="mt-2" />
        </div>
        <div x-data="leaveDatePicker({ id: 'start_date', initial: @js(old('start_date')) })" @click.outside="open = false" class="relative min-w-0">
            <x-input-label id="start_date_label" for="start_date_picker" value="Start date" />
            <input name="start_date" type="hidden" x-model="value" required>
            <button id="start_date_picker" type="button" @click="toggle()" @keydown.escape="open = false"
                :aria-expanded="open.toString()" aria-haspopup="dialog" aria-labelledby="start_date_label"
                class="mt-1 flex h-10 w-full min-w-0 items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 text-left text-sm text-slate-700 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                <span class="truncate" x-text="displayValue || 'Select date'"></span>
                <x-heroicon-o-calendar-days class="h-4 w-4 shrink-0 text-slate-500" />
            </button>
            <div x-show="open" x-cloak role="dialog" aria-label="Choose start date" class="absolute left-0 z-30 mt-1 w-full max-w-[min(20rem,calc(100vw-2.5rem))] rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                <div class="flex items-center justify-between gap-2">
                    <button type="button" @click="moveMonth(-1)" aria-label="Previous month" class="grid h-8 w-8 place-items-center rounded-lg text-slate-600 hover:bg-slate-100">‹</button>
                    <p class="text-sm font-semibold text-slate-800" x-text="monthLabel"></p>
                    <button type="button" @click="moveMonth(1)" aria-label="Next month" class="grid h-8 w-8 place-items-center rounded-lg text-slate-600 hover:bg-slate-100">›</button>
                </div>
                <div class="mt-2 grid grid-cols-7 text-center text-[11px] font-medium text-slate-500"><template x-for="day in weekdays" :key="day"><span class="py-1" x-text="day"></span></template></div>
                <div class="grid grid-cols-7 gap-1">
                    <template x-for="day in calendarDays" :key="day.key">
                        <button type="button" @click="choose(day)" :disabled="!day.currentMonth" :aria-pressed="(value === day.iso).toString()" :class="{'bg-blue-600 text-white hover:bg-blue-700': value === day.iso, 'text-slate-700 hover:bg-blue-50': day.currentMonth && value !== day.iso, 'text-slate-300': !day.currentMonth}"
                            class="grid aspect-square w-full place-items-center rounded-lg text-xs disabled:cursor-default" x-text="day.number"></button>
                    </template>
                </div>
                <div class="mt-2 flex justify-end border-t border-slate-100 pt-2"><button type="button" @click="chooseToday()" class="rounded-lg px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50">Today</button></div>
            </div>
            <x-input-error :messages="$errors->get('start_date')" class="mt-2" />
        </div>
        <div x-data="leaveDatePicker({ id: 'end_date', initial: @js(old('end_date')) })" @click.outside="open = false" class="relative min-w-0">
            <x-input-label id="end_date_label" for="end_date_picker" value="End date" />
            <input name="end_date" type="hidden" x-model="value" required>
            <button id="end_date_picker" type="button" @click="toggle()" @keydown.escape="open = false"
                :aria-expanded="open.toString()" aria-haspopup="dialog" aria-labelledby="end_date_label"
                class="mt-1 flex h-10 w-full min-w-0 items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 text-left text-sm text-slate-700 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                <span class="truncate" x-text="displayValue || 'Select date'"></span>
                <x-heroicon-o-calendar-days class="h-4 w-4 shrink-0 text-slate-500" />
            </button>
            <div x-show="open" x-cloak role="dialog" aria-label="Choose end date" class="absolute left-0 z-30 mt-1 w-full max-w-[min(20rem,calc(100vw-2.5rem))] rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                <div class="flex items-center justify-between gap-2">
                    <button type="button" @click="moveMonth(-1)" aria-label="Previous month" class="grid h-8 w-8 place-items-center rounded-lg text-slate-600 hover:bg-slate-100">‹</button>
                    <p class="text-sm font-semibold text-slate-800" x-text="monthLabel"></p>
                    <button type="button" @click="moveMonth(1)" aria-label="Next month" class="grid h-8 w-8 place-items-center rounded-lg text-slate-600 hover:bg-slate-100">›</button>
                </div>
                <div class="mt-2 grid grid-cols-7 text-center text-[11px] font-medium text-slate-500"><template x-for="day in weekdays" :key="day"><span class="py-1" x-text="day"></span></template></div>
                <div class="grid grid-cols-7 gap-1">
                    <template x-for="day in calendarDays" :key="day.key">
                        <button type="button" @click="choose(day)" :disabled="!day.currentMonth" :aria-pressed="(value === day.iso).toString()" :class="{'bg-blue-600 text-white hover:bg-blue-700': value === day.iso, 'text-slate-700 hover:bg-blue-50': day.currentMonth && value !== day.iso, 'text-slate-300': !day.currentMonth}"
                            class="grid aspect-square w-full place-items-center rounded-lg text-xs disabled:cursor-default" x-text="day.number"></button>
                    </template>
                </div>
                <div class="mt-2 flex justify-end border-t border-slate-100 pt-2"><button type="button" @click="chooseToday()" class="rounded-lg px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50">Today</button></div>
            </div>
            <x-input-error :messages="$errors->get('end_date')" class="mt-2" />
        </div>
        <div class="sm:col-span-2"><x-input-label for="reason" value="Reason" />
            <textarea id="reason" name="reason" rows="4" class="mt-1 w-full rounded-xl border-slate-300" required>{{ old('reason') }}</textarea><x-input-error :messages="$errors->get('reason')" class="mt-2" />
        </div>
        <div class="flex justify-end sm:col-span-2"><button
                class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-blue-700">Submit
                request</button></div>
    </form>

    <div class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-500 max-sm:hidden">
                <tr>
                    <th class="p-4">Dates</th>
                    <th class="p-4">Type</th>
                    <th class="p-4">Status</th>
                    <th class="p-4">Review notes</th>
                    <th class="p-4"></th>
                </tr>
            </thead>
            <tbody class="max-sm:block max-sm:space-y-3 max-sm:p-3">
                @forelse($requests as $item)
                    <tr
                        class="border-t border-slate-100 max-sm:block max-sm:rounded-xl max-sm:border max-sm:border-slate-200">
                        <td
                            class="p-4 max-sm:flex max-sm:items-start max-sm:justify-between max-sm:gap-4 max-sm:border-b max-sm:border-slate-100 max-sm:px-4 max-sm:py-3">
                            <span class="font-medium text-slate-500 sm:hidden">Dates</span>
                            <span class="text-right sm:text-left">{{ $item->start_date->format('M d, Y') }} &ndash;
                                {{ $item->end_date->format('M d, Y') }}</span>
                        </td>
                        <td
                            class="p-4 max-sm:flex max-sm:items-start max-sm:justify-between max-sm:gap-4 max-sm:border-b max-sm:border-slate-100 max-sm:px-4 max-sm:py-3">
                            <span class="font-medium text-slate-500 sm:hidden">Type</span>
                            <span class="text-right sm:text-left">{{ $item->type_label }}</span>
                        </td>
                        <td
                            class="p-4 max-sm:flex max-sm:items-center max-sm:justify-between max-sm:gap-4 max-sm:border-b max-sm:border-slate-100 max-sm:px-4 max-sm:py-3">
                            <span class="font-medium text-slate-500 sm:hidden">Status</span>
                            <span
                                class="rounded-full bg-slate-100 px-2.5 py-1 font-semibold text-slate-700">{{ ucfirst($item->status) }}</span>
                        </td>
                        <td
                            class="p-4 max-sm:flex max-sm:items-start max-sm:justify-between max-sm:gap-4 max-sm:border-b max-sm:border-slate-100 max-sm:px-4 max-sm:py-3">
                            <span class="shrink-0 font-medium text-slate-500 sm:hidden">Review notes</span>
                            <span class="text-right sm:text-left">{{ $item->review_notes ?: '—' }}</span>
                        </td>
                        <td class="p-4 max-sm:flex max-sm:justify-end max-sm:px-4 max-sm:py-3">
                            @if ($item->status === 'pending')
                                <form method="POST"
                                    action="{{ route($cancelRoute ?? 'leave-requests.cancel', $item) }}">@csrf
                                    @method('PATCH')<button
                                        class="font-semibold text-red-600 hover:underline">Cancel</button></form>
                            @endif
                        </td>
                </tr>@empty<tr class="max-sm:block">
                        <td colspan="5" class="p-8 text-center text-slate-500 max-sm:block">No leave requests yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $requests->links() }}
</div>
