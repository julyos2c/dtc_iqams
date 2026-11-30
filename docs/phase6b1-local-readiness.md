# IQAMS local deployment readiness report

26 November 2026 · Phase 6B.1 · Instructor-managed cPanel

**Decision: hold deployment.** The local migration checks passed. Mandatory Phase 6A evidence remains open, the release candidate includes uncommitted files, and the hosting plan has not been inspected. The requested local review can conclude independently of those gates. The [instructor guide](phase6b1-instructor-guide.md) gives the checks and acceptance criteria for a separately authorized hosting phase.

## Evidence and scope

The branch was `feature/update`, HEAD `7f5be61`. The tested working tree includes modified controllers, attendance services, views, assets and tests, plus the untracked November 26 monitoring migration and monitor controller. HEAD alone cannot reproduce this candidate. Preserve and inventory the approved changes before packaging. No commit, checkout, merge, flag change, hosted inspection or deployment was performed. The existing station and capacity fixtures were preserved.

The available [Phase 6A report](phase6a-interim-report.md) is explicitly interim. Later physical observations supplement it. Neither a final Phase 6A report nor approval of all mandatory scenarios was established.

| Phase 6A area | Evidence available for readiness |
|---|---|
| Online and restart | Synthetic keyboard capture, duplicate suppression, delayed sync and Windows restart recovery passed. Original timestamps survived. |
| T-D4 hardware | Operator reported HID keyboard detection, physical captures, a beep and valid attendance after USB reconnection. Refresh input, covered QR, revoked and unassigned rejection, and two back-to-back physical scans were observed. Receipts #15–16 matched both beeps. Basic compatibility was observed on this PC/browser. Exact hardware suffix was not independently measured. |
| Offline physical scan | The 10:38:19 scan was received at 10:39:24 with clock uncertainty. Receipt #10 remained under review after audit #123 acknowledged the investigation. Attendance stayed at three rows. This verifies review handling. A fresh first attendance confirmed from an eligible offline physical scan remains open. |
| Attendance and access | 30 operational tests/128 assertions passed. Two targeted role and private-export tests/40 assertions passed. Logged-out monitor and absence report required login. The operator directly observed provisional obligations. |
| Capacity and remaining scenarios | The separate simulated capacity fixture accounted for 370 receipts and 100 rows. Physical bursts of 10/25/50/100 online and offline remain pending. The interim report lists remaining multi-card outage, offline refresh, interrupted upload, lease expiry, manual reconciliation, cross-view, fault and aggregate regression evidence. No final comparison to the approved Phase 5 baseline was located. |

## Verification performed locally

| Check | Result and limits |
|---|---|
| Locked runtime | Laravel v13.21.1. Composer production platform check passed on 64-bit PHP CLI 8.4.11. Root PHP requirement is ^8.3. The installed CLI has OpenSSL, PDO MySQL/SQLite, curl, GD, ZIP and XML support. Redis extension was absent from the local module list. Production-template PhpRedis connectivity, web PHP and Linux process limits are unverified. |
| Clean target-engine install | Started an independent loopback MariaDB 10.4.32 process using a fresh temporary data directory, checked its actual data directory, and created a disposable schema. All 58 migrations applied. Immediate repeat reported nothing to migrate. Confirmed the unique QR index on active_user_id. The private server was then stopped. This run used a privileged local account. Hosted grants, populated MariaDB upgrades, MySQL variants and schema-lock duration require separate verification. |
| Populated monitoring upgrade | Used the SQLite backup API with the synthetic station opened read-only. On the disposable copy only, rolled back the November 26 monitoring migration, reapplied it and checked the migration ledger again. Full-row comparisons matched for 105 users, 3 attendance logs, 103 QR credentials, 129 audit logs and 16 scanner receipts. The repeat had no pending migration. Monitoring review rows and monitoring columns are deliberately removed by that down migration. This trial does not establish their survival through rollback. |
| Production guard | Three flags default false in config/attendance.php. Queue preview, rehearsal and operational attendance have additional local/testing environment checks. APP_ENV=production cannot run an operational offline trial merely by setting flags. Positive hosted offline verification needs a separately approved design or isolated test installation with an explicitly reviewed environment. The live site must retain its production environment and disabled flags. |
| Scheduling and recovery | Repository registers minute-level absence processing, scanner reconciliation and scheduler/queue heartbeats, and daily export cleanup. Cache locks, a working queue consumer and fresh heartbeat timestamps are operational dependencies. HTTPS, cert renewal, caching, job cadence, storage ownership and browser permissions on the instructor's host are unverified. |

## Compatibility with existing data

The QR repair checks InnoDB, foreign keys, uniqueness settings, expected schema and duplicate active credentials. It supports a generated nullable active-owner column and unique index on MariaDB/MySQL, and a partial unique index on SQLite. Duplicate active credentials, an unexpected definition or dependent indexes can halt migration. Disabling integrity checks or regenerating credentials would invalidate this rehearsal. The November 25 verification migration explicitly refuses schema rollback.

Earlier migrations can backfill origins, role mappings and enrollment links, merge notifications, establish unique attendance keys and change eligible legacy temporary-password accounts. The historical trigger migration tracks changes that affect scan eligibility. Preserve the encryption key, legacy cutoff, attendance policy, authorization mappings, correction/void provenance, audit IDs and timestamps. The synthetic comparison covers the monitoring upgrade only. Before any real rollout the instructor must compare a restored copy starting at the actual hosted ledger, including any intended transformations and count differences. Actual host data quality and database grants remain unknown.

**Deliverables for this phase:** this report and the separate instructor deployment guide. The pre-existing implementation and Phase 6A reports were left in place. Local readiness work stops here pending explicit authorization for hosting verification.
