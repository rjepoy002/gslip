# GSLIP Phase 2 — Advance Withdrawal integration

## 1. Executive summary

The existing Create Gas Slip page supports normal and Advance Withdrawal rows in the same submission. The Fuel Request modal controls the type per row. Advance records retain the actual quantities entered, use the existing approval workflow, and display a generated Purpose suffix and a retrospective printed/verification notice.

The localhost schema already contains the required type column. The application database had 40 normal and zero advance slips before and after testing. The end-to-end write tests used a disposable database and synthetic actors, catalog entries and slips. Live deployment is pending review.

## 2. Implementation approach

Kept the existing create grid, dialogs and sidebar. The modal stages quantity and type edits until Apply, and the form posts the type alongside its existing row fields. The active save endpoint validates the entire batch and persists it in the existing transaction. Read paths add transaction type to existing projections while keeping their access rules, layouts and report grouping.

## 3. Files created

| File | Purpose |
| --- | --- |
| [includes/gas_slip_fuel_validation.php](../includes/gas_slip_fuel_validation.php) | Transaction type and catalog validation, normal calculation, Advance decimal validation |
| [migrations/20261210_add_gas_slip_transaction_type.sql](../migrations/20261210_add_gas_slip_transaction_type.sql) | Manual migration for deployments missing the type column |
| [tests/advance_withdrawal.php](../tests/advance_withdrawal.php) | Isolated database and HTTP test entry point |
| [tests/advance_withdrawal_cases.php](../tests/advance_withdrawal_cases.php) | Save, workflow notification, editable draft and document fixtures |
| [tests/advance_withdrawal_ui.cjs](../tests/advance_withdrawal_ui.cjs) | Chromium fixture and PHP/JS fuel parity checks |
| docs/advance-withdrawal-integration-phase2.md | Implementation and deployment report |

## 4. Files modified

| Area | Complete file list |
| --- | --- |
| Editing and saving | [create_gas_slip.php](../create_gas_slip.php), [edit_gas_slip.php](../edit_gas_slip.php), [save_gas_slip.php](../save_gas_slip.php) |
| Browser state | [assets/js/fuel_requests.js](../assets/js/fuel_requests.js), [assets/js/vehicles.js](../assets/js/vehicles.js), [assets/js/template_loader.js](../assets/js/template_loader.js), [assets/js/templates.js](../assets/js/templates.js) |
| Lists and details | [pending_gas_slips.php](../pending_gas_slips.php), [includes/pending/query.php](../includes/pending/query.php), [recommended_gas_slips.php](../recommended_gas_slips.php), [approved_slips.php](../approved_slips.php), [draft_gas_slips.php](../draft_gas_slips.php), [view_gas_slip_modal.php](../view_gas_slip_modal.php), [main.php](../main.php), [includes/dashboard/recent.php](../includes/dashboard/recent.php), [includes/dashboard/charts.php](../includes/dashboard/charts.php) |
| Monitoring and reports | [includes/display_format.php](../includes/display_format.php), [includes/monitoring.php](../includes/monitoring.php), [includes/gas_slip_report.php](../includes/gas_slip_report.php), [reports/report_gas_slips.php](../reports/report_gas_slips.php) |
| Documents and verification | [print_gas_slip.php](../print_gas_slip.php), [includes/gas_slip_document_template.php](../includes/gas_slip_document_template.php), [duplicate_view_gas_slip.php](../duplicate_view_gas_slip.php), [verify_gas_slip.php](../verify_gas_slip.php) |
| Test fixtures | [tests/gas_slip_access.php](../tests/gas_slip_access.php), [tests/bulk_processing_cases.php](../tests/bulk_processing_cases.php) |

Sections 3 and 4 are the complete change list. Deployment needs the application files and the conditional migration. Test files and this report can remain in the repository.

## 5. Database verification

Read-only metadata checks on `gsccxzp_pal_db_test` confirmed `gas_slips.transaction_type ENUM('normal','advance') NOT NULL DEFAULT 'normal'`, `gas_slips.purpose VARCHAR(255)` and `fuel_requests.quantity VARCHAR(10)`. The fuel request container field is a yes/no enum. Current development counts after verification were normal 40 and advance 0. No migration was reapplied to localhost. No additional database columns, tables, or indexes are required.

