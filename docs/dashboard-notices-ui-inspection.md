# Dashboard notices and banners UI inspection

Read-only inspection · 21 December 2026 · GSLIP

## 1. Executive summary

**Verified.** The dashboard has three independent assignment notices. All three can occupy the space between the heading and summary cards. Each repeats the same blue gradient, large icon and generated ACTIVE badge. At 375px the three-notice fixture consumed 980px between the header and the summary, including two 60px gaps between notices. The assignment lookup failure, by contrast, is an unstyled paragraph.

**Workflow finding.** Recommender Only Approval is a configuration reminder. The notice checks the viewer's department and profile area. An actual recommendation checks the requester's department and the slip's area, plus assignment, vehicle and workflow eligibility. The banner cannot establish final approval authority for a particular slip.

**Recommendation.** Place the three notices in one compact, labelled group with separate rows. Keep the configuration consequence visible. Give retrieval failures a distinct warning treatment. Keep maintenance blocking, transaction notifications transient and section errors next to their affected data. No application changes are part of this inspection.

## 2. Verified inventory and scope

The full page authenticates and refreshes workflow flags before querying notices. The rankings-only response exits earlier. The heading is “Dashboard” with “Gas slip activity and fuel allocation”. The page then renders the lookup warning, delegation, secondary approval, final approval configuration, cards and charts in that order. See `dashboard.php:9–38,71–90,113–136,179–183,229–263`, `includes/dashboard/user.php:3–9` and `includes/login_session.php:29–136`.

There is no separate dashboard banner for a primary approver, a primary recommender, an administrator, a private approver, a list of assigned areas, or a general administrative announcement. Area and department information appears inside the three notices. The administrator's maintenance link is navigation. The maintenance reason is event-specific. Sidebar counters, profile roles, chart legends and routine metrics are not announcements.

Sections 3–7 record existing behavior. Text in braces represents runtime values. Quotes normalize HTML whitespace and entities. Generic runtime error strings, administrator-entered reasons and stored notification content cannot be enumerated from static files alone.

## 3. Role and display-condition matrix

| Notice and purpose | Who sees it and when | Lifetime, controls and coexistence |
| --- | --- | --- |
| Secondary Recommender Assignment — identify delegator and dates | Current user is the secondary on an active delegation in the session department. The active primary belongs to that department's recommender list and has the viewer's area. Database CURDATE is within both inclusive dates. Highest matching delegation ID wins. | Date-limited, checked on full render. No controls. Can coexist with both other notices. |
| Secondary Approver Assignment — identify alternate responsibility | Current user has a non-primary approver row for an active department with a primary approver row and a joined primary user. Highest matching secondary assignment ID wins. No separate primary availability, primary active-status, viewer-area or viewer-department test in this query. | Persistent while matched. No controls. May coexist with either or both other notices. Primary designation is optional. |
| Recommender Only Approval — explain when recommendation is final | Refreshed is_recommender is true and a department_approval_settings record for the viewer's department and area has recommender_only = 1. Registered and qualifying delegated recommenders can satisfy the flag. | Configuration-dependent. No dismissal or action. Can coexist with both assignments. |
| Assignment lookup failure — disclose incomplete information | Any signed-in dashboard viewer when a notice query throws mysqli_sql_exception. | Until successful render. No retry control. Earlier query results can remain alongside it. Later queries in the same try block do not run. |
| Maintenance countdown — protect availability transition | Authenticated non-admin on an open page during an enabled event. Active maintenance redirects a new non-admin page request. | Blocking until logout, cancellation or state change. Can overlay assignments. See §6. |
| Success, workflow notifications, permission prompts and session errors | Session, recipient, browser and request state, not a general role broadcast. | See §§5–7. A terminating response replaces the dashboard. |

The first two assignment lookups do not require a separate dashboard role flag. The third uses the recommender flag. None excludes admins by role. The three PHP if statements are independent. Concurrent rendering is possible by code, without implying that a live user currently has all three assignments.

## 4. Exact assignment copy, markup and visual treatment

### Secondary Recommender Assignment

Source: `dashboard.php:136–179`, `includes/dashboard/notices.php:2–10`.

