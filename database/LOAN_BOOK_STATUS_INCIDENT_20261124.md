# Loan Book expansion investigation — 24 November 2026

## Confirmed from supplied exports

| Measure | Loan_Book (1).xlsx | Loan_Book (2).xlsx |
|---|---:|---:|
| Loan rows, excluding heading and total | 10,404 | 3,011 |
| Distinct loan numbers | 10,404 | 3,011 |
| Repeated loan numbers | 0 | 0 |
| Zero unpaid principal | 6,152 | 6 |
| Unpaid principal (MWK) | 4,037,983,295.04 | 3,214,030,111.31 |
| Outstanding balance (MWK) | 4,419,653,062.53 | 3,422,558,330.68 |

All 3,011 loans from file (2) appear in file (1). File (1) has 7,393 additional loan numbers, including 6,146 with zero unpaid principal. Of the common loans, 2,993 have unchanged unpaid principal and outstanding balance; 18 differ. Every exported loan is labelled ACTIVE. Export filenames do not establish their generation order or identical filter settings.

This is evidence of expanded report membership, not repeated loan numbers in these two files. It does not establish whether duplicate loan rows exist in the live database.

## Confirmed source defect

`Payement_schedules_model::repair_loan_payment_state` previously performed:

```php
$this->db->where('loan_id', $loan_id)->update('loan', array(
    'loan_status' => $this->is_loan_fully_paid($loan_id) ? 'CLOSED' : 'ACTIVE'
));
```

PHP sets the WHERE state before evaluating update arguments. `is_loan_fully_paid()` executes a query using the same CodeIgniter builder. `DB_query_builder::get()` resets that state. The resulting UPDATE has no loan-specific WHERE and changes every loan's status. An incomplete target can make all loans ACTIVE; a fully paid target can make all loans CLOSED. This defect also exists in the repository HEAD version preceding these uncommitted changes, so the late-charge removal is not proven to be its first introduction.

The corrected method computes the status first, then executes a parameterized UPDATE with an explicit loan_id WHERE clause.

`parReports.js` selects ACTIVE loans for the Loan Book. A database-wide status change therefore expands report membership and totals. The separate branch helper also has an OR join that can multiply rows if branch identifiers collide; neither supplied export contains repeated loan numbers, so that is not demonstrated as the cause here.

Confirmed repair callers: loan schedule repair, bulk repair, restructure approval, reversal repair, and late-charge retirement. Normal `Loan::pay_loan()` uses the contract allocator and does not directly call this repair method. Server logs are needed to establish the actual initiating request.

## Verification

`tests/loan_repair_status_isolation_test.php` runs against the disposable charge_framework_test database only. It failed against the original code when one loan changed unrelated statuses, then passed after correction for both partial repayment and full closure. Existing processing-fee and five-receipt reconciliation tests pass. No live database or customer data was modified.

## Immediate correction and recovery

1. Deploy the corrected `application/models/Payement_schedules_model.php` before running any repair, reversal, restructure or retirement operation.
2. Preserve a full current database backup and application/web logs. Identify requests to repair_loan_schedules, bulk_repair_all_loans, restructure approval and reversal around the first expansion, plus any CLI retirement run.
3. Compare current loan statuses against a verified backup from before the incident, keyed by loan_id and loan_number. Reconcile legitimate approvals, repayments, closures and write-offs since that backup. Do not overwrite the current database with the backup: newer repayments must remain intact.
4. Prepare a reviewed status restoration list. Do not delete loans and do not run a blanket ACTIVE/CLOSED update. Zero principal alone does not identify whether a record was CLOSED, WRITTEN_OFF, APPROVED, REJECTED or deleted.
5. Apply only the reviewed status changes in a separate recovery operation, then regenerate reports with identical filters. The source correction prevents recurrence but does not undo already corrupted statuses.

## Read-only live verification

Run against the current live database in phpMyAdmin. These queries do not change records.

Distribution: a concentration in ACTIVE or CLOSED supports the mass-update hypothesis.

```sql
SELECT loan_status, COUNT(*) AS loans FROM loan GROUP BY loan_status;
```

Actual duplicate loan numbers: distinguishes duplicated base records from status/report membership errors.

```sql
SELECT loan_number, COUNT(*) AS records,
       GROUP_CONCAT(loan_id ORDER BY loan_id) AS loan_ids
FROM loan GROUP BY loan_number HAVING COUNT(*) > 1;
```

ACTIVE loans with all positive installments paid: review candidates, not an automatic restoration list.

