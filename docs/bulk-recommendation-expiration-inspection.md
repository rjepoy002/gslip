# Bulk recommendation expiration inspection

15 December 2026 · Read-only review · Correction awaiting approval

## Confirmed cause

**Expiration disables the individual modal button only.** The bulk candidate query and all three workflow updates omit expiration. The bulk path therefore accepts an otherwise authorized expired normal slip, even when the individual button is disabled. A direct individual submission by an authorized actor can also succeed. Both routes reach the same write functions. This finding follows from the code and does not establish which historical requests succeeded.

| Check | Individual | Bulk Selected and All |
|---|---|---|
| Normal validity before today | Modal disables Recommend and Approve | Still counted and selectable |
| Normal validity today | Enabled if authorized through the entire date | Included if authorized |
| Advance, past or current claimed date | Explicit exemption | Accepted because dates are ignored for every type |
| Date and type at write | Neither checked | Neither checked, even after locking |
| Status and routing at write | Conditional SQL update | Same update plus snapshot and locked reread |
| Rejection | Separate action without date gate | Explicit group selection and reason, no date gate |

## Individual path

1. `pending_gas_slips.php:110–122` colors non-advance rows using a date string comparison. Visibility is distinct from authority. For example, `includes/gas_slip_access.php:71–83` includes some creator-visible records without action rights.
2. `assets/js/gas-slip.js:35–95` loads header JSON and body HTML. `view_gas_slip_modal.php:69–88,97–115,147–149,217–233` checks view access, suppresses operational actions in read-only Monitoring, and computes action rights. PHP uses Asia/Manila (`includes/config.php:2`). It strips time from validity and compares strictly before today's midnight. Today remains valid. For advance, the same DATE column is Fuel Claimed Date and the comparison is bypassed.
3. `view_gas_slip_modal.php:499–620` gates pending coop recommendation by recommender and pending private recommendation by approver. Recommended coop and private slips require their respective approvers. Lines 511, 541, 571 and 601 emit disabled buttons for expired normals. Adjacent Reject buttons lack this restriction.
4. `initRecommendHandler`, `initApproveHandler` and `handleGasSlipAction` in `assets/js/gas-slip.js:102–132,244–263` confirm and POST the form field `id`. No fresh date check occurs. `recommend_gas_slip.php:18–50` and `approve_gas_slip.php:16–50` require POST ID and session user/role, with department also required for approval. They return workflow JSON. The wrappers do not explicitly perform the bulk endpoint's page CSRF and database session-token checks.
5. `includes/gas_slip_workflow.php:5–68,72–251` starts an individual READ COMMITTED transaction, locks the requester department, loads the active actor and slip context, and checks assignment/delegation or private routing. Early returns have a shutdown rollback safeguard. The department and slip area select the non-private recommender-only setting (253–295).
6. `recommendGasSlipWorkflow` updates by ID, pending status and current recommend permission. Ordinary recommendation sets recommended status, actor and NOW() (369–411). Recommender-only sets approved status and both actors/timestamps in one update (297–350). Individual commits precede notification, which requires affected rows. Neither branch checks validity.
7. `approveGasSlipWorkflow` (427–520) rechecks approval access and department approver type, then updates by ID, recommended status and approve permission, recording actor, type and NOW(). Individual approval has no explicit transaction in this function. Affected rows control success and notification. The same date gap affects both branches of the approval UI and bulk approval.

## Authorization at the write

