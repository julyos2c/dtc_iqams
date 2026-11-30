# Functional testing case records

All cases were exercised on 27 November 2026 (Asia/Manila). Requirements, scenarios and expected results below follow the supplied transcription. The test file and method references identify executable fixtures, inputs and assertions. The environment and reproduction guide specifies the isolation preflight for each command.

## TC-01 Authentication

**PASSED** · FR-14 · security

**Scenario.** Test valid credentials, invalid credentials, inactive accounts, and new-user accounts.

**Expected results**

- Valid users reach their respective role dashboards.
- Invalid credentials are rejected.
- Inactive accounts are instructed to contact the administrator.
- New users must change their temporary passwords.

**Preconditions, test data and steps.** Four active roles, one inactive student, an invalid password and a temporary-password account.

**Observed result.** All four logins reached the intended dashboards. An incorrect password left the session unauthenticated. The inactive student received the administrator-contact message. A flagged account was redirected immediately and could not reuse the temporary password.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** LoginRequest; AuthenticatedSessionController; dashboard dispatcher.

**Automated file and method**

- `tests/Feature/Auth/AuthenticationTest.php::test_users_can_not_authenticate_with_invalid_password`
- `tests/Feature/Phase2IdentityAuthorizationTest.php::test_flagged_accounts_are_sent_to_password_change_immediately_after_login`
- `tests/Feature/Phase2IdentityAuthorizationTest.php::test_forced_password_change_rejects_reusing_the_temporary_password`
- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc01_login_destination_and_inactive_message`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneManagementTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Login-form and role destination tests use synthetic users.

## TC-02 Late Attendance Threshold

**PASSED** · FR-2, BR-4 · functional

**Scenario.** Test scans before and after the configured late threshold. Test changing the threshold and verify its effect on subsequent scans.

**Expected results**

- Scans before the late threshold are classified as Present.
- Scans after the threshold are classified as Late.
- A changed threshold applies to subsequent scans.

**Preconditions, test data and steps.** Monday 08:00 class. Scan at 08:15 and 08:16. Change the effective grace configuration from 15 to 20 minutes and scan at 08:16 on the next class date.

**Observed result.** The 15-minute boundary was inclusive. The next minute was Late. The later 08:16 scan was Present under the 20-minute setting.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** ScheduleOccurrenceResolver; StudentAttendanceWindow; QrAttendanceService.

**Automated file and method**

- `tests/Unit/StudentAttendanceWindowTest.php::test_dynamic_schedule_boundaries (boundary datasets)`
- `tests/Feature/QrAttendanceScannerTest.php::test_student_scan_after_grace_period_is_late`
- `docs/capstone-testing/evidence/CapstoneVerificationTest.php::test_tc02_threshold_change_applies_to_subsequent_scan`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneVerificationTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [dedicated.xml](evidence/dedicated.xml), [regression-final.xml](evidence/regression-final.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Runtime configuration exercised. No administrator settings screen is specified in the transcription.

## TC-03 Schedule Validation

**PASSED** · FR-4, FR-9, BR-2 · functional

**Scenario.** Scan outside the authorized class schedule window.

**Expected results**

- The scan is rejected.
- No attendance entry is created.
- The rejected scan is recorded in the scan audit trail.

**Preconditions, test data and steps.** Registered terminal, active student, 08:00 class. Submit STU-001 at 07:30.

**Observed result.** The endpoint returned 422 and code rejected. The database contained zero attendance entries and a rejected scan audit.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** AttendanceScannerController; AttendanceScanAudit.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneVerificationTest.php::test_tc03_rejected_scan_leaves_only_audit`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneVerificationTest.php`

**Evidence.** [dedicated.xml](evidence/dedicated.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Local HTTP feature request.

## TC-04 Duplicate Scan Detection

**PASSED** · FR-4, FR-5, BR-3 · functional

**Scenario.** Scan the same valid QR code twice within the duplicate validation window.

**Expected results**

- The second scan is identified as a duplicate.
- Only one attendance entry exists.

**Preconditions, test data and steps.** At a registered terminal, submit STU-001 at 08:05:00 and at 08:05:01.

**Observed result.** The first request created attendance. The second returned already_recorded. Exactly one attendance entry remained.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** AttendanceScannerController; QrAttendanceService.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneVerificationTest.php::test_tc04_duplicate_after_one_second`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneVerificationTest.php`

**Evidence.** [dedicated.xml](evidence/dedicated.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** One-second interval falls inside the configured five-second cooldown.

## TC-05 QR Code Validation

**PASSED** · FR-5, FR-8, BR-1 · security

**Scenario.** Attempt to assign an existing active QR code to another user. Test revoked and unknown QR codes.

**Expected results**

- Duplicate QR assignment is rejected.
- Revoked and unknown QR codes are rejected.
- Rejected scans are recorded.

**Preconditions, test data and steps.** Issue a student credential. Attempt to save the same credential for an instructor. Revoke the original and scan it, then scan QA-UNKNOWN.

**Observed result.** The database rejected reassignment of the same credential hash. Both scans returned 422 and produced the respective revoked and invalid audit outcomes. Attendance count remained zero.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** QrCredentialService; QrCredential; AttendanceScannerController.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc05_duplicate_assignment_and_rejected_scan_audits`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneManagementTest.php`

**Evidence.** [management-final.xml](evidence/management-final.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Assignment uniqueness was exercised at the persistence layer. Issuance generates the credential value.

## TC-06 Scanner Terminal Validation

**PASSED** · FR-15 · security

**Scenario.** Execute scans using registered and unregistered scanner terminals.

**Expected results**

- Registered terminals accept otherwise valid scans.
- Unregistered terminals require registration.
- Unauthorized scans do not create attendance entries.

**Preconditions, test data and steps.** At 08:05, submit the same valid credential with unknown terminal ID 99999, then select an active registered terminal.

**Observed result.** The unknown terminal received 403 and an instruction to select a registered terminal. Attendance remained empty. The registered terminal received 201 and created one row.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** RequireScannerTerminal; ScannerTerminal; AttendanceScannerController.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneWorkflowTest.php::test_tc06_unregistered_and_registered_terminal`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneWorkflowTest.php`

**Evidence.** [workflows.xml](evidence/workflows.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Terminal identity was represented by the application session.

## TC-07 Attendance Correction and Audit Trail

**FAILED** · FR-10 · functional

**Scenario.** Test administrator editing and deletion of an attendance entry created through scanning.

**Expected results**

- Both actions are recorded in the audit logs with original values.
- The original scan remains in the scan audit trail.

**Preconditions, test data and steps.** Scan into Original lab, change the time and location to Corrected lab, issue the administrator delete request, and inspect both audit tables.

**Observed result.** The correction and void actions were logged. The audit metadata contained the operation or record type only. The previous scanner location was absent. The attendance row remained voided and its original scan audit survived.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** AttendanceLogController; AuditLogger; AttendanceScanAudit.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneWorkflowTest.php::test_tc07_correction_and_deletion_preserve_auditable_original_values`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneWorkflowTest.php`

**Evidence.** [workflows.xml](evidence/workflows.xml), [TC-07.json](evidence/TC-07.json).

**Defect reference.** D-01, D-02  
**Retest status.** Open; retest after an authorized change or baseline decision.  
**Limitations.** The verified missing original location is sufficient to fail the original-values criterion. Clarification is required on voiding.

## TC-08 Unauthorized Attendance Modification

**PASSED** · FR-6, FR-10 · security

**Scenario.** Attempt attendance editing and deletion using instructor and non-teaching staff accounts.

**Expected results**

- Unauthorized editing and deletion controls are unavailable.
- Direct unauthorized requests are rejected.

**Preconditions, test data and steps.** Prepare scanned student attendance. Use instructor and staff sessions for index, update and delete requests. Parse each role’s own attendance page for management links and forms.

**Observed result.** Both roles received 403 on all three management requests. The attendance record survived. Neither role’s attendance page contained a link or form targeting attendance-log management.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** AttendanceLogController; manage-attendance middleware; personnel attendance views.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneWorkflowTest.php::test_tc08_instructor_and_staff_cannot_modify_scanned_row`
- `docs/capstone-testing/evidence/CapstoneEvidenceTest.php::test_tc08_own_attendance_views_have_no_modification_controls`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneWorkflowTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneEvidenceTest.php`

**Evidence.** [workflows.xml](evidence/workflows.xml), [supplement-final.xml](evidence/supplement-final.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Rendered HTML and direct authenticated HTTP requests.

## TC-09 Student Attendance Report

**FAILED** · FR-1, FR-7 · functional

**Scenario.** Prepare a class with known attendance records. Download the instructor's Excel class attendance report.

**Expected results**

- Report totals match independently calculated attendance totals.
- The Excel file opens correctly.
- Exported attendance information is accurate.

**Preconditions, test data and steps.** One student with one known Present scan on 10 August. Request the instructor download with format=xlsx.

**Observed result.** The download returned application/pdf and a .pdf filename. The linked-meeting regression independently verified the PDF roster totals. No Excel workbook was available to reconcile.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** InstructorAttendanceController::downloadClassAttendance; PeriodAttendanceExport.

**Automated file and method**

- `tests/Feature/InstructorClassAttendanceTest.php::test_period_export_includes_linked_meetings_and_separate_totals`
- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc09_instructor_excel_format`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneManagementTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-09.json](evidence/TC-09.json), [TC-09.pdf](evidence/TC-09.pdf).