```sql
SELECT l.loan_id,l.loan_number,l.loan_status,l.disbursed,
       COUNT(ps.id) AS installments,
       ROUND(SUM(ps.amount),2) AS scheduled,
       ROUND(SUM(COALESCE(ps.paid_amount,0)),2) AS allocated
FROM loan l JOIN payement_schedules ps ON ps.loan_id=l.loan_id AND ps.amount>0
WHERE l.loan_status='ACTIVE'
GROUP BY l.loan_id,l.loan_number,l.loan_status,l.disbursed
HAVING SUM(CASE WHEN ROUND(ps.amount-COALESCE(ps.paid_amount,0),2)>0
                THEN 1 ELSE 0 END)=0
ORDER BY l.loan_id;
```

Inconsistent ACTIVE states: approved write-offs or undistributed loans should be compared with the backup and approval history.

```sql
SELECT loan_id,loan_number,loan_status,disbursed,paid_off,
       write_off_approval_date,written_off_date
FROM loan
WHERE loan_status='ACTIVE'
  AND (COALESCE(disbursed,'')<>'Yes' OR paid_off='YES'
       OR write_off_approval_date>'1000-01-01')
ORDER BY loan_id;
```

Branch join multiplicity: tests the separate report-join risk without assuming it caused this incident.

```sql
SELECT l.loan_id,l.loan_number,l.branch,COUNT(*) AS branch_matches
FROM loan l JOIN branches b
  ON (l.branch=b.id OR l.branch=b.Code OR l.branch=b.BranchCode)
GROUP BY l.loan_id,l.loan_number,l.branch HAVING COUNT(*)>1;
```

For one additional loan from the expanded export, verify its current status, schedules and real receipts. Allocation rows are separate from type-1 receipts and must not be added to receipts as extra cash.

```sql
SELECT * FROM loan WHERE loan_number='SCL20230817109';
SELECT ps.* FROM payement_schedules ps JOIN loan l ON l.loan_id=ps.loan_id
WHERE l.loan_number='SCL20230817109' ORDER BY ps.payment_number,ps.id;
SELECT t.ref,t.transaction_type,t.payment_number,t.amount,t.date_stamp
FROM transactions t JOIN loan l ON l.loan_id=t.loan_id
WHERE l.loan_number='SCL20230817109' ORDER BY t.date_stamp,t.transaction_id;
```

Provide these SELECT results and the name/date of an available pre-incident backup to establish the recovery scope. Missing records in the older development database are not evidence against current live repayments.

## Branch creation recurrence

A separate source defect is reproducible when adding branches. The shared Node branch join used `loan.branch = branches.id OR loan.branch = branches.Code OR loan.branch = branches.BranchCode`. If another branch matches the same value, the query emits multiple rows per loan and can multiply aggregate balances. Numeric/string coercion can also create false matches.

The correction resolves one branch ID per loan using string comparisons and priority ID, then Code, then BranchCode, with stable lowest-ID ordering for ambiguous legacy codes. Report joins, names and shared ID filters now use that resolution. Loan Book, portfolio dashboard and other reports using sqlBranchJoin inherit the fix; portfolio, collection and disbursement branch filters and PHP arrears joins are corrected too.

Ambiguous historical codes still need review to confirm the intended branch; the correction prevents multiplication but cannot infer historical ownership from a conflicting code alone. No loan/branch records are deleted or rewritten.

Deploy the changed report files, restart Node, and regenerate reports/dashboard snapshots. Existing generated HTML and cached dashboard results are not automatically recalculated.

Read-only query to verify current join collisions (explicit string matching):

```sql
SELECT l.loan_id,l.loan_number,l.branch,COUNT(*) AS matches,
       GROUP_CONCAT(CONCAT(b.id,':',b.BranchName) ORDER BY b.id) AS matching_branches
FROM loan l JOIN branches b
  ON CAST(b.id AS CHAR)=TRIM(CAST(l.branch AS CHAR))
  OR TRIM(CAST(b.Code AS CHAR))=TRIM(CAST(l.branch AS CHAR))
  OR TRIM(CAST(b.BranchCode AS CHAR))=TRIM(CAST(l.branch AS CHAR))
GROUP BY l.loan_id,l.loan_number,l.branch HAVING COUNT(*)>1;
```

`tests/branch_join_cardinality_test.js` verifies on isolated MySQL fixtures that adding colliding branches leaves the number of loan rows, principal totals and original branch assignments unchanged and does not leak loans into another branch's filter. The earlier loan-status repair defect is separate and its correction must also remain deployed.
