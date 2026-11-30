# Testing summary

Thirteen cases passed, six failed and one was partially verified. Sixteen cases reached every planned observation. TC-09, TC-15 and TC-20 have decisive observed failures and outstanding observations. TC-19 has local timing evidence and awaits field verification. All 20 IDs were exercised. No case was blocked in its entirety.

| Primary category | Planned | Fully executed | Passed | Failed | Blocked | Partial | Not executed | Pass rate | Coverage |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| functional | 12 | 10 | 7 | 5 | 0 | 0 | 0 | 58.33% | 100.00% |
| security | 6 | 5 | 5 | 1 | 0 | 0 | 0 | 83.33% | 100.00% |
| performance | 1 | 0 | 0 | 0 | 0 | 1 | 0 | Unavailable | 0.00% |
| backup/recovery | 1 | 1 | 1 | 0 | 0 | 0 | 0 | 100.00% | 100.00% |
| Overall | 20 | 16 | 13 | 6 | 0 | 1 | 0 | 68.42% | 95.00% |

Pass rate = 13 / (13 + 6) × 100 = **68.42%**. Verification coverage = (13 + 6) / 20 × 100 = **95.00%**. The coverage numerator includes cases with a decisive failure even when a downstream observation could not be made. Full execution, measured separately, was 16 / 20 (80.00%).

**Findings and follow-up.** Eight open findings affect six cases. Six case retests are required after disposition. A separate field verification remains for TC-19. The date, physical device and campus-network profile must accompany that evidence.

**Regression evidence.** The configured regression suite passed 452 tests with 3,642 assertions. All five separately provisioned MariaDB integration tests passed, including the receipt test on retry. All 21 JavaScript tests and both standalone browser tests passed. The manuscript results above count each original ID once. See [regression-final.xml](evidence/regression-final.xml), [integration-run.txt](evidence/integration-run.txt), [integration-retry.txt](evidence/integration-retry.txt), [javascript.txt](evidence/javascript.txt) and [browser-regression.txt](evidence/browser-regression.txt).

The final ordered replay ran the 19 dedicated PHPUnit methods before the complete configured regression suite. Fourteen dedicated methods passed and five failed their original-baseline assertions. TC-15 was additionally classified from the observed public response in the existing password-reset regression. These method counts and the manuscript case counts use different units. The [final regression log](evidence/run-20261127-150212/regression.txt) and [package verification record](evidence/package-verification.txt) document the replay and evidence checks.
