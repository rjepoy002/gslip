# Approved print selection authorization alignment

## Cause and correction

The Approved list can include departmental or private-vehicle history beyond the user's own transactions. Previously the page offered checkboxes based only on status and Print Once. Selecting a colleague's record could therefore cause the print endpoint to reject the entire batch. The [inspection](approver-printing-authorization-inspection.md) reproduced this before and after the theme enhancement.

The page now builds a set of printable internal IDs from the current page of visible records. It checks approved status, or printed status when reprinting is permitted, then calls the existing canAccessPrintGasSlip() helper. Creator identity uses the joined users.id value just as the print endpoint does. The helper still decides access for administrators, creators, recorded recommenders and recorded approvers.

## Files changed in this pass

- **approved_slips.php** adds the creator left join and participant IDs to the existing page query. The same page result supplies the eligibility set and rendered rows. Select All and the count render only for a nonempty set. Empty checkbox cells preserve desktop alignment. The print listener tolerates an absent button.
- **includes/approved_slips_toolbar.php** renders Print Selected only when that set contains an ID. It remains available with zero selections and retains the selection-required warning. Filters remain accessible.
- **tests/mobile_gas_slip_lists.cjs** covers mixed permissions, a nonempty view-only page, pagination and refresh using the page's eligibility code.
- **tests/bulk_processing_ui.cjs** supplies eligible IDs to the isolated toolbar fixture.
- **docs/approved-print-selection-authorization-alignment.md** records this work. Earlier uncommitted theme and inspection changes remain separate from this pass.

The visibility predicate, counts, detail links, grouping, ordering and pagination are unchanged. No CSS, authorization helper, print endpoint, document template, update endpoint, schema or production data was changed. The original controls still count and submit checked internal IDs in the same format. Both server endpoints independently enforce their existing checks.

## Authenticated verification

Used temporary PHP files, local sessions and an isolated MySQL database. Synthetic users signed in through the real login form with CSRF validation. The print GET reached the actual authorization checks, QR generation and document renderer. Print requests were not intercepted. No physical print was requested. The test resources were removed.

| Scenario | Verified outcome |
| --- | --- |
| Approver at 1440px and 375px | Eight records visible, five selectable, none preselected. Print Selected displayed the existing warning with nothing checked. Select All submitted only 205, 204, 201, 109 and 108. HTTP 200 returned five document templates on both layouts. |
| View-only filter | Filtering to a colleague's approved record retained the row and removed Print Selected, Select All and the count. Clearing the filter restored all three controls on both layouts. |
| Participant permissions | Creator 20 and recorded recommender 10 retained selection and print access. Approvers 30 and 40 could print their own approvals. Another approver's records remained visible without a checkbox where no other grant applied. |
| Private vehicles and admin | Designated private approver 91 could view 205 without printing it and could print personally approved 206. Admin 90 retained direct printing of 201 without gaining it in the personal list. |
| Normal and Advance | Approver 30 could print normal 201 and Advance 204. Direct requests for colleague-approved 202 and 203 were denied. |
| Print Once | Printed 207 had no checkbox and was rejected when enabled. With reprinting allowed in the fixture, it became selectable and rendered successfully. |
| Server enforcement | Manually submitted mixed 201 and 202 failed at the print endpoint. The update endpoint returned 403 for the mixed batch, unauthorized Advance 203 and restricted reprint 207. Records 201–206 remained approved with null print timestamps. |

## Other checks and limits

PHP lint passed for both changed PHP files. The bulk processing suite passed 355 checks. Browser tests passed all 11 list scenarios plus the filter and bulk toolbar suites. They covered mobile, tablet and desktop widths from 320 to 1280px, group navigation, AJAX state, pagination, refresh, selection and details. No PHP warnings were logged in the authenticated fixture. Git whitespace checks passed with Windows line-ending notices.

Group and refresh browser tests used synthetic API responses. The authenticated print fixture omitted unrelated sidebar and changelog markup. Physical devices, live account data, printer output and a successful production status update were outside scope. The existing server checks can still reject a request if permissions or status change after rendering.