- `includes/gas_slip_access.php:6–68` builds correlated SQL against an active actor, preparer and vehicle. Session labels or visibility alone cannot authorize a transition. Pending recommendation uses the non-private branch for ownership other than private. Coop approval explicitly requires coop-owned.
- `includes/recommender_assignment.php:170–194` requires the preparer's assigned active primary in the same department. `includes/recommender_areas.php:3–7` uses explicit ANOD/ASOD area assignments and otherwise compares home area. The target is the **preparer's area**, distinct from the slip area used for recommender-only settings. A delegate needs active, inclusive CURDATE() delegation and matching primary, secondary and preparer areas under the existing rules. Area membership alone is insufficient.
- Private recommendation requires a department approver in the preparer's department who is not the designated private approver. Final private approval requires that designated actor and a department approver assignment in their own department. Coop approval requires a non-private department approver with department coverage of the preparer's area.
- Separate approval requires a positive persisted recommended_by different from the approver. A later setting change does not bypass this stage. Status guards prevent a repeated transition, but pending writes do not separately require empty recommendation fields and approval does not check for empty prior approval fields. Inconsistent legacy metadata merits review. No evidence here establishes such rows exist.
- The predicates recheck current rights and stage inside UPDATE. They do not recheck expiration or require a particular transaction type. Direct submissions remain subject to routing and status. No additional active recommendation or approval writer was found in the inspected PHP tree.

## Bulk path and mixed outcomes

1. `bulk_processing.php:39–86` checks session, page CSRF, active user/token and workflow membership or delegation. Processing is limited to Pending. Recommended and Approved pages provide group filtering only. `includes/bulk_processing.php:30–38,54–74` chooses a default verb but `bulkRecords` uses server-selected auto mode, the union of recommend and approve permissions. It assigns a workflow per row, optionally filtering by owned group and normalized Requested By. Neither transaction_type nor validity_until participates. Counts and All span pages irrespective of visible search results.
2. `assets/js/bulk-processing.js:16–18,36–54,73–100,114–122,264` builds checkboxes from state records independently of modal controls. Saved selections intersect refreshed IDs. At least two eligible rows are needed. One selected disables processing. None or all means All for forward actions. A proper subset of two or more means Selected. Both use the same API.
3. JSON POST contains csrf, page, op and group. Snapshot adds action, ids and eligible_ids. `bulk_processing.php:122–145` and `includes/bulk_processing.php:125–138` validate the default action or rejection, deduplicate IDs, reject outside IDs and require the full current eligible set. An empty forward selection expands to all. A session snapshot holds reviewed records and IDs for 600 seconds. Confirmation requires acknowledgment and, for ungrouped forward All, the prescribed phrase.
4. `assets/js/bulk-processing.js:169–182` validates the token periodically and before process, which sends token, acknowledge, phrase and reason. `bulk_processing.php:145–165` recomputes the set. A changed universe or insufficient count blocks processing with HTTP 409. Validate also checks names, workflow and status. Process gates on the narrower eligibilityValid flag, then relies on per-row matching for other changes. The token is consumed before execution.
5. `bulk_processing.php:166–206` opens a READ COMMITTED transaction per record, locks the requester department for recommendations, then the slip and actor, reruns bulkRecords for that ID and matches name, workflow and status. It dispatches by stored workflow, passing transaction ownership to the bulk caller. A mismatch or negative workflow result rolls back as skipped. Exceptions roll back as failed. Success commits before queued push delivery. Completed batches return success with successful, skipped and failed arrays. `assets/js/bulk-processing.js:102–112` shows aggregate outcomes.

**Mixed requests have two phases.** Unauthorized or already processed IDs outside the current set invalidate snapshot selection. A changed set before execution requires fresh review. Once processing begins, each record can succeed independently. Today a valid normal, expired normal and past-date advance can all commit. Crossing midnight alone leaves the current set unchanged. Concurrent transitions are constrained by locks and conditional updates.

**Action labeling risk.** A recommended row can remain eligible for a different, authorized approval workflow. Auto mode can dispatch approvals under Recommend All or private recommendations under Approve All. The result message uses the overall verb and can also describe a recommender-only final approval as forwarded. This does not grant extra permission. Preserve routing, disclose actual transitions at confirmation and report outcomes by transition.

**Rejection is separate.** `reject_gas_slip.php:108`, `includes/gas_slip_rejection.php:3–9` and `includes/gas_slip_access.php:39–43` use a nonblank reason and a conditional reject update under recommend-or-approve authority. Bulk rejection requires an owned custom group, explicit selection and reason (root endpoint 123–132,184–185). Filtering the shared permission or the only selection list by expiration would unintentionally remove rejection access.

