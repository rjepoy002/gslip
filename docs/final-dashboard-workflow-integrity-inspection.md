# Final dashboard and business workflow integrity inspection

18 December 2026 · GSLIP · Local working tree

## 1. Executive summary

**PASS WITH CONDITIONS.** No unintended change to transaction routing, status transitions or workflow authority was identified in the dashboard diff. In 63 paired comparisons, the old and current lists returned identical slip IDs. Six baseline totals disagreed with the rows. All current totals and corresponding badge checks agreed. Authenticated dashboard tests left three transaction tables unchanged in an isolated database.

Release review should address an inherited draft cancellation authorization gap, confirm the three untracked runtime dependencies are included and complete the end-to-end checks in §12. This inspection created only this report in the repository. No fixes, staging, commit, push or deployment were performed.

## 2. Git comparison baseline

The immediate checkpoint is HEAD `adb2b55a1e579fd984c547d476ccd48791d12156` (Modernize responsive dashboard and dynamic year selector). Responsive behavior and the dynamic year selector already existed there. Earlier checkpoints include Approved filters (648871d), mobile lists and bulk actions (e9b088d), mobile cards and legacy templates (e11d282), Advance validation (9bd33bd) and Advance introduction (a313231).

Reviewed status, history, the HEAD diff, stat and name-status outputs, index and untracked files separately. At intake there were 40 tracked modifications, all unstaged, 957 insertions and 2,355 deletions, plus 13 untracked files excluded from those statistics. Compared actual PHP, SQL, scripts and tests with the checkpoint. Context came from [operational inspection](operational-dashboard-enhancement-inspection.md), [refinement](dashboard-refinement-data-accuracy-security.md) and [collapse implementation](dashboard-collapsible-sections.md).

## 3. Complete modified file inventory

Each filename is relative to its row’s directory. M denotes tracked edits and U denotes untracked additions. Classification reflects the primary purpose. Cross-cutting effects follow in §§4–5.

| Class | State | Directory | Files |
|---|---|---|---|
| UI/UX enhancement | M | assets/css | dashboard.css |
| UI/UX enhancement | M | assets/js | dashboard.js, app-ui.js, dark-mode.js |
| UI/UX enhancement | M | includes | dark-mode-preload.php |
| UI/UX enhancement | M | includes/dashboard | cards.php, charts.php, insights.php |
| Reporting and analytics | M | includes/dashboard | approved.php, counts.php, drivers.php, fuel.php, fuel_items.php, recent.php, routes.php, user.php, vehicles.php, years.php |
| Reporting and analytics | U | includes/dashboard | departments.php, notices.php |
| Reporting and analytics | M | root | approved_slips.php |
| Reporting and analytics | M | includes/pending | query.php |
| Performance optimization | M | includes | sidebar.php |
| Performance optimization | U | includes | sidebar_counts.php |
| Approved security enhancement | M | root | dashboard.php, index.php, approve_gas_slip.php, recommend_gas_slip.php |
| Approved security enhancement | M | includes | gas_slip_access.php, login_session.php |
| Approved workflow safeguard | M | includes | gas_slip_workflow.php |
| Approved workflow safeguard | M | root | view_gas_slip_modal.php |
| Testing and documentation | M | tests | advance_withdrawal_cases.php, approval_separation_cases.php, authentication_lifecycle.py, authentication_ui.cjs, bulk_processing_cases.php, dashboard_ui.cjs, gas_slip_access.php, legacy_template_cases.php, monitoring_access.php, recommender_approved_visibility_cases.php, recommender_pending_visibility_cases.php |
| Testing and documentation | U | tests | dashboard_cases.php |
| Testing and documentation | U | docs | dashboard-collapsible-sections.md, dashboard-refinement-data-accuracy-security.md, refined-320.jpg, refined-375.jpg, refined-390.jpg, refined-430.jpg, refined-768.jpg, refined-1024.jpg, refined-1440.jpg |

No intake file was classified as an unintended business logic modification. This report is one additional untracked documentation file.

## 4. UI-only change inventory

