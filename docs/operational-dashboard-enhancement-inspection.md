# GSLIP operational dashboard enhancement inspection

18 December 2026 · Current working tree, including the uncommitted modernization · Read-only review

## 1. Executive summary

Keep the responsive dashboard and correct the measures before adding more. In the local test database **56 slips** comprised 23 approved, 19 printed, 1 pending, 10 recommended and 3 rejected. The admin Total query returned **42**. Its label implies all 56. The sidebar cards use yet another population. No arithmetic reconciliation is possible under the current definitions.

The dashboard can show attention queues and withdrawal mix using existing data. It cannot establish actual fuel dispensed or burned. The two advance and 40 normal approved/printed slips in the sample carried 26.20 L and 96.75 L respectively in request lines. These are test aggregates only. The highest priorities are consistent server authorization and expiry checks, truthful labels and faster access to recent work.

Evidence comes from current PHP, JS and CSS, local test schema and aggregate SELECTs, timed module reads and the Chrome fixture in section 16. No production records, authenticated browser session, workflow submissions or migration tests were used. Earlier inspection documents describe older behavior in places.

## 2. Current dashboard architecture

[dashboard.php](../dashboard.php) starts a session, loads config and mysqli, checks required fields, resolves years and includes counts, recent and user plus permitted analytics from [includes/dashboard](../includes/dashboard/). It then queries assignment notices, renders the shared sidebar (which sets the status counts), cards, charts including insights and recent, and the shared details modal. Data arrives in HTML and JSON-encoded window.dashboardData. The sidebar Dashboard link is a normal dashboard.php navigation without a year parameter. Each navigation rebuilds the page. There is no separate initial chart API.

Bootstrap 5.3.8, Bootstrap Icons, Font Awesome, SweetAlert2, style.css, mobile.css, dark-mode-preload.php and versioned [dashboard.css](../assets/css/dashboard.css) support the shell. mobile-layout.js handles the menu. app-ui.js, gas-slip.js, notifications.js and [dashboard.js](../assets/js/dashboard.js) handle shared UI, modal, alerts and charts. SweetAlert2 loads twice. Reuse display_format.php, the modal, native select, button groups, expansion controls and chart wrapper.

[autorefresh.php](../includes/autorefresh.php) resets a 60-second idle timer on activity, skips hidden pages, defers for an open modal and refreshes on visible return when clear. It fetches sync_permissions.php then reloads the current URL even after a failed sync. This is separate from five-second notification polling and on-demand modal JSON and HTML. Chart/ranking changes use local data. Refresh can interrupt reading and lose expansion state.

## 3. Existing feature inventory

The modernization replaced tall cards, fixed plots and separate rankings with three neutral cards, responsive plots, mobile chart switching, a tabbed top ten and one responsive recent table. Secondary recommendation, secondary approval and recommender-only notices precede cards. Each secondary notice selects the latest matching assignment only. A notice is insufficient to determine rights.

[years.php](../includes/dashboard/years.php) selects distinct positive YEAR(gs.date_issued) under view, newest first, across all statuses. A four-digit GET string must match that list. Otherwise the newest visible year wins. Multiple years show a select with automatic form submission and noscript fallback, one a label, none no control. A year containing drafts alone can have empty plots. Failed lookup reports an error. The selected year affects monthly plots **and Fuel and Drivers rankings** only. No year skips those reads. New years appear on the next load.

Chart.js 2.9.3 uses a green line with tension .25, grouped Diesel/Unleaded bars and horizontal department bars despite the Pie ID. Twelve Jan–Dec slots start at zero. Responsive canvases use no fixed aspect ratio, zero animation duration, zero-based numeric axes, up to six ticks, index tooltips and a fuel legend. Department labels truncate after 15 characters with full tooltip titles and height grows with department count. A root ready flag and Map prevent duplicate setup. Hidden plots draw or resize on reveal, breakpoint change and pageshow. Theme changes destroy and redraw. sessionStorage retains the mobile chart and history state retains ranking on reload. Empty data and SQL failures normally have distinct messages. Skeletons cover chart initialization and year submission, not the initial server wait.

