# GSLIP Phase 2.3 — Advance Withdrawal print layout

Normal and Advance Withdrawal slips both display **FUEL/OIL REQUISITION SLIP** in the existing title position and style. The former standalone Advance banner and icon were removed. A slip with persisted transaction type advance displays one note immediately below the fuel items table and before Type of Vehicle.

> **NOTE: ADVANCE WITHDRAWAL** — Fuel already withdrawn. Do not dispense again.

The note uses centered, bold black 10 px text, a #d4d4d4 fill, a thin #a3a3a3 border, square corners and 4 px vertical padding. It aligns with the fuel table in both preview and print. Text can wrap naturally, and the warning remains legible when the fill is omitted. Normal slips retain their existing layout, **Please issue:** and the full-tank and balance-forfeited instruction. Advance slips retain the Purpose suffix and omit both normal issuance instructions.

## Implementation

- [The shared document template](../includes/gas_slip_document_template.php) renders the common title and uses the persisted transaction type to decide whether to show the note.
- [Print styles](../assets/css/style.css) align the note to the fuel table and preserve the existing Letter dimensions and two-by-two copy grid.
- [Official printing](../print_gas_slip.php) and [duplicate preview](../duplicate_view_gas_slip.php) already include the shared template. Their authorization, copy generation, signature fields, QR generation, QR verification warning and Print Once paths were left in place.

## Verification

- Compared synthetic Normal and Advance slips side by side in four-copy Letter PDFs generated with Chromium and the application's print styles. Both titles occupied the same position and used the same centered 10 px styling. Each Advance copy had one note directly under its fuel table. The normal copies had no Advance note.
- The original post-table note fit on one line at the measured 388 CSS px copy width. See the visibility fix below for the current rendering check.
- The synthetic QR remained 64 by 64 CSS px in the existing footer cell on all copies. Physical printer output and scanning a live verification URL were outside the test.
- [The Advance Withdrawal HTTP regression](../tests/advance_withdrawal_cases.php) passed the standard-title, note placement, Purpose and QR markup assertions, plus the existing print authorization and Print Once checks. The Advance Withdrawal Chromium regression and all 53 display-format checks also passed.

## Visibility fix

The prior note had a light screen background, but lacked its own explicit print background rule. The global print palette forces white on the page, tables and cells and dark gray on print text. The notice sits in a separate div, so the table reset did not directly clear its fill. Browser or printer background handling and a cached stylesheet could also make the earlier fill disappear. The original live preview setting could not be inspected.

[Print styles](../assets/css/style.css) now explicitly retain the note fill and black text in print, request exact color adjustment and add a thin border so the notice has a visible outline even when a printer removes the fill. The official print and duplicate views version their shared stylesheet URL so updated styles can replace cached copies. The existing 96% preview and 100% print widths match the fuel table.

Chromium print-to-PDF rendered the gray fill, bold text and border on both Advance copies of a one-page, four-copy Letter fixture. Raster inspection confirmed that the note stayed below the fuel table, fit on a single line at the actual page width, and did not clip or overlap surrounding content. A narrower print-media viewport wrapped naturally. The interactive Chrome Print Preview dialog could not be checked because the desktop and browser access hosts were unavailable. Physical printer behavior remains untested. The isolated Advance Withdrawal HTTP regression passed, including the print template and Print Once assertions.

The shared print note and QR verification notice now use the same wording. This wording update retains the print styles and layout.

No schema, dependencies, or workflow rules changed. This update was neither committed nor pushed.
