<x-app-layout>
    <x-slot name="header">
        <div class="no-print">
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">Personnel Attendance Reports</h1>
            <p class="mt-1 text-sm text-gray-500">Daily and monthly attendance for teaching and non-teaching personnel.</p>
        </div>
    </x-slot>

    <style>
        .report-preview { overflow-x: auto; }
        [data-report-filter] .grid > div { min-width: 0; }
        [data-report-filter] select { min-width: 0; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            html, body { height: auto !important; overflow: visible !important; background: #fff !important; }
            body > div, #app-content, main { height: auto !important; min-height: 0 !important; margin: 0 !important; overflow: visible !important; }
            aside, body > div > div.lg\:hidden, #app-content > header, .no-print, [role="status"] { display: none !important; }
            *, *::before, *::after { box-sizing: border-box; }
            .report-shell { width: 100% !important; margin: 0 !important; padding: 0 !important; max-width: none !important; }
            .report-shell > .report-preview { overflow: visible !important; border-radius: 0 !important; box-shadow: none !important; }
        }
    </style>

    <div @if(request()->query('print') === '1') x-data x-init="$nextTick(() => window.print())" @endif class="report-shell mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <form method="GET" action="{{ route('admin.reports.daily-personnel.index') }}" data-report-filter x-data="{ period: '{{ $monthly ? 'monthly' : 'daily' }}' }" class="no-print mb-6 rounded-lg bg-white p-5 shadow-sm">
            <fieldset class="mb-5 border-b border-gray-100 pb-5">
                <legend class="mb-2 text-sm font-semibold text-gray-700">Report period</legend>
                <div class="flex flex-wrap gap-3">
                    <label class="flex cursor-pointer items-center gap-2 rounded-md border border-gray-200 px-4 py-2 text-sm font-medium text-gray-700"><input type="radio" name="period" value="daily" x-model="period" @checked(!$monthly)> Daily</label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-md border border-gray-200 px-4 py-2 text-sm font-medium text-gray-700"><input type="radio" name="period" value="monthly" x-model="period" @checked($monthly)> Monthly</label>
                </div>
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <div x-show="period === 'monthly'" @if(!$monthly) style="display: none" @endif>
                        <label for="month" class="mb-1 block text-sm font-medium text-gray-700">Month and year</label>
                        <input id="month" type="month" name="month" value="{{ $date->format('Y-m') }}" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('month')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="period === 'daily'" @if($monthly) style="display: none" @endif>
                        <label for="date" class="mb-1 block text-sm font-medium text-gray-700">Date</label>
                        <input id="date" type="date" name="date" value="{{ $date->toDateString() }}" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('date')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label for="personnel_type" class="mb-1 block text-sm font-medium text-gray-700">Personnel Type</label>
                    <select id="personnel_type" name="personnel_type" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">All Personnel</option>
                        <option value="instructor" @selected(($filters['personnel_type'] ?? '') === 'instructor')>Teaching Personnel</option>
                        <option value="staff" @selected(($filters['personnel_type'] ?? '') === 'staff')>Non-Teaching Staff</option>
                    </select>
                    @error('personnel_type')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="department_id" class="mb-1 block text-sm font-medium text-gray-700">Department</label>
                    <select id="department_id" name="department_id" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">All Departments</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}" title="{{ $department->department_name }}" @selected((string)($filters['department_id'] ?? '') === (string)$department->id)>{{ $department->department_code }}</option>
                        @endforeach
                    </select>
                    @error('department_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="office_unit_id" class="mb-1 block text-sm font-medium text-gray-700">Office/Unit</label>
                    <select id="office_unit_id" name="office_unit_id" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">All Offices/Units</option>
                        @foreach($officeUnits as $officeUnit)
                            @php($officeUnitLabel = $officeUnit->code.' — '.$officeUnit->name)
                            <option value="{{ $officeUnit->id }}" title="{{ $officeUnitLabel }}" @selected((string)($filters['office_unit_id'] ?? '') === (string)$officeUnit->id)>{{ \Illuminate\Support\Str::limit($officeUnitLabel, 22) }}</option>
                        @endforeach
                    </select>
                    @error('office_unit_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="personnel_id" class="mb-1 block text-sm font-medium text-gray-700">Personnel name or ID</label>
                    <select id="personnel_id" name="personnel_id" class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">All Personnel</option>
                        @foreach($personnel as $person)
                            @php($personnelLabel = $person['personnel_id'].' — '.$person['name'].' ('.($person['personnel_type'] === 'instructor' ? 'Teaching' : 'Non-Teaching').')')
                            <option value="{{ $person['user_id'] }}" title="{{ $personnelLabel }}" @selected((string)($filters['personnel_id'] ?? '') === (string)$person['user_id'])>{{ $personnelLabel }}</option>
                        @endforeach
                    </select>
                    @error('personnel_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                <button type="submit" class="rounded bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Generate Report</button>
                <a href="{{ route('admin.reports.daily-personnel.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Reset</a>
                <div class="flex w-full flex-wrap gap-2 sm:ml-auto sm:w-auto">

                    @foreach(['pdf' => 'Export PDF', 'xlsx' => 'Export Excel'] as $format => $label)
                        <button type="button" @if($format === 'xlsx') x-show="period === 'daily'" @endif data-report-export-format="{{ $format }}" data-report-export-url="{{ route('admin.reports.daily-personnel.exports.store') }}" class="rounded border px-4 py-2 text-sm font-medium {{ $format === 'pdf' ? 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100' : 'border-green-200 bg-green-50 text-green-700 hover:bg-green-100' }}">{{ $label }}</button>
                    @endforeach
                    <button type="submit" name="print" value="1" class="rounded border border-gray-300 bg-gray-100 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-200">Print</button>
                </div>
            </div>
            <div data-report-export-status class="mt-3 text-sm text-gray-600" aria-live="polite"></div>
        </form>

        <div class="report-preview rounded-lg bg-white shadow-sm">
            @include($monthly ? 'reports.daily-personnel._monthly' : 'reports.daily-personnel._report')
        </div>
    </div>

</x-app-layout>