## 6. Migration

The dated SQL file adds the approved column after Purpose. Before deploying, select the intended database explicitly and inspect:

```sql
SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, ORDINAL_POSITION
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'gas_slips'
  AND COLUMN_NAME = 'transaction_type';
```

Skip the migration if the definition matches. If the column is absent, apply the migration manually before code deployment. Stop for review if the definition differs. Verify type counts and confirm the fuel quantity field capacity on the target database. Application requests do not run migrations. Preserve the type column and Advance records in any rollback plan, together with the ability to identify them in documents.

## 7. Checkbox implementation

The existing modal contains **Advance Withdrawal** and a short explanation of actual withdrawal. It uses Bootstrap form styling and presents an **Actual quantity** heading in Advance mode. The applied state shows an **ADVANCE** badge in the existing Fuel Request cell. New rows start unchecked.

## 8. Quantity behavior

Normal Diesel and Unleaded use the catalog-backed rules for the first longest route, Fixed Fuel allocation, two-wheel additional stops, four-wheel efficiency, truck idling and rounding. Computed entries are readonly. Eligible container requests and other fuel items retain their manual paths. The server checks computed normal amounts against trusted catalog data and asks users to reload and review when the values no longer match.

Switching to Advance clears computed, non-container quantities and requires fresh actual amounts. Existing manual exceptions stay editable. Switching back warns only when computed-item actual values would be replaced, then recalculates and locks those items. Vehicle and destination changes leave applied Advance amounts intact. Incompatible entries remain visible with instructions to replace or remove them. An unavailable vehicle, route or item can require a new selection when reopening a historical draft.

## 9. Multirow state and templates

The selected row owns the applied type and fuel JSON. Apply updates both, and Cancel, Escape or close discards the modal buffer. Add Row resets the type, badge, and vehicle/route metadata. Row references are independent of row numbering. Drafts load the persisted type and quantities and submit a single editable row. Loading a template is blocked while a row is Advance, and the UI blocks saving Advance rows as templates.

## 10. Persistence

The server resolves the active actor and area, validates every row, then writes the batch with prepared statements. It preserves public numbering, route sequence, fuel children, the duplicate review path and notifications. Notification rows are written in the transaction. The existing push queue dispatches external notifications after commit. New submissions without a type default to normal. An older edit payload without a type inherits the locked draft's stored type.

## 11. Validation

The save handler accepts only the exact supported types and aligned row arrays. Each row requires valid text and date, an active vehicle, active area-scoped routes, and distinct active fuel entries. It checks vehicle and fuel compatibility and verifies container eligibility. Advance quantities must be positive plain decimals, at most two fractional digits, and fit the verified 10-character field. The save binds validated quantities as strings to avoid conversion or rounding. The storage length is the only maximum applied. Normal manual entries can retain more than two decimal places when the value fits the field.

## 12. Security safeguards and legacy audit

The active form uses the existing CSRF helper. The save endpoint also validates the active database session token and applies the creation entitlement check used by the sidebar. Draft updates lock the actor's own draft, require exactly one edit row, and verify the status-guarded parent update before child replacement. Failed rows roll back the batch. Confirmation and duplicate lookup disable repeat submission on the current page. A lost response can still be replayed as a new request, particularly after overriding a duplicate warning. No durable idempotency storage was added.

