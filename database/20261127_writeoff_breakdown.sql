-- Detail snapshot for future write-offs; existing historical totals remain unchanged.
CREATE TABLE IF NOT EXISTS loan_writeoff_breakdown (
 loan_id INT NOT NULL PRIMARY KEY,
 principal_written_off DECIMAL(18,2) NOT NULL,
 interest_written_off DECIMAL(18,2) NOT NULL,
 penalties_written_off DECIMAL(18,2) NOT NULL DEFAULT 0,
 other_charges_written_off DECIMAL(18,2) NOT NULL
) ENGINE=InnoDB;
