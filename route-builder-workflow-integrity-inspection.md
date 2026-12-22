# Route Builder workflow integrity inspection

Inspected 22 December 2026 against HEAD `64a4bcc4a96a3297c8f228da76af0ba4ab8be09e` (Enhance vehicles management and modals with unified emerald theme). Line references refer to the working tree.

## Executive summary

**NOT SAFE TO PUSH as a tracked-file-only change.** The complete local UI passed the tested workflows. A required stylesheet is untracked, and omitting it reproducibly hides the desktop destination list with no desktop control to reopen it. The diff also includes the earlier Routes Management page redesign beyond the requested builder-only scope. No change to route business rules, SQL, API contracts or authorization was identified.

## Findings and release decision

1. **Blocking packaging issue.** `routes.php:815` references `assets/css/routes.css` using filemtime. The stylesheet was the sole untracked file before this report. `assets/js/routes.js:6–9,18–24,47–62` initializes the sequence closed and hides mobile buttons at large widths. `assets/css/routes.css:191–194` makes the desktop wrappers display as contents. In a 1366×768 browser fixture, disabling only that stylesheet changed the sequence wrapper from contents to none and its list height from 33px to zero. There was no visible desktop toggle. A tracked-only commit would also leave a missing filemtime dependency. Ensure the stylesheet is included in the intended release and verify the packaged tree before pushing.
2. **Scope difference.** The earlier list redesign remains in the same working tree. `routes.php:801–849,895–997`, `assets/css/fuel-items.css:32,62–70,96–111`, `assets/css/routes.css:1–39,189` and `assets/js/routes.js:87–155` change the management page header, toolbar, search presentation, sizing, table, mobile cards, status badges, sorting UI and empty state. These are additional UI changes, previously requested separately. Review them as part of the release or separate them from a builder-only change.
3. **Integration dependency.** `assets/js/routes.js:4–29,62` assumes the three body classes, preceding headers and strong titles in `includes/add_routes_modal.php:64–68,338–349,479–492`. Mixed versions could stop setup before table and form handlers register. Current markup matched. Keep the view, CSS and JS together. No mixed-version failure was observed in the complete working tree.

## Git inventory and UI changes

Inspected git status with all untracked files, git diff, git diff HEAD and git diff --cached. The index was empty of changes. Five tracked files changed with 171 insertions and 170 deletions. The new stylesheet was reviewed separately because normal git diff excludes it.

| File | Change and classification |
|---|---|
| `routes.php` | Presentation, new stylesheet links, existing management toolbar helper, escaped cells and null-to-empty display fallbacks. The nine columns and record data attributes remain. No change before the HTML document. |
| `includes/add_routes_modal.php:31–68,296–323,338–445,479–519` | Header icon, singular action labels, footer placement outside the fields, responsive summary layout, accessible search labels and scrolling hooks. Form controls remain inside RoutesForm. |
| `assets/css/fuel-items.css:32–111` | Adds route selectors to established management rules. Existing fuel and vehicle targets remain. |
| `assets/css/routes.css:1–223` | Untracked. Page, single-column form, three-panel grid, independent scrolling, map sizing and mobile collapse presentation. Desktop grid at 1200px and above, two-column adaptation at 992–1199px, mobile controls below 992px. |
| `assets/js/routes.js:3–62,87–155,273,469` | Bootstrap section setup, accessibility and hidden-field validation recovery, DataTables UI and titles. Existing row-click through reset and dependent-field code matched HEAD after normalizing two title strings. |
| `assets/js/route-planner.js:16–39,232–234` | Replaces a fixed 300ms resize delay with frame scheduling, ResizeObserver, expansion notification and modal-close cleanup. Existing map instance retained. No route calculation or network changes. |

## Original versus current workflow

