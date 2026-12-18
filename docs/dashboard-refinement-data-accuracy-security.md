# Dashboard refinement, data accuracy and security

18 December 2026 · Review build against adb2b55 · [Original inspection](operational-dashboard-enhancement-inspection.md)

## 1. Executive summary

Total Gas Slips counts authorized approved and printed slips once. Pending and Approved follow their respective lists and remain independent of Total. Recent now comes before analytics. Monthly bars, withdrawal proportions and four period-aware rankings reuse the existing Bootstrap and Chart.js dashboard. The implementation adds no workflow shortcuts.

The inspection recorded 23 approved and 19 printed, totaling 42. At implementation verification the local test database still held 56 records, now **24 approved and 19 printed, totaling 43**. The approved advance count was three instead of two and recommended advance was zero instead of one. The admin Total and annual query both returned 43, comprising 40 normal and three advance. No production or local application transactions were edited to reproduce the older baseline. The feature uses no fixed expected count.

## 2. Inspection findings addressed

- Different status rules formerly changed totals by role. The all-time query now starts from one completed slip row and applies actor restrictions. Route, fuel and assignment multiplicity cannot inflate it.
- The Approved approver pagination query formerly excluded cooperative records for the global private approver even when the table displayed them. Both now use the existing table predicate. This corrects the page count while preserving displayed membership. Pending retains own rejected records where applicable.
- The dashboard now validates the actor and refreshes assignments before reading datasets. Expiry is enforced inside individual as well as bulk writes.
- The allocation label describes the recorded quantities. Catalog units, ranking order, route sequence, monthly printed inclusion and role-specific panel delivery have been corrected.

## 3. Modified files

| Area | Files |
|---|---|
| Page and assets | [dashboard.php](../dashboard.php), [dashboard.js](../assets/js/dashboard.js), [dashboard.css](../assets/css/dashboard.css) |
| [Dashboard modules](../includes/dashboard/) | user.php, counts.php, recent.php, years.php, approved.php, fuel.php, vehicles.php, routes.php, fuel_items.php, drivers.php, cards.php, charts.php, insights.php, new departments.php and notices.php |
| Identity, permissions and navigation | index.php, includes/login_session.php, includes/gas_slip_access.php, includes/sidebar.php, new includes/sidebar_counts.php |
| Destination queries | includes/pending/query.php, approved_slips.php |
| Workflow and modal | includes/gas_slip_workflow.php, recommend_gas_slip.php, approve_gas_slip.php, view_gas_slip_modal.php |
| [Test coverage](../tests/) | dashboard_ui.cjs, new dashboard_cases.php, gas_slip_access.php, authentication_lifecycle.py, authentication_ui.cjs, monitoring_access.php, advance_withdrawal_cases.php, legacy_template_cases.php, bulk_processing_cases.php, approval_separation_cases.php, recommender_pending_visibility_cases.php and recommender_approved_visibility_cases.php |
| Review artifacts | This report and seven refined viewport captures in docs |

## 4. Final dashboard metric definitions

**Completed** means status approved or printed, of either transaction type. A past normal validity date does not erase completed history. **Visible** means the existing active-actor [view predicate](../includes/gas_slip_access.php) including ownership, historical participation, assignment, geography and vehicle routing. Visibility alone never grants a workflow action.

- **Total Gas Slips** is an all-time completed count with the scope below. The caption reads “Approved & Printed”. No single home-area caption implies that a multi-area user is limited to that area.
- **Pending** uses pendingListSql. **Approved** uses approvedListSql. Both drive the table, pagination, sidebar badge and dashboard value. The default Approved destination includes printed records. Saved print state uses printed_at, date bounds use approved_at and search covers number, requester, purpose and routes. A saved filter can change this card. An explicitly selected custom group on a list is local to that URL. The dashboard links open the regular destinations.
- **Recent Gas Slips** takes the ten most recently issued visible completed records, ordered by date_issued then id descending. It limits the authorized records before querying routes. First origin and destinations follow sequence_no then link ID. The all-time feed can differ from a department-limited Total.
- **Monthly Gas Slips** counts completed slips by issuance month. Withdrawal Types uses that same query's count and advance subtotal. Normal equals total minus advance within the two-value enum. Shares use the selected period's total, with zero shares for an empty denominator.
- **Monthly Fuel Allocation** sums Diesel and Unleaded request lines on visible completed slips with matching creator and catalog rows by issuance month. It includes advance, retains fractional liters and uses the original request quantities. Neither approval nor printing proves delivery. Fuel Claimed Date is not used as the reporting date.
- **Department distribution** remains all time, visible completed slips by creator department, splitting ANOD and ASOD by mapped slip area and counting distinct IDs. Missing mappings can leave slips outside the plotted groups.

