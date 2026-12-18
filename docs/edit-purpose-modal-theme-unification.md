# Edit Purpose modal theme unification

## Scope and implementation

The existing Create Gas Slip and draft editor share one Bootstrap modal. Inspection covered its markup, request-details.js, the shared Create theme in style.css and the mobile dialog overrides. This pass preserves the previous unstaged form refinements.

| File | Change |
|---|---|
| create_gas_slip.php | Added a decorative Font Awesome document-edit icon, a muted description linked with aria-describedby and a decorative check inside Apply Purpose. Retained all trigger, textarea, counter and button identifiers. |
| assets/css/style.css | Scoped the rounded surface, shadow, spacing, focus outline, neutral Cancel and error treatment to the Purpose editor. Apply uses the existing Submit button variables. |
| assets/css/mobile.css | Removed the older Apply color override. Dialog sizing, visible-height handling, scrolling, 16px textarea and 44px minimum button targets remain. |
| assets/js/request-details.js | Changed the counter separator to show spaces as in 15 / 255. |
| tests/request_details_ui.cjs | Updated only the counter string expectations at 254, 255 and 256 characters. |

The editor reuses --slip-card-bg, --slip-text, --slip-muted, --slip-border, --slip-accent, --slip-accent-soft, --slip-error, --slip-radius and --slip-input-radius. Apply uses --slip-primary (#087b55) and --slip-primary-hover (#066344). No global Bootstrap rule or other modal selector changed.

## Verification

Used Chrome with synthetic rows, the existing temporary Playwright installation and stubbed requests. No production submissions were made.

| Check | Result |
|---|---|
| node tests/request_details_ui.cjs | PASS at 992, 1024, 1280, 1366, 1440 and 1920px desktop and 320, 360, 375, 390, 414, 430, 768, 820 and 991px narrow widths. Includes editing, keyboard and Escape handling, row synchronization, mobile summaries, Apply, Cancel, length boundaries and other picker interactions. |
| Additional Chrome fixture | PASS. Opened two template rows, closed an unchanged editor, edited the other and applied multiline text through the check icon. Only that row changed. Unsaved edits blocked Close, Cancel dismissed them, and 256 characters disabled Apply. |
| Rendered review | PASS. Inspected light desktop, 320px mobile and 390px dark mobile. The description wraps at 320px, both footer buttons fit, and the mobile Apply target measured 44px. Inspect station counted as 15 / 255. |
| php -l create_gas_slip.php, node --check assets/js/request-details.js, node --check tests/request_details_ui.cjs, git diff --check | PASS |

Temporary screenshots are in %TEMP% as slipPurpose1440.png, slipPurpose320.png and slipPurpose390.png. The full suite ran before the final desktop font-size and invalid-counter color adjustments. The additional Chrome fixture and screenshot checks were repeated afterward. The mobile keyboard check uses a reduced viewport and browser keyboard events. Physical phone keyboards remain unverified.

## Functional boundaries

The same Bootstrap instance and handlers still manage focus, dismissal and editing. Counting still uses the existing normalized Unicode length. Multiline entry remains available and Apply still converts line breaks to spaces. No native maxlength, resize override, new validation, alternate submission path or dependency was added. No changes were made to database, authentication, authorization or business logic.