| Process | HEAD behavior and comparison |
|---|---|
| Add and Edit | Reset defaults and copy area to origin. Edit loads the selected row and saved locations, then restores authoritative fields. Same handlers and GET request, now inside collapsible sections. See routes.js:159–329,460–532. |
| Two wheels and fixed fuel | Conditional route code, required state, editable allocation, distance and map availability still use routes.js:533–1076. No field is disabled by collapse. |
| Search, starting point, selection and order | Same location lookup, map interaction, ordered destination array and removal handlers. See route-planner.js:150–213,298–666,1495–2015,2016–2319. Collapsing only changes the wrapper. |
| Trip types and finalization | Same road calls, outbound legs, applicable return leg, totals, fuel allocation, lock, recalculation and serialized route data. See route-planner.js:698–1494,2820–2830. Source from the marker declarations onward matched HEAD. |
| Validation, status, remarks and saving | Required controls, IDs, names, options and values preserved. Compared 25 form, input, select and option tags excluding the new search accessibility label. Native invalid events now synchronously reveal Route Details. Existing dirty-map guard, form serialization, POST, success reload and error feedback remain in routes.js:336–455. |
| Cancel and discard | Existing modal dismissal and explicit discard or keep-editing path remain in route-planner.js:2650–2819. Section toggles are type button and do not dismiss the modal. |
| PHP, security and database | routes.php before the document matched HEAD exactly after newline normalization. Session guard at 12–25, location reads at 73–123, request processing and checks at 124–419, route update at 427–481, insert at 510 onward, location writes at 482–483 and 575–582, transaction completion at 717 and list queries at 757–792 are unchanged. No new endpoint, permission, schema or SQL change. This establishes parity, not an independent security certification. |

## Non-destructive regression results

All tests below ran during this inspection. Chrome used rendered PHP fixtures, real Bootstrap, DataTables and Leaflet, synthetic routes and intercepted network responses. No application database connection was used for these checks. Save means the request and client response path were exercised.

| Test | Result |
|---|---|
| Single destination and two-wheel round trip | Passed. Area North populated Origin. Mock location search selected a starting point and destination. 10 km outbound plus 40 km return yielded 50.00 km and 2.27 allocation. The Add payload retained PX0123, inactive status and remarks. Simulated success reloaded the page. |
| Cancel and validation | Passed. Keep Editing preserved the draft. Discard closed it without a POST. A dirty unfinalized map was blocked. Submitting with hidden required fields expanded Details, focused Destination and sent no POST. |
| Multiple destinations and Edit | Passed. Two destinations finalized with the map collapsed at 60.00 km. Add contained both points. Edit preserved 17.50 km. Exactly one request per explicit save in this scenario. Simulated error feedback appeared. |
| Collapse state and resizing | Passed. Count stayed at three locations including origin. Form values, ordered point data, serialized route, map identity, zoom, marker and route-layer counts survived repeated toggles and mobile/desktop changes. No toggle POST. Instrumented form and section listeners showed no added persistent registrations after cycling. Temporary Bootstrap transition listeners were removed. |
| Layout | Passed with all assets present at 320, 375, 390, 768, 1366, 1920 and 2560px widths. Desktop panels were all visible, toggles hidden and Leaflet size matched the map. Desktop column widths were 282/742/256, 403/1064/367 and 544/1435/495px respectively. Missing-stylesheet control failed as described above. |
| Repository browser and planner tests | `node tests/route_recalculate_ui.cjs` and `node tests/route_trip_type.cjs` passed. Covered point addition/removal, locking, recalculation, single/multiple points, one-way and round trips, fixed fuel, saved edit restore and fuel formula. |
| Static checks | PHP lint on both PHP files, Node syntax checks on both modified scripts and git diff --check passed. Git emitted Windows line-ending notices. |

## Limits and next review

No live records, database writes, migrations, actual insert/update execution, live authorization sessions, external routing, geocoding or tile services were tested. No database-writing PHP suites were run. Physical devices, every browser and all possible timing races remain unverified. No application files were edited, staged, committed or pushed during inspection.

**Final verdict — NOT SAFE TO PUSH** until the required untracked CSS is included and the broader list-page scope is accounted for. No business-rule rollback is indicated by the inspected changes.