## 5. Role-specific counting matrix

Personal Pending means own pending, recommended and rejected. Personal Approved means own visible completed slips subject to saved filters. Recommender queue means eligible pending/recommended work plus visible own pending/recommended and own rejected. Recommender Approved covers visible completed slips created or recommended by that user.

| Current actor | Total | Pending destination | Approved destination | Monthly slips and additional panels |
|---|---|---|---|---|
| Regular requester | Own visible completed | Personal | Personal | Own completed, withdrawal mix |
| Primary recommender | Visible completed | Recommender queue | Recommender Approved | Visible completed, mix and insights |
| Active secondary recommender | Same visible scope with delegated access | Same queue with delegation checks | Own or personally recommended | Same panels as primary while assigned |
| Department primary or secondary approver | Visible completed from creators in actor department | Private pending eligible to recommend and cooperative recommended eligible to approve | Approver display rule below | Same department limit, mix, allocation and insights |
| Global private approver with department appointment | Visible completed | Eligible recommended private slips | Approver display rule | Visible completed, mix, allocation, insights and distribution |
| Admin without workflow flags | All visible completed | Personal | Personal | All visible completed and all panels |
| Overlapping assignments | Existing admin or private-approver exemption from the ordinary approver department limit, otherwise retain that limit for approvers | Existing recommender branch first, then approver, then personal | Same branch order | Existing recommender analytics branch uses visible completed, even with approver flag. Panels use the combined grants |
| Monitoring entitlement | Underlying role only | Underlying role | Underlying role | No extra dashboard grant |

The approver display rule requires visible completed slips plus either private ownership with global designation or personal recommendation/approval, or cooperative ownership with the creator's current area mapped to the actor's department. A private flag alone grants no independent approval and does not enable the fuel panel. The distribution panel retains its admin/private gate. Historical participation can survive reassignment. Submitted, expired and actionable records remain different concepts.

## 6. Security changes

The normal config bootstrap still runs Remember Me and maintenance checks before dashboard queries. currentGasSlipActor binds ID and exact token and requires active status. Login and dashboard share assignment resolution via refreshWorkflowSession, without rotating an established session on every page view. Invalid identity clears session identity and redirects to sign-in with a session-expired message. The ranking fragment returns 401 for an expired session or 403 for a missing panel grant. The active admin maintenance exception remains in the existing guard.

The dashboard and ranking response use private no-store headers. The ranking fragment rechecks the actor, roles, year and row policy and renders only insights. Hidden fuel and department datasets are absent from the JSON for unauthorized actors. SQL values use prepared execution, with integer actor IDs in existing policy fragments. Flash text uses script-safe JSON. Shared modal authorization remains independent. No cross-user result cache was added.

## 7. Individual and bulk expiration safeguards

[gasSlipDateEligibleSql](../includes/gas_slip_access.php) checks normal validity against the calendar day at UTC+8, inclusive of today. Advance bypasses this comparison because the field records the declared claim date. The modal reads the same expression. The conditional updates for recommendation, recommender-only final approval and approval require both workflow permission and date eligibility, including bulk calls. A failed update cannot send a success notification. Individual endpoints also verify active identity and token. Bulk revalidation, independent approval, delegation, ownership routing, rejection and claim-date validation remain intact. Expired entries can still appear in existing lists and be skipped at write time.

