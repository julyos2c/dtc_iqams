<?php

namespace App\Http\Controllers;

use App\Models\AttendanceScanAudit;
use App\Models\ScannerTerminal;
use App\Models\SecurityFlag;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\QrCredentialService;
use Illuminate\Http\Request;

class ScannerSecurityController extends Controller
{
    public function index()
    {
        $flags = SecurityFlag::query()
            ->with([
                'user:id,name',
                'scannerTerminal:id,name',
            ])
            ->latest('detected_at')
            ->paginate(20, ['*'], 'flags');
        if (request()->header('X-IQAMS-Fragment') === 'flags') {
            return response()->view('scanner-security.flags', compact('flags'))->header('Cache-Control', 'private, no-store');
        }
        $terminals = ScannerTerminal::latest()->get(['id', 'name', 'location', 'is_active', 'last_used_at']);
        $audits = AttendanceScanAudit::query()
            ->with([
                'user:id,name',
                'admin:id,name',
                'scannerTerminal:id,name',
            ])
            ->latest()
            ->paginate(20, ['*'], 'audits');
        return view('scanner-security.index', compact('terminals', 'audits', 'flags'));
    }

    public function users(Request $request)
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($filters['search'] ?? '');
        $users = User::query()
            ->select(['users.id', 'users.name'])
            ->with('roles:id,name,guard_name')
            ->where('status', 'active')
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['student', 'instructor', 'staff'])->where('guard_name', 'web'))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->orderBy('id')
            ->limit(25)
            ->get();

        return response()->json(['data' => $users->map(fn (User $user) => [
            'id' => $user->id,
            'label' => $user->name.' ('.$user->primaryRoleName().')',
        ])]);
    }

    public function storeTerminal(Request $request)
    {
        $terminal = ScannerTerminal::create($request->validate(['name' => ['required', 'string', 'max:100'], 'location' => ['required', 'string', 'max:255']]));
        app(AuditLogger::class)->record('security.terminal_created', $terminal, [], $request->user(), $request);

        return back()->with('success', 'Scanner terminal registered.');
    }

    public function updateTerminal(Request $request, ScannerTerminal $terminal)
    {
        $terminal->update($request->validate(['name' => ['required', 'string', 'max:100'], 'location' => ['required', 'string', 'max:255'], 'is_active' => ['required', 'boolean']]));
        app(AuditLogger::class)->record('security.terminal_updated', $terminal, [], $request->user(), $request);

        return back()->with('success', 'Scanner terminal updated.');
    }

    public function regenerate(User $user, Request $request, QrCredentialService $credentials)
    {
        abort_unless($user->hasAnyRole(['student', 'instructor', 'staff']), 422);
        $data = $request->validate(['reason' => ['required', \Illuminate\Validation\Rule::in(QrCredentialService::REASONS)]]);
        $credentials->regenerate($user, $request->user(), $data['reason'], $request);

        return back()->with('success', "A replacement QR credential was issued for {$user->name}.");
    }

    public function reviewFlag(Request $request, SecurityFlag $flag)
    {
        $data = $request->validate(['status' => ['required', 'in:reviewed,confirmed,dismissed']]);
        $flag->update($data + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        app(AuditLogger::class)->record('security_flag.reviewed', $flag, [
            'status' => $data['status'],
        ], $request->user(), $request);

        return back()->with('success', 'Security flag updated.');
    }
}