- Summary cards remain visible. Monthly Analytics, Withdrawal Types, Usage Insights, authorized Department Distribution and Recent Gas Slips follow in that order. Recent appears last with table/cards and mobile Show More/Less.
- Each header toggles its own body. Title and subtitle remain visible. Selectors and other controls are excluded. Native chevrons support keyboard activation, action tooltips, expanded state and target references. Transitions respect reduced motion.
- First use expands every section. The dashboard stores visibility flags under user-scoped keys derived from the user ID. Invalid or unavailable storage falls back safely. Chart choice uses session storage and ranking navigation uses history state. No new preference payload contains slip records, credentials or fuel details. Shared theme readers tolerate unavailable storage.
- Chart resizing after reveal, mobile switching, theme redraw, ranking tabs, responsive cards and expansion do not change eligibility or submit transactions. Expansion uses existing data. Period and year changes can request fresh reports. Opening a slip invokes the existing detail flow.

## 5. Approved backend change inventory

**Identity and access.** `dashboard.php:9–38`, `includes/login_session.php:29` and `includes/gas_slip_access.php:95–101` use the active database actor and exact token match, refresh flags and guard full and fragment requests. Expired identity is cleared with login feedback. Unauthorized panel requests receive authentication or access errors. Individual recommendation and approval also validate the actor. Approval uses the current department. The original permission functions at lines 1–92 remain unchanged.

**Counts and list membership.** Total counts one base slip per approved or printed record across all years and both types. EXISTS avoids multiplying records by routes, assignments or fuel lines. View permission applies first. Personal scope is own, recommender scope uses view, ordinary approvers are additionally restricted by creator department, and administrators and private approvers use view without that extra restriction. The ordinary approver restriction also applies to dual-role totals.

Pending and Approved use the original list branch order through shared helpers at `includes/gas_slip_access.php:110 onward`. Approved includes saved printed-at, approval-date and search filters (number, Requested By, Purpose and route endpoints). Explicit URL grouping remains list-specific. The prior count excluded a private designee from a cooperative branch allowed by the row query. Reconciliation follows the rows. An ID tie-breaker makes equal issuance dates deterministic and may move tied rows between pages. Sidebar conditional counts replace separate reads, retain displayed draft/recommended counts and distinguish unavailable counts from zero.

**Analytics.** Visible positive issuance years drive the allowlist and newest-year fallback. Half-open date ranges support full year and trailing three/six months bounded by January, ending in the current month or historical December. Monthly counts include printed slips. Withdrawal Types splits Advance from the completed total. Monthly dual-role recommender analytics retain their broader view-based branch. Future months are blank, elapsed empty months show zero. Monthly fuel reports allocated Diesel and Unleaded liters from request lines for permitted approvers/admins.

Usage rankings use completed visible records, selected periods or all time and stable top-ten ordering. Vehicle rankings use liters, items count requests with their own units, routes count distinct slips and drivers group Requested By text by distinct slip, including slips without fuel lines. Recent selects ten completed visible slips before ordered route expansion, initially five on mobile. Department Distribution retains the admin/private gate and groups by creator department with ANOD/ASOD area mapping. Private-only and private/recommender accounts can now receive visible results where the old query skipped them. Delegation notices check active registered primaries and area eligibility. Neither presentation grants action rights.

**Validity.** The former bulk date predicate now protects individual and bulk conditional writes and the modal. See §6. The existing notification and transaction paths remain in place.

## 6. Business workflow comparison matrix

Results combine source comparison and the specific executed evidence in §9. A source match alone does not establish a complete browser journey.

