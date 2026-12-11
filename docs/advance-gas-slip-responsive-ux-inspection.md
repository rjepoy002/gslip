# GSLIP Advance Gas Slip and responsive UX inspection

## 1. Executive summary

Add a separate **Advance Gas Slip** page for fuel already withdrawn. Reuse catalog data, destination selection, transaction persistence and approval policies. Give Advance its own responsive presentation, an authorized manual-quantity policy and a persistent type that reaches edit, lists, reports, print and verification.

The active normal save handler trusts submitted quantities after a limited check. The normal browser intentionally permits manual amounts for containers and other items, so server enforcement requires a formula parity baseline. The draft edit page filters by ownership and status, but save does not establish an owned draft before replacing dependent rows. Address that boundary before sharing edit persistence. The existing grid and dialogs also show measurable phone-width overflow.

## 2. Application architecture and evidence

GSLIP uses server-rendered PHP, mysqli and MySQL/MariaDB, session-backed identity, local Bootstrap, Font Awesome, SweetAlert2, vanilla creation scripts, shared styles and dark mode. jQuery, DataTables and Chart.js are available elsewhere. Routes uses Leaflet 1.9.4. Composer declares Endroid QR Code, Minishlink Web Push and a Guzzle adapter. The active sidebar opens the multirow create page. An older entry remains linked from [main.php](../main.php#L125) and [main.php](../main.php#L451). Audit [add_slip.php](../add_slip.php#L37) and [actions/store_gas_slip.php](../actions/store_gas_slip.php#L6) before rollout. Both implement older form/storage contracts, and no PHP caller of the latter was found in the search.

Evidence comes from source, tracked SQL and migrations, pure tests and isolated Chromium measurements. No application server, production data, database connection, login, live map service or write endpoint was used. The SQL dump predates runtime columns and tables. Deployed types, constraints, indexes, SQL mode and migration history remain unverified. [Create assets](../create_gas_slip.php#L65) · [Creation scripts](../create_gas_slip.php#L663) · [Mobile CSS](../includes/sidebar.php#L259) · [Mobile JS](../includes/sidebar.php#L702) · [Map assets](../routes.php#L1076) · [Composer](../composer.json)

## 3. Relevant files and functions

| Area | Active entry points |
| --- | --- |
| Sidebar and permissions | Menu checks database-backed canUserCreateGasSlip(). Permission sync loads role/assignment information, and sidebar badges use separate scopes. The creation page loads session auth and recommender options. [Menu](../includes/sidebar.php#L315) · [Eligibility](../includes/recommender_assignment.php#L138) · [Permission sync](../includes/sync_permissions.php#L73) · [Page](../create_gas_slip.php#L1) |
| Grid and fields | gasSlipForm serializes parallel arrays. Validity is a date input, Purpose and Requested By are single-line inputs. Add Row clones the first row, clears fields/counters and calls setValidityPlusOne() and renumberRows(). A delegated remove handler preserves the first row. Grid JS adds keyboard and apply-below behavior. [Form](../create_gas_slip.php#L97) · [Fields](../create_gas_slip.php#L203) · [Add/remove](../create_gas_slip.php#L1185) · [Keyboard](../assets/js/grid.js#L8) |
| Catalog and vehicle | Catalog queries return fuel items, route origins and vehicles. filterVehicleTable() searches and paginates; the selection handler stores vehicle ID, category, efficiency and idling data. [Catalog](../includes/gas_slip_data.php#L18) · [Vehicle modal](../create_gas_slip.php#L349) · [Filter](../assets/js/vehicles.js#L76) · [Selection](../assets/js/vehicles.js#L234) |
| Destinations | One shared modal targets the active row. applyRouteRules(), loadDestinationsForOrigin(), updateSelectedDestinationsTable() and syncDestinationData() handle origin/category restrictions, selection/order, route codes, distance summary and JSON. get_destinations.php supplies route records; fetch_saved_routes.php is a separate saved-route reader. [Modal](../create_gas_slip.php#L453) · [Rules](../assets/js/destinations.js#L174) · [Loading](../assets/js/destinations.js#L459) · [Distance](../assets/js/destinations.js#L1012) · [Serialization](../assets/js/destinations.js#L1299) · [Catalog endpoint](../get_destinations.php#L57) · [Saved routes](../fetch_saved_routes.php#L1) |
| Map and trip type | Create selects saved routes. Routes administration authors them using Leaflet, OpenStreetMap tiles, OSRM through getRoadRoute(), and Nominatim through searchRouteLocation(). finalizeRoute() builds outgoing legs and a return leg for round trips, then serializes trip type, distances and fuel metadata. Trip changes invalidate results. routes.php validates the trip type and payload and persists it. [Route modal](../includes/add_routes_modal.php#L5) · [Tiles](../assets/js/route-planner.js#L63) · [OSRM](../assets/js/route-planner.js#L681) · [Finalize](../assets/js/route-planner.js#L974) · [Trip logic](../assets/js/route-planner.js#L1052) · [Search](../assets/js/route-planner.js#L1999) · [Server checks](../routes.php#L167) · [Migration](../migrations/20261105_add_route_trip_type.sql#L4) |
| Fuel | The Bootstrap modal uses activeFuelRow, loadFuelRows(), addFuelRow() and Apply. It maintains multiple item/quantity/container entries as row JSON. [Modal](../create_gas_slip.php#L594) · [Fuel JS](../assets/js/fuel_requests.js#L203) · [Apply](../assets/js/fuel_requests.js#L503) |
| Submission | Client validates rows, resolves the assigned recommender, checks possible duplicates and submits after review. Server repeats duplicate detection unless override is supplied. [Submit handler](../create_gas_slip.php#L742) · [Duplicate UI](../create_gas_slip.php#L827) · [Assignment prompt](../create_gas_slip.php#L929) · [Validation](../create_gas_slip.php#L985) · [Duplicate endpoint](../check_duplicate_gas_slips.php#L1) · [Match helper](../includes/duplicate_gas_slips.php#L40) |
| Edit and templates | Edit loads an owned draft, ordered saved routes and fuel, then includes the create view. Eligible owner withdrawal returns a slip to draft. Template hydration can replace fuel JSON. [Draft lookup](../edit_gas_slip.php#L33) · [Hydration](../edit_gas_slip.php#L83) · [View reuse](../edit_gas_slip.php#L172) · [Withdraw](../withdraw_gas_slip.php#L18) · [Template hydration](../assets/js/template_loader.js#L257) |

## 4. Data flow

1. Create loads catalog and assignment options, renders the grid and shared dialogs, then submits validity, purpose, requester, vehicle ID and row-owned destination/fuel JSON. Client errors highlight incomplete rows and use SweetAlert2.
2. save_gas_slip.php gets actor and area from session, opens a batch transaction, locks the recommender department, checks assignment and may update the user's selection. It skips placeholder rows and extracts route IDs and fuel entries. It inserts each gas_slips row as pending and generates its public number from year, creator and insert ID. Internal ID links ordered gas_slip_routes and fuel_requests. Edit moves the row to pending and replaces routes, fuel and pending notifications. [Transaction and assignment](../save_gas_slip.php#L25) · [Parsing](../save_gas_slip.php#L105) · [Edit](../save_gas_slip.php#L235) · [Numbering](../save_gas_slip.php#L300) · [Children](../save_gas_slip.php#L359)
3. notifyGasSlipCreated() resolves workflow recipients. Commit redirects to Pending. On caught failure the batch rolls back, sets a session error and redirects to Create without evident form rehydration. Recommendation, approval and rejection use the policies in section 12. [Recipients](../includes/notifications.php#L271) · [Commit and error path](../save_gas_slip.php#L399)
4. Approved/printed records feed monitoring and reports. Monitoring uses separate entitlement, scoped counts/list/detail and shared CSV helpers. Operational details use their own view authorization and formatting. [Monitoring permissions](../includes/monitoring_access.php#L22) · [List/count](../includes/monitoring.php#L127) · [Details](../includes/monitoring.php#L174) · [Operational details](../view_gas_slip_modal.php#L54) · [Reports](../includes/gas_slip_report.php#L5)
5. Print checks access and Print Once, loads fuel and signatures, and renders the shared document with a verification QR. After print confirmation, the status endpoint rechecks access and eligibility and marks the slip printed. [Print checks and QR](../print_gas_slip.php#L108) · [Document](../includes/gas_slip_document_template.php#L1) · [Print confirmation](../print_gas_slip.php#L452) · [Status update](../update_printed_at.php#L44) · [Verification](../verify_gas_slip.php#L1)

## 5. Computed and manual fuel

Normal non-container Diesel/Unleaded are calculated in the item change handler and recomputeFuelRequestsForRow(). Fixed Fuel takes route allocation. Two-wheel non-fixed takes allocation plus 0.6 L per additional stop. Four-wheel rounds estimated km divided by km/L up to a whole liter. Trucks round up travel fuel plus six hours of idling fuel. Calculated quantities are presented to two decimals. Two-wheel Diesel is restricted. Containers and other fuel items have existing manual behavior. [Recompute](../assets/js/fuel_requests.js#L11) · [Container/item changes and formula](../assets/js/fuel_requests.js#L329)

| Quantity write path | Advance behavior |
| --- | --- |
| Readonly initial input, item selection, container toggle and edit hydration change editability or write values. [Fuel modal JS](../assets/js/fuel_requests.js#L257) | Render editable decimal amount. Preserve it through container toggles and revalidate if the user deliberately replaces the item. |
| Destination Apply and initialization can call recompute, overwrite amount, and remove two-wheel Diesel. [Apply](../assets/js/destinations.js#L1375) · [Initialization](../assets/js/destinations.js#L1469) | Update route and distance data independently. Preserve amounts across changes to routes, stops, distance, allocation, efficiency or idling. Flag incompatibilities and block submission until cleared. |
| Vehicle selection clears fuel JSON and may reset destinations on category change. [Vehicle selection](../assets/js/vehicles.js#L234) | Preserve fuel entries and amounts. Surface incompatible fuel/destinations on that row. |
| Template loader replaces fuel data and edit hydration loads stored quantities. [Template](../assets/js/template_loader.js#L257) · [Edit](../edit_gas_slip.php#L133) | Hydrate Advance as decimal strings and keep subsequent recalculation away from them. Defer reuse of template quantities pending a decision. |
| Apply allows distinct fuel items and silently skips some empty/duplicate entries. [Apply](../assets/js/fuel_requests.js#L503) | Validate every entry independently, report missing/duplicate items and retain the current one-entry-per-item rule pending approval. |

Save checks for item ID, qty and comparison above zero, then casts to float and binds as double. It has no quantity equality check, canonical decimal parsing, explicit scale or business maximum, or fuel/item compatibility validation in that path. Use positive plain decimal input (decimal keyboard on mobile), validate format, scale and range exactly on both sides, reject zero/negative/over-limit amounts, and verify active vehicle/item, route scope, category compatibility, container enum and unique item IDs. Suggest two decimals to align with current reporting, subject to business approval. [Backend parsing](../save_gas_slip.php#L147) · [Bind](../save_gas_slip.php#L377) · [Report precision](../reports/report_fuel_utilization.php#L12)

For normal computed fuel, derive expected quantity from trusted route/vehicle data and enforce parity with the current browser rules, including fixed allocations, rounding and manual exceptions. Handle stale catalog data explicitly. Do not infer type from a client flag or enable Advance by editing normal readonly controls. Keep current normal presentation and formula behavior.

## 6. Recommended Advance architecture

| Option | Assessment |
| --- | --- |
| A. Mode in existing creation view | Maximum initial reuse. The DOM-indexed grid and shared global row pointers would couple Advance cards to normal behavior. Normal layout regression risk is higher. |
| B. Separate Advance entry and UI using shared services | Recommended. Reuse catalog, compatible Bootstrap modal internals, validation primitives, transaction writes and workflow. Scope responsive rendering and Purpose to Advance. Introduce tested adapters where current component assumptions require them. |
| C. Duplicate page/save or extend legacy route | Fast prototype with high maintenance cost. Copies assignment, duplicates, notifications and persistence, or inherits legacy form contracts. |

Use a dedicated server-authorized Advance submit route and an immutable persisted type. On edit, derive type from the locked owned draft. Advance desktop and mobile should share one row model, stable row keys and one submission payload. Keep the existing inputs and actions without adding business input fields. Treat shared edit integrity and normal server enforcement as explicit reviewed work.

## 7. Desktop UX

Retain the grouped table, existing colors and dark mode. Give Purpose and Vehicle flexible width and Validity/Requested By readable minimum widths. Keep row number and remove compact, align input and button baselines and wrap long vehicle text. Show destination count and distance and per-item fuel amounts. Keep Add Row and Submit aligned outside the scrolling table and visible with many rows. Retain searchable/paginated vehicle selection with plate, brand and model prominent. Provide a visible date affordance, consistent tab order, Enter/Space modal triggers, visible focus, named removal, and row-level validation that moves focus to the first error. [Grid](../create_gas_slip.php#L170) · [Footer](../create_gas_slip.php#L308) · [Grid styling](../assets/css/style.css#L530)

```text
Sidebar               Advance Gas Slip
  Create Gas Slip     #  Validity  Purpose    Requested By  Vehicle     Stops       Fuel       Remove
> Advance Gas Slip    1  [Date]    [Edit ...] [Name]        [Plate...]  [2 · 24km]  [12.50 L]  [×]
                      2  [Date]    [Enter...] [Name]        [Select]    [Select]    [Enter]    [×]
                      [Add Row]                                               [Submit Gas Slip]
```

## 8. Mobile UX and measured viewport checks

Method. Installed headless Chromium, 800 px viewport height, three synthetic rows from current create markup, PHP removed, actual Bootstrap/style/mobile CSS in production order, and each dialog displayed individually. Measurements are CSS pixels. The fixture omitted the rendered sidebar, populated catalogs/fuel rows, and mobile keyboard. Desktop fit is optimistic for populated sessions with the sidebar open.

| Viewport | Visible panel / scroll content | Grid width | Vehicle / Destination / Fuel horizontal body overflow | Verified result |
| --- | ---: | ---: | ---: | --- |
| 320 | 259 / 725 | 713 | 385 / 369 / 385 | Submit offscreen within panel, all dialogs overflow |
| 375 | 314 / 725 | 713 | 330 / 314 / 330 | Same |
| 390 | 329 / 725 | 713 | 315 / 299 / 315 | Same |
| 430 | 369 / 725 | 713 | 275 / 259 / 275 | Same |
| 768 | 683 / 714 | 690 | 26 / 0 / 0 | Grid and vehicle body still overflow |
| 1024 | 987 / 987 | 907 | 0 / 0 / 0 | Fits in fixture |
| 1440 | 1403 / 1403 | 1323 | 0 / 0 / 0 | Fits in fixture |

Mobile CSS enforces 640 px table minimum below 768 px and panel scrolling below 992 px. The destination trigger measured 40 px on phones and 31 px from 768 px upward. The native date indicator is styled transparent. The template selector is fixed at 240 px alongside a button. These findings explain sideways scrolling and difficult access to actions when entering multiple slips. Actual typing, long values, mobile keyboard interference, touch navigation and map authoring gestures are unverified. The map has minimum height and its route administration modal bounds the body by viewport height, so it warrants a separate keyboard and touch check if route authoring is in scope. [Mobile CSS](../assets/css/mobile.css#L185) · [Date styling](../assets/css/style.css#L591) · [Toolbar](../create_gas_slip.php#L135) · [Route modal](../includes/add_routes_modal.php#L50)

Use stacked cards where the grid cannot fit the actual content width, including testing at 768 and 1024 px with sidebar open and closed. Let completed cards collapse to vehicle, distance and fuel summaries. Provide labeled controls, compact searchable vehicle results, full-height destination/fuel/purpose dialogs and an accessible Add Gas Slip action. Reserve space for sticky Submit, including safe-area padding and keyboard/short-screen behavior. Prefer reflowing one mounted set of controls. If separate renderers are necessary, mount one interactive version at a time, preserve transient edits and focus, and serialize once from the row model.

```text
Advance Gas Slip
Gas Slip 1                          [Collapse]
Validity Until                      [Date]
Purpose                             [Enter purpose >]
Requested By                        [Name]
Vehicle                             [Search plate / brand / model >]
Destinations                        [2 stops · 24 km >]
Fuel Request                        [Diesel · 12.50 L >]
[Remove gas slip]

Gas Slip 2                          [Expand]
Vehicle · stops · fuel summary
[+ Add Gas Slip]
[Submit Gas Slip]                   Sticky action
```

## 9. Purpose editor

Purpose is a single-line array input. Save trims it, the tracked column is VARCHAR(255), and the details view escapes it, applies formatPurpose() and converts newlines for display. Verify multiline wrapping in list/detail, CSV and print. [Input](../create_gas_slip.php#L226) · [Save](../save_gas_slip.php#L110) · [Schema](../gsccxzp_pal_db.sql#L90) · [Formatting](../includes/display_format.php#L28) · [Details](../view_gas_slip_modal.php#L258)

For Advance, make the whole cell or card control a semantic button with a short preview, edit icon and **Enter purpose** placeholder. Expose the full value via accessible details or the editor, with a tooltip as a secondary option. Use a labeled multiline textarea and counter, autofocus after the Bootstrap modal is shown, and restore focus when it closes. Track the edited row by stable ID and keep a separate temporary buffer. Apply updates that row only; Cancel, Escape and dismissal preserve the prior value. Close and invalidate the editor if its row disappears. Preserve newlines and match client/server counting to the verified schema, including Unicode and line endings. Use full-height mobile presentation with reachable Apply and Cancel.

## 10. Prioritized UX opportunities

Complexity/risk are relative to the Advance slice. Unverified items are hypotheses to test.

| Enhancement | Observed problem | Proposed solution | User benefit | Complexity | Regression risk | Database impact | Priority |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Cards and full-height dialogs | Measured overflow in section 8. [CSS](../assets/css/mobile.css#L247) | Stack labeled fields and keep actions within reach. | Phone entry without lateral scrolling. | Medium | Medium | None | Essential |
| Purpose and modal state | Single-line Purpose and active-row dialog state. [Input](../create_gas_slip.php#L226) · [Fuel state](../assets/js/fuel_requests.js#L6) | Use stable IDs and apply/cancel buffers. | Clear multiline editing without cross-row changes. | Medium | Low | None | Essential |
| Fuel and row feedback | Fuel button only shows count and validation is mostly submit-time. [Fuel cell](../create_gas_slip.php#L289) · [Validation](../create_gas_slip.php#L1123) | Show quantity/unit and row-level incomplete or invalid states with actionable messages. | Spot entry mistakes earlier. | Medium | Low | None with current quantity field | Essential |
| Labels, focus and touch | Headers supply context and targets measure 31–40 px. [Grid](../create_gas_slip.php#L172) | Label each control, target about 44 px on touch, check contrast/focus in both themes and announce errors. | Keyboard and touch access. | Medium | Low | None | Essential |
| Error/session recovery | Save error redirects without restoring inputs. [Save](../save_gas_slip.php#L410) | Preserve attempted row state, show progress, handle offline/expired sessions with reauthentication and explicit retry. | Less re-entry and uncertainty. | Medium | Medium | None for in-memory recovery | Essential |
| Replay protection | Duplicate review checks similar slips, not submission identity. [Duplicate helper](../includes/duplicate_gas_slips.php#L40) | Use client in-flight lock and transaction-backed request identity. | Prevent double recording on retry. | Medium | Medium | Ledger/unique key if selected | Essential |
| Vehicle search and guided focus | Existing search is in an overflowing table. [Vehicle modal](../create_gas_slip.php#L381) | Reuse plate/brand/model filtering in compact results with empty state; focus search or the next relevant control. | Faster repeat entry. | Low–medium | Low | None | Recommended |
| Destinations and collapsed summaries | Main grid shows count only. [Destination cell](../create_gas_slip.php#L280) | Show count and distance, completion and empty states. | Review batches at a glance. | Low–medium | Low | None | Recommended |
| Unsaved work and row deletion | Remove acts immediately. [Remove](../create_gas_slip.php#L1285) | Warn on dirty navigation and offer undo for a populated removal. | Recover from accidental actions. | Medium | Low | None | Recommended |
| Loading and performance | Vehicle catalog is rendered up front and destinations fetch on demand. Slowdowns unverified. [Vehicle results](../create_gas_slip.php#L404) · [Destination fetch](../assets/js/destinations.js#L582) | Measure realistic catalogs and batches, deduplicate in-flight reads, ignore stale responses and show progress. Reuse current libraries. | More predictable slow-network entry. | Medium | Low | None | Recommended |
| Submit count and totals | Action bar lacks batch summary. [Footer](../create_gas_slip.php#L308) | Show slip count and compact fuel-type/unit totals as appropriate, link errors to incomplete rows. | Verify batch before saving. | Low | Low | None | Recommended |
| Copy rows or defaults | New rows clear fields and set validity. [Add Row](../create_gas_slip.php#L1185) | Consider explicit copy of appropriate details on demand. Keep actual fuel amounts out of defaults. | Less repetitive typing. | Medium | Medium | None | Optional |
| Temporary draft recovery | Reload/crash recovery is unverified; server error reloads. [Save](../save_gas_slip.php#L419) | Evaluate user-scoped short-lived storage with approved retention and logout cleanup. | Recovery after navigation or crash. | Medium–high | Medium | Possible draft store | Optional |
| Additional universal confirmation | Existing review and duplicate prompts add steps. [Prompts](../create_gas_slip.php#L827) | Keep actionable review for duplicates and exceptions; avoid another universal dialog. | Fewer interruptions. | Low | Low | None | Not recommended |

## 11. Database, accounting and print

The tracked schema includes gas_slips, gas_slip_routes, fuel_requests, routes, vehicles, fuel_items and users. Runtime references areas, departments, department_areas, department_recommenders, recommender_delegations, department_approvers, department_approval_settings, approval_global_settings, notifications and templates. The dump has purpose VARCHAR(255), fuel_requests.quantity VARCHAR(10), and a unique public gas slip number. The declared fuel child identifier is varchar while active save binds the internal integer ID. Confirm deployed types, charset, constraints and joins before DDL. [Schema](../gsccxzp_pal_db.sql#L68) · [Route link](../gsccxzp_pal_db.sql#L117) · [Number key](../gsccxzp_pal_db.sql#L974) · [Runtime bind](../save_gas_slip.php#L377)

Add gas_slips.transaction_type with constrained lower-case normal and advance values, following the existing trip-type naming convention. A non-null enum defaulting to normal is a candidate. Existing rows and older inserts receive normal. Status, ownership, approver type and container retain their distinct meanings. Keep shared public numbering and internal child links. Only the parent requires a type column. Store canonical decimals within verified quantity limits and separately review decimal-column conversion if the agreed scale or accounting requires it. Start without a standalone type index, and evaluate composite indexes against measured filters and execution plans.

Migrate additively before enabling Advance and verify default compatibility, explicit INSERT/SELECT projections and exports in isolation. Rollback should disable Advance writes while preserving typed history and its print safeguards. Dropping the column once Advance records exist would erase classification and needs a preservation plan. Add the persisted ADVANCE badge to relevant lists, details, monitoring, exports and all print copies/verification. Keep existing access and metrics scopes as the default and treat any type filter as additional.

Fuel utilization groups quantities cast to DECIMAL(10,2). Actual withdrawals can change aggregate volume, vehicle-consumption metrics and route analysis. Decide how to reconcile against station records and other systems, whether totals should combine or split the two types, and how rejected/cancelled/late slips and report periods apply. The proposed form has no withdrawal date; agree on use of issue date or seek explicit scope approval for a change. [Shared gas-slip report](../includes/gas_slip_report.php#L5) · [Fuel report](../reports/report_fuel_utilization.php#L12) · [Vehicle report](../reports/report_vehicle_consumption.php#L1) · [Fuel export](../exports/export_fuel_utilization.php#L1)

A standard document can be mistaken for a second withdrawal authorization. Require prominent wording on each copy and on the verification view, for example **ADVANCE — FUEL ALREADY WITHDRAWN. DO NOT DISPENSE.** Review wording, station procedure and whether Advance can use existing print or requires a restricted retrospective record. Keep existing normal wording, number, access and Print Once. [Document](../includes/gas_slip_document_template.php#L1) · [Copies](../print_gas_slip.php#L381) · [Verification](../verify_gas_slip.php#L1)

## 12. Recommendation and approval

Creation starts pending for preparers and recommenders acting as creators. Save checks selected recommender eligibility. Cooperative recommendation follows the preparer's assigned primary or eligible delegate under department/area rules. Multi-area eligibility does not replace the selected assignment. For private vehicles, an eligible department approver other than the designated Private Approver recommends; the configured Private Approver with the required assignment handles final approval. Cooperative-owned slips use independent operational approval except where the existing department recommender-only setting finalizes at recommendation. Already-recommended rows use the persisted recommender for separation of duties. [Assignment](../includes/recommender_assignment.php#L8) · [Policies](../includes/gas_slip_access.php#L6) · [Private workflow](../includes/gas_slip_workflow.php#L165) · [Recommender-only](../includes/gas_slip_workflow.php#L261) · [Approval](../includes/gas_slip_workflow.php#L427)

Pending includes recommender-created pending/recommended slips under view scope, independently of eligibility to act. Approved includes approved/printed records created by or recommended by that recommender under its view scope. Badge scope matters as well. Bulk checks context/CSRF and current selection against workflow eligibility, then calls existing recommend, approve and reject functions. Rejection uses the shared policy and records reason, actor and time. Monitoring separately checks module access. [Pending](../includes/pending/query.php#L29) · [Visibility helpers](../includes/gas_slip_access.php#L71) · [Approved](../approved_slips.php#L142) · [Badges](../includes/sidebar.php#L88) · [Bulk guard](../bulk_processing.php#L45) · [Bulk execution](../bulk_processing.php#L152) · [Rejection](../includes/gas_slip_rejection.php#L1) · [Monitoring scope](../includes/monitoring.php#L98)

Use the same workflow for Advance. An implicit type filter can hide creator records or produce badge mismatches, and a new type-specific permission predicate can expose records across departments/areas. Project type after the existing access decision and scope optional filters as an additional restriction. Test mixed-type bulk, notification recipients, all statuses and private/cooperative routing.

## 13. Security and data integrity

| Area | Source finding and required treatment |
| --- | --- |
| Session and Remember Me | Page auth checks session keys; login verifies passwords and uses auth CSRF. Remember Me restores eligible navigation sessions, validates active users, rotates tokens and respects maintenance. Require a valid database-backed active actor/session and Advance entitlement at the write endpoint independent of menu visibility. [Auth](../includes/auth.php#L1) · [Login](../index.php#L31) · [Remember](../includes/remember_login.php#L22) · [Rotation](../includes/remember_login.php#L147) |
| CSRF and mode | Auth, bulk and push use distinct tokens. Active create/save show no matching form CSRF guard. Advance needs scoped CSRF plus a trusted server entry, with normal-path protections reviewed explicitly. Use persisted type under owner/status checks on edit. [Auth CSRF](../includes/auth_security.php#L3) · [Bulk CSRF](../bulk_processing.php#L45) · [Push token](../includes/sidebar.php#L647) · [Form](../create_gas_slip.php#L97) · [Save guards](../save_gas_slip.php#L10) |
| Edit ownership and status | Edit GET filters by owner and draft. Save filters parent update by owner but lacks the draft state check and confirmed matching parent before child replacement. Lock and authorize the parent, require one edit row and enforce consistent transaction/type before any child writes. [Edit GET](../edit_gas_slip.php#L33) · [Edit writes](../save_gas_slip.php#L235) |
| SQL and validation | Preserve prepared statements, integer-bound/validated identifiers and parameterized search. Validate shape, row limits, required fields, UTF-8 text length, dates, route and vehicle eligibility, assignment, item/container compatibility and decimal values on the server. Escape previews and retain display and CSV formatting. [Save validation and writes](../save_gas_slip.php#L105) · [Monitoring queries](../includes/monitoring.php#L34) · [CSV safety](../includes/gas_slip_report.php#L221) |
| Maintenance and refresh | DB config bootstraps Remember Me and maintenance guard. Auto-refresh syncs permissions and tracks idle/visibility, while browser notifications poll and Web Push uses its existing worker. Handle expiry/maintenance without silent replay or loss of form state, and confirm notifications are issued once per committed result. Review side-effect timing relative to commit. [Config](../includes/config.php#L57) · [Maintenance](../includes/maintenance.php#L27) · [Auto-refresh](../includes/autorefresh.php#L8) · [Polling](../assets/js/notifications.js#L56) · [Push](../assets/js/push-notifications.js#L69) |
| Audit and replay | Persisted actor, timestamps, workflow status and rejection reason serve as workflow history, and bulk logs operational errors. Dedicated quantity edit audit was not verified in the active path. Preserve audit fields and review whether Advance edits need separate history. Use both similar-slip review and idempotency for retries. [Workflow](../includes/gas_slip_workflow.php#L379) · [Rejection](../includes/gas_slip_rejection.php#L6) · [Bulk logs](../bulk_processing.php#L173) |

## 14. Regression risks

- **High** — The wrong quantity policy on normal, stale edits or legacy paths. Derive type server-side, test computed/manual exceptions and inventory older entries.
- **High** — Unauthorized or stale edits replacing children and accepting multiple edit rows. Authorize and lock the parent before any dependent change.
- **High** — Cross-area exposure or lost creator visibility if type introduces an alternate workflow scope. Test list, details, badges, bulk and print separately.
- **High** — Printed documents or QR results could trigger a second dispensing, and accounting totals may double count. Review station handling and reports before release.
- **Medium** — Modal active-row globals, cloning, templates and viewport switching could discard or misassign values. Verify independent row IDs and one payload.
- **Medium** — Normal formula parity can diverge on fixed allocations, stops, idling or stale catalog data. Capture matching fixtures across branches.

## 15. Proposed implementation phases

1. Confirm schema, entitlement, decimal rules, accounting and print policy. Capture baseline coverage for both current and legacy routes.
2. Add type storage and server boundaries in isolation. Verify session/CSRF, typed validation, edit ownership, transaction behavior and retry identity. Confirm normal formula parity.
3. Build the Advance grid/cards and Purpose and fuel dialogs. Verify resizing, keyboard/touch access and independent modal state.
4. Integrate badges, unchanged workflow policies, monitoring, reporting, QR and print safeguards. Review sample outputs with operations.
5. Run the regression matrix, exercise rollback/disable controls and enable only after approval.

## 16. Proposed test matrix

Use isolated synthetic fixtures and a test database for future workflow tests. Production slips are outside the test plan.

| Scenario | Expected outcome |
| --- | --- |
| Normal create/edit | Same UI and formulas for fixed, two-wheel, four-wheel and truck/idling. Existing manual exceptions work and altered computed quantities are rejected or corrected according to the approved parity policy. |
| Advance create and entitlement | Authorized actor creates tagged pending rows. Missing permission, invalid CSRF and attempts to select type through normal or edit are rejected. |
| Decimals and invalid input | Positive decimal round-trips; zero, negative, malformed, nonfinite, excessive precision, large amount, unknown item and invalid container/category fail. |
| Multiple rows and fuel entries | Distinct items and slips save independently, duplicate items surface, and invalid rows leave no partial batch. |
| Vehicle changes and route recalculation | Valid quantities survive vehicle, destination, route, trip type, distance and efficiency changes and estimate recalculation; incompatible entries require explicit correction. |
| Purpose modal | Apply updates the correct row, Cancel/Escape restores applied state, row deletion cannot orphan a write, and Unicode, newlines, length and focus work. |
| Desktop/mobile/resize | Check 320, 375, 390, 430, 768, 1024 and 1440 px with real sidebar, catalogs and keyboards. Resize and rotate with fields/modal open, preserving values and a single submit. |
| Private/cooperative/recommender-only | Correct existing recommendation and approval actors, independent approval where applicable, creator notification and history. |
| Recommender-created and multi-area | Pending/Approved/printed visibility for permitted creators and actors without unauthorized action or cross-area visibility. |
| Bulk/rejection | Mixed types, stale selections, recommendation, approval and rejection retain shared eligibility, reason and audit history. |
| Edit Advance draft | Owner can reload manual amounts and resubmit unchanged type; stale, concurrent, foreign and non-draft edits fail safely. |
| Monitoring and reports | Scopes, type labels, rollups, filtering, CSV escaping and accounting reconciliation remain correct. |
| Printing | All Advance copies and QR view have retrospective wording; approval gate, access, Print Once and normal formatting work. |
| Duplicate/retry | Similar slip review works, double click and lost-response retry create one batch, connection failures preserve inputs. |
| Session expiry/maintenance | Stale sessions cannot write, Remember Me and permission refresh behave as expected, maintenance restrictions apply and notifications remain intact. |

Executed. The deterministic route-trip Node checks passed for one-way/round trip, saved restore, re-finalization and Fixed Fuel. PHP display-format checks passed (53). Chromium viewport checks are in section 8. Destination state and template destination tests could not start because Playwright was unavailable. No dependencies were installed. Real devices, authentication, workflows, print, live maps and database behavior were not exercised.

## 17. Decisions requiring approval

- Advance creator eligibility and treatment of older creation entry points.
- Quantity precision, min/max by item or slip, decimal separator, container rules, duplicate items and incompatible vehicle changes.
- How to close normal-save validation and shared edit gaps with existing behavior preserved.
- Finance/station reconciliation, issue date versus actual withdrawal date, and separate or combined report totals.
- Advance print and verification wording, permitted users and station operating procedure.
- Whether to include Advance templates, copy defaults, draft recovery or quantity edit history in later scope.

## 18. Final recommendation

Use a dedicated Advance entry with shared catalog, persistence and workflow, a persisted immutable type and validated manual decimals. Keep desktop and mobile on one Advance row model and reuse the current normal form behavior. Resolve authorization, edit integrity, accounting and printed-withdrawal safeguards before enabling Advance. This phase creates the inspection report only.
