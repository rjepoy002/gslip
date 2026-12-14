# Advance Withdrawal tag persistence and ordering

## Root cause

The previous shared helper sent an empty Bootstrap badge button. The letter **A** existed only in the application stylesheet’s `::before` rule. Bootstrap’s `.badge:empty { display: none }` therefore hid the button when the browser used a cached stylesheet without the advance rules. The same stylesheet supplied the blue row color. A fresh stylesheet restored both indicators. The browser fixture reproduced the visibility failure against the repository’s Bootstrap CSS. The original production browser’s cache contents were unavailable.

The Pending and Approved sidebar links use ordinary document navigation. The push service worker has no fetch handler. All listing queries and the Monitoring response already carry `transaction_type`. The bulk renderer replaces selection cells, the shared idle refresh reloads the existing PHP document, and Monitoring builds new rows from each JSON response. The workflow order issue was separate. The PHP number cells called the advance helper before rendering their existing badges.

## Rendering and file changes

- `includes/display_format.php` emits a nonempty **A** button using the existing transaction-type check and accessible warning. `assets/css/style.css` removes the generated letter and retains the original colors, sizing, and row highlights.
- `pending_gas_slips.php`, `approved_slips.php`, `recommended_gas_slips.php`, `draft_gas_slips.php`, and `includes/dashboard/charts.php` render the A after all applicable workflow badges. This covers the existing Pending, recommendation, approval, rejected, expired, historical, and administrative views.
- `main.php` renders the A beside the number and supplies the plain number to DataTables for filtering and sorting. The Reports → Gas Slips table continues using the shared PHP helper.
- `monitoring.php` supplies the same button through its existing HTML template. The existing AJAX renderer clones it on each redraw for advance rows. The Monitoring workflow status badge stays in its separate Status column.
- The listing pages, including `dashboard.php`, `monitoring.php`, and `reports.php`, version the shared CSS and app UI script by file modification time. All listings can cache each version normally. `assets/js/app-ui.js` keeps one delegated tooltip setup per document and clears an open tooltip when the page is put into history.
- `tests/advance_withdrawal_tags_ui.cjs` exercises the PHP cell markup in Chrome with cacheable assets and ordinary navigation links.

## Verification

- The tag browser regression covers Pending → Approved → Pending, Approved → Pending → Approved, Dashboard and history navigation, reload, normal rows, workflow order, expired styling, keyboard tooltip behavior, and the old empty badge failure.
- The same browser regression verifies DataTables number search, descending sort, and pagination with the visible A tag.
- The Monitoring browser regression covers AJAX search, filters, sorting, pagination, timed refresh, navigation, and hover and keyboard tooltip behavior.
- The mocked bulk browser suite passed recommendation, approval, rejection, and group management. The rerun accepted Chrome’s `flow-start` serialization for the existing `flex-start` layout assertion in memory. The bulk test file was left as-is.
- PHP lint, JavaScript syntax checks, all 53 display-format checks, and `git diff --check` passed.
- Existing authenticated production sessions and live bulk mutations were outside this verification. The browser runs used fixture data and did not write to the application database.

No SQL, schema, record, workflow, printing, refresh interval, or sidebar behavior changes were made. The work remains uncommitted, unpushed, and undeployed.