| Process | Previous behavior | Current behavior | Changed? | Authorized change? | Result |
|---|---|---|---|---|---|
| Create and submit | Validate vehicle, routes, requester, purpose, validity and quantities. Standard new submission enters pending | Same save path and inputs | No | — | Unchanged |
| Numbering | Year plus user ID padded to at least three digits and inserted ID to at least six | Same construction | No | — | Unchanged |
| Multiple slips and duplicates | Existing multi-row controls and duplicate warning with confirmation | Same checks and ordered links | No | — | Unchanged |
| Draft save, template and edit | Existing draft persistence and template loading. Owner draft locked for resubmission | Same draft path, number retained on submission to pending | No | — | Unchanged |
| Normal fuel | Route allocation and vehicle-specific computation | Same validation and rounding | No | — | Unchanged |
| Cooperative | Pending → recommended by assigned primary or eligible delegate → approved by independent department approver | Same recipients and stage authority | No | — | Unchanged |
| Recommender-only | Configured nonprivate department/area permits pending → approved with both actor stamps | Same exception at recommendation only | No | — | Unchanged |
| Private | Department recommendation then independent global private approval | Same ownership and assignment gates | No | — | Unchanged |
| Secondary assignments | Existing date, active assignment, area and department rules | Same decision policies | No | — | Unchanged |
| Individual actor validation | Session context supplied identity and department | Current active actor and matching token required | Yes | Yes | Approved security improvement |
| Individual recommendation and approval | Modal date gate without equivalent individual write condition | Normal validity today or later in Manila required at write, Advance exempt | Yes | Yes | Approved workflow safeguard |
| Recommend All and Approve All | Confirmation, expiring selection, per-row lock, authorization and date recheck | Same protections via shared predicate | Refactor | Yes | Approved workflow safeguard |
| Individual and bulk rejection | Authorized pending or recommended → rejected with reason | Same, no new expiration gate | No | — | Unchanged |
| Withdraw | Owner pending or rejected → draft with notification cleanup | Same | No | — | Unchanged |
| Cancel | Draft → cancelled with incomplete ownership enforcement | Same inherited issue in §10 | No | — | Unchanged |
| Advance Withdrawal | Manual quantity and claim date, no normal expiry, standard routing, history and print notice | Same type selection, validation, blue Advance marker and print rules | No | — | Unchanged |
| View and print | Authorized viewing, separate print relationship, approved → printed, conditional reprint | Same timestamp and Print Once behavior | No | — | Unchanged |
| Notifications | Submission and successful stage changes drive existing recipient logic | Same triggers, dashboard delegation display refined | Display | Yes | UI-only improvement |
| Login, logout, Remember Me and maintenance | Existing lifecycle and guarded access | Lifecycle retained, dashboard revalidates restored identity and flags | Yes | Yes | Approved security improvement |
| Monitoring and details | Existing monitoring scope and record checks | Same scope, modal uses shared date gate | Gate | Yes | Approved workflow safeguard |
| Pending, Approved and filters | Separate count and row predicates could disagree | Shared row membership and saved filters | Yes | Yes | Approved reporting change |
| Totals, monthly, types and rankings | Separate aggregation scopes and incomplete printed coverage | Completed-slip and period rules in §5 | Yes | Yes | Approved reporting change |
| Departments and recent | Role-dependent query gaps and prior recent selection | Authorized grouping and bounded recent query | Yes | Yes | Approved reporting change |
| Connection and sidebar | Repeated connections and separate badge queries | Guarded connection reuse and consolidated counts | Yes | Yes | Approved performance optimization |
| Navigation, cards, charts, tabs and themes | Responsive dashboard and year selection | Independent persisted sections, Recent last, chart redraw | Yes | Yes | UI-only improvement |
| Physical printing and live notification delivery | External outcomes dependent on environment | No live comparison performed | Unknown | — | Unable to verify |

Source anchors for the comparison

- `save_gas_slip.php:134–175` checks duplicate confirmation and assigns numbers. Existing route and fuel writes share the save transaction. `includes/gas_slip_fuel_validation.php` retains longest-route fixed allocation, two-wheel allocation plus 0.6 per additional route, rounded-up four-wheel distance/efficiency and truck idling allowance before rounding. Advance requires a positive manual amount with up to two decimals and a claimed date no later than Manila today, stored in validity_until.
- `includes/gas_slip_workflow.php:6–7,310–322,378–384,429,488–495` guards all three conditional writes. A persisted recommended slip still needs an independent approver even after a setting changes. Expired normal slips may remain visible. Repeated actions must still match the expected status. `bulk_processing.php:126–188` rechecks actors and slips under lock. Rejection uses `includes/gas_slip_rejection.php`. Withdrawal uses `withdraw_gas_slip.php:16–38`.
- `includes/notifications.php:291,360` retains department then global private routing and cooperative primary/active secondary then department routing. Receipt of a notification does not establish permission. `includes/print_access.php:7` checks admin, creator or recorded recommending/approving actor. `update_printed_at.php:51–94` locks the row, preserves the initial timestamp and limits reprints. Dashboard interaction introduces no automatic approval or printing.

## 7. Role-based authorization comparison

The following policies apply on both sides of the checkpoint for the same valid actor. New validation can deny stale sessions sooner. Action rights are checked independently from lists and card visibility.

