# Approved Gas Slip filters

## Inspection

Approved used a Bootstrap modal, gear button, search, Include printed checkbox and approved date bounds. The default included all slips. Clearing search immediately submitted the form. Choosing From filled To using UTC. Session values survived page loads. The list and group counts apply filters separately. Group tabs fetch counts and navigate to full pages, and idle refresh synchronizes permissions before reloading. No Tailwind build or utilities were found on this page. The implementation uses the installed Bootstrap components, Bootstrap Icons and scoped GSLIP styles without adding dependencies.

## Implementation

- `approved_slips.php` renders the modal, active chips and filtered empty state. The print handler collects checked, enabled inputs from rendered table rows. The existing server print checks remain authoritative.
- `includes/approved_slips_toolbar.php` renders the same trigger with or without group tabs. Search, print status and the whole date range each count once. The default has no badge or chips.
- `assets/css/approved-filters.css` supplies light and dark styles, a centered 460px dialog and a full-width bottom sheet below 992px. Only the body scrolls. The footer respects the bottom safe area.
- `assets/js/approved-filters.js` restores server-rendered values on open and close, limits initialization to once per modal, sizes the sheet to the visual viewport and keeps native date inputs. Clear and Reset edit the draft. Apply submits it. Removing a chip submits just that change against the applied values.
- `save_filters.php` checks login fields, POST, session token, allowed status, date validity and ordering before writing session filters. A local 303 redirect preserves the group and resets pagination and print selection. Existing sessions retain All (1) and Unprinted (0). Printed (2) requires a non-null printed_at, including legacy rows whose workflow status differs.
- `includes/bulk_processing.php` applies the same printed condition to Approved group counts. Existing visibility, ownership and group checks, search fields and inclusive DATE(gs.approved_at) bounds remain in place.
- `includes/autorefresh.php` rechecks for the open Approved filter after permission sync to protect edits started during that request.

Presets use the configured PHP timezone (Asia/Manila), Monday through Sunday and calendar months. The applied range persists as specific dates across reloads and navigation. It does not roll forward at midnight. No schema, approval, recommendation, transaction type, print recording or permission changes were made.

## Verification

- `php tests/gas_slip_access.php` passed with disposable records. Expanded `tests/recommender_approved_visibility_cases.php` covers requester, purpose, empty search, Printed and combined filters alongside slip number, route, inclusive and open-ended dates, visibility, group counts, Print Once and unauthorized print denial.
- `node tests/approved_filters.cjs` exercises PHP fragments and the save handler with an in-memory session and simulated navigation. Checks cover all statuses and presets, a browser outside Manila, invalid dates, draft discard, clear, reset, category counts, chip removal, reload, return navigation, repeated script loading and browser errors. Screens checked at 320, 375, 390, 430 and 1280px, including a short viewport and dark mode.
- `node tests/bulk_processing_ui.cjs` passed with the new assets, including grouped toolbar layout, modal open and close, selection and bulk print URL.
- `node tests/mobile_gas_slip_lists.cjs` passed for list rendering, Advance indicators, group changes and empty/filled transitions.
- PHP syntax and Git whitespace checks passed.

Browser checks use Chromium fixtures. Physical device calendar dialogs, software keyboard behavior, printer output and a live authenticated end-to-end deployment remain unverified. No production transactions were created.
