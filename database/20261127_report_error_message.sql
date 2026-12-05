-- Preserve report errors even on schemas whose status enum has no failed value.
SET @report_error_ddl = (
 SELECT IF(COUNT(*)=0,'ALTER TABLE reports ADD COLUMN error_message TEXT NULL','SELECT 1')
 FROM information_schema.columns
 WHERE table_schema=DATABASE() AND table_name='reports' AND column_name='error_message'
);
PREPARE report_error_statement FROM @report_error_ddl;
EXECUTE report_error_statement;
DEALLOCATE PREPARE report_error_statement;
