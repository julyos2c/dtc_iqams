# 4.10 Functional Testing Results

## Introduction

Developer system testing evaluated the Integrated QR Code Attendance Monitoring System of Danao Technological College against the 20 cases transcribed from Chapter 3, Section 3.17.3, Table 3.26. The evaluation addressed functional behaviour, access control, recovery and scanner responsiveness on the local working version dated 27 November 2026.

## Testing methodology

The evaluator compared the original expected results with HTTP responses, persisted records, audit entries, downloaded files and rendered browser output. Synthetic accounts represented administrators, instructors, non-teaching staff and students. Scanner tests used known class schedules, controlled attendance times and registered terminal sessions. Separate disposable databases supported functional execution, concurrency checks and restoration. Independently specified fixture counts and timestamps served as the reference for report verification. A case passed only when execution supported all applicable acceptance criteria. A contrary observation established failure even if it prevented a downstream check.

## Functional testing results

| Case | Requirement | Result | Observed behaviour |
| --- | --- | --- | --- |
| TC-01 Authentication | FR-14 | PASSED | All four logins reached the intended dashboards. An incorrect password left the session unauthenticated. The inactive student received the administrator-contact message. A flagged account was redirected immediately and could not reuse the temporary password. |
| TC-02 Late Attendance Threshold | FR-2, BR-4 | PASSED | The 15-minute boundary was inclusive. The next minute was Late. The later 08:16 scan was Present under the 20-minute setting. |
| TC-03 Schedule Validation | FR-4, FR-9, BR-2 | PASSED | The endpoint returned 422 and code rejected. The database contained zero attendance entries and a rejected scan audit. |
| TC-04 Duplicate Scan Detection | FR-4, FR-5, BR-3 | PASSED | The first request created attendance. The second returned already_recorded. Exactly one attendance entry remained. |
| TC-05 QR Code Validation | FR-5, FR-8, BR-1 | PASSED | The database rejected reassignment of the same credential hash. Both scans returned 422 and produced the respective revoked and invalid audit outcomes. Attendance count remained zero. |
| TC-06 Scanner Terminal Validation | FR-15 | PASSED | The unknown terminal received 403 and an instruction to select a registered terminal. Attendance remained empty. The registered terminal received 201 and created one row. |
| TC-07 Attendance Correction and Audit Trail | FR-10 | FAILED | The correction and void actions were logged. The audit metadata contained the operation or record type only. The previous scanner location was absent. The attendance row remained voided and its original scan audit survived. |
| TC-08 Unauthorized Attendance Modification | FR-6, FR-10 | PASSED | Both roles received 403 on all three management requests. The attendance record survived. Neither role’s attendance page contained a link or form targeting attendance-log management. |
| TC-09 Student Attendance Report | FR-1, FR-7 | FAILED | The download returned application/pdf and a .pdf filename. The linked-meeting regression independently verified the PDF roster totals. No Excel workbook was available to reconcile. |
| TC-10 Personnel Attendance Report | FR-1, FR-7, FR-12 | PASSED | Each filtered extract contained the expected single person and 08:00 entry. Both workbooks reopened and both PDFs yielded readable matching names and times. The larger test exercised 50 personnel with four known scans each. Report queue and owner download checks passed. |
| TC-11 Role-Based Access Control | FR-6, NFR-2, BR-5 | PASSED | The matrix returned the expected status on every role/route pair. The cross-owner checks rejected access to another instructor’s class and another administrator’s export. Student profile scope tests passed. |
| TC-12 Account and QR Code Management | FR-8 | PASSED | Creation and name updates persisted. The card endpoint returned the QR payload. Chrome generated one card for EMP-001 and a batch for EMP-001 and EMP-002, each with a QR image. Deactivation persisted and the inactive account could not log in. |
| TC-13 Academic Management | FR-9 | FAILED | All five records were created, edited and archived with three audit actions each. The new schedule accepted attendance and its historical reference survived archival. Deleting a separate department with zero course references also retained its row. |
| TC-14 Database Backup and Recovery | FR-3, NFR-5 | PASSED | All 59 MariaDB tables and 145 restored rows were covered by identical source and restored dump hashes. The external execution log records the time, schema names, version, per-table counts and checksums. A separate SQLite restore also matched, with 59 tables, 105 rows, integrity_check OK and zero foreign-key errors. |
| TC-15 Forgot Password | FR-14 | FAILED | A reset message addressed to the registered synthetic mailbox reached the array transport. No second message was created for the unknown address. Valid links worked and expired and consumed links were rejected. Both addresses received the same public acknowledgement, contrary to the planned rejection. |
| TC-16 Leave Management | FR-11 | PASSED | The request was stored as pending and displayed as Sick Leave with Pending status. The administrator approved it directly. The reviewer ID persisted and the instructor’s page displayed Approved. |
| TC-17 School Event and Office Management | FR-12 | FAILED | The event reached published status and both edits persisted. Delete retained a cancelled event and an inactive office. Seven audit actions covered creation, publication, updates and archival. |
| TC-18 Role-Specific Dashboards | FR-13 | PASSED | Role dashboard restrictions held. Admin counts respected attendance cutoffs. Student current-section counts and five-absence warnings were correct. Assigned class schedules and instructor warnings excluded unrelated records. The staff dashboard and staff attendance update tests passed. |
| TC-19 Scanner Response Time | NFR-1 | PARTIALLY VERIFIED | All ten synthetic scans displayed a recorded result within two seconds. Minimum 356.6 ms, maximum 489.6 ms, mean 414.83 ms and nearest-rank 95th percentile 489.6 ms. |
| TC-20 Batch QR Issuance and Terminal Management | FR-15 | FAILED | The batch request returned 404 and the active credential count remained one. No issued, skipped or failed totals were returned. Terminal changes and the reviewed flag persisted, and the original scan attributes were unchanged. |

