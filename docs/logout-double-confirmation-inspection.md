# Double logout confirmation inspection

Inspection date: 2026-11-12 (Asia/Manila). Scope: the current local checkout. Only this report was created; application files, database, authentication state and server configuration were not changed. No commit or push was made.

## Evidence boundary

Findings below come from source inspection and a read-only local PHP CLI configuration check. No authenticated localhost or production browser reproduction was performed. No production URL/session was supplied for inspection; the verification URL constant in the repository is not proof of the affected deployment. Production response bodies, loaded assets, headers, logs, PHP configuration, OPcache and deployed files remain unverified. The observed localhost/live difference is user-reported, not independently reproduced.

**Conclusion:** the repository contains a confirmed mechanism for SweetAlert followed by an HTML logout confirmation: navigating to `logout.php` with GET. The normal helper avoids displaying that form by fetching it and submitting POST. A missing/stale helper or a failed fetch/parser can therefore explain the live symptom. Which path production actually takes is not established. Duplicate frontend listeners are possible but are not demonstrated on the standard dashboard.

## A. Current logout architecture

All references are relative to the repository root; line numbers refer to the inspected checkout.

| File / function | Responsibility and evidence |
| --- | --- |
| `includes/sidebar.php:511` | Shared desktop/mobile logout button: `type="button"`, `id="logoutBtn"`; no inline logout onclick. |
| `includes/sidebar.php:704–706` | Loads maintenance polling and deferred, filemtime-versioned `assets/js/logout.js`. The helper does not bind a click listener. |
| `includes/admin_sidebar.php:183–193` | Alternative sidebar with the same button ID; deferred helper URL has no version query. |
| `assets/js/app-ui.js:5–9,49–66`, `initLogoutSweetAlert()` | Registers a DOMContentLoaded click handler, shows SweetAlert, calls helper when available, otherwise navigates by GET. |
| `assets/js/sidebar.js:7,30–49` | Alternative DOMContentLoaded logout handler with the same helper/fallback behavior. |
| `assets/js/logout.js:3–18`, `window.gslipLogout()` | GET-fetches CSRF form, parses token, creates/submits POST form; any caught failure navigates to GET confirmation. |
| `base_panel_container.php:127,153–174` | Standalone layout with inline script listener and unconditional GET navigation after SweetAlert. |
| `includes/footer.php:5–19` | Legacy click listener, SweetAlert, navigation to `main.php?logout=1`. |
| `main.php:4,490` | Legacy logout query redirects to `logout.php`; includes legacy footer. |
| `logout.php:1–71` | GET HTML confirmation; CSRF-protected POST revocation, session/cookie destruction, login redirect. |
| `includes/auth_security.php:3–16` | Session-bound CSRF creation and POST validation. |
| `includes/config.php:57–72` | Database connection invokes Remember Me bootstrap and maintenance guard; also restores eligible document navigations before route guards. |
| `includes/remember_login.php:22–216` | Request eligibility, persistent-cookie options, device token revocation and authentication restoration. |
| `includes/login_session.php:3–5,114–125` | Restored/password login session hydration and session ID regeneration. |
| `includes/auth.php:2–12`; `dashboard.php:16–25` | Session guards redirect to login when required session fields are absent. |
| `includes/maintenance.php:27–46`; `maintenance.php:11–60` | Maintenance access guard and separate CSRF/event-validated logout endpoint. |
| `assets/js/maintenance.js:62–89,137–170` | Maintenance notice, acknowledgment and server-authorized automatic logout. |
| `assets/js/gas-slip.js:259–269`; `includes/gas_slip_workflow.php:213–228` | Delegation authority loss destroys session and displays “Session Updated”; frontend then uses helper/fallback. This is an action-result path, not a manual logout listener. |
| `create_gas_slip.php:958–979` | Changed form inputs set dirty state; beforeunload handler can trigger a browser leave warning during logout navigation. |
| `sw.js:1–68` | Push/notification-click worker; no fetch interception or asset cache implementation. |

