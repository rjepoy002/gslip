# Create Gas Slip mobile typography and density

## Scope

The existing Create and draft form shares one heading and one live row count across layouts. In create_gas_slip.php the section no longer carries the desktop-only class. The existing gas-slip-cards.js renderer continues reading tbody rows and updating the same data-slip-count element. No new listeners, counters or submitted fields were introduced.

All new styling is inside the existing max-width 991.98px query in assets/css/mobile.css. The desktop table starts at 992px. The existing emerald palette, rounded corners, indicators, removal controls, collapsed state and full-width footer actions remain. tests/request_details_ui.cjs now checks the mobile heading and the count after template initialization, addition and deletion.

## Measured typography and layout

Chrome computed desktop sizes at 992px were 22.88px for the title, 16px for the section heading, 13px for the count and inline inputs, and 14px for the actions. The mobile scale uses the scoped --slip-caption, --slip-label, --slip-value and --slip-preview variables (11, 12, 13 and 14px at the default root size).

| Element at 390px | Before | After |
|---|---|---|
| Title | 22px | 20px |
| Heading and count | Hidden | 14px and 12px |
| Card title and summary | 14px and 13px | 13px and 12px |
| Field label and Purpose preview | 13px and 16px | 12px and 14px |
| Trip heading and secondary labels | 12px | 11px |
| Selected trip values | 14px | 13px |
| Trip icons | 42px | 32px |
| Footer actions | 12.8px and 14px | Both 13px |
| Expanded sample card | 588px | 510px |

The existing 12px title exception below 375px leaves room for the date. Date, Requested By, template selector and Purpose textarea use 16px to reduce iOS focus zoom. The noneditable Purpose preview opens the same editor. Field controls are at least 44px high, summary rows at least 48px, footer buttons 48px and the toggle 58px. Card separation remains 12px. The 78px reduction applies to the tested vehicle, route and fuel sample. Wrapping and additional entries can increase height.

## Visual evidence

Compared equivalent Chrome fixtures containing an expanded normal row and minimized Advance row. Local temporary files are under %TEMP%. See slipDensityCompare.png for the 390px side-by-side view, with the baseline on the left. Full mobile captures use slipDensityBefore and slipDensityAfter followed by 320.png, 390.png or 991.png. The tighter spacing makes the trip details easier to scan without reducing the footer targets.

Desktop comparison used slipDensityBefore and slipDensitySettled followed by 992.png or 1440.png. Initial captures during resizing showed a transient difference in Add Gas Slip text color. Recapturing after transitions settled produced zero differing pixels at both widths.

## Regression results

| Command or check | Result |
|---|---|
| node tests/request_details_ui.cjs | PASS at 320, 360, 375, 390, 414, 430, 768, 820, 991, 992, 1024, 1280, 1366, 1440 and 1920px. Includes count changes, first-row protection, minimized templates, card toggles, date selection, keyboard events, reduced viewport, Purpose editing, picker dialogs, validation and submission fixtures. |
| Chrome layout probe | PASS. At all nine mobile widths document width equaled viewport width, the two-row count was visible and editable controls measured 16px. |
| node tests/grid_manual_rows.cjs and node tests/grid_apply_below.cjs | PASS. Manual and template rows, propagation and confirmation behavior. |
| node tests/route_recalculate_ui.cjs and node tests/advance_withdrawal_ui.cjs | PASS. Route editor and Advance fixtures. |
| php tests/legacy_template.php | PASS. 257 isolated checks including browser submissions at 375 and 1280px. |
| php -l create_gas_slip.php, node --check tests/request_details_ui.cjs and git diff --check | PASS |

The browser fixtures exercise keyboard events, viewport resizing and iOS routing. Actual Safari zoom and physical soft-keyboard behavior still require device verification. No production transactions were used. This pass did not edit application JavaScript, desktop CSS, modal logic, validation, authorization, SQL, schema, calculations or workflow. Earlier unstaged changes and documentation remain intact.
