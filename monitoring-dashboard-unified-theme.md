# Monitoring Dashboard unified theme

## Implementation

The Monitoring page uses the shared Dashboard shell, title icons, summary grid, section headers, chevrons and responsive spacing. The Read Only indicator stays visible when the page icon hides. All sections start open. Overview still controls both the cards and graph. Distribution and the records list have their own controls. Collapsing a section preserves its contents and current filters.

- `monitoring.php` loads Dashboard CSS and Bootstrap Icons, updates the page, toolbar and section markup, and retains the native filter dialog, Advance tag, shared empty state and read-only details modal.
- `assets/css/style.css` adds only the Monitoring body to the existing light and dark queue palette selectors.
- `assets/css/monitoring.css` uses those variables for the Approved-style toolbar, filters, striped table, status badges, pager and mobile cards. Mobile sort buttons retain the original table controls.
- `assets/js/monitoring.js` uses the existing Chart.js instance for horizontal bars, wrapped tick labels, contained scrolling, selected-row outline, theme updates and resizing. It adds section toggles and mobile labels drawn from the original column headings.
- `tests/monitoring_ui.cjs` updates shell, hover and horizontal bar assertions and checks both themes, counts, zero categories, responsive layout, search icon clearance and independent section controls.

## Workflow integrity

The PHP prefix before the HTML matches commit `976e68d`. Monitoring access, SQL, reporting scope, chart aggregation and export code are unchanged. Approved and Printed counts still come directly from the response. Chart ordering, color indexes, department IDs and ASOD/ANOD area IDs retain their existing mappings. Selecting the same bar again clears its filter. No operational actions were added.

## Verification

- PHP lint, Node syntax check and Git whitespace check passed.
- `php tests/monitoring.php` passed 190 checks, `php tests/monitoring_access.php` passed 119 and `php tests/monitoring_http.php` passed 13. The database fixture suites used disposable databases. The HTTP suite used local XAMPP.
- Headless Chrome passed the Monitoring browser suite with fixture responses. Coverage included chart selection and clearing, sidebar resizing, collapse and refresh, filter drafts, search, sort, pagination, empty state, CSV download, read-only detail viewing, retry and navigation. No uncaught JavaScript errors were reported.
- At 320, 390, 768, 1024 and 1440 CSS pixels, both themes passed page-width, card layout, count and chart checks. Reviewed desktop and mobile screenshots. Corrected a search icon overlap found during review.
- An additional in-memory comparison rendered the original and updated page with the same fixture. Both showed 31 total, 16 approved and 15 printed. S-Narra and N-Roxas retained their order, values of 31 and 0, and identical colors. A 32-category fixture at 320px in dark mode verified vertical chart scrolling without horizontal overflow.

## Limits

Browser checks used Chrome emulation and synthetic records. Physical touch devices, Safari and Firefox were not tested. Zero-count categories retain their labels and have no positive bar to click. The filter dialog remains available. Other pages were checked by diff scope only. Shared Dashboard styles and scripts were left unchanged.
