<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Offline Synchronization Review</h2>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-7xl space-y-4 sm:px-6 lg:px-8">
            <p class="text-sm text-gray-600">
                Changes entered without an internet connection are applied once, in order, when the device reconnects.
                A <strong>conflict</strong> means the same field changed on the server in the meantime: the server value was kept
                and the account holder chooses which version to keep. Field values are not shown here.
            </p>

            <nav class="flex flex-wrap gap-2 text-sm" aria-label="Filter by status">
                @foreach (['conflict' => 'Open conflicts', 'rejected' => 'Rejected', 'resolved' => 'Resolved', 'applied' => 'Applied', 'all' => 'All'] as $key => $label)
                    <a href="{{ route('admin.offline-sync.index', ['status' => $key]) }}"
                        @class(['rounded-full border px-3 py-1', 'border-indigo-600 bg-indigo-600 text-white' => $status === $key, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $status !== $key])>
                        {{ $label }}@if ($key !== 'all') ({{ $counts[$key] ?? 0 }})@endif
                    </a>
                @endforeach
            </nav>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Account</th>
                            <th class="px-4 py-3">Change</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Fields</th>
                            <th class="px-4 py-3">Saved on device</th>
                            <th class="px-4 py-3">Received</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($transactions as $transaction)
                            <tr>
                                <td class="px-4 py-3"><span class="font-medium text-gray-900">{{ $transaction->user?->name ?? 'Deleted account' }}</span><span class="block text-xs text-gray-500">{{ $transaction->user?->username }}</span></td>
                                <td class="px-4 py-3 text-gray-700">{{ ['profile.update' => 'Profile details', 'student.contact' => 'Student contact', 'profile.avatar' => 'Profile photo'][$transaction->type] ?? $transaction->type }}</td>
                                <td class="px-4 py-3">
                                    <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold',
                                        'bg-amber-100 text-amber-800' => $transaction->status === 'conflict',
                                        'bg-red-100 text-red-800' => $transaction->status === 'rejected',
                                        'bg-emerald-100 text-emerald-800' => in_array($transaction->status, ['applied', 'resolved'], true)])>{{ ucfirst($transaction->status) }}</span>
                                    @if ($transaction->resolution)<span class="mt-1 block text-xs text-gray-500">{{ str_replace('_', ' ', $transaction->resolution) }}</span>@endif
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-600">
                                    @if ($transaction->applied_fields) Applied: {{ implode(', ', $transaction->applied_fields) }}<br>@endif
                                    @if ($transaction->conflicts) Conflicting: {{ collect($transaction->conflicts)->pluck('field')->implode(', ') }}<br>@endif
                                    @if ($transaction->errors) Rejected: {{ implode(', ', array_keys($transaction->errors)) }}@endif
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-600">{{ $transaction->client_created_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? '—' }}</td>
                                <td class="px-4 py-3 text-xs text-gray-600">{{ $transaction->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">No offline changes with this status.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $transactions->links() }}
        </div>
    </div>
</x-app-layout>
