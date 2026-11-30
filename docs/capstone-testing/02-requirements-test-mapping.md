# Requirements and implementation traceability

Each row maps one original ID to the current implementation and retained execution evidence. Full acceptance wording is recorded in the [case records](03-functional-testing-results.md).

| Case | Requirement references | Category | Implementation | Evidence |
| --- | --- | --- | --- | --- |
| TC-01 Authentication | FR-14 | security | LoginRequest; AuthenticatedSessionController; dashboard dispatcher | [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml) |
| TC-02 Late Attendance Threshold | FR-2, BR-4 | functional | ScheduleOccurrenceResolver; StudentAttendanceWindow; QrAttendanceService | [dedicated.xml](evidence/dedicated.xml), [regression-final.xml](evidence/regression-final.xml) |
| TC-03 Schedule Validation | FR-4, FR-9, BR-2 | functional | AttendanceScannerController; AttendanceScanAudit | [dedicated.xml](evidence/dedicated.xml) |
| TC-04 Duplicate Scan Detection | FR-4, FR-5, BR-3 | functional | AttendanceScannerController; QrAttendanceService | [dedicated.xml](evidence/dedicated.xml) |
| TC-05 QR Code Validation | FR-5, FR-8, BR-1 | security | QrCredentialService; QrCredential; AttendanceScannerController | [management-final.xml](evidence/management-final.xml) |
| TC-06 Scanner Terminal Validation | FR-15 | security | RequireScannerTerminal; ScannerTerminal; AttendanceScannerController | [workflows.xml](evidence/workflows.xml) |
| TC-07 Attendance Correction and Audit Trail | FR-10 | functional | AttendanceLogController; AuditLogger; AttendanceScanAudit | [workflows.xml](evidence/workflows.xml), [TC-07.json](evidence/TC-07.json) |
| TC-08 Unauthorized Attendance Modification | FR-6, FR-10 | security | AttendanceLogController; manage-attendance middleware; personnel attendance views | [workflows.xml](evidence/workflows.xml), [supplement-final.xml](evidence/supplement-final.xml) |
| TC-09 Student Attendance Report | FR-1, FR-7 | functional | InstructorAttendanceController::downloadClassAttendance; PeriodAttendanceExport | [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-09.json](evidence/TC-09.json), [TC-09.pdf](evidence/TC-09.pdf) |
| TC-10 Personnel Attendance Report | FR-1, FR-7, FR-12 | functional | PersonnelAttendanceReportService; DailyPersonnelAttendanceExportService; GenerateDailyPersonnelExport | [workflows.xml](evidence/workflows.xml), [supplement-final.xml](evidence/supplement-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-10.pdf](evidence/TC-10.pdf), [TC-10.xlsx](evidence/TC-10.xlsx), [TC-10-pdf.txt](evidence/TC-10-pdf.txt), [TC-10-render.png](evidence/TC-10-render.png), [TC-10-department.pdf](evidence/TC-10-department.pdf), [TC-10-department.xlsx](evidence/TC-10-department.xlsx), [TC-10-department.txt](evidence/TC-10-department.txt) |
| TC-11 Role-Based Access Control | FR-6, NFR-2, BR-5 | security | Role and permission middleware; InstructorAttendanceController; ReportExportController | [regression-final.xml](evidence/regression-final.xml) |
| TC-12 Account and QR Code Management | FR-8 | functional | InstructorController; user status management; ID card endpoints; resources/js/qrcode.js | [regression-final.xml](evidence/regression-final.xml), [management-final.xml](evidence/management-final.xml), [TC-12-print.json](evidence/TC-12-print.json), [browser-kiosk.txt](evidence/browser-kiosk.txt) |
| TC-13 Academic Management | FR-9 | functional | Department, Course, Section, Subject and Schedule controllers; ArchiveService; QrAttendanceService | [management-final.xml](evidence/management-final.xml), [TC-13.json](evidence/TC-13.json), [TC-13-unreferenced.json](evidence/TC-13-unreferenced.json) |
| TC-14 Database Backup and Recovery | FR-3, NFR-5 | backup/recovery | External operations procedure in docs/production-deployment.md; MariaDB dump/restore tools | [TC-14-mariadb.json](evidence/TC-14-mariadb.json), [TC-14.json](evidence/TC-14.json), [integration-run.txt](evidence/integration-run.txt) |
| TC-15 Forgot Password | FR-14 | security | PasswordResetLinkController; PasswordSetupService; SendPasswordResetLink | [supplement-final.xml](evidence/supplement-final.xml), [regression-final.xml](evidence/regression-final.xml) |
| TC-16 Leave Management | FR-11 | functional | LeaveRequestController; AdminLeaveRequestController; LeaveTransitionService | [management-final.xml](evidence/management-final.xml), [leave.xml](evidence/leave.xml), [regression-final.xml](evidence/regression-final.xml) |
| TC-17 School Event and Office Management | FR-12 | functional | SchoolEventController; OfficeUnitController; AuditLogger | [workflows.xml](evidence/workflows.xml), [TC-17.json](evidence/TC-17.json) |
| TC-18 Role-Specific Dashboards | FR-13 | functional | AdminDashboardData; role dashboards; StudentAbsenceService; InstructorAttendanceController | [regression-final.xml](evidence/regression-final.xml) |
| TC-19 Scanner Response Time | NFR-1 | performance | Browser scannerApp; AttendanceScannerController; scanner Blade view | [TC-19.json](evidence/TC-19.json), [TC-19.png](evidence/TC-19.png), [browser-kiosk.txt](evidence/browser-kiosk.txt) |
| TC-20 Batch QR Issuance and Terminal Management | FR-15 | functional | ScannerSecurityController; scanner-security routes; AttendanceScanAudit | [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-20.json](evidence/TC-20.json) |

## Proposed TC-20 traceability addendum · 27 November 2026

The development team selected Option B and the restricted QR recovery policy. This addendum supplements the original mappings above. Stakeholder and adviser approval of the revised wording is pending.

| Requirement | Proposed TC-20 criteria | Trace and evidence |
| --- | --- | --- |
| FR-8 | A–E. Automatic unique issuance, approval-time student issuance, first recovery, reuse on retrieval, blocked ordinary recovery after revocation, inactive-account rejection and administrator-attributed replacement with a reason. | [Revised criteria and results](11-corrective-action-report.md#proposed-tc-20-acceptance-criteria-and-revised-traceability) · [Focused tests](evidence/qr-recovery-policy/policy.xml) · [Concurrent recovery](evidence/qr-recovery-policy/concurrent-recovery.json) |
| FR-15 | F. Authorized terminal operations and flag review preserve the read-only scan trail. Option B retires the former web batch operation. | [Terminal and audit checks](evidence/qr-recovery-policy/terminal.xml) · [Original TC-20 failure](evidence/TC-20.json) |

The original TC-20 verdict is **FAILED**. The historical pass rate of **68.42%** applies to the original run.