### Page/script inventory

The shared sidebar plus `app-ui.js` appears in: `accounts.php:138,377`; `approved_slips.php:507,1061`; `dashboard.php:222,380`; `draft_gas_slips.php:118,243`; `fuel_items.php:181,321`; `for_approval.php:160,240`; `maintenance.php:80,158` (admin sidebar branch); `monitoring.php:97,91` (deferred app UI); `pending_gas_slips.php:69,243`; `recommended_gas_slips.php:249,391`; `print_gas_slip.php:323,378`; `recommender_settings.php:272,642`; `reports.php:84,262`; `routes.php:820,1080`; `settings.php:74,127`; `templates.php:118,199`; `vehicles.php:253,346`.

`create_gas_slip.php:88,723` instead uses shared sidebar plus `sidebar.js`. `admin_settings.php:150,346` uses admin sidebar plus app UI. `base_panel_container.php:32` uses shared sidebar plus its own inline handler. No inspected page loads both app-ui and sidebar.js together. No separate header/dropdown logout handler was found. `main.php:79` references `includes/header.php`, which is absent from this checkout; consequently a working legacy header/button cannot be verified here.

## B. Actual execution paths established by source

### Standard helper success

1. User clicks sidebar button (`includes/sidebar.php:511`). `initLogoutSweetAlert()` prevents default and opens SweetAlert (`assets/js/app-ui.js:53–63`). Cancel does not call logout.
2. Confirm calls `window.gslipLogout()` (`app-ui.js:64`; create-slip equivalent `sidebar.js:46`).
3. Helper sends same-origin GET **fetch**, with no-store (`logout.js:5`). `logout.php:9–12` returns HTML containing the CSRF form. This response is parsed offscreen; it is not displayed or executed as a page.
4. Helper requires successful HTTP response and a lowercase 64-character hexadecimal token, then submits a hidden POST form (`logout.js:6–14`).
5. POST checks CSRF, obtains database/maintenance lock, revokes browser credential and conditionally clears matching database session token (`logout.php:14–35`). It empties session, expires session cookie using current cookie parameters, destroys session, and redirects to `index.php` (`logout.php:45–71`). Expected successful response is 302, followed by login GET.

### Confirmed extra-confirmation mechanisms

* Missing helper: `app-ui.js:64` / `sidebar.js:46` directly navigate GET. First SweetAlert is followed by `logout.php:11` HTML form, requiring another confirmation.
* Failed helper: non-OK fetch, network/read/parser failure, absent/invalid CSRF token or other caught exception reaches `logout.js:15–16`, which navigates GET and displays the HTML confirmation. Even a 200 response containing a hosting login/challenge/error page can fail token parsing. Fetch follows redirects by default, so final status alone is insufficient evidence.
* Legacy layout: `base_panel_container.php:171` always navigates GET, even when the helper loaded successfully. This path predicts two confirmations on either environment using this layout.
* Legacy footer: `includes/footer.php:16` → GET `main.php?logout=1` → redirect at `main.php:4` → GET `logout.php` → HTML confirmation. Runtime applicability of main.php is limited by its missing header include.
* Dirty create form: `create_gas_slip.php:971–979` can produce native browser leave confirmation on POST navigation or fallback navigation. This is separate from an HTML logout form or a second SweetAlert.

### Duplicate handler assessment

`app-ui.js`, `sidebar.js`, the legacy footer and base layout each independently bind listeners. App UI/sidebar/legacy handlers have no one-time registration guard; executing them repeatedly or combining them on a production page can register multiple handlers. `preventDefault()` does not stop other listeners. Multiple `Swal.fire()` calls may replace an existing modal rather than display two sequential dialogs; the exact result needs runtime evidence.

