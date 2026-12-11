# GSLIP Phase 2.2 — Advance Withdrawal toggle

The Fuel Requests modal shared by Create and Edit Gas Slip now presents Advance Withdrawal as a compact switch card. The card contains the existing Font Awesome fuel icon, a label, state-specific helper text, and a right-aligned Bootstrap switch. The off state uses neutral colors and a gray switch. The on state uses a teal surface, border, icon and switch. Dark mode has its own neutral and teal surfaces.

The full card is the native label for the existing checkbox. The browser handles activation from the icon, text, card or switch. The checkbox remains the only source of checked state, including on modal reopening and while the existing mode-change confirmation runs. CSS reads that state to display the appropriate helper and styling. The native input is keyboard focusable, exposes switch semantics and an accessible name and description, and has a visible focus ring. The card wraps its text at narrow widths and disables transitions for reduced motion.

Existing row state, quantity logic, modal Apply and Cancel, draft behavior, submission payload and backend safeguards remain in place. The Container column stays removed.

## Files changed

- [create_gas_slip.php](../create_gas_slip.php) contains the card markup for the shared modal and versioned stylesheet reference.
- [assets/css/style.css](../assets/css/style.css) styles the two states, focus, dark mode and reduced motion.
- [tests/advance_withdrawal_ui.cjs](../tests/advance_withdrawal_ui.cjs) adds Chromium checks using the real Bootstrap modal, application CSS and Font Awesome resources.

## Verification

- Passed `node tests/advance_withdrawal_ui.cjs`. The existing row and five PHP/JS formula parity cases passed. Real Bootstrap modal fixtures checked light and dark colors, helper visibility, single activation from card elements and the switch, focus outline, narrow layout, reduced motion, Escape dismissal, Apply, Cancel and reopening with saved quantity.
- Passed `php tests/advance_withdrawal.php` against isolated data. It covers mixed saves, draft integrity, quantity validation and authorization.
- Passed PHP and JavaScript syntax checks and `git diff --check`.

The modal fixture ran headless with synthetic rows. It used programmatic clicks, focus and an Escape event. A signed-in browser session, physical keyboard and mobile device were outside this run. No database changes, commits or pushes were made.
