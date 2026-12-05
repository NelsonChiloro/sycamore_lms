# Reports and late-charge removal — 23 November 2026

This change removes daily penalty accrual and penalty-first payment allocation. Do not reinstall the three 20261022 migrations. No application database has been changed during development.

## Deployment

1. Back up the target database and stop repayment, reversal, restructure and write-off activity during reconciliation. Disable late-charge cron jobs.
2. Install `20261123_writeoff_assets.sql` before deploying PHP. This creates snapshots for future write-off approvals; it does not backfill guessed historical amounts.
3. Deploy the changed PHP and Node files. Remove the deleted files listed below. Restart the bulk report service.
4. From the application directory run `php index.php Retire_late_charges run preview`. It rolls back its changes. Review every loan's applied and unapplied cash. Resolve errors before proceeding.
5. Run `php index.php Retire_late_charges run apply /private/backups/late-charges.jsonl`. The directory must already exist outside the web root and the file must not exist. Keep this sensitive archive private. All affected schedules and transactions are archived; receipts and account ledger entries remain unchanged.
6. Verify the five framework tables have been removed. Reconciliation commits before DDL; if dropping a table fails, rerun with a new archive path. Restore from the full backup if rollback is required; there is no automatic undo.
7. Regenerate reports. Previously generated HTML files retain their old labels and data.

The tool restores verified receipt cash to contract installments, clears penalties, and preserves written-off status. Ambiguous references, missing schedules and negative adjustments block removal. Internal processing-fee credits do not become repayments. Excess cash is reported as unapplied and requires review. The pre-existing `total_late_charge` column remains for compatibility, with zero values. The five removed tables are loan_charge_policy, loan_charge_state, loan_payment_components, loan_penalty_reconstructions and loan_history_date_repairs.

Remove these server files:
- application/libraries/Loan_charge_policy.php
- application/models/Late_charges_model.php
- application/views/late_charges/bulk_history.php
- scripts/repair-historical-penalties.php

Old Late_charges URLs return HTTP 410. The retirement controller is CLI-only.

## Reports

Classification previews and Excel metadata resolve branch, product, officer and supervisor names. Existing RBM classification calculations are unchanged.

Risk Recoveries now includes previously written-off loans with no, partial or full recovery, even when the current loan status has changed. It reports amount written off, cash recovered after write-off, remaining balance and excess recovery. Reversed receipts are excluded; receipts and allocations are not counted twice. Excel export is included.

Future approvals snapshot the outstanding contract amount. Historical amounts are reconstructed from the stored contract and receipts before approval and are labelled as reconstructed. Changed historical contracts need verification against the original write-off approval. Missing dates, duplicate receipts and unverifiable legacy deposits are marked Needs review and excluded from totals.

## Verification

Tests cover retirement preview/application, repayments without framework tables, receipt reconciliation, internal fee exclusion, partial/full recoveries, reversals, exports and classification labels. They use isolated fixtures, not production balances.