The standard dashboard has one identified click handler plus a helper definition, not two click handlers. Static searches found two sidebar definitions of `logoutBtn`, used as alternatives; no inspected page includes both sidebars. Runtime duplicate IDs must still be checked. Buttons use `type="button"`, so ordinary default form submission is not implicated. No inline onclick-plus-listener logout combination, delegated bubbling handler, or native `confirm()` for logout was found. The native `confirm()` at `register.php:395` is password reset, unrelated. Loading SweetAlert library more than once is not itself registration of an additional logout listener. App UI also has an independent flash-message alert (`app-ui.js:13–23`).

## C. Ranked potential causes

Ranking is conditional on the reported navigation to logout.php, not a measured production probability.

| Rank | Candidate | Supporting evidence / decisive check |
| --- | --- | --- |
| 1 | Live uses direct GET path: stale app UI/sidebar code, missing helper, or legacy layout | All direct paths above deterministically display HTML confirmation. Inspect document initiator and actual served handler source; inspect `typeof window.gslipLogout`. |
| 2 | Current helper fetch/parser failure | Explicit catch navigates GET. Look for fetch followed by document GET with no intervening POST; break on caught exceptions. |
| 3 | Different starting page, dirty state or mixed deployment/cache | Base layout retains unconditional GET; admin helper and handler assets lack version queries; create form has leave warning. Compare exact route, role, dirty state and served bytes. |
| 4 | Repeated/combined click listeners | Multiple implementations exist, without registration guards, but standard page composition does not combine them. Count runtime listeners and inspect call stacks. |
| 5 | Maintenance overlap | Separate notice may replace/overlap a manual SweetAlert; its title and network endpoint distinguish it. No maintenance code calls normal logout.php. |
| 6 | Session/cookie/HTTPS/rewrites/OPcache differences | Can explain wrong response, stale code, invalid CSRF or subsequent redirects; no evidence they independently generate a second normal logout SweetAlert. |

## D. Localhost versus production

Identical copied files do not imply identical browser assets, executed PHP, starting route or response transformations.

| Component | Verified local/source evidence | Remaining production check |
| --- | --- | --- |
| PHP | Local CLI is PHP 8.2.12. Code uses PHP 8 functions `str_contains`/`str_starts_with` and PHP 7.4+ operators. | Compare web-SAPI version/extensions; CLI is not proof of Apache configuration. Incompatibility predicts errors, which may trigger fallback, rather than a new dialog directly. |
| Sessions | CLI: file handler, path `/`, secure Off, empty domain/SameSite. No application session cookie parameter override found. | Compare web-SAPI session storage, cookie scope, persistence and concurrent requests; redact values. |
| HTTPS | Remember cookie secure flag derives from HTTPS/server port (`remember_login.php:66–75`). | Verify canonical scheme/host and proxy handling; inspect cookie attributes only. Session mismatch usually predicts POST 403, not the helper catch, because submission response is not fetched. |
| Base URLs | `config.php:8–12` defines relative login and separate local/verification constants. Logout uses relative URLs; no `<base>` found. | Check actual `document.baseURI`, final response URLs and server redirects; verification constant does not drive these logout calls. |
| Rewrite rules | No `.htaccess` found in repository inventory. | Parent-directory, hosting-panel, reverse-proxy and webserver rules are unavailable. Check whether POST changes method across redirects. |
| JS/cache | Shared helper versioned by filemtime; admin helper unversioned. App UI/sidebar script tags unversioned. Logout and login responses set no-store. | Compare actual response bytes/hashes, cache headers, memory/disk/CDN source and failed requests. Version query alone does not guarantee cache correctness. |
| OPcache | CLI output did not expose OPcache directives; production state unknown. | Privately inspect web-SAPI OPcache status, timestamp validation and deployment process. Do not reset/restart during inspection. Stale PHP could serve older script tags/handlers. |
| Deployment | Local working tree initially clean; legacy and modern logout paths coexist. | Compare deployed hashes, document root, duplicate folders, case-sensitive paths and release versions. Copying PHP files does not update an already cached browser asset. |
| Service worker | Worker exists, registered by `assets/js/push-notifications.js:69`; current `sw.js` only handles push/click and state fetch. | Inspect installed worker/scope. Current worker does not serve cached assets; an older live worker is unverified. |

