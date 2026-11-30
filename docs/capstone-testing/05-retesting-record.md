# Retesting record

No application defect was repaired or closed during this verification. Each of D-01 through D-08 remains open. Six original cases require defect retesting. TC-19 requires field verification.

| Case or suite | Earlier result | Subsequent action and evidence | Interpretation |
| --- | --- | --- | --- |
| TC-16 | The first harness expected the free-text reason on the list view. The page showed the sick-leave entry and Pending status. | Verified type and status on the requester page before and after review. [leave.xml](evidence/leave.xml) | Corrected a test expectation outside the manuscript. The required decision and requester visibility assertions remain. |
| TC-08, TC-10, TC-15 supplemental probes | DatabaseMigrations teardown attempted a rollback prevented by the deployment-history migration. | Used RefreshDatabase on isolated SQLite. [supplement-final.xml](evidence/supplement-final.xml) | Harness recovery. The history protection remained enabled. |
| PHPUnit regression | Process terminated before writing complete JUnit results. [regression.txt](evidence/regression.txt) | Reran the full suite with the CLI memory ceiling set to 2 GB. [regression-final.xml](evidence/regression-final.xml) | 452 tests passed with 3,642 assertions. |
| MySQL receipt concurrency | PHP could not export a key with the initial OpenSSL configuration. [ScannerReceiptConcurrencyTest-first.txt](evidence/ScannerReceiptConcurrencyTest-first.txt) | Selected the installed XAMPP OpenSSL configuration and repeated on a new database. [ScannerReceiptConcurrencyTest.xml](evidence/ScannerReceiptConcurrencyTest.xml) | The isolated integration test passed. |
| TC-12 and TC-19 browser setup | Early attempts stalled at navigation, ran before Alpine initialization, or hit the popup limit on a second print command. | Used the isolated asset origin, waited for scanner initialization, and invoked each print action with its own user gesture. [browser-kiosk.txt](evidence/browser-kiosk.txt) | Setup attempts were excluded from final sample statistics. |

Earlier project evidence remains available in [the full system audit](../full-system-audit.md), [controlled blocker results](../controlled-blocker-results.md) and [predeployment blockers](../predeployment-blockers.md). Their dates, implementation baselines and release decisions are separate from this run.
