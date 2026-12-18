# Responsive dashboard modernization

## Before and after

The dashboard used PHP includes for all database reads, the shared sidebar for status counts, Bootstrap and Bootstrap Icons, and local Chart.js 2.9.3. Several chart options targeted a newer Chart.js API. Tall solid-color cards, separate top-ten sections, fixed-height plots and a wide recent table made small screens difficult to scan.

| Area | Previous layout | Current layout |
| --- | --- | --- |
| Header | Heading with a long description | Short subtitle, native year selector, space for the mobile menu |
| Summary | Large colored panels | Three neutral cards with blue, amber and green icons |
| Analytics | Separate 350px charts | Responsive monthly plots, switchable on mobile |
| Usage | Four separate rankings | One tabbed list with five entries initially and up to ten on request |
| Recent | Desktop table on every screen | Ten-row desktop table or five mobile cards with Show More |

## Files and behavior

- `dashboard.php` validates the year, loads role-appropriate datasets, handles query exceptions by module and versions page assets. The assignment notices, session guard, maintenance bootstrap, shared details modal and idle refresh remain in place.
- `includes/dashboard/approved.php`, `fuel.php`, `fuel_items.php` and `drivers.php` bind the validated issuance year with mysqli prepared execution. The selection travels in the URL.
- `includes/dashboard/cards.php` retains the original total and sidebar status calculations. Pending includes Recommended only for personal users. Pending and Approved link to their lists. No matching all-records list exists for Total. An authorized Drafts link retains the draft count.
- `includes/dashboard/charts.php` handles chart visibility, empty and failure messages, and a single recent table. At widths below 992px its rows become cards with a compact issued date, plate when present, requester, purpose and chevron. The shared status and blue Advance tags remain in that order. The existing detail handler opens rows by click or Enter.
- `includes/dashboard/insights.php` formats existing ranking results in query order, including vehicle liters, fuel request counts and liters, and route and driver slip counts. Expansion uses the actual result count and resets on tab changes.
- `assets/css/dashboard.css` provides light and dark styles. Desktop has three equal summary columns and side-by-side monthly charts when authorized. Below 992px Total spans both columns above Pending and Approved. The page reuses the existing menu and leaves other list layouts unchanged.
- `assets/js/dashboard.js` initializes each dashboard once. Chart.js handles container resizing. Hidden monthly plots are initialized or resized when revealed, at breakpoint changes and on page return. Theme changes destroy old instances before redrawing. The monthly selection uses session storage and ranking selection uses the current history entry. Tab changes use local data without requests.
- `tests/dashboard_ui.cjs` adds browser coverage. `tests/gas_slip_access.php` extends the disposable database suite.

## Dynamic year selector

`includes/dashboard/years.php` retrieves distinct positive years from `gas_slips.date_issued` in descending order using the shared `gasSlipPermissionSql('view', $userId)` predicate. The dashboard queries the list on each page request, including automatic refresh. A newly visible year appears on the next render. An explicitly selected year stays selected while it remains authorized.

The server accepts a four-digit URL value only when it occurs in the authorized list. Missing, malformed, unavailable and unauthorized values fall back to the latest visible year. All visible slip statuses contribute to year availability. A year with only pending slips can therefore show an empty approval chart.

| Visible years | Header and analytics |
| --- | --- |
| Two or more | Calendar dropdown with newest year first |
| One | Calendar icon and year label without an arrow |
| None | No year control. Annual queries are skipped and Monthly Analytics displays an empty state. |
| Lookup failure | No year control. Analytics reports a retrieval failure. |

The chart and ranking handlers initialize independently of the optional year form. The year selection leaves summary counts, all-time data and recent rows unchanged.

## Data integrity and access

Only queries previously restricted to the current year use the selector. Monthly approvals retain the original role-specific printed status and department, area or creator rules. Fuel remains Diesel and Unleaded in liters. Fuel items and Drivers are annual. Vehicles, Routes and department distribution retain their original unrestricted date ranges. Summary totals and the ten most recent accessible approved or printed slips ignore the selector. The previous department title showed a year even though its query had no year restriction. That label was removed.

The existing approver/admin condition controls the fuel plot. Private approvers and admins retain department distribution. Admins, approvers and recommenders retain rankings. Role-specific queries and the shared view permission predicate continue to determine accessible records. There are no new workflow buttons, expiry calculations, schema changes or data writes.

Dashboard data is server-rendered. Skeletons appear during year submission and chart initialization. No extra initial fetch or artificial loading delay was introduced. Empty results and failed dashboard queries have separate messages. Authentication, database connection and shared sidebar errors remain under the application's existing handling.

## Verification

The dynamic selector tests in `tests/gas_slip_access.php` passed for five user profiles, sparse years, strict selection, fallback, single and empty lists, and a new issuance year within the disposable test transaction. The wider suite exited successfully with three existing copy warnings for absent legacy fixtures (`approve_gas_slip_08272026.php`, `approve_gas_slip_09022026.php`, `reject_gas_slip_07132026.php`). The Chrome suite checked all three selector layouts at 320 and 1440px and the multiple-year dashboard at all seven widths. It detected no JavaScript errors or PHP warnings in the rendered fixtures.

| Check | Result |
| --- | --- |
| PHP syntax, JavaScript syntax and Git whitespace | Passed |
| `php tests/gas_slip_access.php` | Passed. Disposable cases covered creator, recommender, department approver, private approver and administrator access to cooperative and private slips, a historical February record with 12.75 L, current totals, annual rankings and all-time vehicle usage. |
| `node tests/dashboard_ui.cjs` | Passed in Chrome at 320, 375, 390, 430, 768, 1024 and 1440px. Checked overflow, breakpoint changes, repeated tab switches, expansion, long names, menu interaction, year submission, refresh, role-dependent visibility, dark mode, empty and failure states, duplicate script execution, chart instance counts and console errors. One card click produced one metadata and one body request. |
| `node tests/advance_withdrawal_tags_ui.cjs` | Passed for status order, navigation, refresh, expiration styling and tooltip behavior. |
| `node tests/mobile_gas_slip_lists.cjs` | Passed for Pending, Recommended and Approved layouts, group changes, empty states and refresh. |
| Authentication lifecycle | 127 checks passed with the real sidebar in the isolated HTTP sandbox, including dashboard restoration and the PHP warning and fatal error check. The repository lacks index_09042026.php. The run omitted its obsolete copy step and the sidebar stub in memory. The authentication test file was left unchanged. |

## Limitations

The browser suite uses production templates with synthetic results and simulated detail responses. Database and authorization tests run separately in a disposable schema. Comparisons use fixture expectations and the original SQL predicates, without a live production snapshot. Resizing and theme checks used desktop Chrome. Physical device rotation and mobile browser-specific behavior remain unverified. Prepared execution uses PHP 8.2's mysqli execute_query, matching the local XAMPP runtime.
