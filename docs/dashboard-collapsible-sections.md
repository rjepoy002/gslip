# Dashboard collapsible sections

## Layout and interaction

Summary cards always stay visible. The reading order on desktop and mobile is Summary Cards, Monthly Analytics, Withdrawal Types, Usage Insights, Department Gas Slip Distribution and Recent Gas Slips. The existing permissions still determine which panels appear. Insights and department distribution retain their shared desktop row and stack in that order below the existing breakpoint. Each card in the row can shrink independently, so the taller neighboring panel still determines where the next row starts.

Click the heading, subtitle, unused header area or right-hand chevron to toggle just that section. The title, captions and header controls stay visible. Year, reporting period and ranking controls retain their existing behavior. The 44 px native button uses Bootstrap Icons, up when open and down when closed. Its tooltip and accessible name change between Collapse and Expand with the section title. Tab reaches the button, and Enter or Space toggles it. aria-expanded reflects the current state and aria-controls references the section body.

The body and its top margin animate together for 180 ms. Closed content is inert during collapse and hidden afterward. Reduced-motion preferences and browsers without the animation API use an immediate transition. The server markup defaults to expanded and JavaScript adds the buttons. No new data request is made by a section toggle.

## Preference storage

Each section uses an independent localStorage key matching `gslip.dashboard.v1.<account scope>.<body ID>`. The account scope is a stable SHA-256 digest of a dashboard prefix and the signed-in numeric user ID. The digest namespaces a preference and has no authorization function. Only the value `collapsed` is stored. Expanding removes that key. Missing or unrecognized values open the section. Storage errors leave the controls usable for the current page.

The same browser profile and origin retain these preferences across manual reloads, idle reloads, year submissions and sidebar returns. Clearing site data resets preferences. No names, tokens, slip records, quantities or chart data are written by this feature. Existing period, ranking tab and chart selection mechanisms remain separate.

## Rendering and refresh

The existing Chart.js map owns the instances. The renderer skips closed sections and hidden mobile plots. Opening a chart section initializes missing plots or resizes existing ones after visibility returns, then checks dimensions at the end of the transition. Theme changes still destroy old instances and redraw visible plots. Period changes continue to rebuild local monthly series and request authorized ranking data when required.

A ranking refresh replaces only the contents of the Insights body. Its live header, selector, chevron, state and handlers remain in place. Show More and Show Less still control row expansion separately from section visibility. Recent keeps its desktop table, compact mobile cards, modal links and Advance tags.

## Modified files

| Files | Changes |
|---|---|
| [dashboard.php](../dashboard.php) | Supplies the account-specific preference scope on the dashboard root. |
| [charts.php](../includes/dashboard/charts.php) and [insights.php](../includes/dashboard/insights.php) | Move Recent to the end and separate always-visible headers from controlled bodies. |
| [dashboard.js](../assets/js/dashboard.js) and [dashboard.css](../assets/css/dashboard.css) | Add independent controls, accessible state, transitions, responsive styling, chart visibility checks and ranking refresh handling. |
| [dark-mode-preload.php](../includes/dark-mode-preload.php), [dark-mode.js](../assets/js/dark-mode.js) and [app-ui.js](../assets/js/app-ui.js) | Guard existing theme and sidebar preference reads and writes when browser storage is blocked. Sidebar links and routes are unchanged. |
| [dashboard_ui.cjs](../tests/dashboard_ui.cjs) and [authentication_ui.cjs](../tests/authentication_ui.cjs) | Add browser coverage for toggles, storage, refresh, navigation and chart restoration. |

## Regression results

- Chrome with production dashboard templates and synthetic data passed at 320, 375, 390, 430, 768, 1024 and 1440 px. Checked initial expanded state, header clicks, Space and Enter, independently collapsed sections, controls, collapsed spacing, chart sizing, instance uniqueness, breakpoint changes, theme switching, expanded rankings, mobile cards and detail request counts. No horizontal overflow, JavaScript errors or rendered PHP warnings/fatals were detected.
- The fixture verified per-account separation, invalid and unavailable storage, ordinary reload, sidebar navigation, year change, ranking replacement while collapsed, and automatic reload through the existing refresh script with a shortened 1.4-second timer and a simulated permission sync. Reduced motion bypassed animation. Section toggles did not trigger data requests.
- The mobile list and Advance Withdrawal tag browser suites passed, including navigation, refresh, history and status ordering.
- The isolated authentication lifecycle suite passed 145 checks with Chrome enabled. The authenticated mobile browser flow used real login and the real sidebar, returned to the dashboard with Monthly Analytics closed and Recent visible, then opened the chart and verified a single instance. The HTTP sandbox log check found no PHP warnings or fatal errors.
- PHP syntax checks for the four PHP files in this change, JavaScript syntax checks for the changed scripts and git diff --check passed.

## Limitations

The seven-width matrix used desktop Chrome emulation with fixture results, a reduced sidebar and simulated modal responses. The authenticated browser run used a disposable account and database. Physical phone rotation, other browser engines, screen readers and live production behavior were not tested. Preferences do not sync across devices. No metric, SQL, role rule, authentication check, workflow safeguard or database structure changed in this layout pass. No commit, push or deployment was performed.
