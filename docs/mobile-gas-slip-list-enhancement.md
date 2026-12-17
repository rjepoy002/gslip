# Responsive gas slip lists

16 December 2026

## Existing behavior

Pending, Recommended and Approved use server-rendered, paginated tables. Pending has separate queries for the default queue and a selected group. The original 720px minimum table width forced horizontal scrolling. Several record queries omitted vehicle details or validity. The group controls already render authorized tabs, counters and management tools. Pending bulk selection spans pages, while Approved print selection covers printable rows on the current page.

The original modal disabled forward actions for expired normal slips. The bulk write path checked current status and permission but lacked that date gate. See the [earlier inspection](bulk-recommendation-expiration-inspection.md).

## Implementation

| Files | Changes |
|---|---|
| [Pending](../pending_gas_slips.php), [Recommended](../recommended_gas_slips.php), [Approved](../approved_slips.php) | Each existing number cell retains its status and Advance badges and adds the shared summary. Selection headers use the existing checkboxes with mobile labels and live counts. Approved keeps its separate print and filter controls. |
| [Pending queries](../includes/pending/query.php), [custom groups](../includes/bulk_table_query.php), Recommended and Approved controllers | Return plate, brand, model and validity from the existing record queries. Reuse vehicle joins where available and use left joins elsewhere. No additional per-row queries or changes to count filters. |
| [Display helpers](../includes/display_format.php) | gasSlipListSummary escapes the record text and formats the ISO date directly as MM/DD/YY. Its date title identifies Fuel claimed or Valid until. |
| [Bulk CSS](../assets/css/bulk-processing.css) | At widths up to 991.98px the original rows become compact rounded cards. Number and badges appear above vehicle and date, then requester and purpose. Long fields ellipsize, a right chevron indicates details, and checked rows have an accent border. Existing Pending expired and due-today colors remain. Group navigation still scrolls independently. Pagination can wrap. Desktop retains its columns and text labels. |
| [Bulk controls](../assets/js/bulk-processing.js) | The existing update function supplies Font Awesome icons, dynamic accessible names and hover or focus tooltips. Selection state, group switching, confirmation, minimum batch size, busy lock and the snapshot/validate/process sequence are unchanged. |
| [Shared UI](../assets/js/app-ui.js) | Reused print checkbox synchronization for counts and indeterminate state. Removed the duplicate Approved Check All handler. Clicking the header label toggles the native checkbox once. |
| [Workflow writes](../includes/gas_slip_workflow.php) | Apply the existing Manila calendar-day rule to bulk conditional writes for ordinary recommendation, recommender-only finalization and approval. |

## Actions and safeguards

Cards reuse the existing gas-slip-row click and Enter handlers in gas-slip.js. Selecting a checkbox or using the Advance tooltip stays within a no-modal cell or button. No cloned records, second modal, extra selection inputs, duplicate IDs or separate mobile submission path were added.

Pending shows workflow controls only when the existing server state allows bulk processing. The default action comes from that state. Rejection remains limited to explicit selections in a custom group. The existing confirmation dialogs, typed phrases, acknowledgments, CSRF, ownership, role and routing checks remain in place. The bulk endpoint, database schema and refresh interval were unchanged.

The bulk caller locks each record before invoking the workflow. Each forward update now checks that a normal validity date is today or later in Manila, or the transaction is advance. Past claimed dates never expire. A disallowed update affects zero rows and enters the existing skipped result without a success notification. Rejection has no new date restriction.

**Counts describe the existing selectable records.** The common selection set can include expired rows because the same records may still be rejected. The count can therefore exceed the number successfully recommended or approved. An expired normal row stays unchanged even if selected before midnight. The single-record endpoints retain their previous behavior, including the separate direct-request gap identified in the earlier inspection.

## Verification

- [Mobile list browser suite](../tests/mobile_gas_slip_lists.cjs) passed with production PHP table fragments, synthetic values and mocked HTTP responses. Standard Pending, grouped Pending, regular-user Pending, Recommended and Approved were checked at 320, 360, 390, 430 and 1280px. Checked long descriptions, date formatting, badge order, horizontal fit, desktop summary hiding, one modal open per card tap, selection isolation, print counts, dynamic action names, hover and keyboard tooltips. Invoked the real refresh function and followed pagination links to verify selection and group retention. Visually inspected light and dark screenshots.
- [Bulk browser suite](../tests/bulk_processing_ui.cjs) passed group filtering, counters, management, minimum selection, confirmation safeguards, approval, recommendation, rejection, success, partial and failed outcomes, and print selection. The fixture now loads the actual mobile CSS and shared print handler.
- [Isolated MySQL and HTTP cases](../tests/bulk_processing_cases.php) passed via php tests/bulk_processing.php. The new cases change the date after snapshot creation and verify the database skips expired normal rows while processing historical advances for both recommendation and approval. Existing tests also exercise unauthorized requests, CSRF, changed eligibility, snapshot replay and routing.
- The advance_withdrawal_tags_ui browser suite passed cached list navigation, history, reload, badge order, expiration colors and tooltip checks. All 53 display-format checks passed. PHP lint, JavaScript syntax and Git whitespace checks passed.

## Limits

Browser tests used Chrome emulation and synthetic records. Sidebar navigation was exercised through equivalent document links in the cached-navigation fixture. The live production sidebar, physical phones and production transactions were not exercised. The existing PHP harness emitted warnings for three absent dated legacy endpoint copies and nullable responses in their checks. Those retired paths remain unverified. The current bulk endpoints and new expiration checks ran against a disposable database.
