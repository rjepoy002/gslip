# Create Gas Slip mobile visual refinement

## What changed

The [Request Details editor](responsive-request-details-editor.md), [mobile cards](create-gas-slip-mobile-modernization.md), and [mobile picker modals](mobile-modal-ui-modernization.md) already shared the desktop row inputs and selection handlers. The card revision keeps that structure. It changes the presentation at the existing breakpoint of 991.98px and keeps the desktop table, columns, headings, controls, and keyboard workflows.

The old menu button was positioned independently of the heading. Create Gas Slip now places the existing navigation button in the mobile heading beside the title. Date Issued appears underneath, and the spreadsheet instruction remains on desktop. The template dropdown and shortened **Save** button share a row where space permits. The button retains its bookmark icon and accessible “Save Template” name.

The light palette uses green `#087B55`, a soft green accent `#E7F3ED`, page background `#F4F7F6`, white cards, and neutral borders `#DCE5E0`. Mobile cards use a 14px corner radius, 14px side padding, and a subtle shadow. Editable fields use 16px text with 46px minimum height. Dark mode uses separate card, text, and accent colors.

## Cards and existing selectors

- Each header shows a two-digit slip number, **Gas Slip**, the entered Requested By value or **New fuel request**, and a chevron. The remove action follows its existing eligibility rules. Collapsing a card retains the form fields and shows a short summary when details exist.
- Validity Until keeps its date control and touch tooltip. Requested By stays directly editable and displays **Enter full name** on mobile. Purpose uses a pencil icon on a softly styled preview and opens the existing modal.
- **Trip & Fuel Details** groups three summary rows. Vehicle shows the selected plate, brand and model, and category icon from the existing vehicle list. Route / Destination shows saved names, including Full Tank, and derives its display distance from the longest selected route, matching the current picker. Fuel shows each saved item and emphasizes its quantity and catalog unit. The existing Advance badge still comes from the transaction type.
- The summary rows open the existing Vehicle, Destinations, and Fuel modals for the active slip. No modal controls or dismissal policies were redesigned. The Add Gas Slip button uses a dashed green outline. Submit Gas Slip uses a filled green treatment and an inline send icon.

## Validation

The preceding mobile design used a whole-card red border when submission added the shared `table-danger` class. The class could remain while the user corrected fields because it was reevaluated at submission. Initial incompleteness alone did not set that class in the inspected code.

Mobile cards now use neutral borders. Invalid controls are marked when native validation or a submission check fires. Affected cards expand, and the first invalid control receives focus after the existing alert. The field marks clear on relevant edits, and submission still checks every required value. Existing messages, server validation and duplicate protection are unchanged. Desktop retains the table-level validation treatment.

## Files

| File | Change |
| --- | --- |
| `create_gas_slip.php` | Adds the scoped header, numbered card heading, selection summaries, mobile action icons and per-control validation hooks. |
| `assets/js/mobile-layout.js` | Places the existing menu button in the Create Gas Slip heading. Other pages retain their existing button placement. |
| `assets/js/gas-slip-cards.js` | Displays the header and selection summaries from the original row inputs and manages mobile field markers. |
| `assets/css/mobile.css` | Applies the mobile palette, spacing, card and button styling, and field focus and error states. |
| `tests/request_details_ui.cjs` | Adds checks for header overlap, panel width, summaries, long text, and field validation. |

## Verification

Browser tests cover 320, 360, 375, 390, 414, and 430px phones, 768 and 820px tablets, and 1024, 1280, 1440, and 1920px desktop. The fixture checks the handset header and menu, overflow, card numbering, collapse state, live requester names, field-specific error markers, modal activation, selected vehicle and destination details, Full Tank display, fuel quantities, copy-down, template payloads, and the mocked submission flow. Existing grid, Add Row, template-loading, Advance Withdrawal browser and tag, and display-format checks were rerun.

[Before the refinement](images/mobile-visual-before.png) · [Refined form at 390px](images/mobile-visual-after.png) · [Populated Trip & Fuel Details](images/mobile-visual-trip-and-fuel.png)

Viewport checks used Chrome with synthetic records. Native Android and iOS keyboards and assistive technology on physical devices were outside this run. The change introduces no database, authorization, route, or fuel-computation changes. No production records were created, and nothing was committed, pushed, or deployed.

## Mobile Validity Until picker regression

The form still rendered one native `input[type="date"]` per row, and the card renderer did not replace or synchronize its value. The grid’s date-picker handler explicitly skipped mobile Create Gas Slip, while the shared stylesheet made Chromium’s calendar indicator transparent. A tap on a date segment could therefore focus it without requesting the calendar. The pre-fix Chrome mobile fixture reproduced focus with zero calls to `showPicker()`.

`create_gas_slip.php`, `assets/css/mobile.css`, and `assets/css/style.css` add a mobile-only calendar icon over the native input’s right-side hit area. `assets/js/grid.js` calls `showPicker()` directly on trusted taps within the mobile date field. A successful call suppresses the native default for that click to avoid a second open. If the API is absent or rejects the request, the native tap proceeds. iOS WebKit uses the native tap path because support for the method itself does not imply support for date inputs. Desktop keeps its existing mouse handler. Form field names, default dates, date validation, and Advance Withdrawal date rules remain unchanged. [MDN date-picker compatibility](https://developer.mozilla.org/en-US/docs/Web/API/HTMLInputElement/showPicker#browser_compatibility)

`tests/request_details_ui.cjs` exercises the real Chromium calendar in a mobile viewport. It covers opening from the field and icon, selecting a date, cancelling without changing the date, normal and Advance cards, the native indicator with `showPicker()` unavailable, per-row submitted values, and the desktop open handler. A simulated iPhone user agent verifies that the native click remains allowed. This uses Chromium emulation. Physical Android Chrome and iOS Safari were unavailable.

On a physical Android and iOS device, tap the date text and then the icon on separate cards. Select a date and reopen the picker to cancel. Verify the normal and Advance dates stay on their respective cards and continue to obey their existing limits. On iOS, confirm how the native date UI opens and dismisses on the device’s Safari version.