## 4. Dashboard metric definitions

All three cards render for every dashboard user. All are lifetime measures with no validity or withdrawal filter. Both normal and advance qualify. Ownership restrictions enter through the predicates below. In this report V, R and A denote the exact SQL returned by [gasSlipPermissionSql](../includes/gas_slip_access.php#L14) for view, recommend and approve using the current user ID. C means approved or printed.

| Card | Effective definition | Interaction |
|---|---|---|
| Total Gas Slips | Personal users get every own status including drafts, rejected and cancelled. Recommenders without approval/admin get every V status. Admin gets V and C. Approvers get V and C, restricted to creator’s current department matching theirs unless private approver. | Static. Drafts link to draft_gas_slips.php only when creation allowed, no approver flag and count available. Recommender scope caption uses home area for ASOD/ANOD, otherwise department. |
| Pending | Personal users sum own unprinted pending and recommended. Recommenders get the mixed queue below. Approvers get R or A. Admin alone gets own unprinted pending only. | pending_gas_slips.php. The personal list also admits rejected rows. |
| Approved | Default own approved with printed_at null. Recommender gets visible approved created or recommended by them. Approver gets visible unprinted approved with additional vehicle rules. Printed status never qualifies. | approved_slips.php. |

Personal here means no admin, approver or recommender flag. For Pending and Approved the sidebar gives recommender precedence over approver, then defaults to own records even for admin. Total uses the final admin/approver override. A printed slip can stay in Total while leaving Approved. An expired normal can remain in Pending. A recommender's own rejected slip can enter Pending. Changing the year cannot reconcile these cards.

## 5. Role-based visibility matrix

The local users.role enum permits admin or null. [login_session.php](../includes/login_session.php) normalizes missing role to empty and sets separate flags. Roles overlap. All get summaries, monthly slips and recent V+C. The matrix describes additional scope.

| Actor | Monthly slips by issuance | Fuel / insights / department plot | Relevant work |
|---|---|---|---|
| Requester | Own C | No / no / no | Own drafts, submissions and rejected follow-up |
| Recommender, including active delegate | V approved only unless also approver/admin, then V+C | No / yes / no when alone | Assigned R, own follow-up, final recommendation where configured |
| Department primary or secondary approver | V+C in creator department matching session department unless also recommender | Yes / yes / no | Private R and independent cooperative A where eligible |
| Private approver with approver flag | V+C | Yes / yes / yes | Independent private A. Other visibility can still include cooperative records |
| Admin | V+C | Yes / yes / yes | Oversight. Action still requires R or A |
| Private flag alone | Personal branch if no other flag | No / no / department container can be empty | Verify assignment consistency. Private approval also requires departmental appointment |
| Monitoring access | Underlying dashboard role unchanged | No extra dashboard grants | Separate Monitoring access, never a dashboard scope substitute |

V requires an active database actor. Admin or owner can see drafts. For other non-drafts it also accepts persisted recommend/approve/reject history, R or A, private department or global private oversight, non-private operational approvers and current department recommenders for C. The latter use slip area assignments for ANOD/ASOD and department-wide completed visibility elsewhere. Users can therefore see records they cannot act on.

R requires pending. For non-private it uses the preparer's selected active primary in the same department or qualifying current secondary via [recommender_assignment.php](../includes/recommender_assignment.php). [recommender_areas.php](../includes/recommender_areas.php) checks explicit ANOD/ASOD mappings, otherwise matching primary/preparer area. Delegation has its own active date and area conditions. Private R requires a department approver for the preparer excluding the global private approver.

A requires recommended with a positive recorded recommender different from the actor. Private requires the global designee also appointed in their own department. Cooperative requires a non-global department approver with the preparer's current area mapped to that department. Reject uses R or A. Edit covers own drafts. Historical attribution can shift with current user or vehicle data. A single home-area title can understate multiple assignments.

### Action Required feasibility

Use one scoped aggregation over gas_slips with separate conditional counts for R and A and the existing [bulkGasSlipDateScope](../includes/gas_slip_workflow.php#L7). Share it with the filtered destination list and reconcile additional workflow checks for active primary/secondary, assignment and private routing. Recommender-only final approval applies to non-private by department and slip area and belongs once under recommendation. Recheck on submission. Avoid counting every V record or treating a sidebar total as actionable.

For R or A before applying date eligibility, classify **normal only** by Manila day. Yesterday or earlier is expired, today remains valid, tomorrow through an explicitly agreed horizon is expiring soon. Start with today separately, since no future horizon is defined. Advance always bypasses expiry. Show expired as exceptions with permitted review options, outside actionable totals. Keep requester follow-up scoped to own records. Reuse Drafts and existing rejection/list permissions. Reject is an alternative disposition of the same work.

A short row of filtered links above Recent can replace duplicated queue numbers for workflow users. Omit empty actions. Keep sidebar navigation. The existing Pending list needs matching filters before promising an exact drill-down. Keep personal tracking separate.

## 6. SQL query inventory

The following compact SQL retains executable branch predicates. Dollar variables refer to the PHP fragments in the linked source, ? to bound values. For literal templates see [counts.php](../includes/dashboard/counts.php#L42), [final overrides](../includes/dashboard/counts.php#L224), [sidebar.php](../includes/sidebar.php#L71), [queue helpers](../includes/gas_slip_access.php#L71) and [cards.php](../includes/dashboard/cards.php).

~~~sql
-- Total, personal (user ID)
SELECT COUNT(*) as total FROM gas_slips WHERE user_id = ?

-- Total, recommender without admin or approver
SELECT COUNT(*) as total FROM gas_slips gs LEFT JOIN users u ON u.id = gs.user_id
WHERE $dashboardViewScope

-- Total, admin
SELECT COUNT(*) AS total FROM gas_slips gs
WHERE gs.status IN ('approved', 'printed') AND $dashboardViewScope

-- Total, approver. $approverDepartmentScope is 1=1 for private, otherwise
-- EXISTS (SELECT 1 FROM users creator INNER JOIN users approver
-- ON approver.department_id = creator.department_id
-- WHERE creator.id = gs.user_id AND approver.id = <integer actor ID>)
SELECT COUNT(*) AS total FROM gas_slips gs
WHERE gs.status IN ('approved', 'printed') AND $dashboardViewScope AND $approverDepartmentScope

-- Default sidebar, one execution per status unless replaced (status, actor ID)
SELECT COUNT(*) as total FROM gas_slips WHERE status = ? AND user_id = ? AND printed_at IS NULL

-- Pending replacement. Recommender uses recommenderPendingSlipSql, approver uses (R OR A)
SELECT COUNT(*) AS total FROM gas_slips gs WHERE $queueScope

-- Recommender Approved, $approvedScope = recommenderApprovedSlipSql
SELECT COUNT(gs.id) as total FROM gas_slips gs LEFT JOIN users u ON u.id = gs.user_id
WHERE $approvedScope AND gs.status = 'approved'

-- Approver Approved, all three bindings are the actor ID
SELECT COUNT(DISTINCT gs.id) AS total FROM gas_slips gs
LEFT JOIN users u ON u.id = gs.user_id LEFT JOIN users a ON a.id = ?
LEFT JOIN vehicles v ON v.id = gs.vehicle_id
WHERE gs.status = 'approved' AND $sidebarViewScope AND gs.printed_at IS NULL
AND ((v.ownership = 'private' AND
 (EXISTS (SELECT 1 FROM approval_global_settings ags WHERE ags.private_vehicle_approver_user_id = a.id)
 OR gs.recommended_by = ? OR gs.approved_by = ?))
 OR (v.ownership = 'coop-owned' AND EXISTS (SELECT 1 FROM department_areas da
 WHERE da.department_id = a.department_id AND da.area_id = u.area_id)))
~~~

Both view variables are V. Recommender Pending expands to (pending AND R) OR (recommended AND A) OR (own rejected) OR (own pending/recommended AND V). Approved scope expands to C AND V AND (recommended_by actor OR own). The sidebar also runs recommended-by-me with V for recommenders and non-private approvers, unused in their Pending card. Default draft and cancelled counts still execute.

### Other reads and Usage Insights

All ranking queries use inner joins, V and C, both withdrawal types, descending order and LIMIT 10. Non-admin/non-private branches also join the creator by users.id. Commented department restrictions have no effect. The table gives the SQL grouping and ordering keys. Links contain both full variants.

| Source | Joins and calculation | Period and display |
|---|---|---|
| [vehicles.php](../includes/dashboard/vehicles.php) | fuel_requests → gas_slips → vehicles and request → fuel_items. Diesel/Unleaded only. GROUP BY v.id ORDER BY SUM(fr.quantity) DESC | Lifetime plate, L and progress relative to leader |
| [fuel_items.php](../includes/dashboard/fuel_items.php) | requests → slips and items. GROUP BY fi.id, fi.name ORDER BY SUM(fr.quantity) DESC, COUNT(fr.id) | Selected issuance year. Line count and quantity labeled L for every item |
| [routes.php](../includes/dashboard/routes.php) | gas_slip_routes → slips and routes. GROUP BY r.id ORDER BY COUNT(*) DESC | Lifetime origin → destination. Counts links labeled slips. Repeated route on one slip would count twice |
| [drivers.php](../includes/dashboard/drivers.php) | requests → slips. GROUP BY gs.requested_by ORDER BY SUM(fr.quantity) DESC, COUNT(DISTINCT gs.id) | Selected issuance year. Shows only distinct slips. Free-text requester is no verified driver identifier |

[insights.php](../includes/dashboard/insights.php) uses the same four buttons and five initial entries on desktop and mobile. View All N appears above five results, Show Less reverses it, switching resets expansion. Ties lack secondary ordering. Use the selected year by default across rankings, retain explicit All time for historical comparisons. Rank requesters by the displayed slip count and label them Requested By. If counting all completed slips start from slips so missing fuel lines do not remove people.

- [approved.php](../includes/dashboard/approved.php) counts rows grouped by MONTH(date_issued) for bound YEAR using section 5 branches. This tracks issuance cohorts with qualifying current status, not approval events by approved_at. Printed transitions reduce the recommender-only series.
- [fuel.php](../includes/dashboard/fuel.php) uses section 7. Both branches have equivalent filters. Department distribution in counts.php uses COUNT(DISTINCT gs.id) by creator department, splitting ASOD/ANOD by mapped slip area with S-/N- labels. Left joins preserve empty departments. Unmapped slips can fall outside groups. Ordinary approvers also compute a department grouping that is discarded. A non-admin recommender plus private approver can take the recommender branch without populating the department series.
- [user.php](../includes/dashboard/user.php) reads department, area and unused supplier. dashboard.php looks up active secondary delegation by user, department, area and CURDATE, latest secondary approver with active department and primary, plus recommender-only setting for session department/area when flagged.
- [recent.php](../includes/dashboard/recent.php) filters V and C across all dates, left joins routes via links, creator and vehicle, GROUP BY gs.id ORDER BY gs.date_issued DESC LIMIT 10. MIN(origin) is lexical, destinations concatenate in link ID order. First origin can be wrong. Use first ordered origin and an ID tie-break, remove unused raw route and audit columns and avoid reliance on permissive GROUP BY.

### Period controls and withdrawal mix

Keep Full Year as default. Show zeros for elapsed inactive months and distinguish future months and the current partial month. Slice the existing arrays for three or six months **within** the chosen year ending at the current month or historical December. Label the actual range. True rolling windows and January comparisons need prior-year data under the same permissions. Use closed months for changes, absolute deltas and no percentage when prior is zero. A monthly text summary and accessible data table can reuse the arrays. Discrete bars clarify slip volumes, while the line serves trends if unsmoothed. Keep grouped fuel bars and reduce tick density on narrow screens without dropping points.

transaction_type is a non-null normal/advance enum defaulting to normal. For an issuance-year breakdown reuse the exact monthly slip branch and group by month and type. Count slips before joining lines. Divide each type by the same scoped total, with no percentage for an empty denominator. For liters reuse only the fuel-authorized population and group the existing fuel sums by type as well. If combining, preaggregate per slip and retain slips without fuel in counts. Never sum slip counts across item rows. No schema change needed. The local all-time admin C sample gives 40/42 normal (95.2%) and 2/42 advance (4.8%). Keep this separate from any advance-only claimed-date report.

## 7. Fuel consumption data integrity

1. [save_gas_slip.php](../save_gas_slip.php) validates type, vehicle, dates, routes and items. [gas_slip_fuel_validation.php](../includes/gas_slip_fuel_validation.php) uses the longest route for normal Diesel/Unleaded. Fixed allocation takes precedence. Two wheels use allocation plus 0.6 per extra route. Four wheels use ceiling of distance/efficiency. Trucks add six times idling rate before rounding up. Other items use positive entered quantities. Advance uses positive entered quantities with up to two decimals. Duplicate item selection is rejected. Historical container lines survive edits. New lines require container no.
2. Requests store slip ID, item ID, quantity and container. Draft editing can reset date_issued. Recommendation and approval change workflow state and actors. [update_printed_at.php](../update_printed_at.php) records printing. These steps provide no separate metered, dispensed, approved-adjustment or redeemed quantity. Advance uses validity_until as the entered Fuel Claimed Date, limited to today or earlier. A declared claim date does not verify delivery.
3. The chart joins requests to one slip, creator and item each. WHERE fi.name IN ('Diesel','Unleaded') AND C AND V AND YEAR(gs.date_issued)=? then SUM(CASE WHEN fi.name matches each series THEN fr.quantity ELSE 0 END) by issuance month. No route fan-out. PHP casts totals to floats. No claim, print, approval date, container, item active flag or expiry filter. Pending, recommended, rejected, cancelled and draft are excluded. Expired normals still qualify if C. Both types contribute by issuance even when advance claim dates differ.
4. Local fuel_requests.quantity is VARCHAR(10). SQL sums implicitly convert text. No malformed numeric strings or duplicate slip/item or slip/route pairs were found in the sample. No unique pair constraint guarantees that. Both qualifying names have unit L locally. The 74 matched request lines across statuses use those two items. Other catalog entries include ATF in L, 2-T Oil in mL, hydraulic oil in pails and filters in pieces. Name or unit edits can reclassify history. Fuel Items assumes liters and Drivers sorts mixed quantities even when units differ. A repeated item line increases sums. A slip with two fuels counts once per applicable line, never as two slips in mix totals.

**Recommended label: “Diesel and Unleaded requested on approved or printed slips (L)”**, with “By issue month” beside it. Use item-specific units and rank unlike units by request count. Use “Reported advance claims” only with a separate declared-date basis. Actual dispensing requires a reconciled fulfillment source with quantities, units, dates, reversals and slip links. Actual vehicle consumption requires further usage evidence. Neither follows from printing.

## 8. Responsive UI/UX findings

Measured in Chrome at 850 px viewport height with synthetic admin data. Widths and heights in CSS pixels. Recent top is the section start from page origin. Plot is the monthly canvas wrapper.

| Width | Body height | Total | Pending / Approved each | Plot | Recent top | First row height |
|---:|---:|---|---|---|---:|---:|
|320|1921|296×68|144×68|270×200|1327|94|
|375|1903|351×68|171×68|325×200|1309|94|
|390|1903|366×68|179×68|340×200|1309|94|
|430|1903|406×68|199×68|380×200|1309|94|
|768|1927|744×73|368×73|718×200|1332|94|
|1024|1718|229×77|229×77|317×200|960|60|
|1440|1578|368×86|368×86|525×245|1014|40|

No tested horizontal overflow. The 320 subtitle wraps, pushing content down 18 px. With 9 px gaps three equal cards would have about 93 px each at 320 and 129 at 430. A 34 px icon, padding, count, Drafts and scope cannot comfortably share this. Keep the current full-width Total over two links on phones. A tablet-only three-column trial is plausible at 768 with Drafts outside and long scope/error text tested.

Mobile plots switch below 992 px. The two chart buttons measure 38 px high, year control 92×40. Buttons expose aria-pressed and expansion exposes aria-expanded. Increase targets toward 44 px, especially Drafts. The 11 px chart ticks crowd together at 320. The 12–13 px ranking labels and compact units wrap long test strings without page overflow. Retain full tooltip titles and add keyboard-readable values. Dark theme rerender and menu open/Escape worked in the fixture. Check contrast with actual notices and verify real sidebar widths before release.

Recent starts beyond the first screen at every size. Move it up. Desktop gives row number, slip number, A/P badge, advance tag, issuance timestamp, requester, purpose and route. Mobile hides index and route, shortens date, adds plate when available and chevron. Five cards expand locally to ten via Show More and back via Show Less. No further page. Click or Enter requests metadata and body for the shared modal. No validity field or expiry marker. Compared with Pending, the shared tag order and compact identity are consistent, but Pending distinguishes today and expired normal rows. Keep the 94 px fixture cards, explain the adjacent green Approved A and blue Advance A accessibly, and label this feed Recent approved and printed slips. Only add validity for a defined use. A completed feed should not suggest pending work.

## 9. Performance findings

Executed SELECT counts from source for a normal successful request with a visible year, excluding sidebar and connection guards are **7 personal, 12 recommender, 13 approver/admin**. Calculation: years 1, counts 1 (+1 approver/admin), recent 1, user 1, approved 1, fuel if allowed 1, rankings if allowed 4, notices 2 (+1 recommender). Add one notice for combined approver/recommender. Without a year subtract approved, permitted fuel and both annual rankings as applicable.

Sidebar adds 10 base reads (creation, primary, five statuses, inactive accounts, Monitoring actor, profile), one setting for non-admin and two for eligible preparers. Several prepared default counts are replaced before execution. Each data module except years opens a fresh mysqli connection. Including entry, that is 5 personal, 9 recommender or 10 full connections, each with a web maintenance-state SELECT. Thus a full admin without recommender or creation rights and without remember cookie has 13 + 10 + 10 = **33** modeled reads. Remember bootstrap, maintenance exceptions and separate HTTP requests vary. These are source estimates, not a server trace.

Local PHP CLI, one existing read-only test connection, active admin scope, 56 slips, 2026, 11 runs. Median elapsed milliseconds include PHP module work, preparation and fetch where performed. No browser, connection setup, sidebar, production load or network measurement.

| Years | Counts (2 reads) | Recent | User | Monthly slips | Fuel | Vehicles | Routes | Items | Drivers |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
|1.64|5.69|8.79|0.71|2.44|2.71|2.11|2.02|2.63|2.56|

Local index metadata shows gas_slips PK id, two indexes on gas_slip_id and (area_code,date_issued), no leading status, date_issued or user_id. fuel_requests has only PK id. gas_slip_routes has PK and gas_slip_id. users has PK, username and declined_by. department_areas has only PK. Department approvers/recommenders have unique department/user pairs and user indexes. Recommender area assignments have a unique department/recommender/area triple and individual keys. Delegations have primary/secondary actor, department, status and date-range indexes.

Reuse the guarded request connection. Skip discarded aggregates and unused fields. Evaluate selecting the ten authorized IDs before route aggregation. Compare bound half-open issuance ranges with YEAR predicates. Profile real distributions and EXPLAIN before considering indexes on request slip/item, slip status/date, creator/status or department/area. Do not assume an index helps these correlated V predicates. Avoid shared aggregate caches across actors. All four rankings are eager even though one shows. Defer only if measured savings outweigh another protected request. No evidence of duplicate live chart instances or repeated modal fetches per click in the fixture.

## 10. Security findings

- Config invokes remember bootstrap and maintenanceGuard. During active maintenance only a token-validated active admin bypasses the guard on this page. Preserve the same protection for any future endpoint. Ordinary dashboard field-presence checks do not themselves compare the session token to the database. sync_permissions.php reads the actor by ID and refreshes flags. A failed sync is no access barrier. Enforce a current token and active actor before rendering, including direct own-count paths and notices. This is a static finding, not a demonstrated disclosure.
- V limits rows but session flags choose panels. A stale flag can select a broader presentation or misleading label. Own totals, personal annual SQL and default sidebar counts bypass V. Rejected-own in the recommender helper also lacks an explicit V check. Derive flags from current assignments, check both panel and row rights, and preserve the modal's independent [access check](../view_gas_slip_modal.php#L70). Never expose hidden datasets to unauthorized roles.
- Year values are allow-listed and bound. Some annual SQL interpolates session IDs directly. Bind those too. Most row strings use htmlspecialchars and chart JSON uses JSON_HEX_TAG. The success flash is inserted directly into a quoted JS string. Encode it as script-safe JSON. No untrusted source for that flash was established.
- Expiry is a separate business rule. Current bulk writes append the Manila scope. Individual [recommend](../recommend_gas_slip.php#L50) and [approve](../approve_gas_slip.php#L50) calls omit the bulk flag. The modal disables expired buttons, but the shared individual conditional updates lack that date constraint. Reconcile at the server while preserving advance and allowed rejection behavior. The earlier bulk inspection predates the current bulk guard.

## 11. Identified bugs and inconsistencies

| Symptom | Cause and verification case |
|---|---|
| Total equals completed work for admin, yet Pending may be personal | Compare admin alone and admin with recommender flag on the same records |
| A printed slip disappears from a recommender trend | Compare approved → printed against unchanged V+C rankings |
| Personal Pending list can exceed badge | [pending/query.php](../includes/pending/query.php#L257) includes rejected, default badge omits it |
| Area caption and totals can disagree | Test a multi-area primary, delegated secondary and reassigned creator. Home area, slip area and current preparer area differ |
| Driver ranking looks unsorted and fuel units can be wrong | Compare two small lines against one large line, then a non-liter item |
| Recent route may start at the wrong location | First link origin need not be alphabetically first. Same issuance timestamps also lack stable ordering |
| Failed panels may look empty | Counts/user have no explicit false-result mapping in the module switch. Notices and sidebar are outside module catches. Exercise failures separately from empty results |

## 12. Prioritized enhancements

Paths below use D for includes/dashboard, UI for assets/js/dashboard.js and assets/css/dashboard.css. Effort is relative. No database changes are required except the explicitly conditional index review.

| Priority | Existing problem → proposed change and benefit | Files | Effort / performance | Security / database |
|---|---|---|---|---|
| Critical | Session presence and stale panel flags → validate actor/token and assignments once before data reads, fail closed and encode flash. Prevent stale access and fragile JS | dashboard.php, includes/{login_session,sync_permissions,sidebar}.php | Medium, one shared lookup plus assignments | Preserve maintenance and V, no schema |
| Critical | Individual expiry gate differs from bulk → share Manila eligibility in reads and writes to prevent inconsistent actions | includes/gas_slip_workflow.php, view_gas_slip_modal.php, individual endpoints | Medium, small predicate cost | Recheck R/A and preserve advance, no schema |
| High | Mixed populations → label Total by actual scope, split personal tracking from queues and align badges with lists. Explain printed inclusion | D/{counts,cards,approved}.php, includes/sidebar.php, includes/pending/query.php | Medium, consolidate overlapping reads | Preserve owner and V scope, no schema |
| High | Consumption, units and requester ranking mislead → use section 7 labels, catalog units and distinct slip ranks for comparable figures | D/{fuel,fuel_items,drivers,vehicles,charts,insights}.php, UI | Low–medium, similar or fewer joins | Retain panel gates, no schema |
| High | Actionable work is mixed into Pending → filtered links with expiry exceptions from section 5 for faster decisions | D/cards.php, includes/{gas_slip_access,gas_slip_workflow}.php, includes/pending/query.php | Medium, one grouped read if needed | Match permissions at destination, no schema |
| High | Recent below both charts and rankings → move it up, fix origin and tie order, improve targets and chart text alternatives | dashboard.php, D/{recent,charts}.php, UI | Medium, possibly cheaper top ten | Filter before limit, escape labels, no schema |
| High | Repeated connections and discarded reads → reuse guarded connection, skip invisible groups, remove duplicate script and test errors | dashboard.php, D data modules, includes/sidebar.php | Medium, fewer connections and reads | Keep maintenance guard and per-user scope, no schema |
| Medium | Mixed ranking periods → default to selected year, label lifetime explicitly, add period slices and monthly deltas | D/{routes,vehicles,charts,insights,approved,fuel}.php, UI | Medium, local slices, optional prior read | Same scope across periods, no schema |
| Medium | Combined withdrawal types hide mix → add type counts and share beside analytics, fuel split only for authorized viewers | D/{approved,fuel,charts}.php, UI | Low–medium, extra grouping | Same panel and row checks, no schema |
| Medium | Unindexed joins may scale poorly → measure representative plans and test only justified indexes | D/recent.php, D/fuel.php, future migration if justified | Medium, possible read gains and write overhead | No permission changes, optional indexes only |
| Optional | Idle reload resets expansion → preserve UI state and show as-of time if useful | includes/autorefresh.php, UI | Low, negligible | Store no row data, no schema |
| Unnecessary | Extra status tiles, forced phone three-up, hiding zero months or inferred actual consumption → omit to avoid duplication and false precision | D/{cards,charts}.php, UI unchanged | None, no added work | No new exposure or schema |

## 13. Proposed desktop layout

Header and concise assignments → scope-labeled summary row → eligible action links → Recent approved and printed slips → Monthly Analytics with year and period controls beside the heading, plots side by side → department distribution and Usage Insights side by side. Suppress unauthorized sections server-side. Keep period labels on affected rankings even when the selector scrolls away.

## 14. Proposed mobile layout

Menu and title → active notices → actionable links when present → two-row summary → five recent cards with Show More → year and period controls next to the switchable monthly plot → Usage Insights → department distribution last because it grows with department count. Keep Drafts separate if scope text wraps. Avoid duplicate queue figures.

## 15. Recommended implementation phases

1. Fix session and individual expiry enforcement. Test expired/yesterday, today, future and past-dated advance, revoked token, maintenance, delegation boundaries, private routing, missing or same recommender and dual-role actors.
2. Agree card populations and labels. Compare each count to authorized list IDs, verify printed transitions, mixed units, one slip with multiple lines, sparse years, no years, failure states and historical assignment changes.
3. Reuse the connection and measure full authenticated navigation before and after. Introduce filtered actions and move Recent. Repeat the seven widths, long notices, keyboard, theme, menu, idle reload and detail tests.
4. Add annual ranking alignment and type mix, then optional windows and comparisons. Reconcile totals for each authorized cohort including January, zero baselines and partial months. Defer actual-usage reporting until supported by independent records.

## 16. Screenshots and verification limits

[320 px](dashboard-320.jpg) · [375 px](dashboard-375.jpg) · [390 px](dashboard-390.jpg) · [430 px, dark](dashboard-430.jpg) · [768 px](dashboard-768.jpg) · [1024 px](dashboard-1024.jpg) · [1440 px](dashboard-1440.jpg)

Ran [tests/dashboard_ui.cjs](../tests/dashboard_ui.cjs) in Chrome with in-memory measurement and full-page capture before each width's interactions. All seven passed. Dark mode was enabled at the end of the 390 check, so the next capture at 430 is dark. The suite exercised chart and ranking switches, expansion, menu, long strings, duplicate initialization, reload state, year fallback, personal scope, empty/error views and one modal click producing one JSON and one HTML request. No fixture console errors.

The fixture renders production templates and assets with synthetic data, a reduced sidebar, simulated modal responses and no live idle timer or notification traffic. Screens demonstrate layout only. Year, counts and sample rows are independent placeholders. Full account navigation, real-world long content, assistive technology, physical touch devices, live concurrency and production timings remain unverified. The inspection created only this report and the seven screenshot files in the repository.
