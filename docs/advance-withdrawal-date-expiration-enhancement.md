# Advance Withdrawal date and expiration enhancement

## Summary

An Advance Withdrawal stores the actual fuel claimed date in the existing `validity_until` field. The claim date must be a valid calendar date on or before today in Asia/Manila. An advance slip’s claim date no longer triggers expiration styling, an expiration warning, or disabled workflow buttons. Its blue row text and A tag remain in place after the existing workflow badge.

## Repository inspection and affected paths

The Create Gas Slip form posts aligned arrays to `save_gas_slip.php`. Each row has a hidden transaction type, and the Fuel Request modal commits changes to the active row on Save. Normal dates default to tomorrow. The current normal form has no minimum or maximum, and the save endpoint checks the calendar date without a relative-date restriction. Normal draft editing already replaces old dates with tomorrow.

Pending used the date to assign red expired or yellow due-today styling. The shared slip details used it for the expired warning and the availability of Recommend and Approve buttons. Dashboard and Monitoring counts group by workflow status and use their existing date and visibility filters. The individual and bulk state-transition queries use status and authorization predicates. The inspected repository has no background job or SQL transition that writes an expired gas slip status.

## Form, tooltip, and validation

- `create_gas_slip.php` keeps the **Validity Until** header and adds a Font Awesome information button. The shared tooltip in `assets/js/app-ui.js` opens on hover, focus, and tap and dismisses on Escape, outside activation, or focus departure. Its content is attached to the document body so the table scroll container cannot clip it. `assets/css/style.css` keeps the button inline and compact.
- `assets/js/fuel_requests.js` emits a row change only after a successful modal Save changes the transaction type. Cancel and unchanged-type saves keep the current date and validation.
- `assets/js/grid.js` clears the existing normal date when the row switches to Advance, requires a new date, and sets its maximum to the current Manila date. Returning to Normal removes the advance constraints and preserves the date for the existing normal validation. Advance draft dates load as stored. The existing normal default and add-row date calculation are retained. Apply to All Below can still copy normal dates to other normal rows. Advance rows keep their individual claimed dates.
- `save_gas_slip.php` independently checks strictly formatted dates and rejects future advance dates per row before saving, including draft submissions. The existing type, authentication, CSRF, ownership, duplicate, fuel quantity, and transactional validation remain in use.

## Expiration, workflow, and reporting

- `pending_gas_slips.php` confines the existing date-based highlights to non-advance records. Normal expired slips retain the existing red background. Rejected records continue to use their existing workflow status.
- `view_gas_slip_modal.php` applies the advance exemption to the existing expiration check and uses **Fuel Claimed Date** in the shared details, including Monitoring.
- `includes/gas_slip_document_template.php` uses the conditional label in print and duplicate previews. The requisition title and gray one-line advance notice remain in place. `verify_gas_slip.php` uses the conditional label on verified slips.
- `includes/duplicate_gas_slips.php` includes the existing transaction type in duplicate results so the form can label dates correctly. Duplicate matching is unchanged.
- `includes/gas_slip_report.php` calls the existing CSV date column **Validity Until / Fuel Claimed Date**. Its position and stored date values are preserved in both exports. Consumers matching the old header by name will need the new label.
- Dashboard and Monitoring counts, ranking, status filters, browser refresh intervals, and navigation require no expiration rule changes. Existing privileges, routing, logs, and transaction status transitions are preserved.

## Database compatibility and security

Local test execution verified the existing date and type columns, including the `normal` and `advance` values. The repository tracks the type column in `migrations/20261210_add_gas_slip_transaction_type.sql`. This enhancement has no migration or data backfill. Test writes were confined to disposable local databases. Existing application and production records were left untouched.

Historical advance dates are displayed as stored and may have been entered under the former validity-date convention. A future date on an existing advance draft needs correction if the draft is resubmitted. Existing statuses are preserved. Historical status changes from processes outside this repository were not audited.

The current backend has no normal date eligibility predicate in individual or bulk workflow transitions. The normal expiration warning and button restriction are enforced in the detail view. This patch preserves that existing backend policy. Enforcing the normal date as an authorization rule server-side would change existing normal and bulk eligibility and remains unresolved.

## Executed regression tests

| Test | Result |
| --- | --- |
| `php tests/advance_withdrawal.php` | Passed. Mixed rows, stored dates, old and current advance dates, future/missing/invalid rejection, atomic rejection, CSRF, access, draft controls, normal warning and button state, old-date recommendation and approval, and shared print output. |
| `php tests/bulk_processing.php` | Passed against disposable fixtures, including mixed transactions with an old advance date, private and cooperative routing, rejection and permission tests. The underlying suite reported pre-existing warnings for missing archived endpoint files. |
| `php tests/monitoring.php` | Passed 190 checks, including old advance date counts and CSV export. Fixture transaction types are explicit so the result no longer depends on the type of the latest local record. |
| `node tests/advance_withdrawal_ui.cjs` | Passed calendar constraints, switching, multi-row independence, manual and automatic quantities, and light/dark modal fixtures. |
| Listing, Monitoring, and grid browser regressions | Passed for expired normal versus past-dated advance styling, navigation, tag order, tooltips, report search, Monitoring refresh, and grid propagation. |
| Static checks | PHP lint, JavaScript syntax checks, 53 display-format checks, and `git diff --check` passed. |

Physical printing and site acceptance with real production accounts were not performed. Print markup and the notice were checked using the actual shared print template in local fixtures.

## Deployment considerations

Deploy the PHP, JavaScript, and CSS changes together so creation, details, and lists agree on the date. An installation must already have the Advance Withdrawal type column from the earlier feature. The implementation requires no new database changes or deployment steps. Updates remain in the working tree without a commit, push, or deployment.