Both [add_slip.php](../add_slip.php#L37) and [actions/store_gas_slip.php](../actions/store_gas_slip.php#L6) omit the type and use older INSERT contracts with gas_slips.route_id and gas_slips.area. The inspected localhost schema has area_id and lacks both older fields, so those statements are incompatible with this schema. On a legacy-compatible deployment, those writes would default to normal and would bypass the active save formula validation. The older link remains in main.php. Verify the live schema and prevent any reachable legacy write path from bypassing validation before release. The legacy files were audited by source and schema comparison only.

## 13. Purpose presentation

The shared formatPurpose() helper appends **(ADVANCE WITHDRAWAL)** from persisted classification and avoids generating a repeated suffix when the display text already ends with it. It preserves the stored Purpose and the existing case conventions, including raw case on print and verification. Edit loads the original Purpose. The helper feeds Pending, Recommended, Approved, Draft, detail, recent/dashboard, monitoring and the gas-slip CSV exports. The on-screen Gas Slips report projects the type for future use and has no Purpose column. Reports and exports retain their current columns and filters.

## 14. Printing and verification

Every rendered copy uses the shared document template. Advance replaces the normal issue instruction with a retrospective heading and **DO NOT DISPENSE FUEL AGAIN**. The verification page presents the same notice above slip information. Existing print access, print status, signatures/approval handling and QR generation paths were retained. Confirm physical page fit, QR scanning and the gas station procedure on the target deployment before go-live.

## 15. Workflow preservation

Pending, recommendation, approval, rejection, group/bulk eligibility and creator visibility use existing predicates. Type is projected for display and does not affect authorization scope. Cooperative, private, multi-area, delegated and recommender-only flows retain their existing rules. Reporting aggregates follow existing logic. Actual Advance quantities therefore enter current totals when included by the report, and staff need to reconcile withdrawals already entered into other systems. Reporting uses existing date semantics and numeric casts, including DECIMAL(10,2) where currently applied. Review whether quantities that fit the text field but exceed a report's numeric range need an accounting rule.

## 16. Test results

| Status | Coverage and evidence |
| --- | --- |
| Passed | `php tests/advance_withdrawal.php` exercised actual mixed-batch save, quantity and type persistence, raw Purpose, existing notification recipient, invalid type and decimals, normal formula mismatch, CSRF, creation entitlement, batch atomicity, foreign/non-draft edits, owner draft type change and stale replay. It also rendered both shared print templates with a synthetic QR value. |
| Passed | `node tests/advance_withdrawal_ui.cjs` used local Chromium and synthetic form markup with a modal API stub. It checked default state, computed readonly and actual decimal entry, independent rows and items, mode switching, container toggling, Apply/Cancel/reopen, category incompatibility, vehicle and route changes, Add Row, renumbering and duplicate-submit suppression. Five PHP/JS parity cases covered fixed fuel, longest-route ties, additional two-wheel destinations, four-wheel and truck idling. |
| Passed | `php tests/bulk_processing.php` exercised scoped visibility, cooperative and private workflow, recommender-created records, recommendation/approval separation, mixed-type bulk fixtures, notifications and existing print status/Print Once checks. The runner emitted warnings for three historical endpoint files absent from this checkout. |
| Passed | `php tests/monitoring.php` passed 189 checks, `php tests/display_format.php` passed 53 checks, and `node tests/route_trip_type.cjs` passed its synthetic route-planner checks. Changed PHP and JavaScript syntax checks passed. |
| Not Executed | Historical endpoint checks for the three absent files, full signed-in Create/Template/Draft navigation against the development application, actual Bootstrap transitions on devices, live catalog changes and maps, physical print, live QR scanning, and live push delivery. The browser fixture isolated quantity recomputation from destination changes and did not step through the full destination UI. |

## 17. Remaining limitations

The existing form redirect can discard unsaved input after a validation or server error. The in-flight guard does not provide durable request identity on network retries. Legacy route compatibility and target deployment schema still require verification. Audit records continue to use existing workflow history; there is no separate Advance quantity-change history.

## 18. Decisions requiring user approval

- Approve print/verification wording, station handling and a physical print/QR check.
- Confirm how actual withdrawals reconcile with station and fuel accounting, including quantities outside the current report cast range.
- Confirm which legacy routes remain reachable and how any legacy writer should be gated before release.
- Decide whether durable retry identity or edit auditing merits future scope.

## 19. Live deployment prerequisites

Verify target schema, apply the conditional migration only if needed, and stage the files in sections 3–4. Confirm migration compatibility, active catalog calculation and legacy write routing. Run the mixed batch, private/cooperative permissions, monitoring, print and verification smoke tests in a non-production environment. Obtain station and accounting review before publishing. No live server or production database changes were made.

## 20. Recommended next phase

After Phase 2 acceptance, prioritize the responsive entry work and an authorized type filter using gas_slips.transaction_type. Review persistent recovery and retry idempotency separately with storage and retention requirements.
