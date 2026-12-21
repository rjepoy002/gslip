# Approver printing authorization inspection

21 December 2026 · Read-only review of the Approved theme working tree against `21f0599`

## Finding

**Confirmed pre-existing mismatch.** An approver can see and select a slip approved by a colleague without having permission to print it. The list checks visibility, status and Print Once. The print endpoint additionally requires an administrator or a recorded participant on **each** slip. One unauthorized ID stops the entire print request.

**Exact rejection.** In `print_gas_slip.php:116–117`, a false result from `canAccessPrintGasSlip($slip, $userId, $role)` produces “You are not authorized to print this gas slip.” The helper in `includes/print_access.php:7–16` allows only:

- Session role exactly `admin`, or
- The actor's numeric ID equals the creator, persisted `recommended_by` or persisted `approved_by`.

For this message, the lookup and status checks have already passed. All four authorization alternatives failed for at least one submitted ID. Being a current approver is insufficient. The actual user's session and records were not accessed, so the specific offending ID and its history remain unconfirmed. No evidence establishes a business requirement that every approver may print every visible slip.

## Request and data flow

1. **Login and visibility.** `index.php:99–146` verifies credentials, rotates the session token and hydrates the session. `includes/login_session.php:29–136` derives workflow flags separately from the role. The repository schema lists admin and user roles. `approved_slips.php:11–76` checks session fields, evaluates the list policy, group and filter scope, and orders by issue date and internal ID descending.
2. **List policy.** `includes/gas_slip_access.php:14–57,86–91,124–158` requires active-actor visibility and approved/printed status. Recommender mode takes precedence and limits the list to own or personally recommended slips. Approver mode allows qualifying cooperative records using the creator's area mapped to the actor's department, subject to the view guard. Private vehicles require recorded recommendation, approval or the designated private approver under that guard. Other users default to their own records. The private flag alone does not choose the approver branch. Admin print authority does not itself widen the list.
3. **Checkboxes.** `approved_slips.php:58–76,188–198` selects `gs.id AS gs_id` and renders it as the checkbox value. The printed number `gs.gas_slip_id` is display data. The checkbox condition is approved, or printed with Print Once off. The query does not return the three participant IDs needed for the additional print test. `includes/approved_slips_toolbar.php:11–14` initially hides Print Selected for an empty result. Button presence does not prove permission.
4. **Submission.** `assets/js/app-ui.js:135–189` toggles individual boxes, Select All and the count. Select All operates on rendered page checkboxes. `approved_slips.php:565–608` takes checked, enabled boxes in visible rows, warns on zero selections and navigates to `print_gas_slip.php?ids=` with URL-encoded comma-separated IDs. Both layouts use the same inputs. The new disclosure button uses the modal exclusion class and only changes its expanded state.
5. **Authorization.** `print_gas_slip.php:11–118` opens the connection, checks session user ID, token presence and role, reads Print Once, parses the IDs and fetches each by `gs.id`. It rejects missing records and ineligible statuses separately before the participant test. The GET uses joined `u.id AS user_id`. The update endpoint uses `gs.user_id` directly. Those normally agree when the creator exists. Neither participant check uses current area, department, role flags, vehicle ownership, transaction type, validity date or filter values. The endpoint guards check session fields and do not themselves compare the token against the users table. Existing connection bootstrap and maintenance guards still apply.
6. **Error display.** `print_gas_slip.php:26–30` stores the message in the session, redirects to Approved and exits. `approved_slips.php:524–532` supplies the SweetAlert title “Printing Not Allowed”, displays the session message and clears it. This is distinct from the later JSON update error.
7. **Document and confirmation.** After each successful check, `print_gas_slip.php:120–175,360–406` builds the QR image and fuel data, renders `includes/gas_slip_document_template.php` and prepares copies. Advance changes the document presentation. A later denied item prevents delivery of the print page. Lines 439–533 invoke browser printing and request confirmation after printing. Only affirmative confirmation posts the IDs to `update_printed_at.php`.
8. **Status update.** `update_printed_at.php:17–113` checks POST and session fields, normalizes positive unique IDs, locks records, repeats the same authorization test at lines 74–75 and then checks status. First prints set status to printed and preserve an existing timestamp with COALESCE. Allowed reprints make no first-print update. An error rolls back the batch and returns HTTP 403. `includes/system_settings.php:30–33` reads the global print_once setting. The status check uses status, while the list's printed filter uses the printed timestamp.

## Comparison with the pre-theme version

