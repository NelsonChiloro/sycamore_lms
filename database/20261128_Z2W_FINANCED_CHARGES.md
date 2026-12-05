**30 November correction:** Z2W processing fees are now calculated exactly once as original principal x the configured percentage. The old periodic add-on is removed. At 32%, MWK300,000 has MWK96,000 processing fee and MWK396,000 total repayment (eight installments of MWK49,500). Deploy the updated Loan_model.php and edit/restructure existing affected loans to regenerate their schedules while preserving valid receipts. No database migration is required.

# Z2W financed charges correction � 28 November 2026

The earlier 27 November change incorrectly treated Z2W processing fees as separate once-off fees by zeroing the schedule's configured processing-fee rate. That assumption is superseded. Zero admin fees must not waive configured financed charges.

The corrected schedule preserves the existing product-based financed-charge calculation and original principal. Admin fees are zero. Financed fees are the difference between the installment amount and its principal, interest, admin and cover components, so no database migration is required. Existing portfolio formulas already treat amount minus principal as total charges. The configured interest rate is preserved; if it is 0%, interest remains zero and financed fees are shown separately rather than falsely labelled as interest.

Upload together:
- application/models/Loan_model.php
- application/models/Payement_schedules_model.php
- application/models/Group_batch_model.php
- application/views/loan/view.php
- application/views/loan/group_batch_loans.php
- application/views/loan/_loan_statement_page.php

After deployment, restructure the affected loans again with their original principal, correct product, loan date and term. Complete recommendation/approval. The rebuild recalculates configured fees and restores valid receipts; excess payments remain unapplied credit. Do not manually add fees to balances or create repayment receipts to restore them.

The group headline now shows Interest + Financed Fees. Each member and individual loan displays financed fees separately; amortization tables retain separate admin and interest columns. The PDF's Interest + Charges column includes all non-principal contract charges.

No live database was modified. Tests cover preserved principal, zero admin fees, configured financed charges, unchanged configured interest, existing receipt cash, repeat rebuilds, overpayment credit and the earlier status-isolation safeguard. Expected totals depend on the actual product's configured fee/interest rates; the screenshot alone does not establish those rates.