- “You have been designated as a Secondary Recommender by {PRIMARY NAME}.”
- “Delegation Period: {start} – {end}”
- “You may recommend gas slips within your assigned department and area during this period.”

Font Awesome solid user-check, regular calendar in the period chip. Both dates use PHP F j, Y. The joined primary name includes the first name, optional middle initial and surname. The name is uppercased and HTML-escaped.

### Secondary Approver Assignment

Source: `dashboard.php:181–229`, `includes/dashboard/notices.php:12–20`.

- “You have been designated as a Secondary Approver for {department}.”
- “Primary Approver: {PRIMARY NAME}”
- “{primary designation}” if nonempty.
- “You may approve gas slips as an alternate approver when the primary approver is unavailable.”

Solid user-shield, solid user-check in the primary approver chip. The title has an extra span.secondary-notice-status. No dedicated rule for this span was found. The availability sentence is guidance. The notice does not check whether the primary is unavailable.

### Recommender Only Approval

Source: `dashboard.php:231–259`, `includes/dashboard/notices.php:22–27`.

- “You are authorized to provide FINAL APPROVAL for gas slips in your assigned area.”
- “The Approver step will be skipped. Please review the gas slip carefully before providing your final approval.”

Solid user-check and strong emphasis on FINAL APPROVAL. No period chip, area name, private-vehicle qualification or action.

### Shared formatting for all three

| Element | Verified implementation |
| --- | --- |
| Structure | div.secondary-recommender-notice.mb-4 contains div.secondary-notice-icon with an i, then div.secondary-notice-content with title, text, optional period and note divs. Names and key terms use strong. These are static divs without heading semantics, live roles, close buttons or disclosure controls. |
| Frame | `assets/css/style.css:1910–1956` uses centered flex, 18px gap, 20px × 24px padding, 14px radius, pale blue border, 5px blue left edge, blue-to-white gradient, top gradient pseudo-element and two shadows. The 20px upper margin and Bootstrap mb-4 lower margin compound the dashboard grid gap. |
| Icon and title | Lines 1959–2020 use a 52px blue square, 13px corners, shadow and 21px white icon. Title is 17px bold navy. Every title gets CSS-generated “ACTIVE” in 10px bold green on pale green, regardless of notice type. It has no independent status check. |
| Text and metadata | Lines 2021–2083 use 14px blue-gray text, 700-weight emphasis, a bordered white inline-flex chip with 13px content and 8px radius, then muted 12.5px notes. |
| Phone | Lines 2085–2117 switch at max-width 576px to top alignment, 17px padding, 13px gap, 44px icon container, 18px glyph, 15px block title and a wrapping period. The badge remains. |
| Dark mode | Lines 2480–2506 use a navy/slate gradient, blue border, pale blue title and lighter text, chip and notes. The blue icon, accent ornament and green badge retain their base styling. |

**Lookup failure.** “Some assignment notices could not be loaded.” is a standalone p with role=alert at `dashboard.php:85–90,133–135`. No icon, title, action or warning palette. It inherits dashboard typography and light/dark ink, with paragraph margins reset by `assets/css/dashboard.css:1–16`.

## 5. Verified dashboard data states and errors

These are independent local messages. They can coexist with notices and one another. They have no dismissal timer. Their visibility follows the section body, active chart or tab, and current response. Existing selectors, tabs and disclosure buttons belong to the containing section. No separate retry button is rendered.