## E. Root-cause status and integration findings

**Production root cause is not confirmed.** Required evidence: exact starting route/role, second prompt appearance/title, ordered Network requests with types/methods/statuses/redirects, served JS, and initiator/call stack. If second prompt matches the HTML at `logout.php:11`, its server-rendered origin is established, but the reason navigation bypassed POST still needs the initiator or helper exception.

### logout.php branches

* Calls session_start and loads configuration; has no ordinary authenticated-session guard. Any non-POST method enters HTML form branch; GET does not revoke credentials or destroy session (`9–12`). Confirmation is PHP-generated HTML, with no SweetAlert or JavaScript in that response.
* POST alone executes CSRF validation (`14`); invalid/missing token yields 403 (`auth_security.php:8–16`). Database connection/lock failures before the try are not covered by its catch. Transaction failures caught at `31–34` yield 503 and stop before session destruction.
* Successful revocation redirects to relative login; no explicit self-redirect exists. Form has no action attribute and submits POST to the current URL; this is a form target, not a redirect loop.
* GET confirmation is the compatibility/manual fallback. A remembered cookie does not alter this branch. Maintenance guard explicitly exempts logout.php (`includes/maintenance.php:31`). Config's Remember Me bootstrap excludes it.

### Remember Me

`rememberRevokeBrowser()` revokes the presented selector when parsable and token table exists, then clears the persistent cookie (`remember_login.php:95–104`). Cookie clearing uses derived path, HTTPS flag, HttpOnly and SameSite Lax (`66–81`). POST logout conditionally clears only the current matching database session token, preserving newer login sessions (`logout.php:24–28`), then destroys PHP session/cookie. Failure paths must not be described as successful logout.

Restoration excludes logout.php, maintenance.php, POST and legacy `?logout` (`remember_login.php:22–31`). Eligible expired/incomplete document sessions can restore through `rememberBootstrap()` and `rememberAutoLogin()` (`55–64,147–216`), validate/rotate persistent credentials and hydrate a session. Invalid, expired, revoked or tampered credentials are rejected; active maintenance blocks restoration. Index redirects an authenticated session to dashboard or maintenance (`index.php:12–26`). No Remember Me function displays confirmation. A failed revocation or wrongly scoped cookie could affect subsequent authentication, but is not established here and does not explain an extra prompt by itself.

### Maintenance mode

Manual logout and maintenance logout use separate endpoints. Maintenance posts action/logout, its own session CSRF and event ID (`maintenance.js:137–144`; `maintenance.php:11–29`). It validates actor/current enabled event/admin exemption, revokes browser credential, empties/destroys session and returns JSON; client navigates to maintenance.php, not login/logout.php. Unlike manual logout, this branch does not explicitly expire the PHP session cookie or clear users.session_token here.

Maintenance notice title is “System Maintenance Notice”; acknowledgment invokes its own POST (`maintenance.js:73–87`). Server-confirmed active state triggers logout (`170`), not a locally assumed deadline. A global startup guard (`3–4`) prevents duplicate polling initialization and an in-flight promise (`62–64`) coalesces maintenance logout. Neither registers a listener on logoutBtn. Notice replacement/reappearance can overlap manual alerts while an event remains active because these flows share Swal and have no common manual-logout coordination. That is a race hypothesis, not proof of a second normal logout confirmation. Guard redirects active non-admin document access to maintenance.php while exempting normal logout (`includes/maintenance.php:27–46`).

## F. Recommended minimal fix — proposal only

Choose after capturing live evidence:

1. If stale/missing asset or wrong deployment is confirmed, deploy the already-correct helper/caller combination and correct the specific asset delivery/cache issue. Check the unversioned admin helper and caller scripts. No authentication redesign is needed.
2. If a legacy direct caller is responsible, change only that caller to use the existing CSRF POST helper after its SweetAlert. Retain the server GET form for deliberate direct navigation/failure recovery and retain POST-only state changes.
3. If helper fetch/parsing fails, fix the demonstrated response/redirect/hosting cause. Any future fallback UX change should surface retry/error while preserving CSRF; do not turn GET into destructive logout merely to hide the second page.
4. If duplicate registrations are proven, give the affected rendered page one logout listener, or guard its initialization. Preserve sidebar toggle/flash functionality; do not blindly remove global scripts.
5. If the prompt is the dirty-form leave warning, decide explicit product behavior for unsaved data before suppressing it. Maintenance overlap requires separate race validation; do not alter its event/CSRF checks as a logout-dialog workaround.

No proposed fix was implemented.

## G. Regression risks

* Standard login/logout: removing GET protection introduces state-changing GET; removing confirmation or breaking cancel changes existing UX.
* Remember Me: bypassing protected POST can leave persistent credentials active and restore login after apparent logout; cookie scope changes may fail to clear older cookies.
* Maintenance: shared modal changes can interfere with warning acknowledgment, deadline checks, admin exemption or stale-event protection.
* Session expiration/auth redirects: CSRF must remain session-bound; expired or stale tabs must not invalidate newer sessions. A redirect returning 200 login HTML must not be accepted as a token form.
* Desktop/mobile: both use sidebar markup; verify responsive layout, tap behavior, admin sidebar, keyboard activation and dirty mobile forms.

## H. Live browser diagnosis and verification plan

### Chrome / Edge Developer Tools procedure

1. Open the exact affected page in a test account. Record route, role, viewport, Remember Me enabled/disabled and whether the form was edited. Do not enable maintenance in production just for diagnosis.
2. Open DevTools → Network; enable **Preserve log** and **Disable cache** while DevTools stays open. Clear the displayed request list, then reload. Keep Console visible for asset/CSP/network errors. Record whether the worker controls the page in Application → Service Workers without unregistering it.
3. In Console, inspect only non-secret facts:

   ```js
   typeof window.gslipLogout
   document.querySelectorAll('#logoutBtn').length
   [...document.scripts].map(s => s.src).filter(s => /logout|sidebar|app-ui|sweetalert|maintenance/.test(s))
   getEventListeners(document.getElementById('logoutBtn')).click
   ```

   `getEventListeners` is a DevTools utility. Inspect listener source locations; duplicate URLs in script inventory and duplicate listener registrations are different evidence. Inspect Elements → Event Listeners, including ancestors, for bubbling/delegated listeners.