| Role | Visibility and list scope | Recommendation and approval |
|---|---|---|
| Regular requester | Own records before and after approval including private. Pending includes own pending, recommended and rejected. Approved includes own completed | No authority from creation alone |
| Primary recommender | Actionable queue plus own open/rejected. Approved list limited to own or personally recommended completed slips within view | Selected active primary in preparer department with eligible area. Area membership alone is insufficient |
| Secondary recommender | Delegated actionable records and own/history under applicable policy | Eligible primary still required. Inclusive delegation dates, active secondary, same department and matching area apply |
| Department approver | Operational scope uses preparer department and mapped preparer area for cooperative records. Private oversight within department | Department recommendation on pending private unless global designee. Independent approval of recommended cooperative when eligible |
| Secondary approver | Same departmental appointment and mapping tests when assigned | Same independent actor rule. Recommender delegation does not confer approval |
| Private vehicle approver | Global private oversight. Private approval queue. Completed list still uses vehicle/history branches | Global designation plus own department appointment, different positive recorded recommender. Excluded from ordinary cooperative approval and private recommendation |
| Administrator | Broad view and reporting. Admin-only personal list branches remain personal | No automatic recommend or approve privilege |
| Monitoring user | Existing monitoring scope and direct-access checks | Monitoring alone grants no stage authority |
| Multiple roles | Recommender list branch first, reporting exceptions in §5 | Applicable assignment and ownership predicates still apply, no self-approval of a recommended slip |

Non-draft history retains recorded recommending, approving and rejecting participants. Current recommender completed-record view uses slip-area eligibility for ANOD/ASOD and departmental scope elsewhere. That broader view does not automatically populate the Approved list. Approver completed rows require view plus private participation/designation or cooperative creator-area mapping. Direct modal, print, workflow and ranking requests retain separate guards.

## 8. Database integrity findings

| Access | Finding |
|---|---|
| SELECT | Actor/token, role and delegation lookups, scoped list rows/counts, saved filters, modal validity, grouped reports, recent routes and badge reads. User values use bindings or typed IDs. Ranking fragments read reports |
| INSERT | No added application insert path. Existing creation, route, fuel and notification writes remain outside dashboard reporting |
| UPDATE | Recommendation and approval gain the date predicate. No new status target, numbering assignment, fuel computation or print field write |
| DELETE | No added application delete path. Existing notification cleanup remains separate |
| DDL | No application schema, column removal/rename, index, trigger or stored procedure change in the inspected tree |

The guarded dashboard connection serves the reporting reads without opening a workflow transaction. Authentication bootstrap can still use separate connections. Existing list transactions and individual/bulk commit, rollback and affected-row handling remain in their original paths. Failed identity checks deny access and unavailable counts have a separate display state. Session, Remember Me and notification bookkeeping are separate from slip data. No consistent snapshot across concurrent dashboard reads is guaranteed.

In the disposable authentication harness, SHA-256 comparisons of ID-ordered full rows in gas_slips, gas_slip_routes and fuel_requests matched before and after personal/admin dashboard and ranking responses and again after browser interactions. This tests net changes to those tables. It cannot detect a transient write reversed before sampling. Static review found no dashboard transaction write path.

## 9. Regression testing results

Executed against disposable schemas, synthetic fixtures or local browser harnesses. No actual application transactions were used for writes. Suite counts overlap and should not be added.

| Executed under tests/ | Observed result |
|---|---|
| gas_slip_access.php | 218 passed, including creator first print, Print Once denial, permitted reprint and unrelated-user denial |
| advance_withdrawal.php | 254 passed |
| bulk_processing.php | 355 passed including approval separation cases |
| legacy_template.php | 257 passed including browser and Advance coverage |
| Included recommender_pending_visibility_cases.php, recommender_approved_visibility_cases.php and dashboard_cases.php | Passed within parent suites |
| monitoring_access.php and recommender_areas.php | 119 and 39 passed |
| authentication_lifecycle.py with Chrome, authentication_ui.cjs | 145 lifecycle and 74 browser checks passed. Included login, restored identity, stale roles, inactive/revoked sessions, logout and restricted ranking requests. Instrumented rerun passed 147 lifecycle checks including two snapshot assertions |
| maintenance_lifecycle.py | Passed |
| dashboard_ui.cjs | Passed at 320, 375, 390, 430, 768, 1024 and 1440 px plus collapse groups |
| approved_filters.cjs, mobile_gas_slip_lists.cjs, advance_withdrawal_tags_ui.cjs | Passed including 11 mobile-list cases |
| advance_withdrawal_ui.cjs, bulk_processing_ui.cjs | Passed including date parity and theme coverage |
| grid_manual_rows.cjs, route_recalculate_ui.cjs, request_details_ui.cjs | Passed including route changes, multi-row controls and responsive details |
| PHP lint, node --check and git -c core.safecrlf=false diff --check HEAD | All 37 changed/new PHP and five changed JS/CJS files passed syntax checks. No tracked whitespace errors |

