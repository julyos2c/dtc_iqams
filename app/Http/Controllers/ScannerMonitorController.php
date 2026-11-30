<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\OperationalAttendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScannerMonitorController extends Controller
{
    private const CASES = [
        'receipts' => ['scanner_attendance_receipts', ['sequence', 'captured_ms', 'status', 'reason', 'attendance_log_id', 'audit_log_id']],
        'conflicts' => ['scanner_receipt_conflicts', ['event_uuid', 'reason']],
        'obligations' => ['scanner_absence_obligations', ['kind', 'target', 'session_date', 'state']],
        'interruptions' => ['scanner_interruptions', ['from_ms', 'until_ms', 'state']],
    ];

    public function index()
    {
        abort_unless(\App\Services\ScannerDeployment::existingOperations(), 404);
        $terminals = DB::table('scanner_terminals as t')->leftJoin('scanner_devices as d', function ($join) {
            $join->on('d.terminal_id', '=', 't.id')->whereNull('d.revoked_at');
        })->select(['t.name','t.is_active','d.id as device_id'])
            ->selectSub(DB::table('audit_logs')->select('created_at')->whereColumn('subject_id','t.id')
                ->where('subject_type', \App\Models\ScannerTerminal::class)->where('action','scanner.sync_failed')
                ->latest('id')->limit(1), 'last_failed_at')
            ->orderBy('t.id')->simplePaginate(20, ['*'], 'stations');
        $leases = DB::table('scanner_offline_sessions as s')->join('scanner_devices as d', 'd.id', '=', 's.device_id')
            ->join('scanner_terminals as t', 't.id', '=', 'd.terminal_id')->whereNotNull('s.history_revision')
            ->orderByDesc('s.anchor_ms')->orderByDesc('s.id')
            ->select(['s.id','s.device_id','t.name','t.is_active','s.revoked_at','d.revoked_at as device_revoked_at',
                's.expires_ms','s.queue_reported_at','s.queue_count','s.oldest_pending_at','s.last_sync_at',
                's.verified_checkpoint_at','s.covered_ms','s.ack_sequence','s.watermark','s.coverage_disputed','s.reported_sending'])
            ->selectSub(DB::table('scanner_attendance_receipts')->selectRaw('count(*)')->whereColumn('session_id','s.id')
                ->whereIn('status',['rejected','review_required']), 'issues')
            ->selectSub(DB::table('scanner_absence_obligations')->selectRaw('count(*)')->whereColumn('session_id','s.id')
                ->whereIn('state',['provisional','covered','escalated']), 'holds')
            ->simplePaginate(20, ['*'], 'leases');
        return response()->view('scanner-security.monitor', compact('leases','terminals'))->header('Cache-Control','private, no-store');
    }

    private function cases(string $session, string $resource)
    {
        abort_unless(\App\Services\ScannerDeployment::existingOperations() && isset(self::CASES[$resource]), 404);
        abort_unless(DB::table('scanner_offline_sessions')->where('id',$session)->whereNotNull('history_revision')->exists(), 404);
        [$table] = self::CASES[$resource];
        $query = DB::table($table.' as c')->where('c.session_id', $session);
        return match ($resource) {
            'receipts' => $query->whereIn('c.status',['rejected','review_required']),
            'obligations' => $query->whereIn('c.state',['provisional','escalated','covered']),
            'interruptions' => $query->whereNull('c.resolved_at'),
            default => $query,
        };
    }

    public function show(string $session, string $resource)
    {
        $query = $this->cases($session, $resource);
        $fields = self::CASES[$resource][1];
        $rows = $query->leftJoin('scanner_case_reviews as r', function ($join) use ($resource) {
            $join->on('r.session_id','=','c.session_id')->on('r.record_id','=','c.id')->where('r.resource',$resource);
        })->leftJoin('audit_logs as a','a.id','=','r.audit_log_id')
            ->orderByDesc('c.id')->simplePaginate(30, ['c.id','r.audit_log_id as review_audit','a.created_at as reviewed_at',
                'a.actor_id as reviewer_id','a.metadata as review_metadata', ...array_map(fn ($f) => 'c.'.$f, $fields)]);
        return response()->view('scanner-security.cases',compact('rows','fields','session','resource'))->header('Cache-Control','private, no-store');
    }

    public function acknowledge(Request $request, string $session, string $resource, int $record)
    {
        $cases = $this->cases($session, $resource);
        $reason = $request->validate(['reason'=>'required|in:station_investigated,referred_for_attendance_correction,evidence_unavailable'])['reason'];
        DB::transaction(function () use ($cases,$record,$resource,$session,$reason,$request) {
            abort_unless($cases->where('c.id',$record)->lockForUpdate()->first(),404);
            $key = ['session_id'=>$session,'resource'=>$resource,'record_id'=>$record];
            abort_if(DB::table('scanner_case_reviews')->where($key)->lockForUpdate()->first(),409);
            $audit = app(AuditLogger::class)->record('offline_attendance.case_acknowledged', null,
                ['resource'=>$resource,'record_id'=>$record,'reason'=>$reason,'attendance_changed'=>false], $request->user(), $request);
            DB::table('scanner_case_reviews')->insert($key + ['audit_log_id'=>$audit->id]);
        },3);
        return redirect()->route('scanner-security.cases',compact('session','resource'));
    }
}
