        <section data-live-flags class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-5"><div class="flex items-start gap-3"><div class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-indigo-50 text-indigo-600"><x-heroicon-o-shield-check class="h-5 w-5" aria-hidden="true" /></div><div><h3 id="security-flags" class="text-lg font-bold text-slate-900">Security Flags</h3><p class="mt-1 text-sm text-slate-500">View detected security events and manage scanner security status.</p></div></div><span class="inline-flex shrink-0 items-center gap-2 rounded-full bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-600"><span class="h-2 w-2 rounded-full bg-rose-500"></span>{{ $flags->where('status', 'open')->count() }} active flag{{ $flags->where('status', 'open')->count() === 1 ? '' : 's' }}</span></div>
            <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-[1120px] w-full text-sm">
                    @php($securityFlagHeaderClass = 'px-4 py-3 text-left align-middle text-xs font-semibold leading-5 tracking-normal text-slate-500')
                    @php($securityFlagCellClass = 'px-4 py-4')
                    <thead>
                        <tr class="bg-slate-50 text-left text-xs font-semibold text-slate-500">
                            <th class="{{ $securityFlagHeaderClass }}">Detected</th>
                            <th class="{{ $securityFlagHeaderClass }}">Severity</th>
                            <th class="{{ $securityFlagHeaderClass }}">Category</th>
                            <th class="{{ $securityFlagHeaderClass }}">Affected User</th>
                            <th class="{{ $securityFlagHeaderClass }}">Terminal</th>
                            <th class="{{ $securityFlagHeaderClass }}">Audit Reference</th>
                            <th class="{{ $securityFlagHeaderClass }}">Evidence</th>
                            <th class="{{ $securityFlagHeaderClass }}">Status</th>
                        </tr>
                    </thead>
                    <tbody class="text-xs">
                        @forelse($flags as $flag)
                            <tr class="border-t">
                                <td class="{{ $securityFlagCellClass }}">{{ $flag->detected_at }}</td>
                                <td class="{{ $securityFlagCellClass }}">{{ $flag->severity }}</td>
                                <td class="{{ $securityFlagCellClass }}">{{ str($flag->category)->replace('_', ' ')->title() }}</td>
                                <td class="{{ $securityFlagCellClass }}">{{ $flag->user?->name ?? '—' }}</td>
                                <td class="{{ $securityFlagCellClass }}">{{ $flag->scannerTerminal?->name ?? '—' }}</td>
                                <td class="{{ $securityFlagCellClass }}">{{ $flag->attendance_scan_audit_id ? 'Audit #' . $flag->attendance_scan_audit_id : '—' }}
                                </td>
                                <td class="{{ $securityFlagCellClass }}">{{ $flag->evidence }}</td>
                                <td class="{{ $securityFlagCellClass }}">
                                    <form method="POST" action="{{ route('scanner-security.flags.update', $flag) }}" data-password-confirmation-required>
                                        @csrf @method('PATCH')<select name="status" onchange="this.form.requestSubmit()" class="rounded-full border-0 bg-rose-50 py-1 pl-3 pr-8 text-xs font-semibold text-rose-600 shadow-none focus:ring-2 focus:ring-rose-200">
                                            @foreach (['open', 'reviewed', 'confirmed', 'dismissed'] as $s)
                                                <option @selected($flag->status === $s)>{{ $s }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                        </tr>@empty<tr>
                                <td colspan="8" class="py-5 text-center text-gray-500">No security flags.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>{{ $flags->links() }}
        </section>