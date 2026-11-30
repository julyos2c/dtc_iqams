<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Offline attendance monitoring</h2></x-slot>
    <main class="space-y-5 p-6">
        <section class="rounded-xl bg-white p-5 shadow">
            <h3 class="font-semibold">Registered terminals</h3>
            @forelse($terminals as $terminal)
                <p>{{ $terminal->name }} · {{ $terminal->is_active ? 'Enabled' : 'Disabled' }} · {{ $terminal->device_id ? 'Paired device #'.$terminal->device_id : 'No active pairing' }}</p>
                @if($terminal->last_failed_at)<p>Last failed sync request {{ $terminal->last_failed_at }} · See scanner.sync_failed in the audit log.</p>@endif
            @empty <p>No registered terminals.</p> @endforelse
            {{ $terminals->withQueryString()->links() }}
        </section>
        <h3 class="font-semibold">Operational leases</h3>
        @forelse($leases as $lease)
            @php
                $fresh = $lease->queue_reported_at && \Illuminate\Support\Carbon::parse($lease->queue_reported_at)->gt(now()->subSeconds(config('attendance.suspect_after_seconds')));
                $authorization = !$lease->is_active ? 'Terminal disabled' : (($lease->revoked_at || $lease->device_revoked_at) ? 'Revoked' : ($lease->expires_ms < now()->getTimestampMs() ? 'Expired' : 'Authorized'));
            @endphp
            <article class="space-y-3 rounded-xl bg-white p-5 shadow">
                <h4 class="font-bold">{{ $lease->name }} · Device #{{ $lease->device_id }}</h4>
                <p>{{ $authorization }} · {{ !$lease->queue_reported_at ? 'Awaiting heartbeat' : ($fresh ? ($lease->reported_sending ? 'Synchronizing at last heartbeat' : 'Online at last heartbeat') : 'Offline or unreachable') }}
                    @if($lease->coverage_disputed || $lease->issues) · Review required @endif</p>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt>Last successful heartbeat</dt><dd>{{ $lease->queue_reported_at ?? 'No observation' }}</dd></div>
                    <div><dt>Last successful batch</dt><dd>{{ $lease->last_sync_at ?? 'No observation' }}</dd></div>
                    <div><dt>Last verified checkpoint</dt><dd>{{ $lease->verified_checkpoint_at ?? 'No observation' }}</dd></div>
                    <div><dt>Contiguous receipt sequence / reported watermark</dt><dd>{{ $lease->ack_sequence }} / {{ $lease->watermark ?? 'Unknown' }}</dd></div>
                    @if($lease->verified_checkpoint_at)
                        <div><dt>Verified coverage through</dt><dd>{{ \Illuminate\Support\Carbon::createFromTimestampMs($lease->covered_ms, config('app.timezone'))->toDateTimeString() }}</dd></div>
                    @endif
                    <div><dt>Browser queue at last heartbeat {{ $fresh ? '' : '(stale or unavailable)' }}</dt><dd>{{ $lease->queue_count ?? 'Unknown' }} pending · Oldest capture {{ $lease->oldest_pending_at ?? 'Unknown' }}</dd></div>
                    <div><dt>Lease expires</dt><dd>{{ \Illuminate\Support\Carbon::createFromTimestampMs($lease->expires_ms, config('app.timezone'))->toDateTimeString() }}</dd></div>
                </dl>
                <nav class="flex flex-wrap gap-4 text-sm text-blue-700 underline">
                    @foreach(['receipts'=>"Review events ($lease->issues)",'obligations'=>"Pending obligations ($lease->holds)",'interruptions'=>'Coverage gaps','conflicts'=>'Conflicting submissions'] as $resource=>$label)
                        <a href="{{ route('scanner-security.cases', [$lease->id,$resource]) }}">{{ $label }}</a>
                    @endforeach
                </nav>
            </article>
        @empty <p>No operational leases.</p> @endforelse
        {{ $leases->withQueryString()->links() }}
    </main>
</x-app-layout>