## 8. Layout changes

The heading and notices precede the three summaries. Desktop then shows Recent, Monthly Analytics, Withdrawal Types, and finally Insights alongside authorized department distribution. Phones retain Total above Pending and Approved. Recent shows five compact cards initially, expanding to ten. Insights precedes distribution. Status remains ahead of the blue Advance tag. Click and Enter use the shared modal. The mobile chart switch, theme redraw, focus styles, 44 px control targets, local expansion, notification polling and idle refresh are retained.

## 9. Analytics and refresh behavior

- The year control sits beside Monthly Analytics. Distinct positive visible issue years are sorted newest first, including years with non-completed records. A four-digit value must match an authorized year. Missing or invalid values fall back to the newest. One year is static and none hides the control. Empty completed activity, no accessible years and retrieval errors have distinct messages without revealing anyone else's records.
- Full Year defaults to January–December. Three and six months end at the current Manila month for this year or December for a historical year, clamped at January. Elapsed zeros remain. Future months are unreported and the current month is labeled in progress and drawn lighter. The range and numerical mix update locally. Monthly bars use index tooltips and accessible value labels.
- Period changes reuse the two annual chart datasets. Authorized insights need a fresh ranking because slicing a yearly top ten loses other period leaders. One cancellable fragment request refreshes all four rankings for the selected range. Explicit All Time avoids that request on subsequent period changes. The URL retains period and ranking mode on refresh. Year submission starts a fresh annual view. Chart choice and ranking tab retain the existing browser storage/history behavior.
- Vehicles use Diesel and Unleaded allocation in liters. Fuel ranks by request-line count, with each item quantity in its own unit. Routes count distinct slips per route. Requesters count distinct slips grouped by requested_by, including slips without fuel. All use visible completed records, retain existing creator joins as applicable, and use deterministic tie sorting. Five rows expand to ten. No new framework, action button or status tile was introduced.

## 10. Performance measurements

| Measurement | Before | Refined |
|---|---:|---:|
| Authenticated admin document connections | 10 | 1 |
| SELECT statements on that request | 35 | 25 |
| Median local HTTP document response | 138.89 ms | 52.43 ms |
| Median local data modules on a shared read-only connection | 36.62 ms | 28.76 ms |
| Recent module within that benchmark | 7.96 ms | 3.32 ms |

The first three rows use the same temporary PHP HTTP server and disposable authentication database, an admin with three synthetic completed slips and no Remember Me cookie, and the original dashboard files archived from adb2b55 versus the working tree. One warm-up and eleven timed requests per version, with refined measured first. A separate instrumented request counted connection creations and summed MariaDB session Com_select. It excluded browser assets, polling and modal calls. The earlier inspection's 33-read estimate assumed an admin without creation rights. This admin could create and had two profile dropdown queries. Other roles, remember restoration and maintenance can change these totals.

The last two rows use eleven PHP CLI module runs per version, a shared read-only connection, the local 56-slip dataset, admin scope and issuance year 2026. These numbers exclude authentication, navigation and HTML. The rankings now have different period semantics. Both benchmarks are small local observations. They do not establish production latency or throughput.

The dashboard reuses the guarded connection, removes supplier retrieval and duplicate SweetAlert2, computes only visible department plots, combines sidebar badge counts, aggregates withdrawal types in the monthly read and uses bound half-open issuance ranges. The application-wide remember bootstrap can still open an extra connection when a persistent cookie is present.

**Future index evaluation.** Compare representative query plans for fuel_requests(gas_slip_id, fuel_item_id), gas_slips(status, date_issued, id), creator/status lookup and department/area mappings before any migration. No application schema or index change was made.

## 11. Regression testing results

