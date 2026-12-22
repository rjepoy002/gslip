# Reports unified theme

## Summary

Reports now uses the shared full-width shell, Dashboard heading and section icons, Approved queue colors and Bootstrap controls. The title and existing subtitle align beside the mobile menu. The parameter panel uses one row where space permits, two columns at intermediate widths and stacked controls on phones. Preview shows a Bootstrap spinner and blocks repeat submission during navigation. Returning through browser history restores the button.

The initial state says "No report generated". Each generated report has its own title and outlined CSV export link. Empty results retain their report-specific messages without column headers. Invalid report types, missing dates and database exceptions have separate feedback. Wide tables scroll within the results area. Screen-specific table styles preserve centered headings, data alignment and Advance Withdrawal indicators.

## Files

- `reports.php` provides the header, parameters, report titles, result wrapper, feedback and submission guard. It reuses the existing Flatpickr configuration, Bootstrap Icons, Font Awesome, SweetAlert and Dashboard stylesheet.
- `assets/css/reports.css` is the new scoped stylesheet for controls, date picker, buttons, previews and responsive layouts.
- `assets/css/style.css` adds the Reports body to the existing light and dark palette selectors. The Monitoring selectors were already in the working tree.
- `reports/report_fuel_utilization.php`, `reports/report_route_utilization.php` and `reports/report_vehicle_consumption.php` move the existing row-count condition around the table and use the shared slip-empty presentation. Gas Slip Transactions already used that component.

## Workflow integrity

The initial PHP blocks in the page and all four templates matched HEAD, including the session guard, date defaults, SQL, parameter binding and result retrieval. The picker configuration was unchanged. The same four GET values select the same fixed includes. The export link uses the submitted query and escapes it for HTML. Export handlers were untouched.

Gas Slip Transactions retains its date and department rules. Only this report honors Include All Departments for departments 4 and 5. The three utilization reports still use approved slips and their existing department restrictions, with the existing administrator and private approver exemptions. Vehicle fuel and route fuel still use Diesel and Unleaded. Route utilization retains the last-route restriction and accumulated-distance calculation. Fuel item totals retain their quantity precision. No area rules, calculations, database structures or write operations were added.

## Verification

Read-only local PHP renders compared the pre-edit and final pages. Each type was tested with a 2026 administrator range, a department 1 user, a department 4 user with view_all, and an administrator range starting December 1. Populated table HTML was compared after normalizing whitespace between tags. CSV response bodies were compared byte for byte by hash.

| Report | Populated tables matched | Empty results retained | CSV matches |
| --- | ---: | ---: | ---: |
| Gas Slip Transactions | 4 | 0 | 4 |
| Vehicle Fuel Consumption | 3 | 1 | 4 |
| Route Utilization | 3 | 1 | 4 |
| Fuel Item Utilization | 3 | 1 | 4 |

- Chrome exercised all previews at 320, 390, 768, 1024 and 1440 pixels in both themes. No horizontal page overflow or uncaught browser errors occurred in the final run. Measured page padding was 12, 16 and 24 pixels across the three size bands. Desktop and mobile screenshots were reviewed.
- Verified the initial state, required report selection, default dates, start-date constraint on the end picker, checkbox visibility and retention, duplicate submit prevention, CSV query parameters, all four no-result states, missing dates and unsupported report types.
- Local anonymous HTTP requests redirected Reports to login and returned Unauthorized for export. PHP lint passed for the page and four templates. Git diff review confirmed the scope of the tracked edits. The new stylesheet is untracked and must accompany the page.
- The pre-existing Monitoring changes and Route Builder inspection document remain separate. Nothing was staged, committed or pushed.

## Limits

Tests used local session fixtures and Chrome with background notification requests stubbed. The iPhone user-agent check confirmed native date inputs in Chrome. Physical devices and Safari were not tested. Private approver behavior was verified by source comparison. A real database outage was not induced. There is no dedicated print control or print endpoint in this module. Browser print output was not compared.
