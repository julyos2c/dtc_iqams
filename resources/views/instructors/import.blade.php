@php
    $prefix = $staff ? 'non-teaching-staff' : 'instructors';
    $people = $staff ? 'staff' : 'instructors';
    $person = $staff ? 'Staff member' : 'Instructor';
@endphp
<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Import {{ ucfirst($people) }}</h2></x-slot>
    <div class="mx-auto flex w-full max-w-screen-2xl flex-col items-stretch gap-3 px-3 py-3 sm:px-5 lg:px-6">
        <a class="inline-flex self-start items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline" href="{{ route($prefix.'.index') }}">
            <x-heroicon-o-arrow-left class="h-4 w-4" /> Back to {{ $people }}
        </a>
        <form method="POST" enctype="multipart/form-data" action="{{ route($prefix.'.import.preview') }}"
            x-data="{ filename: '', error: '', dragging: false,
                select(files) {
                    const file = files[0];
                    this.error = files.length > 1 ? 'Choose one workbook at a time.'
                        : file && !/\.xlsx$/i.test(file.name) ? 'Choose an .xlsx workbook.'
                        : file && file.size > 2097152 ? 'Choose a workbook of 2 MB or less.' : '';
                    if (this.error || !file) {
                        if (this.error) this.$dispatch('toast', { type: 'error', title: 'Upload error', message: this.error });
                        this.$refs.file.value = '';
                        this.filename = '';
                        return;
                    }
                    this.$refs.file.files = files;
                    this.filename = file.name;
                }
            }"
            class="flex flex-col rounded-2xl border border-indigo-100 bg-white p-4 text-slate-950 shadow-sm sm:p-5 lg:min-h-[clamp(18rem,calc(100dvh-11rem),42rem)]">
            @csrf
            <div class="flex items-center gap-3 sm:gap-6">
                <div class="hidden w-[clamp(7rem,15vw,14rem)] shrink-0 justify-center border-r border-indigo-100 pr-5 sm:flex">
                    <img src="{{ asset('images/instructor-import-workbook.png') }}" alt="" width="232" height="196" class="h-auto w-full max-w-[clamp(5rem,16vh,10rem)] mix-blend-multiply">
                </div>
                <div>
                    <h3 class="text-xl font-bold">Upload Workbook</h3>
                    <p class="mt-1 max-w-2xl text-sm leading-5 text-slate-600">Use the template to enter each {{ strtolower($person) }}’s employee number, first and last name, email, and active {{ $staff ? 'office' : 'department' }} code.</p>
                    <a href="{{ route($prefix.'.import.template') }}" download class="mt-2 inline-flex items-center gap-2 rounded-lg border border-indigo-300 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">
                        <x-heroicon-o-arrow-down-tray class="h-4 w-4" /> Download Excel Template
                    </a>
                </div>
            </div>
            <div @dragover.prevent="dragging = true" @dragleave="dragging = false"
                @drop.prevent="dragging = false; select($event.dataTransfer.files)"
                :class="dragging ? 'bg-indigo-100 ring-2 ring-indigo-500' : 'bg-indigo-50/60'"
                class="mt-4 flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-indigo-400 px-4 py-4 text-center">
                <x-heroicon-o-cloud-arrow-up class="h-9 w-9 text-indigo-600" aria-hidden="true" />
                <p aria-live="polite" class="mt-1 max-w-full text-sm break-all font-semibold" x-text="filename || 'Choose an Excel file or drag and drop it here'">Choose an Excel file or drag and drop it here</p>
                <p id="workbook-limits" class="text-xs text-slate-600">.xlsx only · Up to 100 {{ $people }} · 2 MB maximum</p>
                <input id="import-workbook" x-ref="file" @change="select($event.target.files)" type="file" required accept=".xlsx" name="file" aria-describedby="workbook-limits" class="peer sr-only">
                <label for="import-workbook" class="mt-2 inline-flex cursor-pointer items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-600 peer-focus-visible:ring-offset-2">
                    <x-heroicon-o-folder-open class="h-5 w-5" /> Choose File
                </label>
            </div>
            <div class="mt-3 flex justify-end border-t border-slate-200 pt-3">
                <button type="submit" :disabled="!filename" class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-40">
                    Preview Import <x-heroicon-o-arrow-right class="h-4 w-4" />
                </button>
            </div>
        </form>
        @isset($preview)
            @php($invalid = collect($preview)->filter(fn ($item) => count($item['errors']) > 0)->count())
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-5">
                    <div>
                        <h3 class="font-semibold text-slate-900">Import preview</h3>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ count($preview) - $invalid }} of {{ count($preview) }} ready
                            @if($invalid)
                                · {{ $invalid }} {{ Str::plural('row', $invalid) }} to correct
                            @endif
                        </p>
                    </div>
                    @if($token)
                        <form method="POST" action="{{ route($prefix.'.import.confirm') }}">@csrf
                            <input type="hidden" name="token" value="{{ $token }}">
                            <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Confirm import ({{ count($preview) }})</button>
                        </form>
                    @endif
                </div>
                @if($invalid)<p class="border-t border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">Correct the highlighted rows in Excel, then upload the workbook again.</p>@endif
                <div class="max-h-96 overflow-auto" role="region" aria-label="{{ ucfirst($people) }} import preview" tabindex="0">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <thead class="sticky top-0 bg-slate-100 text-xs font-semibold text-slate-600">
                            <tr>@foreach(['Excel row',$person,'Employee no.',$staff ? 'Office' : 'Department','Validation'] as $heading)<th scope="col" class="px-4 py-2">{{ $heading }}</th>@endforeach</tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($preview as $item)
                                <tr @class(['align-top', 'bg-rose-50' => $item['errors']])>
                                    <td class="px-4 py-2 tabular-nums">{{ $item['number'] }}</td>
                                    <td class="px-4 py-2"><p class="font-semibold text-slate-900">{{ ($staff ? \App\Models\NonTeachingStaff::class : \App\Models\Instructor::class)::formatFullName($item['row']) }}</p><p class="text-xs text-slate-600">{{ $item['row']['email'] }}</p></td>
                                    <td class="px-4 py-2">{{ $item['row']['employee_no'] }}</td>
                                    <td class="px-4 py-2">{{ $item['row'][$staff ? 'office_code' : 'department_code'] }}</td>
                                    <td class="px-4 py-2">
                                        @forelse($item['errors'] as $message)<p class="text-sm text-rose-800">{{ $message }}</p>@empty<span class="rounded-full bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-800">Ready</span>@endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endisset
    </div>
</x-app-layout>