| Surface and source | Exact copy and condition | Presentation and interaction |
| --- | --- | --- |
| Summary, `includes/dashboard/cards.php:2–23` | “Unavailable” replaces a missing Total Gas Slips, Pending or Approved value. The total also checks counts failure. | All viewers. Strong metric inside dash-box. Blue files, amber clock or green check-circle remain. Pending and Approved remain links. Drafts ({count}) is a conditional navigation link, not an alert. |
| Monthly Analytics, `includes/dashboard/charts.php:28–79` | With no selected year, “Could not load analytics years.” on approved-data failure, otherwise “No authorized gas slips available.” | All viewers. Plain p.dash-box.dash-empty in the section. |
| Monthly Gas Slips and Monthly Fuel Allocation, `includes/dashboard/charts.php:3–24,65–79` | “Could not load chart data.” on module failure. Otherwise “No approved or printed slips this year.” or “No fuel allocations this year.” | Slip plot for all, fuel for admin or approver. p.dash-empty with Bootstrap exclamation-circle for failure or bar-chart for empty. On mobile only the selected plot is shown. |
| Department Gas Slip Distribution, `includes/dashboard/charts.php:4–24,101–108` | “No department activity found.” for no positive total, or “Could not load chart data.” | Admin or private approver. Same plot treatment, all-time scope. |
| Chart rendering, `assets/js/dashboard.js:96–118` | “Chart unavailable.” on caught chart rendering error. | Replaces the affected canvas container with dash-empty text. No icon or action. |
| Period information, `includes/dashboard/charts.php:59`, `assets/js/dashboard.js:9,22–30` | “{month or month range} {year}” with optional “ · {month} in progress” and “ · Future months unreported” | Small muted polite live text for the reporting range. Changes with the period. Not a warning. |
| Withdrawal Types, `includes/dashboard/charts.php:84–99` | “Could not load withdrawal types.” on approved-data failure. | All viewers. Plain p.dash-empty. Otherwise Normal Withdrawal, Advance Withdrawal and Total update in a polite live region. |
| Usage Insights, `includes/dashboard/insights.php:17–40`, `assets/js/dashboard.js:210–244` | “No usage records found.” or “Could not load usage records.” per Vehicles, Fuel, Routes or Requesters. “Loading rankings…” during fetch. “Could not load rankings. Change the period to retry.” on non-aborted failure. | Admin, approver or recommender. Bootstrap list-ol for both empty and error. Small #rank-label with role=status normally shows the range or “All Time”. Period selection retries. |
| Recent Gas Slips, `includes/dashboard/charts.php:113–158`, `includes/display_format.php:58–80` | “No recent gas slips” / “Your latest gas slip activity will appear here.” for zero rows. “Unable to load gas slips” / “Refresh the page to try again.” when result unavailable. | All viewers. div.slip-empty containing i, h3 and p. Status uses emerald file-lines. Alert uses amber circle-exclamation. No refresh button. |
| Advance reminder, `includes/dashboard/charts.php:123–137`, `includes/display_format.php:100–108`, `assets/js/app-ui.js:13–77` | “Advance Fuel Withdrawal — Fuel already claimed. Do not claim again.” for Advance entries. | Blue A button after Approved A or Printed P, separate from row activation. Hover, focus or click shows a fixed navy tooltip with white text. Escape, blur or outside interaction hides it. Same card/table source. |

Section styling is in `assets/css/dashboard.css:34–55,57–83,88–116,155–180`. Empty plots use 28px vertical padding, centered muted text and 22px accent icons where present. Light and dark dashboard tokens apply. Mobile summary icons shrink from 42px to 34px. Year changes can show a loading shimmer. Recent empty panels have separate light/dark variables, 12px corners and 48px icon circles in `assets/css/style.css:2970–3042`. The tooltip is capped at viewport width minus 16px.

### Page and request failures

- `dashboard.php:10–28` returns “Could not verify your session. Please retry.” as a plain 503 response on verification query failure. Missing identity on the full page redirects to login, which can show “Session expired. Please sign in again.” at `index.php:6–7,199–202`.
- `dashboard.php:113–123` terminates rendering with “Could not load dashboard navigation. Please reload the page.” in a plain p with role=alert on sidebar database failure. No special icon, responsive styling or reload control.
- Ranking requests can return “Session expired. Sign in again.”, “Usage insights are unavailable for this account.” or “Analytics years changed. Refresh the dashboard.” at `dashboard.php:15–17,34–36,71–75`. The normal client reloads on 401, 403, 409 or redirect. These response bodies are not three extra visible banners.

## 6. Verified maintenance and workflow notifications

### Maintenance

“System Maintenance Notice” — “System maintenance will begin shortly. You will be automatically logged out when the countdown ends.” Then “{seconds} seconds remaining”, optional administrator-entered reason, and “Acknowledge and Log Out”.

