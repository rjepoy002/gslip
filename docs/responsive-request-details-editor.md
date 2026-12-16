# Responsive Request Details editor

This report describes the previous mobile editor. The [mobile modernization report](create-gas-slip-mobile-modernization.md) describes the cards and shared Purpose modal that replaced it.

## Requested By inspection

The Create and authorized draft forms use one single-line `requested_by[]` input per row. The save endpoint trims the value, requires it on submitted rows, and checks the existing 100-character UTF-8 limit. The database stores the entered capitalization. The shared display formatter uppercases Requested By for existing output surfaces. Templates read and reload the raw row value. Add Row clones the original controls and clears their values. The original grid offered copy-down for Purpose and validity dates. Requested By had no copy-down rule.

Inline fields use Enter to move through the grid. The original dirty-state listeners attach to the controls present at initialization. The new editor also delegates change tracking for inline typing on added rows and includes unapplied text in the existing leave warning.

## Desktop and mobile behavior

- Desktop keeps direct inline editing for Requested By. The Purpose box is a read-only preview that still submits its original form value. Clicking anywhere inside it opens the Bootstrap **Edit Purpose** modal. The expand icon remains a clickable visual indicator with a tooltip. The compact modal focuses its five-line textarea on opening and displays a live counter. The textarea has the placeholder “Enter purpose...” and the accessible name “Purpose.”
- At the existing 991.98px breakpoint, the two inline boxes are read-only previews. Tapping either opens one shared **Request Details** panel outside the grid’s horizontal scroller and focuses the corresponding editable field. **Edit Details** remains in the leftmost cell, reachable without horizontal scrolling, and focuses Requested By. The panel’s input and textarea use full-width 16px controls. Buttons and the name field have a 44px minimum target height. Purpose grows within a bounded height and then scrolls internally.
- The previews open with Enter or Space. Tab, arrow-key navigation, and programmatic focus alone leave the editor closed. Applying or cancelling restores focus to the initiating control when it is still visible, with a row-control fallback after a breakpoint change.
- The active draft follows viewport changes between the panel and modal. A row switch, removal of the active row, template replacement, or submission with unapplied content pauses and asks the user to apply or cancel. Escape and the close or collapse buttons keep modified text open. Cancel explicitly discards it. If another operation replaces the row, the editor preserves the draft text for copying and disables Apply.

## Synchronization and validation

The submitted fields remain the original row inputs. The panel and modal fields are unnamed. The shared controller keeps an active row reference and verifies that the original row and both field nodes still exist before applying. It commits only changed values, without reordering the form arrays. The form still uses its existing completion, duplicate, and submit handlers.

The Purpose counter converts CRLF, CR, and LF to spaces and trims the same outer characters as PHP `trim()`. It counts Unicode code points, matching `mb_strlen` on UTF-8 text, including accents and supplementary characters such as emoji. A value above 255 characters is displayed in full, marked invalid, and blocked from Apply. Inline text also uses the existing length bounds before submission. Requested By uses the existing required and 100-character rules without a new name pattern. Server validation remains authoritative.

A changed Purpose invokes the existing **Apply to All Below?** workflow once after the editor closes. Opening, typing in the editor, applying an unchanged value, and cancelling do not trigger the prompt. Requested By keeps its original per-row behavior. Advance Withdrawal uses the same editor and raw Purpose field as normal slips. Transaction type, date handling, fuel calculations, status and tag display, approval routing, the fuel-claimed warning, and formatting in print and exports use their existing code paths.

## Modified files

| File | Change |
| --- | --- |
| `create_gas_slip.php` | Adds the two editing surfaces, row controls, field labels, and guards for submission, navigation, and removal. |
| `assets/js/request-details.js` | Shares modal and panel state, validation, focus, row identity, resize behavior, and synchronization. |
| `assets/js/grid.js` | Accepts one explicit Purpose commit from the editor. Enter activates table buttons normally. |
| `assets/js/app-ui.js` | Reuses the existing tooltip behavior for the expand icon. |
| `assets/js/template_loader.js`, `assets/js/templates.js` | Pause template actions while Request Details has unapplied edits. |
| `assets/css/style.css`, `assets/css/mobile.css` | Style the compact icon, mobile row controls, and panel using the existing grid and breakpoints. |
| `tests/request_details_ui.cjs` | Exercises the editor and its interactions using the actual PHP form fragment and JavaScript with simulated submission. |

## Verification

- The Chrome suite passed at desktop widths of 1024, 1280, 1440, and 1920px, and mobile widths of 320, 360, 390, and 430px. The automatic activation checks cover clicking and tapping previews, Enter and Space, field-specific focus, passive keyboard navigation, focus restoration without reopening, and the existing icon and Edit Details routes. The suite also covers modal and panel Apply and Cancel, multiline input, 254–256 characters with accents and emoji, row isolation, staged edits across resize, blocked row removal and template changes, copy-down, replaced rows, form array ordering, and the normal submit flow with a mocked duplicate lookup.
- Existing grid, Add Row, template-loader, Advance Withdrawal browser, and advance-tag browser tests passed. The local disposable database suite passed draft, authorization, advance creation, and shared requisition markup tests. Monitoring passed 190 checks, including export. Display formatting passed 53 checks. PHP lint, JavaScript syntax checks, and `git diff --check` passed.
- Device-native Android and iOS keyboards, physical printing, and full verification-page rendering remain untested. The browser fixtures use synthetic records. No application records, schema, dependencies, or production deployments were changed.

## Screenshots

[Desktop Purpose modal](images/request-details-desktop.png) · [Mobile Request Details panel](images/request-details-mobile.png)

## Manual device checks

1. On Android Chrome and iOS Safari, open Create Gas Slip, add a second row, and tap its **Edit Details** button before scrolling the table. Then tap each inline preview and verify that the corresponding editable field receives focus and the inline preview does not summon the keyboard. Check at the smallest supported screen width and with a larger system font.
2. With the keyboard open, type and paste several lines, select text near the bottom, rotate the device, then confirm both values remain available. Check that the focused field stays visible and that Apply, Cancel, and the collapse button are reachable with ordinary scrolling.
3. Attempt to switch rows, remove the active row, and submit with unapplied text. Apply or cancel explicitly, then verify the intended row and the copy-down prompt. Complete an isolated mixed normal/advance test and inspect details, verification, PDF preview, and exported values.

Changes remain in the working tree for review.