| Test | Result and coverage |
|---|---|
| PHP lint, Node syntax, git diff --check | Passed for 36 changed/new PHP files, dashboard JS and both changed browser test scripts. No whitespace errors. |
| php tests/gas_slip_access.php | 218 passing checks in the standalone run. Shared coverage reran through the suites below. Disposable SQL and real HTTP controllers covered roles, assignment overlap, history, delegation expiry, cross-department denial, Monitoring separation, badge/list semantics, saved filters, route sequence and duplication, units, missing fuel lines, annual scope, January clamp, earlier years and typed withdrawals. |
| php tests/bulk_processing.php | 355 passing checks including the shared suite. Individual recommendation, approval and recommender-only final approval exercised yesterday, today and tomorrow. Locked bulk writes skipped expired normals and accepted past advance dates. Private/cooperative routing, self-approval denial and rejection passed. |
| php tests/legacy_template.php | 257 passing checks including Advance Withdrawal and shared suites, actual endpoint processing, claim dates, historical quantities, print templates and browser submissions at 1280 and 375 px. |
| php tests/monitoring_access.php | 119 checks passed in a disposable copy. Navigation, foreign completed read-only access, revocation and operational separation passed. The fixture now copies the sidebar helper and selects the latest foreign record to match first-page ordering. |
| tests/authentication_lifecycle.py with Chrome | 145 lifecycle and 72 actual browser checks passed. Isolated login, persistent-cookie restoration, expired/inactive identity, stale flags, direct ranking authorization, maintenance and admin bypass, populated personal dashboard, all-time totals across period changes, admin HTTP ranking fragments and PHP warning/fatal log scan. |
| node tests/dashboard_ui.cjs | All seven widths passed with production templates and synthetic data. Checked overflow, summary separation, control fit, chart switching, menu/Escape, long labels, dark mode, repeated initialization, chart counts, periods and percentages, mobile expansion, modal requests, reload state, year selection and fallback, empty/error states and console. |
| Other browser regressions | mobile_gas_slip_lists.cjs, advance_withdrawal_tags_ui.cjs and approved_filters.cjs passed for responsive lists, group states, tag navigation/history, refresh, print/date/search filters and session behavior. |

Counts overlap because the PHP entry points reuse the base harness. They should not be added. The tests use disposable database fixtures, session sandboxes or read-only queries. Test setup consolidated token, catalog-unit and route-sequence fields in the common synthetic schema. Legacy dated endpoint files absent from this checkout are skipped. Current endpoints were exercised.

## 12. Before and after

| Before | Refined |
|---|---|
| Total varied by status and role | Approved and printed only, once per qualifying slip |
| Badges diverged from default tables | Shared predicates with saved Approved filters |
| Expired individual submissions relied on disabled buttons | Conditional write guard shared with bulk and modal |
| Recent followed multiple charts | Recent directly below summary with sequence-correct routes |
| Annual line and consumption claims | Issue-month bars, fuel allocation, actual range and proportional withdrawal breakdown |
| Lifetime and annual rankings mixed, Drivers sorted by quantity | Consistent period or explicit All Time, Requesters by distinct slip count |
| Separate module connections and five badge reads | Shared connection and one badge query |

## 13. Remaining limitations

Requested quantities are not verified dispensing or fuel use. Names and current catalog units can change historically. Matching requester text may combine distinct people. Active assignments, current area mappings and saved filters influence the visible populations. The chart and the selected rankings can change between page load and a later fragment request as records change. Selecting another year reloads the page. No production load test or database tuning was performed.

## 14. Unverified behavior and release status

The seven-width captures use desktop Chrome viewport resizing, a simplified sidebar and simulated modal responses. Authentication tests used real sign-in and dashboard PHP with isolated accounts. They do not represent every role on physical mobile devices. Physical orientation sensors, mobile Safari, assistive technology, production concurrency and live delivery/printing hardware were not verified. No deploy, Git commit or push was performed.

## 15. Screenshots

Full-page synthetic captures at [320 px](refined-320.jpg), [375 px](refined-375.jpg), [390 px dark](refined-390.jpg), [430 px](refined-430.jpg), [768 px](refined-768.jpg), [1024 px](refined-1024.jpg) and [1440 px](refined-1440.jpg). Example counts and dates are independent layout fixtures. Compare the [previous phone view](dashboard-320.jpg) and [previous desktop view](dashboard-1440.jpg).