`includes/sidebar.php:98,520` loads the shared styles and script. `assets/js/maintenance.js:15–39,66–105,137–184,214–219` polls every three seconds and rechecks on focus or return. An enabled event for an authenticated non-admin opens a centered SweetAlert warning with a wrench SVG, dark backdrop and role=timer. No Escape, outside click, cancel or close button. Confirmation requests logout. Errors use the response message or “Unable to update maintenance.” The countdown alone cannot authorize logout. Server-confirmed active state triggers logout. Cancellation or exemption closes the notice.

`assets/css/maintenance.css:56–70` caps width at 34rem or viewport minus 32px, uses 18px corners, a 23–30px title, 60–80px teal timer, an optional reason panel and explicit dark overrides. The large timer has a distinct operational purpose. `includes/maintenance.php:27–48` guards new requests. The maintenance management form, operational badge, completion message and #maintenance-status retry text require elements absent from the dashboard. They belong to the separate maintenance page.

### Workflow toasts

`ajax/get_notifications.php:6–39` selects the session recipient's undisplayed notifications oldest first. `assets/js/notifications.js:26–78,80–171` polls immediately and every five seconds. It attempts sound playback. A hidden tab flashes “🔔 {title}” instead of opening the toast. Foreground SweetAlert toasts appear bottom-end with **View** and a close button. The timer is commented out. Resolution posts the notification ID to mark it displayed. Multiple events can arrive together, but the loop does not queue separate simultaneous SweetAlert windows.

| Exact title | Exact message | Recipient, type and source in includes/notifications.php |
| --- | --- | --- |
| Private Vehicle Gas Slip | Gas Slip {code} is awaiting your recommendation. | Department approvers, new_pending, lines 289–295 |
| New Gas Slip Pending Recommendation | Gas Slip {code} is awaiting your recommendation. | Eligible assigned primary and applicable delegated secondary, new_pending, lines 296–317 |
| Private Vehicle Awaiting Approval | Gas Slip {code} is awaiting final approval. | Configured private approver, recommended, lines 360–366 |
| Gas Slip Awaiting Approval | Gas Slip {code} is awaiting your approval. | Department approvers, recommended, lines 367–371 |
| Gas Slip Approved | Gas Slip {code} has been approved. | Requester, approved, lines 396–418 |
| Gas Slip Rejected | Gas Slip {code} has been rejected. | Requester, rejected, lines 422–445 |

The client displays the stored title and message. Code can fall back to # plus record ID. New pending uses info, recommended warning, approved success and rejected error. View opens Pending for new pending, recommended and rejected, Approved for approved, otherwise Dashboard. Browser/OS push delivery is outside the dashboard DOM. Receiving a notification conveys no approval right.

## 7. Other verified dialogs and feedback

These are event-triggered and can overlay static notices. SweetAlert calls share a popup surface and can replace one another. Standard dialogs use library sizing and semantic icons across desktop and mobile. Dark popup, title and body overrides and muted prompt help are in `assets/css/style.css:2128–2149`. No dashboard-specific queue was found.

| Trigger and source | Exact copy, appearance and controls |
| --- | --- |
| Nonempty session swal_success, `dashboard.php:283–293` | “Success” / “{session message}”. Green success icon, no confirm button, 2-second timer. Consumed once. No fixed dashboard-specific body. The generic #flashMessage handler in `assets/js/app-ui.js:79–91` requires markup absent from this page. |
| Eligible browser without a granted active subscription, `dashboard.php:272–274`, `assets/js/push-notifications.js:219–268,289–297` | “Enable Notifications” / “Stay updated when your gas slips are pending, recommended, approved, or rejected.” / “You can turn notifications off anytime from Profile → Browser Notifications in the sidebar.” Info icon, “Enable Notifications” and “Not Now”. Non-confirmation stores a sessionStorage dismissal. |
| Denied browser permission, same script lines 202–217,248–257 | “Notifications Are Blocked” / “Browser notifications are currently blocked for e-GSlip.” / “To enable them, open your browser's site permissions for e-GSlip and allow Notifications. You can also manage notification settings from Profile → Browser Notifications.” Info icon, “OK”. Marks prompt dismissed for the browser session. |
| New subscription saved, same script lines 94–105,125–145 | “Notifications Enabled” / “Browser notifications are now enabled on this device.” / “You can manage or disable them anytime from Profile → Browser Notifications.” Success icon, “OK”. Existing subscription synchronization skips this popup. |
| Sidebar logout, `includes/sidebar.php:327–330`, `assets/js/app-ui.js:115–130` | “Logout Confirmation” / “Are you sure you want to log out?” Warning icon, “Yes, logout” and “Cancel”. User-triggered and dismissible. |
| Recent row opened, `includes/gas_slip_details_modal.php:4–20`, `assets/js/gas-slip.js:35–94` | “Gas Slip Details” / “Loading details…” in initial markup. JS replaces the body with a blue spinner and then details or a red Bootstrap alert alert-danger mb-0. “Unable to load gas slip details.” is the fallback. Large scrollable Bootstrap modal with Close. |

