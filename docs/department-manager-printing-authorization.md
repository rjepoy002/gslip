# Department manager printing authorization

## Inspection and policy

The [original inspection](approver-printing-authorization-inspection.md) found a difference between list visibility and print authority. The subsequent [selection alignment](approved-print-selection-authorization-alignment.md) already used a page-local set of printable IDs. This change keeps those controls and supersedes the participant-only policy documented there.

The login and permission synchronization code sets workflow flags. Those flags alone cannot establish authority for an individual record. The Approved list also has its own history, role precedence, vehicle and filter rules. Its membership is unchanged.

The existing print helper still grants administrators, creators, recorded recommenders and recorded approvers access independently of their current assignment. A fifth grant now covers an active actor who satisfies the existing approval scope for the record. Status and Print Once remain separate mandatory checks.

- **Cooperative vehicle.** The actor must be a department approver for the creator's department, belong to that department and have the creator's current area mapped to that department. The designated private approver remains excluded from this grant.
- **Private vehicle.** The existing private approval policy requires both the global private designation and a current approver assignment in the actor's own department. Department membership alone is insufficient.
- **Historical records.** The scope retains the existing independent recommendation guard. A missing or nonpositive recommender ID does not establish manager authority. Recorded participants keep their separate grant. No new expiry or transaction-type test applies.

## Implementation

| File | Change in this pass |
| --- | --- |
| includes/gas_slip_access.php | Factored the existing approval predicate out of the recommended-stage check. Approval still requires recommended status. The print scope applies the same predicate at approved or printed status. |
| includes/print_access.php | Shared SQL projection for creator, recommender, approver and the matching current actor ID. The shared PHP helper checks the new grant alongside historical rights. |
| approved_slips.php | Uses this projection in the existing paginated query. No change to list filters, sorting, grouping or counts. |
| print_gas_slip.php | Evaluates current scope in the existing prepared record lookup before document generation. |
| update_printed_at.php | Rechecks scope independently in the locking read before confirming the batch. |
| tests/gas_slip_access.php, tests/recommender_approved_visibility_cases.php | Load the policy in the isolated test server and cover manager confirmation, unrelated departments, rollback and Print Once. |
| tests/mobile_gas_slip_lists.cjs | Exercises the shared policy with a colleague approval in a mixed page. |

All three queries use the joined creator identity. Current authority is evaluated inside each existing query with the integer session actor ID. No additional per-record database request, browser-supplied permission or new assignment system is involved.

The previously implemented toolbar, desktop table and mobile cards share the same printable set. Ineligible records retain their detail access and empty selection cell. On a view-only page the print button, Select All and count are absent. When printable records exist the button remains available with nothing selected, and the existing warning still appears. No CSS or print document changes were needed.

## Authorization matrix

Before reflects the prior participant-only policy. After reflects authenticated fixture results. Unless stated otherwise the user has no other grant and the slip is approved.

| Scenario | Before | After |
| --- | --- | --- |
| Administrator, creator, recorded recommender or recorded approver | Allow | Allow |
| Recorded approver after losing assignment or area mapping | Allow | Allow |
| Current manager, in-scope colleague approval, normal or Advance | Deny | Allow |
| Unmapped area, unrelated approver or unrelated regular user | Deny | Deny |
| Former or inactive approver without historical rights | Deny | Deny |
| Designated private approver with required assignment, colleague approval | Deny | Allow |
| Department approver without private authority, or private designation without assignment | Deny | Deny |
| Designated private approver requesting a cooperative slip | Deny | Deny |
| Missing recorded recommender, manager grant only | Deny | Deny |
| Pending record or printed record with Print Once enabled | Deny | Deny |
| In-scope manager reprint of colleague approval with Print Once disabled | Deny | Allow |
| Unauthorized Advance, mixed unauthorized batch or unauthorized confirmation | Deny | Deny |

## Verification

Temporary loopback PHP servers used disposable MySQL data, synthetic accounts, the actual CSRF-protected login, and isolated sessions. The harness exercised the real list, print endpoint, QR and document rendering, and JSON confirmation handler. No print request was intercepted. Temporary records and servers were removed.

- At 375px and 1440px the same eight rows remained visible. Select All increased from five to seven eligible IDs by including one normal and one Advance colleague approval. The restricted printed slip stayed unselected. The browser sent the seven expected IDs and received seven rendered templates. Zero-selection warnings and filtering/reset passed.
- The real confirmation endpoint updated both colleague approvals together and separately confirmed an authorized private record. A mixed authorized and unauthorized POST returned 403 and both rows retained approved status and null timestamps. The mixed GET was also rejected. Print Once blocked repeats. Disabling it in the fixture restored the checkbox and allowed reprinting with zero additional first-print updates.
- Removing an area mapping, manager assignment or private designation blocked both endpoints for the affected nonparticipant. Historical approval rights survived. Changing the private designation and invoking the real permission sync and refresh restored and then removed a checkbox for the same visible cooperative slip. A filtered view-only page had no selection controls.
- The PHP bulk suite passed 359 checks. Browser suites passed all 11 list scenarios, filter handling, bulk controls, group navigation, AJAX state, pagination, refresh and status indicators. Layout checks covered mobile, tablet and desktop widths. PHP lint and Git whitespace checks passed with Windows line-ending notices. Final authenticated runs logged no PHP warnings.

## Limits

Physical printing and live accounts were excluded. Confirmation used authenticated POSTs rather than a physical printer dialog. The temporary server omitted unrelated sidebar and changelog markup. Group and AJAX browser tests used synthetic responses. Refresh invoked the existing handler directly. No application schema, live records, document layout, copy generation, QR logic, confirmation code or timestamp rules changed. Existing server checks remain authoritative if assignment or status changes after a page renders.
