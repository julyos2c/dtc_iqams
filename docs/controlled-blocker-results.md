# Controlled local blocker resolution

26 November 2026 · feature/update · local evidence only

## Release decision

Phase 6A remains open. The instructor has not inspected hosting and no production authorization was issued. Keep Phase 6B.2 on hold. The clean source snapshot preserves the starting worktree's role behavior for regression testing only. Shipping that change remains a separate scope decision.

## Administrative scope

**Bulk QR removal is approved.** The earlier protected POST scanner-security/qr/batch dispatched IssueMissingQrCredentials. It iterated eligible active users, optionally filtered by role, department, office unit or section, issued missing credentials and audited aggregate outcomes. The working tree had already removed that controller action, route, UI, dedicated job and issuance helper. A new direct-HTTP regression checks 404 for a password-confirmed administrator and absence of the named route. Existing tests cover individual issuance and rotation, old-code rejection, single active owner, revocation history, ID payloads and authorization. Historical batch audit records remain valid. Quarantine outstanding serialized jobs before releasing the change. The scope decision removes an administrative mass operation; it requires no data deletion.

**Existing account roles remain a release blocker.** At the base commit an authorized admin could submit a role change. The assignment service applied account-protection checks, revoked active credentials and cleared legacy profile QR values on actual role change, then synchronized role mappings. The incoming working tree instead lists roles read-only, omits the assignment endpoint and rejects changing an existing account role through the service. This reduces in-place privilege changes but also removes legitimate administrator reassignment and its credential transition workflow. Code and tests establish that behavioral difference; no separately approved institutional rationale was found. This task made no change to those files or permissions. Decide independently whether to accept the incoming scope or restore the prior workflow in a separately authorized change. Never discard the role-related hunks incidentally when staging the scanner release.

## Implementation and boundaries

- New production capture requires the false-by-default operational switch, a valid authority signature, an exact HTTPS origin/release/terminal match and an unexpired capture window. The signed envelope contains a fresh approval UUID, named approver, validity bounds and release. The public verification key is pinned in server configuration. Only synthetic test keys were used locally. Rehearsal and preview still require local/testing.
- Production leases store the approval UUID, are bounded by the capture cutoff, and retain the existing device/operator/session proof. Signed operations recheck approval inside the transaction. The normal online scanner remains available when capture is disabled. The station URL supports recovery of existing queue entries without issuing a fresh capture lease.
- The console suspension command persists an irreversible cutoff for that approval under the history-state lock. Previously captured evidence must still pass the existing timestamp, signature, lease, device, sequence, historical eligibility and attendance checks. Uncertain or post-cutoff events go to review. Removing the approval stops signed transport; authorized investigation remains available for historical operational sessions. A hard-stop decision cannot reach a disconnected browser until reconnect or lease expiry. Config-off without a durable cutoff gives uncertain new receipts conservative review. Use the suspension command before flag changes and preserve its ledger during restore.
- Coverage, reports and the absence writer retain outstanding holds independently of new-capture admission. Acknowledgment records an investigation. The original QrAttendanceService determines attendance. Scanner clock and personnel/student rules were not changed.
- A single signed terminal approval is supported at a time. Keep the original document and authorization ledger for recovery. Resolve old queues before switching approval or release; wrong origin, release, UUID, expired recovery authorization or revoked device cannot authorize automatic recovery. Preserve the original browser profile for authorized manual review. The instructor must control signing-key custody, web/CLI configuration, database privileges and emergency restoration.
- The additive migration adds a nullable approval UUID to leases and a suspension ledger. Its down path requires a verified backup to preserve suspension evidence. A disposable populated SQLite upgrade preserved exact contents of 105 users, 103 QR credentials, 3 attendance rows, 129 audit rows, 16 receipts, 2 reviews and 75 obligations. The second migrate was a no-op.

## Phase 6A operator evidence

Keep the interim report and worksheet together with the subsequent physical results. Recognition on the tested Windows station, USB reconnection, focus after refresh, covered QR, unassigned/revoked rejection, online attendance, duplicate handling, and two consecutive physical scans already have evidence. Receipt #10 established offline capture followed by clock review; audit #123 recorded the receipt investigation without changing attendance. Retain the earlier normal Windows restart and logout evidence.

The operator has not yet supplied a measured 10/25/50/100-card physical series in each mode. Start with ten alternating presentations and record attempted, decoded, durably captured, final receipt counts, duplicates, misses, mean/max capture latency and completion time. Continue one burst at a time. The two beeps observed previously and automated bursts cannot establish physical throughput. Also outstanding are operator confirmation of the actual suffix, a first valid physical offline attendance, the manual timed grace/late and provisional-absence/correction comparisons, longer outage and lease-expiry observations, and cold start before server restoration. Preserve the existing isolated station, cards and browser. Reuse automated evidence for faults, retries, concurrency and policy boundaries; never manufacture a physical observation.

## Commit recommendation