The permission prompt flag is set on every full dashboard render. Supported secure context, browser APIs, session dismissal, permission and subscription state govern actual display. Profile's “Browser Notifications” status is a separate small muted polite live region, not a top banner. It begins “Checking availability...” with an outlined “Enable Notifications” button, switching to “Disable Notifications” when enabled. See `includes/sidebar.php:459–468` and `assets/js/push-notifications.js:17–30,110–153,156–199,271–290`.

Profile status strings include “Enabled”, “Not enabled”, “Browser notifications require a supported browser and HTTPS (or localhost).”, “Notifications are blocked. Allow them in your browser site settings.” and “Notification permission was not granted. Select Enable Notifications to try again.” Browser/API errors can supply their own message. Local fallbacks at lines 28–54,67–80,146–150 include “The server could not update notifications. Please try again.”, “Could not reach the server. Check your connection and try again.”, “The server returned an unexpected response. Reload the page and try again.”, “The notification service worker could not start. Reload the page and try again.” and “The browser could not contact its push service. Check your connection and try again.”

Detail errors from `view_gas_slip_modal.php:28–34,49–50,65–66,86–87` include “Your session has expired. Please sign in again.”, “Invalid gas slip ID.”, “Gas slip not found.” and “You are not authorized to view this gas slip.” Recent records are restricted to completed slips by `includes/dashboard/user.php:8–9` and `includes/dashboard/recent.php:10–15`. Shared recommendation, withdrawal, rejection and approval confirmations are not routine dashboard notices. Their scripts being loaded does not establish that the corresponding controls are available.

## 8. Verified workflow and assigned-area integrity

1. **Configuration.** The primary approver settings card describes the per-area option and private-vehicle exclusion in `includes/settings/cards/primary_approver_card.php:220–278`. The confirmation and save request are in `assets/js/settings.js:1146–1217`. The save handler reads the session department, validates the submitted area against department_areas and upserts the setting for that pair in `save_recommender_only_setting.php:12–49,55–103`. Its enabled/disabled feedback at lines 129–130 belongs to Settings. The UI's location alone does not establish who may write the setting.
2. **Dashboard.** `includes/gas_slip_access.php:97–103` checks active identity and token. `dashboard.php:11–33` refreshes session assignments. `includes/login_session.php:29–87` recognizes registered recommenders or active, in-date delegated substitutes. The dashboard configuration lookup uses only the viewer's department and profile area after that flag check. It does not enumerate assignment rows or inspect any individual slip.
3. **Actual scope.** `includes/gas_slip_access.php:14–32,104–110` and `includes/recommender_assignment.php:170–193` require the proper pending workflow and selected, active primary for non-private recommendations. ANOD and ASOD use explicit recommender_area_assignments for the preparer's area. Other departments use the primary's matching area. A delegate additionally needs a valid active delegation and the matching primary/secondary areas and department. See `includes/recommender_areas.php:2–8`. Area membership alone cannot replace the selected primary.
4. **Decision.** Both `recommend_gas_slip.php:56` and `bulk_processing.php:187` call recommendGasSlipWorkflow. It obtains the requester department from the creator and gas_area_id from the slip via `includes/notifications.php:137–153`. It checks current authority, assignment and date eligibility in `includes/gas_slip_workflow.php:5–15,44–70,75–159,165–253`. Advance uses the existing claim-date exemption. Normal requests retain their date guard.
5. **Outcome.** Only non-private vehicles enter the settings lookup at lines 255–295. When enabled for the requester department and slip area, the guarded pending update sets approved status, both actor IDs, both timestamps and approver_type = recommender. It sends the approved notification without asking a separate approver. Otherwise the ordinary recommendation step applies. See lines 297–414. Private vehicles retain department recommendation and designated private final approval. The secondary approver banner does not override the independent approval, vehicle, department or area rules.

