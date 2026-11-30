<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Offline attendance · {{ ucfirst($resource) }}</h2></x-slot>
    <main class="space-y-4 p-6">
        <a class="text-blue-700 underline" href="{{ route('scanner-security.monitor') }}">Back to monitoring</a>
        @forelse($rows as $row)
            <article class="space-y-3 rounded-xl bg-white p-5 shadow">
                <h3 class="font-semibold">Record #{{ $row->id }}</h3>
                <dl class="grid gap-2 text-sm sm:grid-cols-3">
                    @foreach($fields as $field)
                        <div><dt class="font-semibold">{{ ucfirst(str_replace('_',' ',$field)) }}</dt><dd class="break-words">{{ $row->$field ?? '—' }}</dd></div>
                    @endforeach
                </dl>
                @if($row->review_audit)
                    <p>Investigation recorded {{ $row->reviewed_at }} · Reviewer #{{ $row->reviewer_id }} · Audit #{{ $row->review_audit }}</p>
                    <p>{{ ucfirst(str_replace('_', ' ', json_decode($row->review_metadata, true)['reason'] ?? 'Recorded')) }}</p>
                @else
                    <form method="POST" action="{{ route('scanner-security.acknowledge', [$session,$resource,$row->id]) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <label>Investigation outcome <select name="reason" required>
                            <option value="">Select outcome</option><option value="station_investigated">Station investigated</option>
                            <option value="referred_for_attendance_correction">Referred for attendance correction</option>
                            <option value="evidence_unavailable">Evidence unavailable</option>
                        </select></label>
                        <button class="rounded-lg bg-blue-700 px-3 py-2 text-white">Record investigation</button>
                    </form>
                    <p class="text-sm">Attendance corrections require the existing attendance correction workflow. Coverage release requires verified synchronization.</p>
                @endif
            </article>
        @empty <p>No matching records.</p> @endforelse
        {{ $rows->links() }}
    </main>
</x-app-layout>
