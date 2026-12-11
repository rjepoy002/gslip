# GSLIP Fuel Requests — Container column removal

This revision supersedes the earlier Phase 2.1 behavior that showed Container in Normal mode. The shared Create and Edit Fuel Requests modal now has four columns. Fuel Item uses the flexible space and Quantity uses 30% of the table. Both modes use the existing Bootstrap and theme styles.

## New requests

New requests use container no. Normal Diesel and Unleaded remain readonly and use the existing formulas and rounding. Other applicable items remain manually editable. Advance keeps the Actual Quantity input and existing protection against recalculation on vehicle and destination changes. Apply writes the row's selected type and fuel entries, and Cancel restores the last applied data on reopening.

The active save validator rejects new container yes values for either type, including in mixed submissions. A missing container value defaults to no. The standalone legacy save paths write no regardless of a submitted container field. Old templates load as new entries with container no, then computed items follow the normal formula. The stored templates are retained.

## Historical compatibility

A read-only localhost check found zero gas slips with container yes fuel entries. No stored records or schema were changed. Historical reports and printed documents continue to read the existing container field, and their display behavior is unchanged.

In an owned editable draft, a historical container entry displays its saved item and quantity as read-only, with a preservation note. Switching modes, applying the modal or changing vehicle and destination does not recalculate it. Save locks the draft and its historical fuel rows, checks that each submitted historical designation and exact quantity match storage, and leaves the original fuel row in place. Other entries can be edited under current rules. Historical rows cannot be removed through this form. Drafts with duplicate historical rows for the same fuel item require review.

## Files changed

- [create_gas_slip.php](../create_gas_slip.php) and [assets/js/fuel_requests.js](../assets/js/fuel_requests.js) remove the column and preserve read-only historical entries in the shared modal.
- [assets/js/vehicles.js](../assets/js/vehicles.js) preserves historical entries when a vehicle category changes. [assets/js/template_loader.js](../assets/js/template_loader.js) loads old template quantities under the new container policy.
- [save_gas_slip.php](../save_gas_slip.php) and [includes/gas_slip_fuel_validation.php](../includes/gas_slip_fuel_validation.php) enforce the current policy and retain authorized historical rows in place.
- [add_slip.php](../add_slip.php) and [actions/store_gas_slip.php](../actions/store_gas_slip.php) remove the legacy form option and prevent those entry points from creating container entries.
- [tests/advance_withdrawal_ui.cjs](../tests/advance_withdrawal_ui.cjs) and [tests/advance_withdrawal_cases.php](../tests/advance_withdrawal_cases.php) cover the new behavior.

## Verification and limitations

| Check | Result |
| --- | --- |
| Chromium Advance Withdrawal fixture | Passed. Both modes and dynamically added rows have no Container controls. Covered add/remove, Apply/Cancel, readonly normal computation, manual Advance input and preserved historical draft values. Five PHP/JS formula parity cases passed. |
| Isolated Phase 2 HTTP and database tests | Passed. Mixed batches stored no for all new entries, both types rejected injected yes, and the successful draft edit retained the same historical fuel row, exact quantity and designation. |
| Bulk processing regression | Passed. The suite retains pre-existing warnings about absent historical endpoint files. |
| Monitoring, display format and route trip regression | Passed, including 189 monitoring and 53 display-format checks. |
| Syntax and diff checks | Passed. |
| Physical printing, production data and legacy form end-to-end submission | Not executed. The shared print template and historical formatting regressions ran against fixtures. The legacy writers still use older schema contracts outside this change. |
| Browser limitations | The fixture uses a modal API stub. It does not exercise real Bootstrap transitions or visually compare both themes. |

No migration is required. No commit or push was made.
