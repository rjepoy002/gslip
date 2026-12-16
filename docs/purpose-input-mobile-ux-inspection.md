# Create Gas Slip Purpose input and mobile UX inspection

## Recommendation

Keep quick inline editing on desktop and add a row-specific, expandable editor outside the horizontally scrolling grid for narrow screens and long descriptions. Open it from a visible row control, give the active row a labeled, full-width textarea, and let the editor grow to a few lines before it scrolls internally. Keep the panel collapsed when idle. This gives mobile users room to type without adding a permanent tall field to every row or introducing an overlay.

## Current implementation

| Area | Finding |
| --- | --- |
| Markup | [create_gas_slip.php](../create_gas_slip.php#L172) renders a multi-row table. Each row has a single-line `input[type=text]` named `purpose[]` with class `excel-input`. The column header says **Purpose**, but the input has no associated label or explicit accessible name, placeholder, browser `required`, `maxlength`, or character counter. |
| Editing surfaces | Purpose is edited directly in its cell. The page has separate Bootstrap dialogs for vehicle, destinations, fuel requests, and templates. SweetAlert can offer to copy an edited Purpose to later rows. There is no expanded Purpose editor. |
| Styles | [style.css](../assets/css/style.css#L571) sets the field to 100% of its cell width, 6px × 8px padding, a transparent background, desktop 13px text, and a blue focus outline. [sidebar.php](../includes/sidebar.php#L259) loads [mobile.css](../assets/css/mobile.css#L186), which gives the panel horizontal scrolling below 992px, sets a 640px table minimum below 768px, and uses 16px text inputs below 576px. The compact phone button size rules do not cover this text input. |
| Collection and validation | [create_gas_slip.php](../create_gas_slip.php#L1015) reads and trims each row’s Purpose and checks completeness before submission. [save_gas_slip.php](../save_gas_slip.php#L40) validates the parallel arrays, requires nonblank Purpose on a submitted row, trims it, and rejects values above 255 UTF-8 characters with `mb_strlen`. It saves the trimmed text through prepared statements. |
| Storage and editing | The [tracked schema](../gsccxzp_pal_db.sql#L97) defines `purpose VARCHAR(255) NOT NULL`. [edit_gas_slip.php](../edit_gas_slip.php#L33) loads an authorized draft’s stored Purpose into the same form. The inspected edit path is draft-only. Save and load template code also read and populate `purpose[]` by row. [templates.js](../assets/js/templates.js#L7) · [template_loader.js](../assets/js/template_loader.js#L181) |

## Mobile and desktop measurements

I rendered the current PHP form fragment with its table, form shell, Bootstrap, Font Awesome, shared styles, responsive CSS, and grid script in local Chrome. The fixture used an empty create row and no authenticated request or database. Dimensions are CSS pixels after the layout settled.

| Viewport | Table width | Panel width / scrollable content | Purpose field | Initially visible field width | Field bottom at 360px viewport height |
| --- | ---: | ---: | ---: | ---: | ---: |
| 320px | 713 | 274 / 725 | 45 × 30 | ~1 | 502 |
| 360px | 713 | 314 / 725 | 45 × 30 | ~41 | 479 |
| 390px | 713 | 344 / 725 | 45 × 30 | 45 | 479 |
| 430px | 713 | 384 / 725 | 45 × 30 | 45 | 479 |
| 1024px | 690 | 742 / 742 | 45 × 27 | 45 | — |
| 1440px | 1078 | 1158 / 1158 | 167 × 27 | 167 | — |

- **Typing and editing.** The mobile field’s 16px text is legible, but its 45px outer width leaves about 29px after the horizontal padding. Long text scrolls inside the single line. A 206-character sample stayed editable and survived blur. Chrome exposed an unnamed textbox in its accessibility snapshot. Pasting two lines in the test yielded one line, and Chrome accepted 256 characters locally before server validation would reject them.
- **Focus and reach.** At 320px the field is practically offscreen until the panel scrolls. Programmatic focus brought the full field into view at 320px and 360px. At 390px and 430px it was initially in view, but the typing area remained 45px wide. A reachable field accepted input with a direct tap. The 30px field height and narrow visible area make the target harder to hit, especially at 320px. The grid still needs horizontal scrolling to reach later columns.
- **Keyboard and loss of text.** With Purpose focused, resizing the test viewport from 740px to 360px left the field below the viewport at all four phone widths. An explicit scroll brought it into view. This simulated reduced space and did not exercise iOS or Android keyboard behavior, keyboard animation, selection handles, or real-device focus scrolling. The inline field has no close action, and ordinary blur kept the value. There is no observed autosave. The server’s failed-save path redirects and stores an error message without repopulating the submitted rows. A native leave-warning listener is bound to controls present during setup, so rows cloned later merit a separate dirty-state test. [create_gas_slip.php](../create_gas_slip.php#L983) · [save_gas_slip.php](../save_gas_slip.php#L209)
- **Desktop.** At 1440px the 167px field works for short descriptions and keeps rows compact. At 1024px it shrank to 45px with the desktop sidebar layout. Neither desktop size offers a way to review a long description at once. An optional expanded editor avoids increasing the idle height of every row.

## Dependencies and regression risks

- Normal and Advance Withdrawal both submit the same Purpose field. The Fuel Request modal controls transaction type and fuel data separately. The Advance Withdrawal marker is presentation-only. Most table listings omit the appended marker, while details, print and verification, and CSV exports can add it from `transaction_type`. The printed fuel-claimed warning is a separate block below the fuel table. Neither marker belongs in the editable value or the 255-character limit. [display_format.php](../includes/display_format.php#L28) · [view_gas_slip_modal.php](../view_gas_slip_modal.php#L258) · [gas_slip_document_template.php](../includes/gas_slip_document_template.php#L45) · [gas_slip_report.php](../includes/gas_slip_report.php#L193)
- The grid binds its copy-down behavior to `input[name="purpose[]"]` and uses input-only selectors when finding target fields. It also intercepts Enter in table cells for navigation. A textarea replacement needs compatible commit and copy-down events, and Enter must insert a line break while the multiline editor has focus. [grid.js](../assets/js/grid.js#L86)
- New rows clone the first row, and template loading rebuilds rows. An expanded editor must bind to the correct active row through clone, remove, reorder or template replacement. Keep one submitted `purpose[]` per row in document order. A full-width editor outside the scroller can mirror that field without its own submitted name. Do not let opening, expanding, or switching rows trigger copy-down confirmations. [create_gas_slip.php](../create_gas_slip.php#L1218) · [template_loader.js](../assets/js/template_loader.js#L96)
- Save preserves the entered casing after trimming. Display helpers can title-case Purpose while preserving recognized acronyms and identifiers. Print uses the original case. The details modal explicitly renders line breaks with `nl2br`. The print template escapes Purpose in a normal inline HTML context, where whitespace generally collapses. Before enabling stored line breaks, decide whether to preserve them through drafts, print, verification, and exports or normalize pasted and typed newlines consistently at commit. A single-line draft input would otherwise flatten a saved multiline value on editing.
- Match the server’s UTF-8 character count when presenting a counter or guarding submission. A raw JavaScript string length or native `maxlength` can count some characters differently from `mb_strlen`. Keep server-side validation authoritative and preserve the current trim and escaping behavior.

## Options

| Option | Usability and screen space | Styling fit | Complexity and regression risk |
| --- | --- | --- | --- |
| Auto-expanding textarea inside the cell | Wraps text, but a 45px column creates very short lines and tall rows. More useful only after widening or restructuring the grid. | Can reuse the spreadsheet field styling. | Low for a basic swap, medium for row sizing, Enter, and copy-down behavior. |
| Expandable Purpose editor outside the scrolling panel | Provides full-width typing and review for one row. Collapses after editing and leaves the underlying form available. | Can reuse the existing panel, textarea, and buttons. | Medium. Needs explicit row association, focus restoration, and synchronization with the submitted field. |
| Responsive Bootstrap editing modal | Provides a wide editor and familiar controls. Competes for vertical space when a keyboard appears. | Matches the existing vehicle and fuel dialogs. | Medium to high. Needs focus trapping, draft preservation on backdrop or Escape, and real-device keyboard checks. |
| Mobile bottom sheet | One-handed entry and more space than the cell. The lower-screen position competes directly with the keyboard. | Bootstrap offcanvas can supply a visual baseline, but this interaction is new to the form. | High. Needs viewport, dismissal, scrolling, and focus handling. |
| Full-screen mobile editor | Offers the most room and isolates the task. Adds a context switch and a return action per edited row. | Visually consistent only with additional form navigation design. | High. Needs undo/draft persistence, back navigation, row identity, and focus restoration. |
| Improved permanent inline multiline field | Comfortable if mobile Purpose can use a full-width stacked row. Keeping all fields inline would make the whole grid taller. | Compatible with existing form elements, with a larger mobile layout change. | Medium to high for a stacked grid. Changes how users read and navigate each row. |

## Proposed scope and acceptance tests

Keep the desktop quick-entry field, give it an accessible name, and let users explicitly expand long descriptions. On mobile, make the row-specific edit action reachable at the starting horizontal scroll position, including at 320px. A shared in-flow panel should identify the row, focus the editor when opened, show a count near the 255-character limit, and return focus to the row on close. Preserve edits across incidental focus changes. Only an explicit cancel should revert the active edit. Keep the submitted field names, storage, routing, and Advance Withdrawal behavior.

1. At 320, 360, 390, and 430px, open the intended row without horizontal hunting and compose, paste, select, and revise a long description. Use physical Android and iOS keyboards to verify caret visibility, selection handles, and scrolling during keyboard open and close.
2. At 1024px and 1440px, verify compact rows when idle, usable expanded width, visible focus, sensible tab order, named controls in assistive technology, and correct focus return.
3. Verify Enter, Tab, Escape, explicit cancel, blur, and switching rows. Check that multiline editing and the intended copy-down action are distinct and never silently affect other rows.
4. Test empty, whitespace-only, 254-, 255-, and 256-character input, pasted multiline text, accented text, and emoji with the existing server limit. Verify that users receive an actionable error without losing entered text.
5. Test Add Row, remove row, template save and load, authorized draft editing, and mixed normal/advance submission. Verify row-aligned Purpose values and a single advance marker where the current output calls for it.
6. Verify details, print preview, print output, verification, and CSV with long Purpose text. Check casing, escaping, line-break policy, wrapping, and the existing advance warning.

The inspection did not submit slips, exercise production accounts, open a native mobile keyboard, or capture screenshots. The viewport measurements above document the browser results. Application files and database records were not changed.