## Defects and retesting

Eight findings affected six cases. Attendance correction omitted a known original value from the audit entry. The instructor download delivered a PDF when the planned report required Excel. Academic, event and office deletion retained records, unknown-email reset requests received a neutral response, and batch QR issuance was unavailable. The retained scan history and privacy-preserving reset response warrant explicit decisions by the requirement owner. The original criteria governed this evaluation. No product fix or defect closure occurred during the run. A [separate register](04-defect-log.md) records each observation and its required retest.

## Pass rate and interpretation

Pass rate = 13 / (13 + 6) × 100 = **68.42%**. Verification coverage = (13 + 6) / 20 × 100 = **95.00%**. The coverage numerator includes cases with a decisive failure even when a downstream observation could not be made. Full execution, measured separately, was 16 / 20 (80.00%).

| Primary category | Planned | Fully executed | Passed | Failed | Blocked | Partial | Not executed | Pass rate | Coverage |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| functional | 12 | 10 | 7 | 5 | 0 | 0 | 0 | 58.33% | 100.00% |
| security | 6 | 5 | 5 | 1 | 0 | 0 | 0 | 83.33% | 100.00% |
| performance | 1 | 0 | 0 | 0 | 0 | 1 | 0 | Unavailable | 0.00% |
| backup/recovery | 1 | 1 | 1 | 0 | 0 | 0 | 0 | 100.00% | 100.00% |
| Overall | 20 | 16 | 13 | 6 | 0 | 1 | 0 | 68.42% | 95.00% |

The results support local operation of the verified attendance classifications, role restrictions, personnel reports and leave workflow. The recovered MariaDB dataset matched the source dump across all 59 tables. The instructor workbook and batch issuance remained material gaps for users who depend on those outputs. The regression suite also passed all 452 configured tests, including tests that deliberately expect the current PDF and neutral reset behaviour.

## Limitations

The evaluation used a modified local working tree and a supplied transcription of the manuscript table. Scanner timing used keyboard-wedge simulation in a single Chrome session on loopback. Physical capture, campus traffic and hosted mailbox delivery require separate field evidence. Recovery verified disposable databases and an external backup log. The findings do not establish production scheduling or custody of backups. This developer verification contains no User Acceptance Testing or respondent evaluation.

## Supporting evidence

The [case records](03-functional-testing-results.md) identify test methods, commands, data and evidence for each ID. Readable exports, the [MariaDB restore log](evidence/TC-14-mariadb.json), [browser measurements](evidence/TC-19.json), [scanner capture](evidence/TC-19.png) and [regression results](evidence/regression-final.xml) support the reported observations.
