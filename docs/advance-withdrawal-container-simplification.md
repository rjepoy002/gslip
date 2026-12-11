# GSLIP Phase 2.1 — Advance Withdrawal container column

## Behavior

The Fuel Request modal shared by Create and Edit hides the Container header and every Container cell in Advance mode, including cells added while the modal is open. The table retains its full width, and the Actual Quantity column can expand alongside Fuel Item. Hidden checkboxes are disabled. Apply sends container No for every Advance fuel entry regardless of any hidden checkbox state. Actual quantities remain editable and independent of the Container control.

Normal mode shows Container and enables it for eligible fuel items. Eligible checked entries retain manual quantities. Computed entries use the existing formula and readonly state. Switching back to Normal still asks before replacing any actual amount with a calculated amount. Unapplied container and quantity changes stay in the modal, and dismissal restores the last applied state when the modal is reopened.

## Validation and reconciliation

The save validator rejects any supplied Advance container value other than No, case-insensitively. Omitted values default to No. Mixed batches continue to validate each row against its own type.

A read-only check of the localhost development database found zero Advance slips and zero fuel rows requiring reconciliation. Existing records were left intact. A legacy Advance draft containing a container designation shows a notice when Fuel Requests is opened. Apply explicitly removes that designation from the pending form edit while retaining the actual amount. The database changes only when an authorized user submits the draft successfully. Cancel and rejected submissions preserve the previously saved designation.

The live database was outside this check. Use this read-only query on the intended database to identify any slips requiring review before release.

```sql
SELECT gs.gas_slip_id, gs.status, COUNT(*) AS affected_fuel_rows
FROM gas_slips AS gs
JOIN fuel_requests AS fr ON fr.gas_slip_id = gs.id
WHERE gs.transaction_type = 'advance'
  AND (fr.container IS NULL OR LOWER(fr.container) <> 'no')
GROUP BY gs.id, gs.gas_slip_id, gs.status;
```

## Verification

- Passed the Chromium fixture in `tests/advance_withdrawal_ui.cjs`. It covers visibility and width release, new and reopened rows, normal manual containers, mode switching, cancellation, hidden-checkbox manipulation, legacy draft state and normal formula parity. The fixture uses a modal API stub, so Bootstrap animations and Escape keyboard behavior were not exercised directly.
- Passed the isolated HTTP/database suite in `tests/advance_withdrawal.php`. It covers mixed batch storage, rejection of injected Advance container values, legacy draft preservation on rejection and the existing authorization and workflow regressions.
- Passed PHP and JavaScript syntax checks.

Application changes are in [create_gas_slip.php](../create_gas_slip.php), [assets/js/fuel_requests.js](../assets/js/fuel_requests.js) and [includes/gas_slip_fuel_validation.php](../includes/gas_slip_fuel_validation.php). Regression cases were updated in [tests/advance_withdrawal_ui.cjs](../tests/advance_withdrawal_ui.cjs) and [tests/advance_withdrawal_cases.php](../tests/advance_withdrawal_cases.php). No schema changes or migrations are required.
