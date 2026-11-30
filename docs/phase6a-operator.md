# Phase 6A physical scanner worksheet

Use the designated T-D4 and the synthetic cards in this trial. Record operator observations against the printed card labels. Keep passwords, card values, signed requests and session cookies out of notes, screenshots and recordings.

## Start or resume on Windows

From PowerShell in `C:\Users\Admin\dtc_iqams`, the following initial command creates the private station directory, initializes an empty SQLite database, applies all migrations and issues the synthetic cards. The station for this trial has already been prepared. Preparation refuses to overwrite an existing station.

```powershell
node tests/browser/phase6a-station.mjs prepare
```

The server is bound to **http://127.0.0.1:18626**. After a restart, run the first command below and leave that PowerShell window open. In a second PowerShell window in the repository, run the second command. While the server is already running, use just the second command.

```powershell
node tests/browser/phase6a-station.mjs serve
node tests/browser/phase6a-station.mjs browser
```

The browser command opens Chrome with the dedicated profile under `%TEMP%\iqams-phase6a-station\chrome`. Use that profile and that exact origin throughout. Environment overrides, the application encryption key, sessions, cache, mail sink, logs, SQLite database and browser storage belong to the disposable station. Keep the directory private and retain it across restart. Windows temporary-file cleanup can remove it.

1. Sign in as **station-operator**. This command copies only the disposable password to the clipboard. Paste it into the local password field and clear the clipboard after pairing.

   ```powershell
   (Get-Content -Raw "$env:TEMP\iqams-phase6a-station\operator.json" | ConvertFrom-Json).password | Set-Clipboard
   ```

2. At `/attendance-scanner`, select **Phase 6A T-D4**. On `/attendance-scanner/station`, open **Confirm password**, confirm in the linked tab, return to the station and select **Pair device**. Wait for the enabled scanner input and online status. In a second tab open Scanner Security → Offline attendance monitoring and verify the device, authorization, expiry and heartbeat.
3. Print or display `%TEMP%\iqams-phase6a-station\cards.html` on a separate screen. It contains Students 001–100, one revoked card, one unassigned card, and staff and instructor cards. The general student fixture has an all-day subject every day. Most daytime student scans will therefore be late. Personnel cards use the usual role-specific windows.
4. Inspect server counts from a second terminal with `node tests/browser/phase6a-station.mjs inspect`. For scheduled processing during a trial run `node tests/browser/phase6a-station.mjs reconcile` in the same repository. This uses the isolated environment. Use the scanner-security lease detail for receipt sequences, original times and linked attendance/audit IDs. Compare the authenticated attendance history, dashboard and report for the same person and date.

## Stage 1 · Hardware and input

Record the scanner model, Windows and Chrome versions, termination setting, date/time, terminal status and starting queue/receipt counts. Point the scanner at Student 001 once. Record the beep, visible capture feedback, final receipt decision, server attendance delta and whether focus remained on the station. Stop here and report the result before advancing.

Then scan a different student, repeat that card, alternate two cards rapidly, and try Unassigned and Revoked. Record each outcome separately. Repeating a card in the same occurrence should yield a duplicate decision and preserve the original attendance row. A QR that decodes successfully can still be rejected by attendance validation.

Check input after clicking outside the field, after refresh and after unplugging/reconnecting the USB scanner. Use a blank sheet to interrupt one presentation. Record whether the T-D4 decoded anything and whether IQAMS received an input. Distinguish scanner beeps from durable browser captures. Enter terminates a capture immediately. Without Enter, the station waits for a 350 ms idle gap. Test the device's actual suffix and pauses between cards. Two cards merged into one input, an unexplained missing attempt, or an apparently successful unsaved scan is a failed trial.

## Stage 2 · Outage and recovery

For tab-level outages use Chrome DevTools → Network → Offline. To test a browser or Windows restart with the server unreachable, stop **only the disposable server** with Ctrl+C in its PowerShell window. Keep the origin, port, database and browser profile. Restore the server with the same serve command. Reopen the exact station URL directly when offline.

| Scenario | Operator action and expected evidence |
|---|---|
| A · Interruption | Confirm one online receipt. Disconnect the scanner tab and scan three new cards. Each should show captured/pending. Restore connectivity. Match all three durable receipts and the resulting attendance rows. |
| B · Offline refresh | Capture two cards offline, refresh the station page and verify the queue count. Capture one more before reconnecting. Check outcomes by sequence. Captures made after reload can require clock review. |
| C · Browser restart | Capture offline, record pending count, close Chrome normally and reopen the same profile and station while the server is stopped. Check pending count before reconnecting. Previously committed events should be retryable without duplicate records. |
| D · Interrupted upload | Capture a batch offline. Restore connectivity, then interrupt it while the station says Synchronizing. Retry. If the entire response already arrived, record the timing as inconclusive and repeat with fresh cards. Retain sequence and receipt counts across retries. |
| E · Expiry | Note the server-issued expiry. Disconnect with a committed event before expiry. After the real lease expires, attempt one fresh scan. Verify capture is blocked, the earlier event survives, and recovery uses the original operator and password confirmation when required. Do not change system time or lease settings. |
| F · Capture time | Before pairing for a dedicated timed trial, use the disposable admin schedule UI to assign an unused synthetic cohort a non-overlapping class starting near the trial time. Scan one card inside the grace period, a different one after it, and upload afterward. Compare capture time, receipt, attendance status and sync time. Use a reload with a changed clock anchor to exercise review. |
| G · Provisional absence | Use a fresh timed class and start the lease before its scan window. Disconnect past the suspicion/grace boundaries and run the isolated scheduler. Record the affected hold and compare counts in instructor/student warnings, dashboard and absence report. Capture an eligible card in-window and reconnect. Check original time, resulting status and coverage through the relevant window after verified checkpoint and scheduler processing. |
| H · Manual protection | While an eligible scan is pending offline, use an authorized admin tab against the disposable server to correct or void that same attendance occurrence. Upload and inspect the protected record, disputed receipt and audit. Record an investigation and verify attendance and coverage are preserved. |