## Read-only historical review

Local SHOW COLUMNS confirmed the fields below, including validity_until DATE, recommended_at nullable DATETIME and transaction_type ENUM('normal','advance') with default normal. See also `migrations/20261210_add_gas_slip_transaction_type.sql`. The local database session reported SYSTEM with UTC+08:00 at inspection. Confirm historical database clock alignment with Manila before interpreting NOW() values.

```sql
SELECT id, gas_slip_id, status, validity_until, recommended_by, recommended_at
FROM gas_slips
WHERE transaction_type = 'normal'
  AND recommended_at IS NOT NULL
  AND DATE(recommended_at) > validity_until
ORDER BY recommended_at DESC, id DESC;
```

This includes later stages and recommender-only approvals. Same-day recommendations and slips that merely expired afterward are excluded. Changed validity, reclassification, overwritten or missing timestamps and clock differences limit historical inference. These columns cannot distinguish individual from bulk activity. Correlate available historical logs before drawing conclusions. No records were queried for this report or reversed.

## Proposed correction pending approval

1. Keep authorization separate. Add one reusable forward-action SQL predicate for normal validity on or after the Manila business date or an explicit advance exemption. Fail closed for unknown types or invalid normal dates. Use a consistent Manila date source at statement execution, including after lock waits. Align the modal with the same rule.
2. Apply it to both pending updates and the recommended approval update. Recheck under lock before dispatch for clear reasons and retain the atomic UPDATE guard. Treat zero affected rows as no success. Preserve independent approval, recommender-only, notifications and existing routing.
3. Return separate forward and rejection eligibility from the server. Use forward IDs for counts, selection restoration, checkboxes, All, snapshot, validation and locked rechecks. Keep expired rows visible and available for authorized rejection through separate selection. Never silently expand a stale selection into All.
4. Preserve preflight refusal on a changed set and partial success after execution starts. Refresh and reconfirm if a slip expires before process. If it expires during execution, skip that row and continue. Report actual stage, counts and safe reasons without exposing unauthorized details. Display mixed transitions explicitly before confirmation.

## Regression matrix

Proposed isolated synthetic fixtures only. For forward actions exercise individual, Selected and All where applicable, adding valid controls to reach bulk minimums. Assert persisted state, actor, timestamp, notification count and response.

| Scenario | Expected after correction |
|---|---|
| Normal due today or later | Allowed including late today |
| Normal due yesterday | Visible, disabled, excluded from forward counts and blocked at write |
| Advance claimed yesterday or today | Both allowed with proper rights, claimed date unchanged |
| Valid normal plus past advance | Both eligible and processed |
| Valid plus expired normals | Exclude expired, reject stale submitted set, enforce two-row minimum |
| ANOD/ASOD primary assigned two areas | Assigned preparers in both allowed, third area and another primary's preparer denied |
| Active delegate versus ended delegation or mismatched area | Only currently authorized delegate succeeds |
| Private vehicle | Department approver recommends, designated independent private approver approves |
| Coop-owned vehicle | Assigned recommender then independent covered approver, test recommender-only finalization separately |
| Already recommended or approved | No duplicate transition or notification, separate authorized approval remains possible |
| Direct individual and bulk submissions | Expired, unauthorized and wrong-stage writes denied, invalid snapshot rejected |
| Midnight after load, after review, during execution | Refresh stale set, skip newly expired locked row, retain eligible commits |
| Concurrent sessions targeting same ID | Only one successful transition and notification |
| Individual and bulk approval | Expired normal denied, advance permitted, self-approval and missing recommender denied |
| Mixed actor roles and per-row failure | Accurate transition labels, successful commits retained, skips and failures distinguished |
| Expired normal rejection | Authorized individual and explicit custom-group rejection with reason preserved |

## Limits

Static source inspection and local schema/clock checks only. No live workflow requests, historical data scan, synthetic writes or concurrency tests were performed. Production deployment, historical timing and incident scope remain unverified. No application, schema or record changes are part of this inspection.
