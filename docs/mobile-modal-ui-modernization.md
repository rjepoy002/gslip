# Create Gas Slip mobile modal modernization

## Inspection and approach

The [mobile card implementation](create-gas-slip-mobile-modernization.md) reused the desktop Vehicle, Destinations, and Fuel controls. The [Request Details implementation](responsive-request-details-editor.md) established the shared modal and input conventions. GSLIP ships Bootstrap 5.3.8 and Font Awesome. The new picker styles use its existing 991.98px breakpoint. Desktop retains the original tables, filter arrangement, and modal dimensions.

The PHP view supplies the authorized vehicles. The vehicle script filters and paginates those rows and uses the existing selection handler. The destination script uses the assigned origin, existing approved-route filter, and ordered selections keyed by route identity. Its estimated distance is the longest selected route value from the existing function, formatted to two decimals. This picker has no editable origin or trip-type control. The separate route editor and return-trip calculations retain their original code. Destination dismissal synchronizes live selections, including on Cancel and close. Fuel changes remain staged until Save Fuel Requests. The original fuel script still applies compatibility, calculation, manual-entry and historical item rules.

## Changes

| Picker | Narrow layout |
| --- | --- |
| Select Vehicle | Clickable cards show plate, brand and model, category and ownership, and km/L. The category icon, checkmark and touch feedback distinguish the selected vehicle. The search toolbar stays visible while results scroll. A disclosure holds the existing category and ownership filters, the active count, and Reset filters. |
| Select Destinations | The assigned origin appears beside a location icon. Selected destinations form a numbered list with the existing distances and remove actions. The desktop filler rows are hidden on mobile and an empty-state message appears when needed. The approved-routes switch uses the original checkbox. Available rows retain their clickable labels and scroll with the modal body. |
| Fuel Requests | The authoritative Advance Withdrawal checkbox displays as a compact switch. Fuel rows stack number, option, quantity and delete control. The select retains the catalog unit. Mobile displays Add Fuel Item and retains Cancel and Save Fuel Requests. |

The three pickers use small screen margins, compact headers, consistent footers where applicable, a single primary scrolling body, 16px editable fields, and touch-sized controls. The header and footer sit outside the scrolling body. A viewport listener sizes open pickers to the visible height when the browser provides it.

## Files and synchronization

- `create_gas_slip.php` supplies the mobile card markup, filter disclosure, and named modal controls.
- `assets/css/mobile.css` and `assets/css/style.css` apply the narrow layouts and keep the desktop vehicle filters in place.
- `assets/js/vehicles.js` reflects disclosure, filter count and reset, and the selected vehicle for the active row.
- `assets/js/destinations.js` marks the existing selected rows, filler rows and distance result for responsive rendering and updates the empty-state message.
- `assets/js/fuel_requests.js` gives the existing remove button a mobile delete icon.
- `assets/js/gas-slip-picker-layout.js` fits the open pickers to the visible viewport.
- `tests/request_details_ui.cjs` exercises the picker markup and production scripts with synthetic data.

All entry points still resolve the original gas slip row. The rendered cards and lists share existing inputs and selection state. Vehicle permissions, route math, catalog units, quantity formulas, Advance Withdrawal behavior, approval and recommendation, and existing dismissal policies retain their code paths.

## Verification

The Chrome fixture covers 320, 360, 375, 390, 414, 430, 768, 820, 1024, 1280, 1440, and 1920px. It exercises width and scrolling checks, vehicle search and combined filters, reset and selection feedback, destination order and removal, approved-route filtering and distance, destination dismissal, fuel addition and deletion, catalog units, computed and actual quantities, fuel cancellation, card summary updates, template payloads, and a mocked submit. The reduced-height check models a smaller keyboard viewport.

The isolated Advance Withdrawal HTTP suite, its light and dark browser fixture, 53 display-format checks, and the existing destination-state, route-code, template-loader, route recalculation and advance-tag browser suites passed. The vehicle fixture includes private and cooperative entries. Production vehicle authorization was not exercised. Tests used synthetic fixtures or disposable local databases.

### Browser screenshots at 390px

| Picker | Before | After |
| --- | --- | --- |
| Select Vehicle | [Before](images/mobile-modal-before-vehicle.png) | [After](images/mobile-modal-after-vehicle.png) |
| Select Destinations | [Before](images/mobile-modal-before-destinations.png) | [After](images/mobile-modal-after-destinations.png) |
| Fuel Requests | [Before](images/mobile-modal-before-fuel.png) | [After](images/mobile-modal-after-fuel.png) |

## Manual device checks

Native Android Chrome and iOS Safari keyboards, rotation on a phone, and native select menus were unavailable to automated testing.

1. Open Select Vehicle on a small phone. Search by plate, brand and model with the keyboard visible. Scroll results, expand and reset filters, then select a vehicle and reopen the row to verify the checkmark.
2. Open Destinations, select and remove multiple routes, and use Search while rotating the device. Check that the assigned origin, ordered selection, estimated distance and footer remain reachable. Confirm Save and Cancel follow the established live-selection policy.
3. Add and remove fuel items, choose an item with a unit other than liters, and type an actual quantity. Compare Save with Cancel, then reopen to check the stored mode and amount. Verify that a second gas slip row retains its own values.

Application database records and schema remain untouched. No dependencies were added, and there was no commit, push, or deployment.
