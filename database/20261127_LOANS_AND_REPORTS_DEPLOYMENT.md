**Z2W update (28 November):** The separate once-off fee assumption below is superseded by [the financed-charge correction](20261128_Z2W_FINANCED_CHARGES.md).

# Loan and report changes � 27 November 2026

## Deploy

1. Keep the previous loan-status isolation and branch-join fixes deployed.
2. If not already installed, install `database/20261123_writeoff_assets.sql`. Then install `database/20261127_writeoff_breakdown.sql` for component snapshots on future write-off approvals. Neither script changes existing loan balances or statuses.
3. Upload these application files:
   - application/models/Loan_model.php
   - application/models/Payement_schedules_model.php
   - application/controllers/Loan.php
   - application/views/loan/view.php
   - application/views/loan/group_batch_loans.php
   - application/views/reports/exposure_classification_filter.php
4. Upload these report files together:
   - bulk_report/writeoffRecoveries.js
   - bulk_report/writeoffTemplate.js (new)
   - bulk_report/riskRecoveryReport.js
   - bulk_report/public/reportExcelExport.js
   - bulk_report/exposureClassificationReport.js
5. Restart the Node report service and generate fresh reports. Old saved previews retain their original contents.

## Risk Recoveries template

The preview and Excel workbook follow the supplied Write-Off Register, Recovery Transactions and Summary layout, with a fourth notes sheet. They include client ID, loan officer, disbursement/write-off dates, component amounts, recoveries, balances, recovery rates and status. Excess recovery has a separate status. Receipts are counted once and must be strictly after the write-off timestamp, successful and unreversed. Internal fee postings are excluded.

Historical total write-offs without snapshots remain reconstructed and labelled. Missing historical component breakdowns, external write-off references and receiving branches are left blank/flagged rather than fabricated. Component totals in the summary remain blank when verified component data is incomplete. Future component snapshots use the same proportional paid-component basis as the existing repayment balance model, reconcile to the approved total, and record zero new penalties. This report does not restart the retired late-charge module.

## Masamba (No Processing fee)

Monthly dates use the original loan-date day, clamped for short months. A loan dated 2026-11-25 has its first installment anchored to 2026-12-25. Saturdays/Sundays move to Monday under the previously requested weekend rule; that adjustment does not move later anchors.

For existing loans, select the correct product, original loan date, principal and term in restructure. Complete its recommendation/approval workflow. Both schedule edit and rerun paths use the corrected date policy. The supplied Gwen Banda PDF currently shows month-end dates; a fresh restructure regenerates them.

## Zitsamba 2 weeks (Z2W)

Schedule admin fees are zero. The prior straight-line path classified financed processing fees as admin charges. The corrected schedule excludes those fees: configured processing fees are collected separately once, using the existing fee posting path. The stored product configuration itself is not rewritten.

This once-off treatment is the working assumption communicated while awaiting the optional fee-treatment clarification. If the intended policy is instead to finance processing fees, that needs a distinct financed-fee component; do not relabel processing fees as admin fees.

For affected loans, restructure using the original principal and correct product/term. Approval rebuilds installments, restores valid receipt cash and reports any credit exceeding the corrected contract. Receipt and account ledger history remain intact.

## Overpayments

Individual and batch member payments can exceed the outstanding contract. Only the outstanding amount is allocated to installments. The excess is recorded as an unapplied repayment credit under the same transaction reference and shown separately on the loan view. The receipt and ledger posting retain the full deposited amount. A rebuild uses the real receipt once and preserves any excess. No automatic refund or transfer to another loan is performed. The group form still requires its member allocations to equal the total deposit.

## RBM Asset Classification: supplied PDF

| Days past due | Classification | Provision |
|---|---|---:|
| 0-29 | Standard | 0% |
| 30-59 | Special Mention | 20% |
| 60-89 | Substandard | 50% |
| 90-179 | Doubtful | 75% |
| 180+ | Loss | 100% |

Provision to Principal % = sum of calculated loan provisions / outstanding principal of every active disbursed loan matching the filters x 100. Standard loans are included in the denominator. Provisions are calculated per loan to the nearest cent and summed. Preview and Excel summary/details show the rate, provision and resulting portfolio percentage. The PDF example (MWK 15 million provision / MWK 100 million principal = 15%) is covered by a test. IFRS 9 Stage 3 retains the existing user-approved 90+ day scope and 50%/100% rates; the separate original classification report is unchanged.

## Verification

Isolated MySQL tests exercise actual Masamba and Z2W edit/rerun methods, receipt preservation, overpayment allocation, duplicate-reference rejection, repeat reconciliation, write-off snapshots, recovery SQL, receipt metadata and the report template. Export tests reopen the actual workbook and verify numeric values and safe text. RBM tests exercise every boundary, the provided 15% example, filtered denominators, SQL and exports. No live application database was modified.

## Recovery timeout correction

The supplied server diagnostic confirmed `PROTOCOL_SEQUENCE_TIMEOUT: Query inactivity timeout` in the receipt query after loading 308 written-off assets. The previous query ran correlated receipt and ledger subqueries per transaction row. It has been replaced with a candidate-receipt read and batched ledger-reference reads, followed by in-memory reconciliation using integer cents. The negative-adjustment flag is also aggregated once per loan rather than searched per asset.

Deploy `bulk_report/writeoffRecoveries.js`, restart `sycamore-test-4500`, then run `node diagnoseRiskRecovery.js` and generate a fresh report. The 120-second query timeout is unchanged. No database indexes, loan balances or receipts are modified by this correction. A scale fixture verifies 308 loans / 6,160 receipts / 12,320 receipt-allocation rows use eight batched reads; actual MySQL fixture tests preserve reversals, legacy-deposit verification, receipt precedence, duplicate review and template export.
