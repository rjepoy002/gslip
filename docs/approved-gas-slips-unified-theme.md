# Approved Gas Slips unified responsive theme

## Inspection

Approved uses a server-rendered table, a shared group toolbar and a Bootstrap filter modal. The mobile list already reused each desktop row for the slip number and vehicle, requester and purpose summary. The other cells were hidden below 992px. The desktop purpose was truncated.

The group controls fetch their state asynchronously. Filters submit to save_filters.php, pagination uses server links and idle refresh synchronizes permissions before reloading. The existing print handler collects checked, enabled inputs in visible rows. The PHP eligibility guard permits approved records and allows printed records only when print-once is off.

## Implementation and files

- **approved_slips.php** loads the shared queue and Approved styles, adds the page scope, removes purpose truncation and adds mobile labels and a disclosure button. A single delegated click handler toggles its expanded state.
- **includes/bulk_processing_ui.php** adds a check-circle icon for the Approved context.
- **assets/css/style.css** includes Approved in the Create and Templates light and dark palettes.
- **assets/css/pending.css** shares the header, panel, table, compact card and pagination rules with Approved. Pending expiration and bulk selection rules remain scoped to Pending.
- **assets/css/approved.css** styles the toolbar, active filters, loading text, checkboxes, selected rows and mobile disclosure. The filter modal retains its original layout and fields. The existing empty-state helper continues to distinguish empty, filtered, grouped and failed results.
- **tests/approved_filters.cjs** loads the updated theme in the filter fixture.
- **tests/mobile_gas_slip_lists.cjs** exercises the production card and print handlers with eligible and restricted records.

All eight desktop columns retain their order. The table uses an emerald-tinted heading, alternating fills, subtle separators and wrapping text. Print Selected uses the existing primary green, and Filters uses an outline with an applied-filter count.

Below 992px, cards start collapsed. The chevron reveals approval date, full requester and purpose, route and print date. The checkbox and chevron use the existing modal exclusion mechanism. Clicking the summary still opens gas slip details. Both layouts share one set of checkboxes, data and status badges.

## Verification

| Check | Result |
| --- | --- |
| PHP lint and Git whitespace checks | Both edited PHP files passed. Git reported only Windows line-ending notices for the browser tests. |
| php tests/bulk_processing.php | 355 isolated checks passed, including access, group ownership, Approved filters and counts. |
| node tests/mobile_gas_slip_lists.cjs | 11 scenario groups passed. Covered Pending, Recommended and Approved, all eight desktop headings, mobile expansion by tap and keyboard, long routes, selection, details, pagination, refresh, empty groups and retry. |
| node tests/approved_filters.cjs | Browser and in-memory session checks passed for filtering, chips, reset, date validation, invalid tokens and mobile controls. |
| node tests/advance_withdrawal_tags_ui.cjs | Badge order, cached navigation, browser history, refresh and tooltip checks passed. |
| Additional Chrome fixtures | Tested print-once disabled, filtered empty results, duplicate IDs and detail navigation at 320, 768, 992 and 1440px. All three records were selectable with reprinting enabled. With print-once enabled, only IDs 1 and 2 reached the simulated print destination. |

Browser coverage included 320, 360, 375, 390, 430, 768, 992, 1280 and 1440px across the fixtures. Reviewed rendered screenshots including 320px, dark 390px and 992px. No horizontal page overflow or uncaught JavaScript errors were observed in the tested cases.

## Workflow integrity and limitations

Compared the query, eligibility, status, modal markup and print/refresh blocks against commit 21f0599. They are unchanged. Sorting remains date issued descending, then ID descending. No database, permission, print document, approval, recommendation or Advance Withdrawal logic changed.

The tests used local fixtures and a disposable database. The print destination was intercepted before document generation. Physical printing, live printed-status updates, physical devices and a full authenticated sidebar session were not tested. Refresh checks called the existing handler directly. Sorting was verified by source comparison. Loading and retry were exercised through fixture responses, without timing a live network request. Manual visual approval remains pending.