After review, stage separate coherent commits for approved bulk QR removal and its direct-HTTP test; deployment grant/suspension schema, signed transport and safety checks; browser recovery and coverage/monitor behavior with tests; and operator/hosting documentation. Keep account role changes in their own unresolved scope. Reconcile shared-file hunks against the inventory. Verify the resulting clean tree, lockfiles and compiled asset manifest before any hosting work. Credentials, usable grants, disposable databases, profiles, private config, test logs and local archives belong outside a commit.

## Exact source paths changed in this task

- `.env.production.example`
- `app/Http/Controllers/AttendanceScannerController.php`
- `app/Http/Controllers/ScannerMonitorController.php`
- `app/Http/Controllers/ScannerRehearsalController.php`
- `app/Http/Middleware/AuditScannerSyncFailure.php`
- `app/Services/AttendanceAbsenceWriter.php`
- `app/Services/AuditLogger.php`
- `app/Services/OperationalAttendance.php`
- `app/Services/PersonnelAttendanceSummary.php`
- `app/Services/ScannerCoverage.php`
- `app/Services/ScannerDeployment.php`
- `app/Services/ScannerRehearsalReceipts.php`
- `app/Services/StudentAbsenceService.php`
- `config/scanner_deployment.php`
- `database/migrations/2026_11_27_000000_add_scanner_deployment_authorization.php`
- `docs/predeployment-instructor-confirmations.md`
- `phpunit.xml`
- `public/scanner-preview-worker.js`
- `public/scanner-preview/rehearsal.js`
- `public/scanner-preview/scanner.js`
- `resources/views/scanner-security/index.blade.php`
- `routes/console.php`
- `tests/Feature/QrAdministrationTest.php`
- `tests/Feature/ScannerRehearsalTest.php`

This report is an additional delivery document outside the tested archive. Local qualification tooling and results are excluded from the source snapshot.

## Source and verification environment

The final review source archive contains 572 files on base commit 7f5be61a355f11c3f400c2ac559143984aa122f6. SHA-256 is f5ecebdd5a034338fcfbebdb11f6cafcbdbb1fe182e3f7f1db3a85ba3fb5e5ad. Two builds matched and every file in the isolated qualification checkout matched the final manifest. Use tmp/controlled-rc/final/iqams-source.zip and its source.sha256. Private .env, credentials, grants, station/DB/profile contents, local hot marker, preview screenshot, six generated wireframe PDFs, vendor and node_modules are excluded. The source candidate includes verification sources and public environment templates. It is not a production authorization or a ready-to-upload web root.

Clean locked install used Composer 2.9.3 with PHP 8.4.11 and npm 11.6.0 with Node 24.4.1. Vite 8.1.5 compiled the frontend; all referenced asset files exist. The build manifest SHA-256 is dc42053ac3044134d827a18498e2ca43d1e32a3d51bb82348500a5712be2a894. All 23 production platform checks passed. Composer extraction and autoload generation succeeded. Its package-discovery hook initially collided with another Windows cache writer, then completed successfully when retried separately.

The first full PHP process ended prematurely under the local 128 MB limit. A 1 GB retry identified a missing Asia/Manila fixture timezone in a clean checkout and a per-student history lookup above the existing query ceiling. The final test configuration specifies the institutional timezone. The absence writer uses the durable tracking marker obtained with the existing schedule lock and avoids per-student lookups. The expiry regression explicitly saves its simulated session state. Existing query limits, lease rules and assertions were retained.

JavaScript passed 21/21. Both Chrome browser scenarios passed on the final worker version (2/2, no skips). These cover durable queue/restart, simulated storage write/quota failures, lost and malformed receipts, retries, sender coordination, non-exportable keys, a confirmed operational offline event and clock review after restart. The first browser run hit a fixture initialization error during the Composer cache collision. Both final scenarios completed independently of that initial failure.

Disposable MariaDB integration results were enrollment approval (18 assertions), concurrent password setup (13), receipt replay (8), operational sync versus absence generation (12), and restricted audit identity (7). All five passed, 58 assertions total. The affected attendance race also passed on a new disposable database after the query fix. Each server bound loopback and its data directory was verified before migration. Isolated production boot separately confirmed three switches off and station denial. git diff --check passed with line-ending warnings only. The retained physical station had 16 receipts and three attendance rows at the last read-only check.

## Final configured PHP suite

**445/445 tests passed, 3,500 assertions.** Selected groups below belong to that total.

- QrAdministrationTest — 4 tests, 50 assertions
- StaticQrSecurityTest — 6 tests, 35 assertions
- IdCardDownloadTest — 6 tests, 32 assertions
- OperationalAttendanceTest — 30 tests, 128 assertions
- ScannerRehearsalTest — 8 tests, 208 assertions
- QrAttendanceScannerTest — 46 tests, 181 assertions
- DailyPersonnelAttendanceReportTest — 16 tests, 1113 assertions

The production-mode signed suspension/recovery regression used 40 assertions. It includes signed recovery to a new present record, retained class protection, cutoff review, checkpoint denial on disputed coverage, expired-session password confirmation, idempotent re-upload, revocation, rehearsal isolation and administrative visibility during transport withdrawal.

No live installation, credential or production database was used. No phase advancement or account-role decision is implied by these results.
