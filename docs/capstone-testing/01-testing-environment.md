# Testing environment and evidence provenance

Developer verification was conducted on 27 November 2026 (Asia/Manila) in the working tree of `feature/update` at commit `7f5be61a355f11c3f400c2ac559143984aa122f6`. The working tree contained local modifications and untracked implementation files. Reproducing the run requires the same working-tree contents. The supplied attachment transcribed Chapter 3, Section 3.17.3, Table 3.26. The complete manuscript was unavailable for independent comparison.

| Component | Observed environment |
| --- | --- |
| Application | Laravel 13.21.1, PHP 8.4.11 CLI, Windows, Asia/Manila |
| Architecture | Laravel web routes and middleware dispatch to controllers; services classify attendance, issue credentials, export reports and write audit events; Eloquent models persist rows; Blade and Alpine render the scanner and role pages. |
| Functional isolation | Testing configuration, SQLite :memory:, array mailer, synchronous queue, array session/cache in PHPUnit. The preflight checked the live connection driver, database name, PRAGMA database_list and mail transport before migrations. |
| Browser | Chrome 158.0.8127.88, Node 24.4.1, new temporary Chrome profile, loopback PHP server, restored synthetic SQLite file, database-backed test session. Final kiosk viewport 1440 × 1080. |
| Integration and recovery | MariaDB 10.4.32 under new temporary data directories. Fixed loopback test ports 13317, 13318, 13328 and 13329. The runner verified @@datadir before creating schemas. Synthetic credentials and dumps were outside the repository. |
| Report readers | PhpSpreadsheet reopened the Excel files. Poppler extracted PDF text; the staff-office PDF was rendered and visually checked. |
| Test times | Execution date is distinct from synthetic class dates. PHPUnit and browser fixtures deliberately set the application clock for attendance classification. |

The configured PHPUnit suites are Unit and Feature. Five additional integration classes require separately provisioned MariaDB schemas. The JavaScript unit suite and both standalone browser regression suites were run separately. The scanner capacity and operator rehearsal scripts describe separate field or deployment procedures.

## Reproduction

From the repository root, run `powershell -NoProfile -ExecutionPolicy RemoteSigned -File docs/capstone-testing/evidence/run.ps1`. It checks isolation, runs the four dedicated acceptance files, then runs the configured regression suite. Acceptance failures are retained. The runner creates a timestamped directory for fresh logs; tests also refresh the named synthetic report samples. Archive the evidence directory before reproducing if immutable copies are required.

Run `node docs/capstone-testing/evidence/latency.mjs` for the SQLite restore, browser measurements and print documents. Run `python docs/capstone-testing/evidence/mariadb.py` with Python 3 and the XAMPP MariaDB tools for the five integration classes and external backup/recovery log. The browser and MariaDB runners require their dedicated local ports to be available. Run `npm.cmd test` and `node --test tests/browser/scanner-preview.mjs tests/browser/scanner-rehearsal.mjs` for the additional regression suites. The main PHP suite used a 2 GB CLI memory ceiling on successful reruns. The initial process terminated during a report test; its diagnostic does not establish the underlying cause.

See [isolation.txt](evidence/isolation.txt), [working-tree.txt](evidence/working-tree.txt), [revision.txt](evidence/revision.txt), [regression-final.xml](evidence/regression-final.xml), [javascript.txt](evidence/javascript.txt), [browser-regression.txt](evidence/browser-regression.txt) and [TC-14-mariadb.json](evidence/TC-14-mariadb.json).

The [source fingerprint inventory](evidence/working-source-sha256.txt) identifies modified and untracked implementation and test files by SHA-256. The final Git status comparison found no difference in the pre-existing list of changes outside this evidence package.
