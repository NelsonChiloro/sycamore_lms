-- Add two reports without modifying the existing classification report or loans.
-- Permissions follow roles that can already access the existing report.
START TRANSACTION;
INSERT INTO menuitems (mid,label,method,fa_icon,sortt,inside)
SELECT original.mid,'RBM Asset Classification','reports/rbm_asset_classification',original.fa_icon,original.sortt+1,'No'
FROM menuitems original
WHERE LOWER(TRIM(original.method))='reports/rbm_classification_report'
  AND NOT EXISTS (SELECT 1 FROM menuitems target WHERE LOWER(TRIM(target.method))='reports/rbm_asset_classification')
LIMIT 1;
INSERT INTO menuitems (mid,label,method,fa_icon,sortt,inside)
SELECT original.mid,'IFRS 9: Stage 3 Classification','reports/ifrs9_stage3_classification',original.fa_icon,original.sortt+2,'No'
FROM menuitems original
WHERE LOWER(TRIM(original.method))='reports/rbm_classification_report'
  AND NOT EXISTS (SELECT 1 FROM menuitems target WHERE LOWER(TRIM(target.method))='reports/ifrs9_stage3_classification')
LIMIT 1;
INSERT INTO access (roleid,controllerid,added_by)
SELECT source_access.roleid,target.id,MIN(source_access.added_by)
FROM access source_access
JOIN menuitems original ON original.id=source_access.controllerid
JOIN menuitems target ON LOWER(TRIM(target.method)) IN ('reports/rbm_asset_classification','reports/ifrs9_stage3_classification')
WHERE LOWER(TRIM(original.method))='reports/rbm_classification_report'
  AND NOT EXISTS (SELECT 1 FROM access existing WHERE existing.roleid=source_access.roleid AND existing.controllerid=target.id)
GROUP BY source_access.roleid,target.id;
COMMIT;
