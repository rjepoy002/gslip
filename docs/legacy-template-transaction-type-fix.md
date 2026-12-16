# Legacy template transaction type fix

15 December 2026

## Confirmed failure

The saved template row has no transaction type column. The same storage format serves old and newly saved regular templates. In the original loader, `createTemplateRow()` cloned the first grid row and cleared every input, including the hidden `transaction_type[]` initialized to `normal` by Create Gas Slip. It restored vehicle, requester, purpose, route and fuel data without restoring that field.

An isolated Chrome submission through the real PHP endpoint reproduced the failure. A fixture-only response header recorded the array PHP parsed before validation.

| Case | PHP `$_POST['transaction_type']` shown as JSON | Outcome |
|---|---|---|
| Original loader, legacy template | `[""]` | Redirect to Create Gas Slip after rollback |
| Fixed loader, same template | `["normal"]` | Saved without opening Fuel Requests |
| Empty, null and explicitly normal rows | `["normal","normal","normal"]` | Three normal rows saved |
| Explicit advance followed by Add Row | `["advance","normal"]` | Saved in order with quantities 12.05 and 5 |
| Legacy row converted through Fuel Requests | `["advance"]` | Saved actual quantity 9.75 |

The failing field was present with a single empty string. The name and nesting were correct. A missing POST array takes a separate legacy fallback in [save_gas_slip.php](../save_gas_slip.php#L47). With the empty string, the array passed the row-key check and [gasSlipTransactionType()](../includes/gas_slip_fuel_validation.php#L3) threw “Invalid gas slip transaction type.” before insertion. The database default of `normal` cannot repair an exception before SQL executes.

## Flow and changes

1. [templates.js](../assets/js/templates.js#L6) and [save_template.php](../save_template.php#L47) save ordinary templates as a header, ordered rows, routes and fuel. [load_template.php](../load_template.php#L45) scopes the lookup to the current user's active template and returns row fields plus vehicle, route and fuel details. No stored template changes are needed.
2. [template_loader.js](../assets/js/template_loader.js#L101) now prepares every row before replacing the grid. In `createTemplateRow()`, missing, null and empty-string template values become `normal`. Only exact `normal` and `advance` strings pass otherwise. An invalid later row aborts loading without partially replacing the form. Dates, the badge and fuel calculations use the restored type. Advance rows use their supplied claimed date or require the user to enter one. They never inherit the normal tomorrow default.
3. [create_gas_slip.php](../create_gas_slip.php#L351) already initializes manual and added rows as normal. [fuel_requests.js](../assets/js/fuel_requests.js#L91) reads the selected row on every open. Apply writes the checked or unchecked type and quantities to that row. Cancel discards the modal buffer. The unnamed checkbox is temporary UI state. The hidden per-row inputs supply the POST array. [grid.js](../assets/js/grid.js#L38) enforces the claimed-date limit and clears a normal date when switching to advance.
4. The submit handler in [create_gas_slip.php](../create_gas_slip.php#L902) now checks every row's type. After the existing confirmation and duplicate review, `finalizeGasSlipSubmission()` sends FormData with an explicit JSON response preference. The form is locked during saving. A rejection leaves the original form in place and re-enables editing. Each retry clears prior duplicate consent before a fresh duplicate check. A lost response prompts the user to check Pending before retrying.
5. [save_gas_slip.php](../save_gas_slip.php#L163) keeps the existing validated type in the INSERT or authorized draft UPDATE. The opt-in JSON response reports success after commit or an error after rollback. Traditional form clients retain redirects. No changes to type validation, authorization, assignment, fuel calculations, expiration, workflow routing or application schema.

## Verification

Run `php tests/legacy_template.php` with PHP, local MySQL, Node, Chrome and Playwright available. The entry point uses the existing disposable access and advance test database. [advance_withdrawal_cases.php](../tests/advance_withdrawal_cases.php) loads [legacy_template_cases.php](../tests/legacy_template_cases.php) only for this suite. The test copies the production form and endpoints into the isolated HTTP fixture, substitutes test authentication and disables external pushes. [legacy_template_ui.cjs](../tests/legacy_template_ui.cjs) drives Chrome and confirms the PHP-parsed arrays. The PHP test then compares the actual saved types and quantities against the expected sequence.

| Scenario | Result at 1280 and 375 CSS pixels |
|---|---|
| Regular manual creation | Passed |
| Legacy saved template with missing type, no modal interaction | Passed |
| Empty, null and explicit normal template values | Passed |
| Explicit advance response, preserved decimal quantity and historical date accepted | Passed |
| Open, toggle, cancel, reopen and apply advance on a legacy row | Passed |
| Switch advance back to normal and calculate fuel again | Passed |
| Add a normal row to an advance template and submit both | Passed |
| Unsupported later row, boolean, number, array, object, whitespace or wrong case | Rejected before grid replacement |
| Direct POST of empty or unsupported type | HTTP 422 with the original validation message |
| Server rejection of an altered computed quantity, then correction and retry | Entries retained and retry succeeded |
| Database verification | 20 expected rows across both viewports, no unintended inserts |

The existing advance HTTP suite also passed authorization, CSRF, draft, date, notification and rollback checks. Browser regressions passed for template destination codes, manual grid rows and date selection, and Advance Withdrawal calculations and modal behavior. The submission mocks in `tests/advance_withdrawal_ui.cjs` and `tests/request_details_ui.cjs` now observe the final fetch instead of intercepting native form submission.

## Scope and limitations

The full responsive form suite passed at eight narrow and four desktop widths after giving its blank test document a base for the relative save URL. PHP lint, JavaScript syntax checks and Git whitespace checks also passed.

- No stale asset cause was found. Quick selection navigates to a new document and the Create page already versions template, grid and fuel scripts with file modification times. The original failure reproduced in a fresh browser. No cache clearing or versioning change was required.
- The unmodified legacy response came from the fixture database through the actual load endpoint. The installed template schema has no type field and the UI prohibits saving advance templates. Explicit typed, null and empty variants were supplied at the browser response boundary. They used the same production rendering, duplicate checking, validation and database save path. This fix does not introduce advance template authoring.
- The browser tests use synthetic data and automated confirmations. Failed saves retain entries in the current document only. No production transactions, migration or deployment were performed.