Dashboard browser coverage included independent header and keyboard toggling, selector isolation, reduced motion, blocked/invalid storage, user separation, reload and navigation, shortened automatic refresh, year/period and ranking state, chart reveal/resizing, theme changes and modal opening. No horizontal overflow, duplicate chart instance or script error was reported by these checks. No PHP warnings or fatal errors were observed in the reviewed test output.

**Independent baseline comparison.** Extracted old and current Pending and Approved query blocks and ran both over the same 122 synthetic slips, including tied dates, seven statuses, both ownership categories, normal/Advance, delegation and overlapping assignments. Nine identities covered requester, primary and delegated recommender, primary and secondary approver, private approver, administrator and overlapping roles. Each ran Pending plus six Approved variations (default, unprinted, printed, route search, requester search and approval date range). Compared sorted full ID sets with a 1,000-row limit. Across 63 pairs there were zero membership differences, six old count mismatches, zero current count mismatches and zero badge mismatches. This checks membership independently of the new shared counts. It does not compare page order.

## 10. Identified unintended changes

No new unintended workflow or permission change was identified. No corrections were applied.

**Inherited authorization issue — high priority.** In both versions, `cancel_gas_slip.php:6–23` checks for a session user ID but restricts the update only by slip ID and draft status. A signed-in user could cancel another creator’s draft. The endpoint also reports success without checking affected rows. Review separately before release. Validate the current actor, require ownership in the conditional update and report success only for one affected row. Add isolated owner, non-owner and stale-status tests. This finding is based on source inspection. No live cancellation was attempted.

## 11. Remaining risks

- The untracked runtime files `includes/sidebar_counts.php`, `includes/dashboard/departments.php` and `includes/dashboard/notices.php` must accompany their callers. Omitting a required include can break a clean checkout, including pages sharing the sidebar.
- Review private-approver department results and dual-role monthly versus all-time scope with representative accounts. Different reporting and list populations can legitimately yield different totals.
- Concurrent status changes can shift counts between requests. Equal-date pagination now has deterministic tie ordering. Neither observation implies a change to record authority.
- In `view_gas_slip_modal.php:147–152` eligibility is read before the missing-row guard. A record disappearing between checks could cause a warning. Review guard ordering separately. The race was not reproduced.

## 12. Verification limitations

Static comparison covered creation, save, numbering, routing, calculation, transaction boundaries and notification paths. The suites exercised selected endpoints and browser flows. A complete fresh creation through delivery and physical printing for every role, alternate legacy entry points (add_slip.php and actions/store_gas_slip.php), every draft operation and real notification delivery remain unverified. No production data comparison, device lab, concurrent load, midnight rollover under contention or database outage simulation was performed.

Dashboard fixtures simulate some permissions and shorten refresh to 1.4 seconds. Authenticated Chrome coverage supplements them, without repeating every role at every width. The existing screenshots precede collapse work. Dated copies approve_gas_slip_08272026.php, approve_gas_slip_09022026.php and reject_gas_slip_07132026.php were absent and their conditional checks skipped. The authentication harness also omits absent index_09042026.php. Active endpoint tests passed. The differential and snapshot probes ran in memory and are summarized here without retaining database contents.

## 13. Release readiness assessment

**PASS WITH CONDITIONS.** The tested dashboard changes preserve workflow membership and introduce the approved validity safeguard. Before deployment, review the inherited cancellation issue and modal race, verify the complete file set from a clean candidate, and run isolated end-to-end cooperative, private, delegated, recommender-only and Advance journeys through notification and print verification. Include draft ownership and concurrent repeat actions in that review. Commit and deployment remain pending user review.
