@auth
    {{-- Classes set from resources/js/offline-sync.js (kept here for Tailwind): mt-2 rounded-lg px-3 py-2 text-sm bg-red-50 text-red-700 bg-emerald-50 text-emerald-800 bg-amber-50 text-amber-900 --}}
    @php
        $tones = [
            'emerald' => 'bg-emerald-500', 'slate' => 'bg-slate-400', 'amber' => 'bg-amber-500',
            'sky' => 'bg-sky-500', 'red' => 'bg-red-500',
        ];
    @endphp
    <div x-data="offlineSync" data-offline-sync-ui
        data-user-id="{{ auth()->id() }}"
        data-base="{{ rtrim(url('/'), '/') }}/"
        data-key-url="{{ route('offline-sync.key') }}"
        data-resolve-url="{{ url('offline-sync/transactions') }}"
        class="pointer-events-none fixed bottom-3 left-3 z-[95] flex max-w-[calc(100vw-1.5rem)] flex-col items-start gap-2 text-sm print:hidden">

        {{-- Notifications --}}
        <div class="flex w-80 max-w-full flex-col gap-2" aria-live="polite">
            <template x-for="toast in toasts" :key="toast.id">
                <div class="pointer-events-auto rounded-lg border px-3 py-2 shadow-md"
                    :class="{ 'border-emerald-200 bg-emerald-50 text-emerald-900': toast.tone === 'success',
                              'border-amber-200 bg-amber-50 text-amber-950': toast.tone === 'warning',
                              'border-red-200 bg-red-50 text-red-800': toast.tone === 'error',
                              'border-slate-200 bg-white text-slate-800': toast.tone === 'info' }"
                    role="status" x-text="toast.text"></div>
            </template>
        </div>

        {{-- Synchronization panel --}}
        <section x-show="panel" x-cloak x-transition.opacity @keydown.escape.window="panel = false"
            class="pointer-events-auto w-[22rem] max-w-full rounded-xl border border-slate-200 bg-white p-4 text-slate-800 shadow-xl"
            role="dialog" aria-label="Offline synchronization">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold">Offline &amp; synchronization</h2>
                    <p class="text-xs text-slate-500">Changes are saved on this device first and confirmed by the IQAMS server.</p>
                </div>
                <button type="button" @click="panel = false" class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Close">&times;</button>
            </div>

            <dl class="mt-3 grid grid-cols-4 gap-2 text-center">
                <div class="rounded-lg bg-amber-50 p-2"><dt class="text-[11px] text-amber-800">Pending</dt><dd class="text-lg font-semibold" x-text="counts.pending" data-count="pending"></dd></div>
                <div class="rounded-lg bg-emerald-50 p-2"><dt class="text-[11px] text-emerald-800">Synced</dt><dd class="text-lg font-semibold" x-text="counts.synced" data-count="synced"></dd></div>
                <div class="rounded-lg bg-red-50 p-2"><dt class="text-[11px] text-red-800">Failed</dt><dd class="text-lg font-semibold" x-text="counts.failed + counts.rejected" data-count="failed"></dd></div>
                <div class="rounded-lg bg-sky-50 p-2"><dt class="text-[11px] text-sky-800">Conflicts</dt><dd class="text-lg font-semibold" x-text="counts.conflicts" data-count="conflicts"></dd></div>
            </dl>

            <p class="mt-2 text-xs text-slate-500">
                Last successful synchronization:
                <span x-text="lastSync ? new Date(lastSync).toLocaleString() : 'not yet on this device'"></span>
            </p>
            <div x-show="syncing" class="mt-2" aria-live="polite">
                <div class="h-1.5 w-full overflow-hidden rounded bg-slate-100"><div class="h-full bg-sky-500 transition-all" :style="`width: ${progress.total ? Math.round(progress.done / progress.total * 100) : 15}%`"></div></div>
                <p class="mt-1 text-xs text-slate-500" x-text="`Synchronizing ${Math.min(progress.done + 1, progress.total || 1)} of ${progress.total || 1}…`"></p>
            </div>
            <p x-show="storageWarning" x-text="storageWarning" class="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900"></p>
            <p x-show="connection === 'session-expired'" class="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900">Your session ended. Sign in again to send changes saved on this device.</p>
            <p x-show="connection === 'wrong-user'" class="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900">Another account is signed in on this browser. Changes saved for this account stay on the device and are only sent when this account signs in.</p>

            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" @click="syncNow()" :disabled="syncing || !counts.pending" class="rounded-md bg-teal-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-800 disabled:opacity-50" data-action="sync-now">Sync Now</button>
                <button type="button" @click="retryFailed()" :disabled="syncing || !counts.failed" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50 disabled:opacity-50">Retry Failed</button>
                <button type="button" @click="exportPending()" :disabled="!(counts.pending + counts.conflicts + counts.rejected)" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50 disabled:opacity-50" title="Download unsynchronized changes as a recovery file">Export</button>
            </div>

            <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-slate-500">Pending changes &amp; errors</h3>
            <ul class="mt-1 max-h-64 space-y-2 overflow-y-auto">
                <template x-for="item in items" :key="item.uuid">
                    <li class="rounded-lg border border-slate-200 p-2 text-xs" :data-sync-item="item.status">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium" x-text="item.label + (item.fields.length ? ' (' + item.fields.join(', ') + ')' : '')"></span>
                            <span class="shrink-0 rounded-full px-2 py-0.5 font-semibold"
                                :class="{ 'bg-amber-100 text-amber-800': ['pending', 'syncing'].includes(item.status), 'bg-emerald-100 text-emerald-800': item.status === 'synced',
                                          'bg-sky-100 text-sky-800': item.status === 'conflict', 'bg-red-100 text-red-800': item.status === 'rejected', 'bg-slate-100 text-slate-600': item.status === 'superseded' }"
                                x-text="{ pending: 'Pending', syncing: 'Sending', synced: 'Synced', conflict: 'Conflict', rejected: 'Not accepted', superseded: 'Replaced' }[item.status] || item.status"></span>
                        </div>
                        <p class="mt-0.5 text-slate-500" x-text="'Saved ' + new Date(item.createdAt).toLocaleString()"></p>
                        <p x-show="item.error" class="mt-1 text-red-700" x-text="item.error + (item.attempts ? ' (attempts: ' + item.attempts + ')' : '')"></p>
                        <template x-if="item.status === 'conflict'">
                            <div class="mt-1" x-init="details(item)">
                                <template x-for="conflict in (conflictDetails[item.uuid] || [])" :key="conflict.field">
                                    <p class="text-slate-600"><span class="font-semibold" x-text="conflict.field"></span>: server has <span class="font-medium" x-text="conflict.server ?? '(empty)'"></span>; this device has <span class="font-medium" x-text="conflict.client ?? '(empty)'"></span></p>
                                </template>
                                <div class="mt-1 flex gap-2">
                                    <button type="button" @click="resolve(item, 'server')" class="rounded border border-slate-300 px-2 py-1 font-semibold hover:bg-slate-50">Keep server version</button>
                                    <button type="button" @click="resolve(item, 'client')" class="rounded bg-sky-700 px-2 py-1 font-semibold text-white hover:bg-sky-800">Use my version</button>
                                </div>
                            </div>
                        </template>
                        <button x-show="['rejected', 'superseded'].includes(item.status)" type="button" @click="dismiss(item)" class="mt-1 text-slate-500 underline hover:text-slate-800">Dismiss</button>
                    </li>
                </template>
                <li x-show="!items.length" class="text-xs text-slate-500">Nothing waiting. Supported changes made without internet will appear here.</li>
            </ul>
            <p class="mt-3 text-[11px] leading-snug text-slate-500">Works offline: profile photo and profile/contact details. Password changes, attendance and administrative records need a connection.</p>
        </section>

        {{-- Status indicator --}}
        <button type="button" @click="panel = !panel; if (panel) refresh()" data-offline-indicator :data-state="state"
            class="pointer-events-auto inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white/95 px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-md backdrop-blur hover:bg-white"
            :aria-expanded="panel" aria-label="Connection and synchronization status">
            <span class="h-2.5 w-2.5 rounded-full"
                :class="{ '{{ $tones['emerald'] }}': tone === 'emerald', '{{ $tones['slate'] }}': tone === 'slate', '{{ $tones['amber'] }}': tone === 'amber', '{{ $tones['sky'] }} animate-pulse': tone === 'sky', '{{ $tones['red'] }}': tone === 'red' }"></span>
            <span x-text="label">Checking connection</span>
        </button>
    </div>
@endauth
