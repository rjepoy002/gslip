# Advance Fuel Withdrawal visual identification

## Implementation

Gas slip listings identify advance withdrawals when `gas_slips.transaction_type` equals `advance`. The existing Gas Slip No. cell displays a compact blue **A** tag alongside its workflow tags. Hover, keyboard focus, and touch activation reveal the warning “Advance Fuel Withdrawal — Fuel already claimed. Do not claim again.” Escape dismisses it. Activating the tag leaves the row’s detail view closed.

The shared `advance-withdrawal-row` class colors transaction text `#1E3A8A`. It uses `#93C5FD` on dark table backgrounds and retains `#1E3A8A` on the light today and expired highlights in Dark Mode. Existing row backgrounds, workflow badge colors, checkbox behavior, and action controls are preserved. The tag uses white text on `#1E40AF` and matches the Bootstrap workflow badge sizing and spacing.

Listing Purpose cells display the formatted stored text without the automatically appended marker. Manually entered wording remains visible, with the existing title case formatting. Detail, verification, and export purpose formatting keeps its existing behavior. The print template retains its advance warning and uses the requested wording “Fuel already claimed. Do not claim again.”

## Affected listings and modified files

| Listing | Modified renderer or data source |
| --- | --- |
| Dashboard → Recent Gas Slips | `includes/dashboard/charts.php` |
| Pending Gas Slips, including recommendation and approval queues, rejected records where the existing filters include them, and expired or due-today highlights | `pending_gas_slips.php` |
| Recommended Gas Slips and the role-dependent recommendation or approval history | `recommended_gas_slips.php` |
| Approved and Printed Gas Slips, including filtered and paginated results | `approved_slips.php` |
| Draft Gas Slips | `draft_gas_slips.php` |
| Gas Slip Issuance, including DataTables search results | `main.php` |
| Monitoring, including AJAX search, filtering, sorting, pagination, and timed refresh | `monitoring.php`, `includes/monitoring.php`, `assets/js/monitoring.js` |
| Reports → Gas Slips, including authorized cross-department results | `reports/report_gas_slips.php` |

These renderers cover the existing preparer, recommender, approver, and administrator scopes. The repository uses shared listing pages for these status views. `for_approval.php` lists user accounts awaiting approval.

Additional modified files:

- `includes/display_format.php` provides `advanceWithdrawalRowClass()` and `advanceWithdrawalTag()`. Monitoring clones the same tag markup from an HTML template.
- `assets/css/style.css` defines the shared row, tag, and tooltip styles. `assets/js/app-ui.js` handles tooltip interaction for both initial HTML and redrawn rows.
- `includes/gas_slip_document_template.php` and `tests/advance_withdrawal_cases.php` carry the requested printed warning wording.
- `tests/monitoring_ui.cjs` exercises an advance record in the AJAX listing.
- `docs/advance-withdrawal-global-visual-identification.md` records the implementation and verification.

## SQL and production compatibility

Every applicable query already selects `gas_slips.transaction_type`. The Monitoring data action already returns it in each record. Zero SQL SELECT, migration, database schema, or application record changes were made. The patch introduces zero references to `approver_type` or `recommender_only_approval`.

Dashboard and queue auto-refresh reload the same PHP renderers. Monitoring applies the class and tag on every data redraw. The legacy DataTables badge label is visual and does not enter the Gas Slip No. search or sort text. The existing routes, permission predicates, expiration calculations, bulk actions, and printing flow retain their code paths.

## Regression verification

- PHP lint, JavaScript syntax checks, `git diff --check`, and all 53 display-format checks passed.
- The existing Advance Withdrawal browser suite passed for form behavior, PHP and JavaScript calculation parity, and light and dark modal rendering.
- A mobile Chrome fixture verified unchanged normal row text, blue expired-row text on the original pink, unchanged P badge color, equal row and badge heights, touch access to the warning, Dark Mode colors, and unchanged DataTables number search text.
- The Monitoring browser suite verified the advance tag after AJAX search and a timed refresh, the hover and keyboard tooltip, and continued search, filtering, sorting, pagination, and detail navigation.
- The bulk browser suite verified selection, recommendation, approval, rejection, and group management with mocked responses. The stock suite stopped at a computed-style assertion because this Chrome serializes the alignment as `flow-start`. A rerun accepting either serialization passed. The test source was left as-is.
- Calculated contrast is 4.63:1 on the existing expired pink, 7.87:1 on the due-today yellow, and 10.36:1 on white. The Dark Mode accent gives 5.72:1 on the shared dark table hover background. The white tag label gives 8.72:1 against the blue fill.
- Production account walkthroughs and database-writing workflow tests were outside this verification. Role and status coverage was reviewed in the shared renderers and their current query projections.

The work was left in the working tree without committing, pushing, or deploying.