**Defect reference.** D-03  
**Retest status.** Open; retest after an authorized change or baseline decision.  
**Limitations.** Workbook opening and cell reconciliation were prevented by the returned format.

## TC-10 Personnel Attendance Report

**PASSED** · FR-1, FR-7, FR-12 · functional

**Scenario.** Prepare personnel attendance records across departments and offices. Apply date, personnel type, department, and office filters. Generate PDF and Excel reports.

**Expected results**

- Filtered totals match independently calculated totals.
- Exported files are readable.
- Report contents match the requested filters.

**Preconditions, test data and steps.** Use 10 August with a known 08:00 scan. Filter for the target staff office, then repeat with an instructor department. Inspect the resulting PDF and Excel rows. Cross-check other departments/offices and dates with the filter and large-report fixtures.

**Observed result.** Each filtered extract contained the expected single person and 08:00 entry. Both workbooks reopened and both PDFs yielded readable matching names and times. The larger test exercised 50 personnel with four known scans each. Report queue and owner download checks passed.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** PersonnelAttendanceReportService; DailyPersonnelAttendanceExportService; GenerateDailyPersonnelExport.

**Automated file and method**

- `tests/Feature/DailyPersonnelAttendanceReportTest.php::test_all_report_filters_are_applied`
- `tests/Feature/DailyPersonnelAttendanceReportTest.php::test_pdf_and_excel_exports_are_queued_and_use_the_same_report_structure`
- `tests/Feature/DailyPersonnelAttendanceReportTest.php::test_large_report_renders_every_expected_scan_on_page_pdf_and_excel`
- `docs/capstone-testing/evidence/CapstoneWorkflowTest.php::test_tc10_filtered_export_files`
- `docs/capstone-testing/evidence/CapstoneEvidenceTest.php::test_tc10_department_export_excludes_other_personnel`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneWorkflowTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneEvidenceTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [workflows.xml](evidence/workflows.xml), [supplement-final.xml](evidence/supplement-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-10.pdf](evidence/TC-10.pdf), [TC-10.xlsx](evidence/TC-10.xlsx), [TC-10-pdf.txt](evidence/TC-10-pdf.txt), [TC-10-render.png](evidence/TC-10-render.png), [TC-10-department.pdf](evidence/TC-10-department.pdf), [TC-10-department.xlsx](evidence/TC-10-department.xlsx), [TC-10-department.txt](evidence/TC-10-department.txt).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Workbook readability checked with PhpSpreadsheet. Office and department are alternative filters for different personnel types.