Use different students/occurrences when a new canonical row is expected. Schedule and enrollment changes during an existing lease can legitimately trigger historical review. For approved leave, cancellation, ineligible enrollment, inactive users and overnight tests, configure the corresponding case **before** pairing the fresh test lease. Record the existing policy decision and compare it with the authenticated history/report. Only change synthetic accounts.

## Stage 3 · Capacity

Run **10, 25, 50 and 100** attempts online, then offline. Record starting counts and existing attendance for the cards. Reused students in the same subject occurrence should produce duplicate decisions. For a first-attendance measurement use a fresh eligible occurrence. Have a second observer tally physical attempts, incomplete reads and failures. For timing, use a local stopwatch or a recording limited to operator feedback and a clock, with no QR images or identifying details. Measure trigger-to-capture for each attempt and reconnection-to-final-receipt for offline batches. Record the timing resolution.

| Mode / size | Attempts | Durable local captures | Explicit failures / no decode | Durable receipts | Newly accepted | Intentional duplicates | Rejected / review | Unexplained missing | Unintended duplicate rows | Mean / max capture ms | Sync seconds |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---|---|
| | | | | | | | | | | | |

Preserve pending events if results disagree. Verify empty queue **and** durable server receipts and attendance deltas. Record each disputed outcome and its reason. Establish a practical pace only from the observed physical results.

### Automated comparison run

The separate capacity fixture used port 18627, a different SQLite database and a different Chrome profile. Its harness injected completed keyboard inputs in a burst. Capture latency measured dispatch to IndexedDB transaction completion. Online completion time started at the first input. Offline completion time started at reconnection. Both ended when all browser rows reflected durable server decisions, sampled about every 100 ms. These are elapsed times for this machine and run.

| Mode | Attempts = captures = receipts | New canonical records | Duplicate decisions | Mean / max capture ms | Completion seconds |
|---|---:|---:|---:|---:|---:|
| Online | 10 | 10 | 0 | 73.6 / 92.4 | 27.87 |
| Online | 25 | 15 | 10 | 59.8 / 116.5 | 32.09 |
| Online | 50 | 25 | 25 | 150.2 / 253.8 | 5.79 |
| Online | 100 | 50 | 50 | 245.1 / 479.5 | 32.89 |
| Offline | 10 | 0 | 10 | 41.6 / 67.7 | 4.06 |
| Offline | 25 | 0 | 25 | 91.0 / 167.2 | 4.36 |
| Offline | 50 | 0 | 50 | 165.1 / 311.1 | 5.68 |
| Offline | 100 | 0 | 100 | 343.1 / 709.0 | 40.70 |

Each size used the first N distinct cards from the same set. All 100 students already had attendance before the offline capacity runs. The server independently showed 370 receipts, 100 canonical rows, 270 duplicate decisions and zero conflicts. Capture failures, rejected or disputed events, unintended duplicate attendance rows and missing events were zero in these eight bursts. Separate browser and business-rule tests exercised new offline attendance and disputed outcomes.

For reproduction on a fresh disposable capacity fixture, run `node tests/browser/phase6a-station.mjs prepare --capacity`, then `node tests/browser/phase6a-station.mjs serve --capacity`. In another shell run `node tests/browser/phase6a-capacity.mjs`, then `node tests/browser/phase6a-station.mjs inspect --capacity`. The completed trial retains its evidence. Do not prepare over either existing directory.

## Stage 4 · Restart, monitoring and privacy

After offline capture confirms durable storage, close the browser normally, stop the test server and perform a normal Windows restart. Reopen the same profile and station URL before restarting the server. Compare pending counts and subsequently verified receipts. Do not force power loss or consume disk space. A failed local write is volatile, and a permanently lost unsynchronized profile cannot be reconstructed from server heartbeat data.

Compare stale browser counts, expired/revoked authorization, provisional holds, receipt sequence and verified checkpoint in Scanner Security. Use previously committed scans before testing revocation. A revoked key cannot authorize new uploads. Log out while online and check that protected monitoring and server attendance records require sign-in. A local Chrome profile can retain sensitive pending cards and non-exportable keys across logout or restart. Restrict access to the OS profile. Report only counts, nonsecret labels and outcomes.