HEAD was `21f0599`. Git comparison showed Approved title, stylesheet and body scope, disclosure markup, mobile labels, purpose wrapping and an expansion listener. The shared bulk header added an Approved icon. Other changes covered CSS, browser fixtures and the previous report. The list SQL, selection values, print handler, toolbar eligibility, print endpoints, document template, access helpers, login/session handling and refresh code were unchanged. Git blame traces the rejection and participant comparisons to `6567014` and the current approver list branch to `e78e2e4`, both before the theme.

Group state is fetched separately. Filters and pagination reload list results. `includes/sync_permissions.php:169–187` refreshes workflow flags, which are not inputs to the print helper. Printing uses full-page GET navigation and a separate confirmation POST. The earlier UI test stopped at the print handoff and could not validate this permission check.

## Reproduction and evidence

Used temporary loopback PHP servers, isolated session files and randomly named disposable MySQL databases seeded from the repository's access fixtures. Copied the real login, list, policy, print and update code. The test configuration targeted only the disposable database and supplied local QR settings. Unrelated sidebar and changelog markup were omitted. Signed in through the real login form with its CSRF token and synthetic passwords. Chrome loaded local assets. No print request was intercepted or authorized by a mock. No live credentials, slips or database settings were used. Temporary test resources were removed.

1. Create synthetic owner 20, recorded recommender 10 and department approvers 30 and 40. Use the same mapped creator area for normal records 201 and 202 and Advance records 204 and 203. Record 30 as approver of 201 and 204, and 40 as approver of 202 and 203.
2. Sign in as 30 and open Approved. Print 201 alone, 202 alone, then Select All. Repeat with the baseline page and the working tree at 375px and 1440px.
3. Compare the actual request IDs to the checked values, inspect the HTTP response and follow the redirect to the alert. Repeat with the second approver and test the update endpoint using only disposable records.

| Authenticated test | Observed result |
| --- | --- |
| Both versions, both widths, 201 alone | Correct ID, HTTP 200 and document template |
| Both versions, both widths, 202 alone | Correct ID, HTTP 302 and exact authorization alert |
| Both versions, both widths, Select All | Identical IDs 205, 204, 203, 202, 201, 109, 108. Entire request denied. Printed 207 was excluded. |
| Approver 30, Advance 204 versus 203 | Own approval allowed, colleague's denied, matching normal behavior |
| Approver 30, batches | 201 + 204 allowed. 201 + 202 denied in either order. |
| Approver 40 | 202 allowed, 201 visible but denied |
| Creator 20 and recorded recommender 10 | 201 listed and allowed for both |
| Unrelated user 21, unrelated recommender 11 and other-department approver 31 | 201 absent and direct request denied |
| Admin 90 without a workflow assignment | 201 absent from personal list but direct print allowed |
| Designated private approver 91 | Private 205 visible but denied. Personally approved private Advance 206 allowed. |
| Historical approver outside current area scope, and dual-role user in recommender mode | Synthetic 210 and 211 respectively absent from list but allowed by recorded approval on direct print |
| Missing login | Print GET redirected to login. Update POST returned 403. |
| Status | Pending 101 and printed 207 with Print Once on failed the separate status gate. With Print Once off, 207 rendered and the reprint update affected zero rows. |
| Update endpoint | Mixed 201 + 202 returned 403 and both remained approved with null timestamps. Unauthorized Advance 203 returned 403. Authorized 201 + 204 updated two disposable rows. A repeat with Print Once on returned 403. |

The browser exercised the actual print GET through authorization and rendering. Confirmation POSTs were tested separately against the real endpoint. No physical printing, actual user's session, live AJAX group data or production status changes were involved.

**Separate legacy observation.** `main.php:190,438–449` builds array-style `ids[]`, while the print GET expects a comma-separated string. This is a separate input-format concern identified by inspection only. It does not account for the reproduced Approved-page authorization alert.

## Recommended correction, pending approval

Keep the current server policy and both endpoint checks. Retrieve the creator, recorded recommender and recorded approver IDs for the already visible rows. Apply the existing shared print helper alongside the current status and Print Once gate before rendering a selectable checkbox. Use the same creator identity semantics as the print GET. Preserve historical visibility and make selection controls unavailable when no printable rows exist. Keep Select All limited to eligible rows and retain atomic rejection of invalid batches.

Do not grant print rights solely from list visibility, assigned area or an approver flag. If broader delegated printing is intended, first obtain an explicit policy decision covering cooperative and private vehicles, historical assignments and both endpoints. Retain the authenticated mixed-batch reproduction as a regression test. No fix was applied.
