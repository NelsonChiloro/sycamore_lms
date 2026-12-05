# Additional loan classification reports

Deploy the matching PHP and Node files together, then restart the bulk_report Node service. Run `20261118_classification_report_menus.sql` in the intended application database to add menu items and copy access from the existing classification report. It is safe to rerun. Log out and back in to refresh menu permissions.

New pages:
- `/reports/rbm_asset_classification`
- `/reports/ifrs9_stage3_classification`

The existing `/reports/rbm_classification_report` calculation and filter page are unchanged, including their existing provision configuration.

## Calculation rules

RBM Asset Classification includes 60–89 days at 20%, 90–179 days at 50%, and 180+ days at 100%. Exposure is unpaid principal.

IFRS 9: Stage 3 Classification includes only 90–179 days at 50% and 180+ days at 100%, as confirmed by the user. Exposure is unpaid principal plus accrued interest, admin fees and loan cover. Restructuring, maturity and unlikely-to-pay flags do not independently qualify a loan.

These are the requested business rules, rather than a certification of regulatory compliance. Written provision rates take precedence over differing rates in the illustrative image.

The classification ratio divides included exposure by ALL outstanding exposure of active, disbursed loans matching the same branch, product, officer and supervisor filters. Lower-arrears loans remain in the denominator. Provisions are shown separately. Empty denominators display N/A. Summary and detailed provisions reconcile to the cent.

Balances are current at generation time (UTC+2 date). The existing charge-first portfolio allocation rule is used. Accrued charges follow the existing portfolio **end-of-current-month** cutoff; future-month charges and late penalties are excluded. This is not a historical balance reconstruction or daily earned-interest calculation. Days in arrears use the oldest unpaid contract installment, not potentially stale schedule status labels.

Both previews include Print / Save PDF, Export Summary and Export Details. Excel files include numeric amounts and filter metadata. Export scripts are embedded in generated reports from the existing local assets.

## Deployment files

- application/controllers/Reports.php
- application/views/reports/exposure_classification_filter.php
- application/views/reports/reports_list.php
- bulk_report/index.js
- bulk_report/exposureClassificationReport.js
- bulk_report/exposureClassificationJob.js
- database/20261118_classification_report_menus.sql

The package also includes the existing riskRecoveryReport.js and local Excel runtime/assets needed by the new generator. No npm dependency changes are required.

Generate each report after deployment, verify branch/product/officer/supervisor selections, confirm completion in Generated Reports, and open both Excel exports. Previously generated HTML reports remain unchanged. No loan, receipt, ledger, allocation or schedule records are changed by this feature.

## Verification

Automated tests: `tests/exposure_classification_test.js`, `tests/exposure_classification_job_test.js`, and `tests/exposure_classification_sql_test.js`. The SQL test connects only to the isolated `charge_framework_test` database on port 3407 and creates/removes prefixed fixture tables. It verifies actual MySQL aggregation and menu migration idempotence. No production database was modified, and fixture amounts are not evidence about current customer balances.
