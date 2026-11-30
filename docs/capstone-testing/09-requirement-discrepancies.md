# Requirement discrepancies and decisions requested

The supplied table remains the baseline until the requirement owner records an approved change.

| Case | Planned and observed behaviour | Decision requested |
| --- | --- | --- |
| TC-02 | The effective 15-minute grace can be changed through application configuration. A 20-minute value affected a subsequent scan. | Confirm whether the manuscript also requires an administrative configuration screen. The supplied criterion stipulates a change and its effect. |
| TC-07 | Correction and deletion should preserve original values in audit logs. Correction metadata omitted the prior location. Administrator deletion voided the row and preserved the scan. | Does authorized voiding satisfy deletion? Specify the original fields that must remain recoverable in the protected audit history. |
| TC-09 | The instructor download returned PDF even when requesting xlsx. | Confirm whether an instructor Excel workbook must be reinstated or the table revised. |
| TC-13 | All five academic types archived with history intact. An unreferenced department also remained archived. | Define the approved meaning of deletion for linked and unreferenced records separately. |
| TC-14 | Backup and restore are external operator procedures. The test produced an external timestamped backup/restore log. | If an in-application backup log is required, identify its source and acceptance rules. |
| TC-15 | The planned unknown-email rejection differs from the implemented neutral status for valid email syntax. | Approve an account-privacy-compatible response in the signed requirement. |
| TC-16 | An instructor request proceeded directly to administrator review in this path. | Confirm whether an institutional recommendation step applies and provide the approved workflow reference. |
| TC-17 | Deleting the synthetic event cancelled it. Deleting the unreferenced office deactivated it. | Confirm whether these lifecycle states meet each deletion requirement. |
| TC-20 | The tested batch issuance route returned 404. Individual credential assignment and batch card printing are separate supported operations. | Confirm batch issuance scope and the exact issued, skipped and failed counting rules. |

The [defect register](04-defect-log.md) preserves the original failed outcomes. A decision by the requirement owner and fresh execution are required before changing the status.
