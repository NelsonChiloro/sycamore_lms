-- Preserve exact amounts at future write-off approval; do not guess historical amounts.
CREATE TABLE IF NOT EXISTS loan_writeoff_assets (
 loan_id INT NOT NULL PRIMARY KEY,
 written_off_at DATETIME NOT NULL,
 amount_written_off DECIMAL(18,2) NOT NULL,
 approved_by INT NULL
) ENGINE=InnoDB;