## TC-11 Role-Based Access Control

**PASSED** · FR-6, NFR-2, BR-5 · security

**Scenario.** Test restricted pages, endpoints, and records using administrator, instructor, non-teaching staff, and student accounts.

**Expected results**

- Each role accesses only authorized functions and records.
- Unauthorized requests are rejected.
- Users cannot access records outside their permitted scope.

**Preconditions, test data and steps.** Execute the four-role portal matrix, cross-instructor schedule access, another administrator’s private export, and student profile scope.

**Observed result.** The matrix returned the expected status on every role/route pair. The cross-owner checks rejected access to another instructor’s class and another administrator’s export. Student profile scope tests passed.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** Role and permission middleware; InstructorAttendanceController; ReportExportController.

**Automated file and method**

- `tests/Feature/InstructorClassAttendanceTest.php::test_instructor_cannot_view_another_instructors_schedule`
- `tests/Feature/Phase6VerificationTest.php::test_portal_authorization_matrix_is_enforced_for_all_four_roles`
- `tests/Feature/Phase6VerificationTest.php::test_private_report_exports_are_owner_only_and_expired_files_are_cleaned_up`
- `tests/Feature/StudentProfileTest.php::test_student_can_view_only_their_profile`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [regression-final.xml](evidence/regression-final.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Scope is the documented sampled endpoints and records.

## TC-12 Account and QR Code Management

**PASSED** · FR-8 · functional

**Scenario.** Test account creation, editing, QR viewing, individual and bulk QR printing, and account deactivation.

**Expected results**

- User records are saved correctly.
- QR codes are assigned correctly.
- Individual and bulk QR cards are generated.
- Inactive accounts cannot log in.

**Preconditions, test data and steps.** Create and edit synthetic personnel, issue and retrieve QR data, generate one card and a two-card batch, deactivate a synthetic user and attempt login.

**Observed result.** Creation and name updates persisted. The card endpoint returned the QR payload. Chrome generated one card for EMP-001 and a batch for EMP-001 and EMP-002, each with a QR image. Deactivation persisted and the inactive account could not log in.

**Environment and date.** Windows, local Laravel/SQLite and Chrome. 27 November 2026 (Asia/Manila).

**Implementation.** InstructorController; user status management; ID card endpoints; resources/js/qrcode.js.

**Automated file and method**

- `tests/Feature/InstructorNameFieldsTest.php::test_admin_can_create_an_instructor_with_conventionally_formatted_name_fields`
- `tests/Feature/InstructorNameFieldsTest.php::test_admin_can_update_instructor_name_fields_and_sync_the_user_name`
- `tests/Feature/QrAdministrationTest.php::test_admin_id_card_endpoint_is_protected_and_returns_a_qr_payload`
- `tests/Feature/QrAttendanceScannerTest.php::test_admin_can_deactivate_and_reactivate_an_account`
- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc01_login_destination_and_inactive_message`
- `evidence/latency.mjs (single and bulk print windows)`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneManagementTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result` · `node docs/capstone-testing/evidence/latency.mjs`

**Evidence.** [regression-final.xml](evidence/regression-final.xml), [management-final.xml](evidence/management-final.xml), [TC-12-print.json](evidence/TC-12-print.json), [browser-kiosk.txt](evidence/browser-kiosk.txt).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** The test inspected the generated print documents. The physical printer dialog was suppressed.

## TC-13 Academic Management

**FAILED** · FR-9 · functional

**Scenario.** Test adding, editing, and deleting departments, courses, sections, subjects, and class schedules.

**Expected results**

- Academic records are saved correctly.
- Academic data is used in attendance schedule validation.
- Actions are recorded in audit logs.

**Preconditions, test data and steps.** Create and edit one record of each type. Scan the reassigned student into the new Tuesday schedule. Delete the records in reverse dependency order and repeat deletion with an empty department.

**Observed result.** All five records were created, edited and archived with three audit actions each. The new schedule accepted attendance and its historical reference survived archival. Deleting a separate department with zero course references also retained its row.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** Department, Course, Section, Subject and Schedule controllers; ArchiveService; QrAttendanceService.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc13_academic_crud_and_history`
- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc13_unreferenced_department_deletion`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneManagementTest.php`

**Evidence.** [management-final.xml](evidence/management-final.xml), [TC-13.json](evidence/TC-13.json), [TC-13-unreferenced.json](evidence/TC-13-unreferenced.json).

**Defect reference.** D-04  
**Retest status.** Open; retest after an authorized change or baseline decision.  
**Limitations.** Historical retention was respected. The failed criterion concerns the unreferenced department under a literal deletion baseline.

## TC-14 Database Backup and Recovery

**PASSED** · FR-3, NFR-5 · backup/recovery

**Scenario.** Perform a database backup and restore operation using an isolated test database.

**Expected results**

- Restored data matches the original test data.
- Backup execution is recorded in the backup log.

**Preconditions, test data and steps.** Use a fresh loopback MariaDB instance populated by synthetic enrollment tests. Export its schema and data, restore into a separately created schema, re-export in deterministic order, and compare bytes and table counts.

**Observed result.** All 59 MariaDB tables and 145 restored rows were covered by identical source and restored dump hashes. The external execution log records the time, schema names, version, per-table counts and checksums. A separate SQLite restore also matched, with 59 tables, 105 rows, integrity_check OK and zero foreign-key errors.

**Environment and date.** Disposable MariaDB and SQLite on Windows. 27 November 2026 (Asia/Manila).

**Implementation.** External operations procedure in docs/production-deployment.md; MariaDB dump/restore tools.

**Automated file and method**

- `evidence/mariadb.py (dump, restore, deterministic re-export)`
- `evidence/fixture.php::inventory`

**Command.** `python docs/capstone-testing/evidence/mariadb.py 13317` · `node docs/capstone-testing/evidence/latency.mjs`

**Evidence.** [TC-14-mariadb.json](evidence/TC-14-mariadb.json), [TC-14.json](evidence/TC-14.json), [integration-run.txt](evidence/integration-run.txt).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** The backup log is maintained by the test operator, consistent with the documented external operating model. Hosted scheduling, encryption, custody and retention were outside the local test.

## TC-15 Forgot Password

**FAILED** · FR-14 · security

**Scenario.** Test registered and unregistered email addresses, valid reset links, expired reset links, and previously used reset links.

**Expected results**

- Registered users receive a password reset email.
- Unregistered email addresses receive the specified rejection response.
- Valid reset links work.
- Expired and previously used reset links are rejected.

**Preconditions, test data and steps.** Submit registered and unregistered addresses. Inspect the local transport. Exercise valid, expired and already-used tokens.

**Observed result.** A reset message addressed to the registered synthetic mailbox reached the array transport. No second message was created for the unknown address. Valid links worked and expired and consumed links were rejected. Both addresses received the same public acknowledgement, contrary to the planned rejection.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** PasswordResetLinkController; PasswordSetupService; SendPasswordResetLink.

**Automated file and method**

- `tests/Feature/Auth/PasswordResetTest.php::test_reset_request_does_not_reveal_whether_an_account_exists`
- `tests/Feature/Auth/PasswordResetTest.php::test_password_can_be_reset_with_valid_token`
- `tests/Feature/Auth/PasswordResetTest.php::test_expired_token_is_rejected`
- `tests/Feature/Auth/PasswordResetTest.php::test_successful_reset_replaces_only_password_state_and_token_cannot_be_reused`
- `docs/capstone-testing/evidence/CapstoneEvidenceTest.php::test_tc15_reset_notification_reaches_local_transport`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneEvidenceTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [supplement-final.xml](evidence/supplement-final.xml), [regression-final.xml](evidence/regression-final.xml).

**Defect reference.** D-05  
**Retest status.** Open; retest after an authorized change or baseline decision.  
**Limitations.** Delivery to an actual hosted mailbox was not exercised. The neutral response preserves account privacy.

## TC-16 Leave Management

**PASSED** · FR-11 · functional

**Scenario.** Test instructor leave submission and administrator review.

**Expected results**

- The request is saved and displayed with its status.
- The review decision is visible to the requester.

**Preconditions, test data and steps.** An instructor submits a sick leave request for 1 December. View it as requester, review as administrator, return as requester and inspect its status.

**Observed result.** The request was stored as pending and displayed as Sick Leave with Pending status. The administrator approved it directly. The reviewer ID persisted and the instructor’s page displayed Approved.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** LeaveRequestController; AdminLeaveRequestController; LeaveTransitionService.

**Automated file and method**

- `tests/Feature/LeaveNotificationTest.php::test_approval_and_rejection_notify_only_the_request_owner`
- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc16_instructor_views_review`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneManagementTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [management-final.xml](evidence/management-final.xml), [leave.xml](evidence/leave.xml), [regression-final.xml](evidence/regression-final.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** The executable path has direct administrator review. No intermediate recommender or separate institutional sign-off was supplied.

## TC-17 School Event and Office Management

**FAILED** · FR-12 · functional

**Scenario.** Test adding, publishing, editing, and deleting school events. Test adding, editing, and deleting offices.

**Expected results**

- Changes are saved correctly.
- All applicable actions are recorded in audit logs.

**Preconditions, test data and steps.** Create a future school-wide event, publish it, edit it and delete it. Create, edit and delete an unreferenced synthetic office. Inspect persisted states and audit actions.

**Observed result.** The event reached published status and both edits persisted. Delete retained a cancelled event and an inactive office. Seven audit actions covered creation, publication, updates and archival.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** SchoolEventController; OfficeUnitController; AuditLogger.

**Automated file and method**

- `docs/capstone-testing/evidence/CapstoneWorkflowTest.php::test_tc17_event_and_office_lifecycle`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneWorkflowTest.php`

**Evidence.** [workflows.xml](evidence/workflows.xml), [TC-17.json](evidence/TC-17.json).

**Defect reference.** D-06, D-07  
**Retest status.** Open; retest after an authorized change or baseline decision.  
**Limitations.** The literal deletion criterion failed. The test used an office with no personnel references.

## TC-18 Role-Specific Dashboards

**PASSED** · FR-13 · functional

**Scenario.** Prepare students with attendance records and absences, instructors with assigned classes, and accounts for the other roles.

**Expected results**

- Each dashboard displays only role-scoped data.
- Attendance information is accurate.
- Absence warnings appear when the specified threshold is reached.

**Preconditions, test data and steps.** Use the four-role dashboard matrix, elapsed and future attendance cutoffs, assigned teaching schedules, a student with five absences, and another student’s records.

**Observed result.** Role dashboard restrictions held. Admin counts respected attendance cutoffs. Student current-section counts and five-absence warnings were correct. Assigned class schedules and instructor warnings excluded unrelated records. The staff dashboard and staff attendance update tests passed.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** AdminDashboardData; role dashboards; StudentAbsenceService; InstructorAttendanceController.

**Automated file and method**

- `tests/Feature/AdminDashboardRequirementTest.php::test_dashboard_counts_student_and_personnel_absences_after_cutoff`
- `tests/Feature/InstructorClassAttendanceTest.php::test_instructor_sees_subject_dropout_risk_warning_at_five_absences`
- `tests/Feature/Phase6VerificationTest.php::test_portal_authorization_matrix_is_enforced_for_all_four_roles`
- `tests/Feature/QrAttendanceScannerTest.php::test_staff_realtime_dashboard_returns_new_manual_attendance`
- `tests/Feature/StaffDashboardTest.php::test_staff_member_can_view_the_staff_dashboard`
- `tests/Feature/StudentAbsenceWarningTest.php::test_warning_appears_on_student_pages_at_five_absences_and_remains_after_five`
- `tests/Feature/StudentAbsenceWarningTest.php::test_only_the_students_current_section_time_in_absences_are_counted`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [regression-final.xml](evidence/regression-final.xml).

**Defect reference.** —  
**Retest status.** No defect retest required for this run.  
**Limitations.** Evidence uses synthetic role-specific datasets.

## TC-19 Scanner Response Time

**PARTIALLY VERIFIED** · NFR-1 · performance

**Scenario.** Measure the elapsed time from QR scan input to the displayed scanner result under normal network load.

**Expected results**

- Scan response is displayed within two seconds.

**Preconditions, test data and steps.** Chrome on loopback with ten active synthetic staff credentials and an authenticated terminal. For each capture, dispatch keyboard-wedge input and Enter, then await a visible recorded result and the next animation frame.

**Observed result.** All ten synthetic scans displayed a recorded result within two seconds. Minimum 356.6 ms, maximum 489.6 ms, mean 414.83 ms and nearest-rank 95th percentile 489.6 ms.

**Environment and date.** Windows, local Laravel/SQLite and Chrome. 27 November 2026 (Asia/Manila).

**Implementation.** Browser scannerApp; AttendanceScannerController; scanner Blade view.

**Automated file and method**

- `evidence/latency.mjs (keyboard input, in-viewport result and animation frame)`

**Command.** `node docs/capstone-testing/evidence/latency.mjs`

**Evidence.** [TC-19.json](evidence/TC-19.json), [TC-19.png](evidence/TC-19.png), [browser-kiosk.txt](evidence/browser-kiosk.txt).

**Defect reference.** —  
**Retest status.** Field verification pending.  
**Limitations.** Single browser, localhost HTTP, no campus traffic and no optical scanner. Frame observation approximates paint. Campus normal-load and physical-device acceptance remain open.

## TC-20 Batch QR Issuance and Terminal Management

**FAILED** · FR-15 · functional

**Scenario.** Test batch QR issuance for users without QR codes, scanner terminal registration and editing, and scan flag review.

**Expected results**

- Issued, skipped, and failed totals are accurate.
- Scanner terminal changes are saved correctly.
- The scan audit trail remains read-only.

**Preconditions, test data and steps.** Select two synthetic candidates, one already issued. Request batch issuance. Register and edit a terminal, review a flag and compare its linked scan before and after.

**Observed result.** The batch request returned 404 and the active credential count remained one. No issued, skipped or failed totals were returned. Terminal changes and the reviewed flag persisted, and the original scan attributes were unchanged.

**Environment and date.** Windows, Laravel 13.21.1 and PHP 8.4.11. Isolated SQLite unless otherwise specified. 27 November 2026 (Asia/Manila).

**Implementation.** ScannerSecurityController; scanner-security routes; AttendanceScanAudit.

**Automated file and method**

- `tests/Feature/QrAdministrationTest.php::test_scan_audit_trail_uses_related_names_and_handles_missing_references`
- `tests/Feature/QrAdministrationTest.php::test_bulk_issue_route_is_removed_even_for_a_confirmed_admin`
- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc20_terminal_changes_and_review_preserve_scan`
- `docs/capstone-testing/evidence/CapstoneManagementTest.php::test_tc20_batch_issuance_returns_counts`

**Command.** `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result docs/capstone-testing/evidence/CapstoneManagementTest.php` · `php -d memory_limit=2G vendor/bin/phpunit --do-not-cache-result`

**Evidence.** [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-20.json](evidence/TC-20.json).

**Defect reference.** D-08  
**Retest status.** Open; retest after an authorized change or baseline decision.  
**Limitations.** The scan audit view and preservation on review were exercised. Batch counts cannot be reconciled until the operation exists.