4. In Sources set breakpoints at served equivalents of `app-ui.js:64`, `sidebar.js:46`, `logout.js:5,8,14,16`, or legacy inline navigation. Enable pause on caught exceptions to capture helper failures. For suspected repeated SweetAlerts use DevTools `debug(Swal.fire)` and inspect each paused call stack; finish with `undebug(Swal.fire)`. These debugging controls do not edit repository files. Event Listener Breakpoints → Mouse → click can identify click registration paths; resume through unrelated handlers.
5. Click Logout and confirm the first SweetAlert. Record whether the second prompt appears **before any logout request**, after an offscreen fetch, or after a document navigation. Record its title and whether it is a native browser warning, Swal popup, or a full HTML page. Do not assume the URL alone identifies the prompt.
6. Filter Network for logout.php. For each request record **Type, Method, Status, Initiator, final URL**, redirect chain and each response **Location** header. Inspect Preview/Response structure privately for expected form versus login/error/challenge; do not copy CSRF values. Confirm whether a POST occurs. Inspect Form Data field names only, not token contents. Check cached asset indicators and actual served handler bodies.
7. Expected success: GET fetch 200 containing form → POST document logout.php 302 with Location index.php → GET login 200. A GET fetch is expected and alone does not mean double confirmation.
8. Interpret observations:

   | Observation | Interpretation |
   | --- | --- |
   | Document GET logout.php, no preceding helper fetch/POST | Direct or missing-helper fallback; inspect Initiator/call stack. |
   | Fetch GET then document GET, no POST | Helper catch likely; capture thrown error and final fetched response. |
   | Document GET via main.php?logout=1 redirect | Legacy footer flow. |
   | POST becomes GET along redirects | Inspect canonicalization/proxy redirect status and Location; server/environment may have discarded method. |
   | Two Swal calls before a logout request | Frontend listeners or another alert path; stacks identify each source. |
   | HTML “Logout Confirmation” after document GET | Server-rendered GET branch; not itself evidence of duplicate listeners. |
   | Native “Leave site?” after dirty create form | beforeunload guard; compare untouched form. |
   | “System Maintenance Notice” with maintenance.php requests | Maintenance path or modal overlap. |
   | POST 403 | CSRF/session mismatch; normal logout did not complete. |
   | POST 503 or error | Revocation/locking/storage failure; inspect private sanitized logs. |

9. Compare localhost using the same route, role, dirty state and browser cache conditions. Compare served asset hashes with deployed/local files and collect web-SAPI versions/configuration privately. If Disable cache changes the symptom, that supports a cache hypothesis; still identify the differing bytes. Disable cache does not prove a CDN or older worker was bypassed.
10. Retain only sanitized timings, methods, status codes, safe paths, titles and source locations. Do not share raw HAR, cookies, Authorization headers, CSRF values, persistent tokens, full environment dumps or sensitive logs.

### Test matrix after an approved future fix

Run on localhost and production with authorized test accounts. Production tests that revoke credentials or alter maintenance must be explicitly scheduled; none were run during this inspection.

| Case | Expected result |
| --- | --- |
| Standard user/admin; dashboard; confirm/cancel | One SweetAlert; cancel sends no logout request; confirm uses helper GET fetch + CSRF POST and reaches login. |
| Shared-sidebar pages, create slip, admin settings, legacy base layout | Each supported route uses one intended confirmation flow; identify legacy exception before choosing fix scope. |
| Remember Me on/off, then logout/revisit/reopen | Session ends; remembered browser credential revoked/cleared; no silent reauthentication after successful logout. |
| Direct GET logout.php; valid/invalid POST | GET preserves authentication and shows manual form; valid POST logs out; invalid token returns 403 without successful logout. |
| Expired session, stale tab, newer separate login | Safe session-bound validation and existing stale-token protection; no redirect loop or invalidation of newer session. |
| Slow/blocked helper, failed fetch, non-form response | Current behavior falls back to manual form; any future change must fail safely and communicate outcome. |
| Dirty/untouched create form | Identify native leave warning separately; preserve agreed unsaved-data protection. |
| Warm cache, disabled cache, fresh browser, mobile/desktop | Compare served versions; no duplicated listeners; consistent tap/keyboard logout. |
| Maintenance off/warning/active; admin/non-admin | Manual flow remains independent; acknowledgment/deadline logout uses maintenance endpoint; admin exemption, canceled/stale events and unavailable polling remain safe. |
| Concurrent manual logout/maintenance; double click | No unintended modal loop, credential restoration or bypass of CSRF/event validation; verify actual request ordering. |

### Inspection validation

Reviewed repository logout references, SweetAlert/click/navigation sites, session destruction, cookie restoration/revocation, page include/script composition, worker and rewrite-file inventory. CLI configuration inspected read-only. Authentication lifecycle/browser tests were read as supporting context but not executed: they can create sessions or modify database state. No live runtime claim or passing integration test is implied by source review.
