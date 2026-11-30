# Defect and acceptance variance register

Eight open findings affect six original cases. Severity describes the effect against the supplied acceptance baseline. Several findings involve deliberate retention, security or product-scope decisions. The requirement owner must resolve these before any corrective change.

## D-01 Prior attendance values absent from the correction audit

TC-07 · FR-10 · **Major** · Open, awaiting disposition

**Expected.** Recover the pre-edit time and location from the audit record.

**Observed.** The correction metadata contained only operation=updated. The known prior location was absent.

**Reproduction.** Scan into Original lab, change the time and location to Corrected lab, issue the administrator delete request, and inspect both audit tables.

**Evidence.** [workflows.xml](evidence/workflows.xml), [TC-07.json](evidence/TC-07.json).

**Recommended action.** Review an allowlist of before/after attendance fields suitable for audit and privacy review.

**Retest.** Repeat TC-07 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.

## D-02 Administrator deletion retains a voided row

TC-07 · FR-10 · **Major** · Open, awaiting disposition

**Expected.** Exercise the planned deletion while preserving original scan history.

**Observed.** The delete action set record_state to voided and logged record.voided. One original scan audit remained.

**Reproduction.** Scan into Original lab, change the time and location to Corrected lab, issue the administrator delete request, and inspect both audit tables.

**Evidence.** [workflows.xml](evidence/workflows.xml), [TC-07.json](evidence/TC-07.json).

**Recommended action.** Clarify whether voiding is the approved meaning of deletion and document the retention decision.

**Retest.** Repeat TC-07 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.

## D-03 Instructor download returns a PDF for the planned Excel output

TC-09 · FR-1, FR-7 · **Major** · Open, awaiting disposition

**Expected.** Open an instructor Excel class report and reconcile attendance totals.

**Observed.** A request including format=xlsx returned application/pdf with a .pdf attachment name.

**Reproduction.** One student with one known Present scan on 10 August. Request the instructor download with format=xlsx.

**Evidence.** [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-09.json](evidence/TC-09.json), [TC-09.pdf](evidence/TC-09.pdf).

**Recommended action.** Confirm the required export format. If Excel remains required, provide an instructor-scoped workbook and reconcile cells to the known roster.

**Retest.** Repeat TC-09 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.

## D-04 Unreferenced academic department retained after deletion

TC-13 · FR-9 · **Major** · Open, awaiting disposition

**Expected.** Delete a department without dependent courses or historical attendance.

**Observed.** The unreferenced department remained archived after the successful request.

**Reproduction.** Create and edit one record of each type. Scan the reassigned student into the new Tuesday schedule. Delete the records in reverse dependency order and repeat deletion with an empty department.

**Evidence.** [management-final.xml](evidence/management-final.xml), [TC-13.json](evidence/TC-13.json), [TC-13-unreferenced.json](evidence/TC-13-unreferenced.json).

**Recommended action.** Resolve the deletion semantics explicitly for unreferenced and historically linked academic records.

**Retest.** Repeat TC-13 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.

## D-05 Unknown email receives a neutral reset acknowledgement

TC-15 · FR-14 · **Minor** · Open, awaiting disposition

**Expected.** Return the manuscript-specified rejection to an unregistered email.

**Observed.** Registered and unregistered addresses received the same public status. The local transport delivered only the registered message.

**Reproduction.** Submit registered and unregistered addresses. Inspect the local transport. Exercise valid, expired and already-used tokens.

**Evidence.** [supplement-final.xml](evidence/supplement-final.xml), [regression-final.xml](evidence/regression-final.xml).

**Recommended action.** Ask the requirement owner to approve a privacy-preserving neutral response and specify its wording.

**Retest.** Repeat TC-15 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.

## D-06 Event delete retains a cancelled event

TC-17 · FR-12 · **Major** · Open, awaiting disposition

**Expected.** Delete the synthetic school event and record the action.

**Observed.** The event remained with status cancelled and a record.archived event.

**Reproduction.** Create a future school-wide event, publish it, edit it and delete it. Create, edit and delete an unreferenced synthetic office. Inspect persisted states and audit actions.

**Evidence.** [workflows.xml](evidence/workflows.xml), [TC-17.json](evidence/TC-17.json).

**Recommended action.** Confirm whether archival meets the event lifecycle requirement.

**Retest.** Repeat TC-17 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.

## D-07 Office delete retains an inactive unreferenced office

TC-17 · FR-12 · **Major** · Open, awaiting disposition

**Expected.** Delete the synthetic office and record the action.

**Observed.** The office remained with is_active=false and a record.archived event.

**Reproduction.** Create a future school-wide event, publish it, edit it and delete it. Create, edit and delete an unreferenced synthetic office. Inspect persisted states and audit actions.

**Evidence.** [workflows.xml](evidence/workflows.xml), [TC-17.json](evidence/TC-17.json).

**Recommended action.** Confirm the approved lifecycle for offices without personnel references.

**Retest.** Repeat TC-17 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.

## D-08 Batch QR issuance unavailable

TC-20 · FR-15 · **Major** · Open, awaiting disposition

**Expected.** For two eligible test candidates return one issued, one skipped and zero failed.

**Observed.** The batch request returned 404. The original single active credential remained and no totals were returned.

**Reproduction.** Select two synthetic candidates, one already issued. Request batch issuance. Register and edit a terminal, review a flag and compare its linked scan before and after.

**Evidence.** [management-final.xml](evidence/management-final.xml), [regression-final.xml](evidence/regression-final.xml), [TC-20.json](evidence/TC-20.json).

**Recommended action.** Confirm whether batch issuance is still required. If approved, verify mixed candidate sets and reported counts.

**Retest.** Repeat TC-20 with the same synthetic inputs after the approved change. Retain the original evidence and record the new outcome separately.
