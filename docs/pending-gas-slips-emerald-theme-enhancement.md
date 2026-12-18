# Pending Gas Slips emerald theme enhancement

## Inspection

Pending renders a single PHP table. The shared bulk stylesheet switches to cards below 992px, using the vehicle, date, requester and purpose summary in includes/display_format.php. The shared toolbar moves selection controls at the breakpoint. The details handler uses the row ID and excludes interactive controls. Pagination and automatic refresh reload the server-rendered list.

The original Excel styles applied opaque cell backgrounds, vertical borders and a strong red expired fill. The original purpose cell also truncated desktop text. Create and Templates already supplied emerald accents, alternating fills, borders, radii and light and dark surfaces.

## Changes

- pending_gas_slips.php adds the page scope and versioned stylesheet, corrects the browser title, removes desktop purpose truncation and adds presentation markup for status and expiration.
- includes/bulk_processing_ui.php adds a clock icon only when the page context is pending. The heading and subtitle are unchanged.
- assets/css/style.css adds Pending to the two shared palette selectors.
- assets/css/pending.css styles the header, active group, table, cards, status badges and pagination. All selectors require the Pending page scope.
- tests/mobile_gas_slip_lists.cjs exercises the stylesheet, mixed statuses, additional widths, overflow, pagination and refresh.
- tests/advance_withdrawal_tags_ui.cjs loads Pending styles for its Pending fixture and checks the updated warning and exempt Advance row.

Desktop retains all columns in order. Horizontal separators, rounded corners, alternating surfaces, hover feedback and 13px text replace the grid presentation. Long text wraps. At 992–1199px tags sit below the number to leave space for text. Pagination retains existing links, counts and page size.

Mobile preserves three lines, the chevron, row activation and optional selection controls. Cards retain 8px gaps with 10px vertical padding, 13px numbers and 12px details. Long values use ellipses to keep the date visible.

## Expiration and status

The Expired label reads the existing expired-row result after the workflow and Advance tags. The validity comparison, today treatment and Advance exemption are unchanged. Expired entries retain a pale rose fill and inset left edge on hover. A rejected record can independently carry both X and Expired. Desktop workflow labels use Bootstrap's soft cyan, amber and red utilities.

## Verification

- PHP lint passed for both edited PHP files. Git diff whitespace checks passed with Windows line-ending notices.
- php tests/bulk_processing.php passed 355 isolated checks, including visibility, counts, role restrictions and expired versus Advance processing.
- node tests/mobile_gas_slip_lists.cjs passed all 11 scenario groups. Chrome fixtures exercised 320, 360, 375, 390, 430, 992 and 1280px, including regular and bulk views, selection, detail opening, pagination, refresh, errors, empty states and neighboring queues.
- node tests/advance_withdrawal_tags_ui.cjs passed cached page navigation, history, refresh, tooltip, indicator order and expiration checks.
- Additional temporary Chrome checks covered 1200 and 1440px, long unbroken requester and route values, expired hover, and the requested detail ID on desktop. Screenshots were inspected at narrow mobile and desktop widths. No horizontal page overflow, uncaught JavaScript errors or PHP warnings were observed in the tested cases.

## Scope and limitations

No application JavaScript, SQL, schema, workflow logic, authorization, filtering, date calculations, dashboard counts or refresh logic changed. Tests used synthetic fixtures and a disposable database. Browser navigation used fixture links and mocked responses rather than a full signed-in sidebar session. Refresh tests invoked the existing handler directly. Physical devices and a full dashboard visual comparison remain unverified. Very long purposes can produce tall rows near the desktop breakpoint. Manual visual approval is pending.