**Practical implication.** A multi-area primary can have profile area A and be assigned work in area B. If A is enabled and B is disabled, the dashboard reminder can appear while B still needs an approver. Reversing the settings can leave the reminder absent when B permits final approval. This is a consequence of different lookup keys, not a claim that such a live record exists. A delegation banner likewise describes a delegation, not all eligible requests. No visibility or authorization change is proposed.

## 9. Verified desktop and mobile observations

An in-memory Chrome fixture used the actual notice markup, locally installed styles and fonts in dashboard order, the dashboard wrapper and a summary marker. All three branches were shown together with sample name ALEX M. RIVERA, department ANOD, designation Department Manager and two December 21, 2026 date strings. No dashboard URL, authenticated session, database, live notification or maintenance action was invoked. Measurements are CSS pixels, rounded. The last column includes the grid spaces from the header bottom to the summary marker.

| Viewport | Delegation | Secondary approver | Final approval | Gap between banners | Header to summary |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 320 | 300 | 298 | 226 | 60 | 1,019 |
| 375 | 300 | 277 | 208 | 60 | 980 |
| 390 | 279 | 249 | 208 | 60 | 932 |
| 430 | 242 | 212 | 150 | 60 | 800 |
| 576 | 195 | 191 | 150 | 60 | 732 |
| 577 | 202 | 198 | 157 | 60 | 753 |
| 768 | 163 | 181 | 119 | 60 | 658 |
| 992 | 163 | 181 | 136 | 64 | 692 |
| 1440 | 163 | 181 | 119 | 64 | 674 |

No horizontal overflow appeared in the measured dashboard grid. The problem was vertical. Each pair adds 20px top margin, 24px computed bottom margin and 16px or 20px grid gap. In dark mode Chrome returned #bfdbfe for the title, #cbd5e1 for text and period, and #94a3b8 for the note. Physical devices, live combinations, screen readers, actual popup overlap and all user-supplied text lengths were not tested.

## 10. Existing theme components and design assessment

| Source | Reusable convention |
| --- | --- |
| `assets/css/dashboard.css:1–18,34–46,83–116,155–180` | The dashboard already defines --dash-bg, --dash-ink, --dash-muted, --dash-border, --dash-soft and --dash-accent. Accent is #087b55 in light and #79d7ab in dark. Borders are #dce5e0 and #40544c. Body is 14px, secondary text 13px and h3 is 14px semibold. Existing 14px card corners, 12px mobile padding and 16px mobile grid gap are suitable references. |
| `assets/css/style.css:3044–3085` | Create, Templates, Draft, Pending and Approved share --slip-primary #087b55, hover #066344, accent-soft #e7f3ed, radius .625rem and input radius .5625rem. These properties are scoped to those bodies. Use the dashboard equivalents here. |
| `assets/css/templates.css:1–32,109–116`, `assets/css/pending.css:1–26`, `assets/css/drafts.css:1–30` | Compact document or clock icon on a tinted rounded surface, 12–14px gap, semibold heading, muted subtitle. Dashboard summary icons already use a smaller 34px mobile container. |
| `assets/css/style.css:2986–3042`, `includes/display_format.php:58–80` | Existing semantic status and alert pattern, emerald information and amber failure icon. Reuse the semantics and color treatment. The full centered empty panel would take excessive space above the summary. |
| Bootstrap, Font Awesome and Bootstrap Icons, `dashboard.php:97–110,276–280` | Existing flex, gap, visually-hidden and alert utilities, plus user-check, user-shield, calendar and exclamation icons. No additional dependency is needed. |

**Assessment.** The 17px notice title competes with dashboard section headings. The 52px icon exceeds the 42px metric icon. Decorative gradients and shadows repeat across the stack. ACTIVE carries little additional information, has no separate data source and can wrap away from the title. The blue join between white surfaces reads differently from the emerald dashboard. Muted notes contain essential workflow consequences. A failed assignment lookup has less visual emphasis than routine assignments. Current copy repeats “designated” and “approval” while omitting the private exception. The 576px notice breakpoint leaves tablet users with desktop ornamentation even though the dashboard switches layout below 992px.

