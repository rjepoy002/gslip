# Compact mobile Create Gas Slip cards

16 December 2026

## Layout and interactions

Below 992 CSS pixels the existing numbered header shows two lines. The first contains the vehicle plate, brand and model, and MM/DD/YY date. The second contains Requested By and Purpose, with a blue Advance indicator for advance withdrawals. The header remains visible during editing. A minimized card measured 60 CSS pixels including its border at default browser text size.

The model and purpose ellipsize within the available space. Long requester names also have a width limit to leave room for purpose. The displayed date is rearranged directly from the ISO date string. Normal rows show validity and advance rows show the claimed date. The actual input and submitted values stay intact.

The header is one native button. Tapping the badge, text or chevron, or using Enter or Space, invokes the same toggle. The arrow points down when minimized and up when expanded. A separate red outline trash button occupies the rightmost 44 pixels on removable rows. Its divider separates it from the chevron. The protected first row uses the full header width.

## Implementation

| File | Changes |
|---|---|
| [create_gas_slip.php](../create_gas_slip.php) | Moved the entire summary inside the toggle, retained the desktop delete glyph, and added the mobile Font Awesome trash icon. The existing deletion listener resolves nested clicks with closest, stops propagation, checks the protected first and only row and pending edits, then removes and renumbers. The original flow has no separate delete confirmation. The save response handler expands a row identified by a server validation message. |
| [assets/js/gas-slip-cards.js](../assets/js/gas-slip-cards.js) | render updates safe text nodes, number, date, Advance indicator and aria-expanded. Existing input, editor, transaction and mutation listeners plus change events keep the preview current. The loaded method records template rows in the existing collapsed WeakSet. Ordinary initial and added rows stay expanded. Desktop ignores mobile collapse state. |
| [assets/js/template_loader.js](../assets/js/template_loader.js) | After hydration and renumbering, pass the newly loaded rows to the card controller. Single and multiple template rows start minimized. The existing type normalization and fuel calculations are unchanged. |
| [assets/css/mobile.css](../assets/css/mobile.css) | Scoped the compact grid, text overflow, touch spacing, divider and theme colors to the mobile layout. No new dependency. |

Minimizing hides the form cells through CSS. It keeps the same controls, names and values in FormData. The applied transaction type determines the tag. Closing Fuel Requests without applying changes keeps the prior row state. Native validation and the existing inline error handlers reveal affected rows. Server errors with a row number use that same expansion path.

## Regression verification

The complete responsive suite passed at 320, 360, 375, 390, 414, 430, 768, 820, 1024, 1280, 1440 and 1920 px. Checks included expanded input interaction, Purpose editing, mobile date picking, vehicle and destination selection, Fuel Requests, validation, and desktop table visibility.

- [tests/request_details_ui.cjs](../tests/request_details_ui.cjs) exercises the production form with synthetic values. Compact checks cover 320, 375, 390, 430 and 820 px, long strings, literal markup, date-only display in a US time zone, height, overflow, keyboard and touch toggling, protected deletion, icon targeting, renumbering and identical FormData across toggles. Light and dark screenshots were visually checked.
- [tests/legacy_template_cases.php](../tests/legacy_template_cases.php) supplies the mobile stylesheet in the isolated PHP fixture. [tests/legacy_template_ui.cjs](../tests/legacy_template_ui.cjs) verifies template defaults, Fuel Requests and server validation expansion. Running php tests/legacy_template.php passed at 375 and 1280 px. The disposable database contained exactly 20 expected rows with the correct normal and advance types and quantities. This included submitting collapsed legacy rows without opening Fuel Requests and submitting a collapsed advance alongside an expanded normal row.
- The grid_manual_rows, template_destination_codes and advance_withdrawal_ui browser suites passed. They cover adding rows, date copying, route metadata, calculated and manual fuel, duplicate-submit prevention and modal behavior. PHP and JavaScript syntax checks passed.

## Limits

Chrome mobile emulation covered touch and narrow screens. Physical mobile devices were not tested. Existing template storage lacks a transaction type column and the application restricts advance template creation. Typed template responses were simulated at the load boundary and exercised through the actual save endpoint. The legacy template came from the disposable database. No production data, schema, authorization, approval routing or expiration logic changed.
