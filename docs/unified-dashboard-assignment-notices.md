# Unified dashboard assignment notices

## Summary

The dashboard now places one compact assignment panel between the page heading and summary cards. With all three assignments visible, the space between the heading and cards fell by 51% on mobile and 53% on desktop. The lookup warning can appear independently above the panel.

Review against the inspection report and baseline 1ff3c1c found no intervening changes to the notice markup, lookup logic or styles.

## Implementation

- **dashboard.php**, lines 133–200, counts the existing results for layout only. Zero assignments produce no assignment panel. One shows its own title. Two or three share the heading **Approval & Assignments** and horizontal dividers. Order remains delegation, alternate approval, final recommendation. No dismissal, collapse or timer was added.
- **assets/css/dashboard.css** scopes the new styles to the dashboard. Neutral surfaces, 1px borders and 12px corners replace blue gradients, heavy shadows and ACTIVE badges. The panel uses --dash-bg, --dash-ink, --dash-muted, --dash-border, --dash-soft and --dash-accent. Titles are 14px semibold, body text 13px and metadata 12.5px. Below 992px, icon boxes shrink from 32px to 28px and gaps from 10px to 8px. Metadata wraps without truncation.
- **assets/css/style.css** removes the obsolete banner rules, including mobile and dark overrides. Repository search found no other consumers. Existing Font Awesome and Bootstrap Icons supply the glyphs.
- **docs/screenshots/dashboard-assignments/** contains the seven captures below. No new dependencies or JavaScript changes.

## Final copy in display order

**Assignment information incomplete** (only on lookup error)

Some assignments could not be loaded. Refresh the dashboard to try again.

**Secondary Recommender**

- Delegated by: {PRIMARY NAME}
- Delegation period: {START DATE} – {END DATE}
- Recommend eligible gas slips within your assigned department and area during this period.

**Secondary Approver**

- Alternate approver for {DEPARTMENT}.
- Primary approver: {PRIMARY NAME} · {designation}
- Approve eligible gas slips when the primary approver is unavailable.

The middle dot and designation appear only when a designation is available.

**Final Approval by Recommender**

Your recommendation is final for eligible non-private gas slips in areas where this setting is enabled.

Review carefully before submitting. Private vehicle slips still require separate approval.

## Layout comparison

Chrome measurements in CSS pixels from the bottom of the dashboard heading to the top of the summary grid include layout gaps. Both versions used the same three assignments without an error.

| Viewport | Before | After | Space saved |
|---|---:|---:|---:|
| 375px | 980 | 477 | 503px (51.3%) |
| 1440px | 674 | 315 | 359px (53.3%) |

### Mobile

| Before | After |
|---|---|
| ![Original mobile banners](screenshots/dashboard-assignments/before-375.png) | ![Mobile panel](screenshots/dashboard-assignments/after-375.png) |

### Desktop

![Original desktop banners](screenshots/dashboard-assignments/before-1440.png)

![Desktop panel](screenshots/dashboard-assignments/after-1440.png)

### Dark theme

Dark mode retained the same heights. Emerald icons, separators and secondary text remain visible on the dark surface. The amber alert precedes both successful rows in the partial result.

![Desktop dark](screenshots/dashboard-assignments/after-1440-dark.png)

| All assignments | Partial lookup failure |
|---|---|
| ![Mobile dark](screenshots/dashboard-assignments/after-375-dark.png) | ![Mobile dark warning](screenshots/dashboard-assignments/partial-375-dark.png) |

## Verification

| Check | Result |
|---|---|
| Original and revised PHP rendering | Passed all eight subsets of the three assignments with and without a lookup error. Same assignment visibility and order in all 16 cases. Verified empty, standalone and grouped layouts, alert alone and alert with partial results. |
| Dynamic content | Missing designation left no separator. Long names, departments, designations, special characters and unbroken strings fit without horizontal overflow at 320, 375, 390, 430, 575, 576, 768, 991, 992, 1024, 1440 and 1920px. |
| Lookup predicates | In-memory SQLite equivalents of the three queries passed inclusive same-day, expired, future and revoked delegation cases. Enabling a different area alone left the profile-area reminder off. Enabling the matching area showed it. |
| PHP lint and git diff --check | Both dashboard.php and includes/dashboard/notices.php passed. No whitespace errors. Git reported Windows line-ending conversion warnings. |
| php tests/bulk_processing.php | 359 passed, including assigned-area and private workflow coverage. |
| php tests/advance_withdrawal.php | 258 passed. These PHP suites share some checks. |
| node tests/dashboard_ui.cjs | Passed at 320, 375, 390, 430, 768, 1024 and 1440px. Covered dashboard controls, charts, navigation, refresh, keyboard and reduced motion. |
| node tests/maintenance_clock.cjs and node tests/maintenance_notice_browser.cjs | Passed clock and maintenance UI checks including dismissal and logout behavior. |
| node tests/push_notifications_ui.cjs | 29 passed. |

## Workflow integrity and limits

The dashboard diff begins after authentication, session refresh, role detection, module selection and assignment retrieval. Rankings-only requests still render insights and exit before assignment lookup (dashboard.php lines 9–79). This branch was verified by source comparison, without a live authenticated AJAX replay.

The unchanged includes/dashboard/notices.php lines 2–27 still check an active delegation, its inclusive dates, department, primary recommender membership and primary profile area. Secondary approval still requires a non-primary assignment in an active department with a primary approver. The last lookup still runs only for recommenders using the session department and profile area. The reminder cannot establish eligibility for a particular slip or enumerate additional assigned areas. Individual slip checks remain authoritative, including separate approval for private vehicles.

Existing query order, partial results, role="alert", escaped dynamic text and month-day-year date formatting remain intact. No retries, permission changes, workflow edits or changes to application data or schema were made.

Captures use isolated PHP dashboard markup through the summary cards, local styles and synthetic data. They show the dashboard region without the live sidebar or a production account. Heights vary with content and fonts. Lookup simulations adapted MySQL functions for SQLite and used a fixed date. The PHP regression suites used disposable fixtures. Live failures were not induced, and physical devices and production notification delivery were not tested.