## 11. Recommended unified notice design and hierarchy

**Proposed only.** Keep the dashboard heading first. Immediately below it, render a single group only when there is an error or at least one assignment. Put the assignment lookup failure first, followed by the three existing conditions in their current order. Place summary cards directly after the group. Preserve all current visibility conditions.

- Use a labelled section with a visually hidden heading and a list of independent notices. Use one flat --dash-bg surface, 1px --dash-border, 10–12px radius and subtle separators. Let the outer grid own spacing. Remove mb-4, per-row outer margins, gradient strips and decorative shadows. Aim for 10–12px row padding, 8–10px internal gaps and 4px between copy lines.
- Use a 28–32px soft icon container with a 15–16px emerald glyph. Keep 14px semibold titles and 13px body text. Use 12–13px metadata with wrap and a readable line height. Mark redundant icons aria-hidden. Keep names, dates, department and designation visible. Drop the generated ACTIVE badge. Do not add dismissal, auto-hide or persistence to assignment messages.
- Use a neutral emerald treatment for assignments. Give the final-approval consequence a bold sentence and distinct icon. Use an amber alert with explicit failure wording for incomplete data. Keep red for failures requiring corrective action. Retain text as well as color. Do not shrink or demote the blocking maintenance countdown.
- Use the dashboard's 991.98px breakpoint for the compact layout. Allow dates and long names to wrap below their labels at phone widths. Do not truncate authority, dates or private-vehicle exceptions. Use 44px targets where controls already exist. Preserve mobile chart switching, section state and the sidebar menu slot.
- Keep failures local to each data section. Retain SweetAlert for decisions and transient feedback. Review popup precedence separately so notification prompts cannot interrupt a critical countdown. Avoid changes to polling, logout, routing or notification acknowledgement in a styling pass.

## 12. Suggested wording for review

| Proposed heading | Proposed body |
| --- | --- |
| Secondary recommender | “{PRIMARY NAME} delegated recommendations to you from {start} to {end}. Review eligible requests in your assigned department and area.” |
| Secondary approver | “You’re the alternate approver for {department}. Primary approver: {PRIMARY NAME} {optional designation}. Review eligible requests when the primary approver is unavailable.” |
| Final approval by recommender | “For eligible non-private slips in areas with this setting, your recommendation is final. Review carefully before submitting. Private vehicle slips still require separate approval.” |
| Assignment information incomplete | “Some assignments could not be loaded. Refresh the dashboard to try again.” |

Avoid naming an area unless it is already available and verified for the message. Do not infer a slip's final approval route from the viewer's profile. Preserve critical maintenance, expiry and claim warnings verbatim unless separately reviewed.

## 13. Regression risks and proposed single-phase plan

1. Capture baselines for no notice, each notice alone, all combinations, optional designation, long names and partial lookup failure. Include active, future, ended and revoked delegations, overlapping roles, multi-area primary and private-vehicle scenarios.
2. In a single UI change, group the existing conditional markup and apply scoped dashboard styles. Preserve PHP escaping, date formats, query order and role predicates. Keep full-page and rankings-only paths separate. Do not reuse collapsible section classes that the dashboard script initializes.
3. Verify selection of the same notices before and after, including partial failures. Check 320–1440px, 576/577px, 991/992px, zoom, keyboard, light/dark themes, text contrast and summary displacement. Test zero-notice spacing and reading order. Avoid live regions that repeatedly announce static assignments.
4. Confirm that the 60-second idle refresh and visibility return, ranking fragment loads, sidebar navigation and modal focus do not duplicate notices or obscure critical alerts. Check notification arrival, opt-in, one-shot success and maintenance priority with isolated fixtures. Preserve the existing automatic logout safeguards. See `dashboard.php:308–314`, `includes/autorefresh.php:41–99` and `assets/js/maintenance.js:147–185`.
5. Compare screenshots and measured heights, rerun existing dashboard and workflow tests in isolation and request visual approval. Keep any proposed changes to area semantics, settings authorization or popup scheduling in a separate review.

Only this report was created. No application code, database records, schema, permissions, messages or visibility rules were changed.
