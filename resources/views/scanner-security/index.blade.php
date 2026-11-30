<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold">Scanner Security</h2>
    </x-slot>
    <div class="space-y-8 p-6">
        @if(\App\Services\ScannerDeployment::existingOperations())
            <a class="font-semibold text-blue-700 underline" href="{{ route('scanner-security.monitor') }}">Offline attendance monitoring</a>
        @endif
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" x-data="{ editTerminal: { id: null, name: '', location: '', is_active: true }, editingTerminal: false, closeTerminalEditor() { this.editTerminal = { id: null, name: '', location: '', is_active: true }; this.editingTerminal = false; } }">
            <div class="flex items-start gap-4 border-b border-slate-200 pb-5">
                <div class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-indigo-50 text-indigo-600">
                    <x-heroicon-o-computer-desktop class="h-6 w-6" aria-hidden="true" />
                </div>
                <div><h3 class="text-lg font-bold text-slate-900">Registered terminals</h3>
                    <p class="mt-1 text-sm text-slate-500">Manage and monitor all attendance terminals in your system.</p></div>
            </div>
            <form method="POST" action="{{ route('scanner-security.terminals.store') }}" class="flex flex-col gap-4 border-b border-slate-200 py-5 md:flex-row" style="flex-wrap:nowrap;align-items:flex-end">
                @csrf
                <label class="min-w-0 flex-1 text-sm font-semibold text-slate-700">Terminal name<input name="name" placeholder="e.g. T-D4" required class="placeholder:font-normal mt-2 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></label>
                <label class="min-w-0 flex-1 text-sm font-semibold text-slate-700">Trusted location<input name="location" placeholder="e.g. Main Building" required class="placeholder:font-normal mt-2 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></label>
                <button class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700" style="margin-bottom:0"><span class="text-lg leading-none">+</span> Register terminal</button>
            </form>
            <div class="mt-5 overflow-x-auto rounded-lg border border-slate-200">
                <div class="min-w-[900px] w-full text-left text-sm"><div class="grid w-full bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500" style="display:grid;grid-template-columns:minmax(140px,1.2fr) minmax(180px,1.4fr) minmax(130px,1fr) minmax(160px,1.2fr) 180px"><div class="px-5 py-3">Terminal</div><div class="px-5 py-3">Trusted location</div><div class="px-5 py-3">Status</div><div class="px-5 py-3">Last activity</div><div class="px-5 py-3 text-right">Actions</div></div>
                    <div class="divide-y divide-slate-200">
                    @forelse($terminals as $terminal)
                        <div x-data="{ editing: false }" class="text-slate-700">
                            <form method="POST" action="{{ route('scanner-security.terminals.update', $terminal) }}" class="grid w-full items-center" style="display:grid;grid-template-columns:minmax(140px,1.2fr) minmax(180px,1.4fr) minmax(130px,1fr) minmax(160px,1.2fr) 180px">@csrf @method('PATCH')
                                <div class="px-5 py-4 font-semibold text-slate-900"><span x-show="!editing">{{ $terminal->name }}</span><input x-show="editing" name="name" value="{{ $terminal->name }}" required class="w-full rounded border-slate-300 text-sm"></div>
                                <div class="px-5 py-4"><span x-show="!editing">{{ $terminal->location }}</span><input x-show="editing" name="location" value="{{ $terminal->location }}" required class="w-full rounded border-slate-300 text-sm"></div>
                                <div class="px-5 py-4"><span x-show="!editing" class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold {{ $terminal->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}"><span class="h-2 w-2 rounded-full {{ $terminal->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>{{ $terminal->is_active ? 'Active' : 'Inactive' }}</span><select x-show="editing" name="is_active" class="rounded border-slate-300 text-sm"><option value="1" @selected($terminal->is_active)>Active</option><option value="0" @selected(!$terminal->is_active)>Inactive</option></select></div>
                                <div class="px-5 py-4 text-slate-500">{{ $terminal->last_used_at?->diffForHumans() ?? 'Never' }}</div>
                                <div class="flex justify-end gap-2 px-5 py-4"><span x-show="!editing"><x-record-action-menu><button type="button" @click="editTerminal = { id: {{ $terminal->id }}, name: @js($terminal->name), location: @js($terminal->location), is_active: {{ $terminal->is_active ? 'true' : 'false' }} }; editingTerminal = true">Edit</button></x-record-action-menu></span></div>
                            </form>
                        </div>
                    @empty
                        <div class="px-5 py-8 text-center text-slate-500">No terminals registered.</div>
                    @endforelse
                    </div>
                </div>
            </div>
            <div x-show="editingTerminal" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/40 px-4" @keydown.escape.window="closeTerminalEditor()">
                <div x-show="editingTerminal" x-transition @click.outside="closeTerminalEditor()" class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
                    <div class="flex items-start justify-between gap-4"><div><h3 class="text-lg font-bold text-slate-900">Edit terminal</h3><p class="mt-1 text-sm text-slate-500">Update the terminal name, location, or status.</p></div><button type="button" @click="closeTerminalEditor()" class="text-2xl leading-none text-slate-400 hover:text-slate-600" aria-label="Close">&times;</button></div>
                    <form method="POST" class="mt-6 space-y-4" :action="editTerminal ? '{{ url('scanner-security/terminals') }}/' + editTerminal.id : '#'">@csrf @method('PATCH')
                        <label class="block text-sm font-semibold text-slate-700">Terminal name<input name="name" x-model="editTerminal.name" required class="mt-2 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></label>
                        <label class="block text-sm font-semibold text-slate-700">Trusted location<input name="location" x-model="editTerminal.location" required class="mt-2 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></label>
                        <label class="block text-sm font-semibold text-slate-700">Status<select name="is_active" x-model="editTerminal.is_active" class="mt-2 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"><option :value="true">Active</option><option :value="false">Inactive</option></select></label>
                        <div class="flex justify-end gap-3 border-t border-slate-200 pt-5"><button type="button" @click="closeTerminalEditor()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button><button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Save changes</button></div>
                    </form>
                </div>
            </div>
        </section>
        <section class="hidden rounded-xl bg-white p-6 shadow">
            <h3 class="text-lg font-bold">Revoke and replace a QR card</h3>
            <p class="mt-1 text-sm text-gray-500">The current random credential is revoked immediately. Download and
                issue the replacement ID card afterward.</p>
            <form method="POST" x-data="{ user: '' }"
                :action="'{{ url('scanner-security/users') }}/' + user + '/qr/regenerate'" class="mt-4 space-y-3">@csrf
                <label>Replacement reason
                    <select name="reason" required>
                        <option value="">Select a reason</option>
                        @foreach (\App\Services\QrCredentialService::REASONS as $reason)
                            <option>{{ $reason }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="min-w-0"><x-admin-lookup-field :endpoint="route('scanner-security.users')" name="user_id" model="user"
                        placeholder="Search active users by name..." empty-label="Select user" inline /></div><div class="flex justify-end gap-2"><button type="button" @click="user = ''; $el.form.reset()"
                    class="h-10 shrink-0 self-center whitespace-nowrap rounded border border-slate-300 bg-white px-4 text-center text-sm text-slate-700 hover:bg-slate-50">Cancel</button><button
                    :disabled="!user"
                    onclick="return confirm('Revoke this user’s current QR and issue a replacement?')"
                    style="height: 2.5rem" class="shrink-0 self-center whitespace-nowrap rounded bg-red-600 px-4 text-sm text-white disabled:opacity-50">Revoke and regenerate</button>
                </div>
            </form>
        </section>
        @include('scanner-security.flags')
        <section class="rounded-xl bg-white p-6 shadow">
            <div class="flex items-start gap-3 border-b border-slate-200 pb-5">
                <div class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-indigo-50 text-indigo-600">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5" aria-hidden="true" />
                </div>
                <div>
                    <h3 class="text-lg font-bold">Immutable scan audit trail</h3>
                    <p class="mt-1 text-sm text-slate-500">Recorded scanner events and their outcomes.</p>
                </div>
            </div>
            <div class="mt-5 overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-[960px] w-full text-sm">
                    <colgroup>
                        <col class="w-[16%]">
                        <col class="w-[12%]">
                        <col class="w-[20%]">
                        <col class="w-[18%]">
                        <col class="w-[12%]">
                        <col class="w-[14%]">
                        <col class="w-[8%]">
                    </colgroup>
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-3">Time</th>
                            <th class="px-4 py-3">Outcome</th>
                            <th class="px-4 py-3">User</th>
                            <th class="px-4 py-3">Admin</th>
                            <th class="px-4 py-3">Terminal</th>
                            <th class="px-4 py-3">Location</th>
                            <th class="px-4 py-3">IP</th>
                        </tr>
                    </thead>
                    <tbody class="text-xs text-slate-700">
                        @foreach ($audits as $audit)
                            <tr class="border-t border-slate-100 transition-colors hover:bg-slate-50">
                                <td class="whitespace-nowrap px-4 py-3.5">{{ $audit->created_at }}</td>
                                <td class="px-4 py-3.5">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize {{ in_array($audit->outcome, ['recorded', 'duplicate']) ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700' }}">{{ $audit->outcome }}</span>
                                </td>
                                <td class="max-w-[220px] truncate px-4 py-3.5" title="{{ $audit->user?->name ?? '—' }}">{{ $audit->user?->name ?? '—' }}</td>
                                <td class="max-w-[190px] truncate px-4 py-3.5" title="{{ $audit->admin?->name ?? '—' }}">{{ $audit->admin?->name ?? '—' }}</td>
                                <td class="max-w-[140px] truncate px-4 py-3.5" title="{{ $audit->scannerTerminal?->name ?? '—' }}">{{ $audit->scannerTerminal?->name ?? '—' }}</td>
                                <td class="max-w-[170px] truncate px-4 py-3.5" title="{{ $audit->location ?? '—' }}">{{ $audit->location ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5">{{ $audit->ip_address ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>{{ $audits->links() }}
        </section>
    </div>
</x-app-layout>
