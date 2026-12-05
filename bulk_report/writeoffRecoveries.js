'use strict';
const moment=require('moment');
const {templateData}=require('./writeoffTemplate');
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=v=>Number(v||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const query=(db,sql,params=[])=>new Promise((resolve,reject)=>db.query({sql,timeout:120000},params,(err,data)=>err?reject(err):resolve(data)));
function normalizeRecoveryFilters(input={}) {
 const filters={};
 for(const key of ['branch','officer']) {const raw=input[key];if(raw==null||raw===''||raw==='All')filters[key]=null;
  else if(!/^[1-9]\d*$/.test(String(raw)))throw Error(`Invalid ${key}.`);else filters[key]=String(raw);}
 filters.recovery_status=input.recovery_status||'all';
 if(!['all','partial','full','none'].includes(filters.recovery_status))throw Error('Invalid recovery status.');
 return filters;
}
function assetQuery(filters,hasSnapshot,hasBreakdown=false,schema=null) {
 const has=(table,column)=>!schema||schema[table]?.some(c=>c.toLowerCase()===column.toLowerCase());
 const optional=(column)=>has('loan',column)?'l.'+column:'NULL';
 const client=has('individual_customers','ClientId')?"COALESCE(NULLIF(CAST(ic.ClientId AS CHAR),''),CAST(l.loan_customer AS CHAR))":'CAST(l.loan_customer AS CHAR)';
 const group=has('groups','group_code')?"COALESCE(NULLIF(CAST(g.group_code AS CHAR),''),CAST(l.loan_customer AS CHAR))":'CAST(l.loan_customer AS CHAR)';
 const branchValue='TRIM(CAST(l.branch AS CHAR))';
 const branchMatches=['CAST(rb.id AS CHAR)='+branchValue];
 for(const field of ['Code','BranchCode'])if(has('branches',field))branchMatches.push('NULLIF(TRIM(CAST(rb.'+field+" AS CHAR)), '')="+branchValue);
 const codeOrder=has('branches','Code')?'WHEN CAST(rb.Code AS CHAR)='+branchValue+' THEN 1 ':'';

 const branch=`(SELECT rb.id FROM branches rb WHERE ${branchMatches.join(' OR ')} ORDER BY CASE WHEN CAST(rb.id AS CHAR)=${branchValue} THEN 0 ${codeOrder}ELSE 2 END,rb.id LIMIT 1)`;
 let sql=`SELECT l.loan_id,l.loan_number,l.loan_amount_total,l.loan_status,CASE WHEN LOWER(l.customer_type) IN ('group','groups') THEN ${group} ELSE ${client} END AS client_id,
  DATE_FORMAT(${optional('disbursed_date')},'%Y-%m-%d') AS disbursement_date,
  TRIM(CONCAT(COALESCE(lo.Firstname,''),' ',COALESCE(lo.Lastname,''))) AS loan_officer,
  ${hasBreakdown?'wb.principal_written_off,wb.interest_written_off,wb.penalties_written_off,wb.other_charges_written_off,':''}
  DATE_FORMAT(${optional('write_off_approval_date')},'%Y-%m-%d %H:%i:%s') AS write_off_approval_date,DATE_FORMAT(${optional('written_off_date')},'%Y-%m-%d %H:%i:%s') AS written_off_date,
  ${hasSnapshot?"DATE_FORMAT(wa.written_off_at,'%Y-%m-%d %H:%i:%s') AS written_off_at,wa.amount_written_off":'NULL AS written_off_at,NULL AS amount_written_off'},
  (adjustment.loan_id IS NOT NULL) AS has_adjustments,
  lp.product_name,b.BranchName AS branch_name,TRIM(CONCAT(COALESCE(e.Firstname,''),' ',COALESCE(e.Lastname,''))) officer_name,
  CASE WHEN LOWER(l.customer_type) IN ('group','groups') THEN g.group_name ELSE TRIM(CONCAT(COALESCE(ic.Firstname,''),' ',COALESCE(ic.Lastname,''))) END customer_name
  FROM loan l LEFT JOIN employees lo ON lo.id=${optional('loan_added_by')} LEFT JOIN loan_products lp ON lp.loan_product_id=l.loan_product
  LEFT JOIN branches b ON b.id=${branch} LEFT JOIN employees e ON e.id=${optional('risk_officer_id')}
  LEFT JOIN individual_customers ic ON ic.id=l.loan_customer AND LOWER(l.customer_type) IN ('individual','member')
  LEFT JOIN \`groups\` g ON g.group_id=l.loan_customer AND LOWER(l.customer_type) IN ('group','groups')
  LEFT JOIN (SELECT DISTINCT loan_id FROM transactions WHERE transaction_type IN (1,3) AND amount<0) adjustment ON adjustment.loan_id=l.loan_id
  ${hasSnapshot?'LEFT JOIN loan_writeoff_assets wa ON wa.loan_id=l.loan_id':''}
  ${hasBreakdown?'LEFT JOIN loan_writeoff_breakdown wb ON wb.loan_id=l.loan_id':''}
  WHERE (l.loan_status='WRITTEN_OFF' OR (${optional('write_off_approval_date')} IS NOT NULL AND ${optional('write_off_approval_date')}>'1000-01-01') ${hasSnapshot?'OR wa.loan_id IS NOT NULL':''})`;
 const params=[];if(filters.branch){sql+=' AND b.id=?';params.push(filters.branch);}if(filters.officer){if(!has('loan','risk_officer_id'))throw Error('Risk officer filter unavailable: loan.risk_officer_id is missing.');sql+=' AND l.risk_officer_id=?';params.push(filters.officer);}
 return {sql:sql+' ORDER BY l.loan_number,l.loan_id',params};
}
function receiptQuery(ids,metadata=false) {
 // Read candidates once; no per-receipt correlated scans of either ledger.
 return {sql:`SELECT t.loan_id,l.loan_number,t.ref,t.amount,t.transaction_type,t.payment_number,
  DATE_FORMAT(t.date_stamp,'%Y-%m-%d %H:%i:%s') AS paid_at
  ${metadata?",t.payment_type AS payment_method,TRIM(CONCAT(COALESCE(ce.Firstname,''),' ',COALESCE(ce.Lastname,''))) AS captured_by":''}
  FROM transactions t JOIN loan l ON l.loan_id=t.loan_id
  ${metadata?'LEFT JOIN employees ce ON ce.id=t.added_by':''}
  WHERE t.loan_id IN (${ids.map(()=>'?').join(',')}) AND t.amount>0 AND t.ref NOT LIKE 'GF.%'
    AND ((t.transaction_type=1 AND t.payment_number>0) OR t.transaction_type=3)`,params:ids};
}
function aggregateReceipts(rows,ledger) {
 const key=v=>String(v??'').trim().toLowerCase();
 const ledgerByRef=new Map();
 for(const entry of ledger){const ref=key(entry.transaction_id);if(!ledgerByRef.has(ref))ledgerByRef.set(ref,[]);ledgerByRef.get(ref).push(entry);}
 const groups=new Map();
 for(const row of rows){const ref=key(row.ref),id=JSON.stringify([String(row.loan_id),ref]);if(!groups.has(id))groups.set(id,[]);groups.get(id).push(row);}
 const result=[];
 for(const candidates of groups.values()) {
  const row=candidates[0],entries=ledgerByRef.get(key(row.ref))||[];
  if(entries.some(e=>key(e.reversed)==='yes'))continue;
  const receipts=candidates.filter(r=>Number(r.transaction_type)===1&&Number(r.payment_number)>0);
  const selected=receipts.length?receipts:candidates.filter(r=>Number(r.transaction_type)===3);
  if(!selected.length)continue;
  const deposits=entries.filter(e=>key(e.account_number)===key(row.loan_number)&&key(e.transaction_type)==='deposit'&&Number(e.credit)>0);
  if(!receipts.length&&!deposits.length)continue;
  const totalCents=selected.reduce((sum,r)=>sum+Math.round(Number(r.amount)*100),0);
  const dates=selected.map(r=>r.paid_at||'').sort();
  result.push({loan_id:row.loan_id,ref:row.ref,amount:totalCents/100,paid_at:dates[0],last_at:dates[dates.length-1],receipt_count:receipts.length,
   legacy_credit:deposits.reduce((sum,e)=>sum+Math.round(Number(e.credit)*100),0)/100,
   payment_method:selected.map(r=>r.payment_method||'').sort().pop(),captured_by:selected.map(r=>r.captured_by||'').sort().pop()});
 }
 return result;
}
async function readReceiptBatch(db,ids,metadata) {
 const statement=receiptQuery(ids,metadata),rows=await query(db,statement.sql,statement.params);
 const refs=[...new Set(rows.map(r=>r.ref).filter(r=>r!=null))],ledger=[];
 for(let i=0;i<refs.length;i+=1000) {
  const batch=refs.slice(i,i+1000);
  ledger.push(...await query(db,`SELECT transaction_id,account_number,transaction_type,credit,reversed FROM transaction WHERE transaction_id IN (${batch.map(()=>'?').join(',')})`,batch));
 }
 return aggregateReceipts(rows,ledger);
}
function calculateRecovery(asset,receipts,asOf) {
 const validDate=v=>moment(String(v||'').slice(0,19),['YYYY-MM-DD HH:mm:ss','YYYY-MM-DD'],true).isValid();
 const cutoff=asset.written_off_at || (validDate(asset.write_off_approval_date)?asset.write_off_approval_date:asset.loan_status==='WRITTEN_OFF'?asset.written_off_date:null);
 const result={...asset,cutoff,writtenOff:null,recovered:0,outstanding:null,excess:0,status:'Needs review',basis:'',lastPayment:'',issues:[]};
 if(Number(asset.has_adjustments)){result.issues.push('Negative receipt adjustments require reconciliation');return result;}
 if(!validDate(cutoff)){result.issues.push('Missing valid write-off date');return result;}
 if(String(cutoff).slice(0,10)>asOf){result.issues.push('Write-off date is in the future');return result;}
 let before=0,after=0;
 for(const r of receipts) {
  if(Number(r.receipt_count)>1 || (!Number(r.receipt_count) && Math.abs(Number(r.legacy_credit)-Number(r.amount))>0.005) || !r.ref || !validDate(r.paid_at) || String(r.paid_at)!==String(r.last_at)) {result.issues.push('Duplicate reference, unmatched deposit or invalid/conflicting payment dates');continue;}
  if(String(r.paid_at).slice(0,10)>asOf)continue;
  const cents=Math.round(Number(r.amount)*100);if(!Number.isSafeInteger(cents)||cents<0){result.issues.push('Invalid receipt amount');continue;}
  if(String(r.paid_at)>String(cutoff)){after+=cents;if(String(r.paid_at)>result.lastPayment)result.lastPayment=String(r.paid_at);}else before+=cents;
 }
 if(result.issues.length)return result;
 const original=asset.amount_written_off==null?Math.round(Number(asset.loan_amount_total)*100)-before:Math.round(Number(asset.amount_written_off)*100);
 if(!Number.isSafeInteger(original)||original<0){result.issues.push('Write-off amount does not reconcile');return result;}
 const parts=['principal_written_off','interest_written_off','penalties_written_off','other_charges_written_off'];
 if(parts.some(k=>asset[k]!=null)) {
  const values=parts.map(k=>asset[k]==null?NaN:Math.round(Number(asset[k])*100));
  if(values.some(v=>!Number.isSafeInteger(v)||v<0)||values.reduce((a,b)=>a+b,0)!==original){result.issues.push('Write-off components do not reconcile to the approved total');return result;}
 }
 result.writtenOff=original/100;result.recovered=after/100;result.outstanding=Math.max(0,original-after)/100;result.excess=Math.max(0,after-original)/100;
 result.status=after===0?'No recovery':after>=original?'Fully recovered':'Partially recovered';
 result.basis=asset.amount_written_off==null?'Reconstructed: contract total less pre-write-off receipts':'Recorded at write-off approval';
 return result;
}
async function generateWriteoffRecoveries(input,id,trackers,db,excelRuntime) {
 const filters=normalizeRecoveryFilters(input),asOf=moment().utcOffset(120).format('YYYY-MM-DD');trackers[id].percentage=10;
 const hasSnapshot=(await query(db,"SHOW TABLES LIKE 'loan_writeoff_assets'")).length>0;
 const hasBreakdown=(await query(db,"SHOW TABLES LIKE 'loan_writeoff_breakdown'")).length>0;
 const schema={};
 for(const table of ['loan','individual_customers','groups','branches'])schema[table]=(await query(db,'SHOW COLUMNS FROM `'+table+'`')).map(c=>c.Field);
 const columns=await query(db,'SHOW COLUMNS FROM transactions');const metadata=['payment_type','added_by'].every(f=>columns.some(c=>c.Field===f));
 const statement=assetQuery(filters,hasSnapshot,hasBreakdown,schema),assets=await query(db,statement.sql,statement.params);trackers[id].percentage=35;
 const byLoan=new Map();
 for(let start=0;start<assets.length;start+=500){const batch=assets.slice(start,start+500).map(a=>a.loan_id);for(const r of await readReceiptBatch(db,batch,metadata)){if(!byLoan.has(r.loan_id))byLoan.set(r.loan_id,[]);byLoan.get(r.loan_id).push(r);}trackers[id].percentage=35+Math.floor(40*(start+batch.length)/assets.length);}
 const all=assets.map(a=>calculateRecovery(a,byLoan.get(a.loan_id)||[],asOf));
 const labels={branch:'All branches',officer:'All risk officers'};
 for(const [key,sql] of [['branch','SELECT BranchName AS label FROM branches WHERE id=?'],['officer',"SELECT TRIM(CONCAT(COALESCE(Firstname,''),' ',COALESCE(Lastname,''))) AS label FROM employees WHERE id=?"]])if(filters[key])labels[key]=(await query(db,sql,[filters[key]]))[0]?.label||`Unknown ${key}`;
 const expected={partial:'Partially recovered',full:'Fully recovered',none:'No recovery'};
 const loans=all.filter(r=>r.issues.length || filters.recovery_status==='all'||r.status===expected[filters.recovery_status]);
 const totals={writtenOff:0,recovered:0,outstanding:0,excess:0};for(const r of loans)if(!r.issues.length)for(const key of Object.keys(totals))totals[key]+=Math.round(r[key]*100);for(const key of Object.keys(totals))totals[key]/=100;
 const data=templateData(loans,byLoan,asOf,labels),{headers,rows,summary}=data;
 const json=JSON.stringify(data).replace(/</g,'\\u003c');trackers[id].percentage=95;
 return `<!doctype html><html><head><meta charset="utf-8"><title>Risk Recoveries</title><style>body{font:14px Arial;margin:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #ccc;padding:8px}th,button{background:#205c46;color:white}button{padding:12px;border:0;margin:5px}.scroll{overflow:auto}@media print{.toolbar{display:none}}</style></head><body>
 <div class="toolbar"><button onclick="print()">Print / Save PDF</button><button onclick="downloadReportExcel('risk-recovery-excel-data','Risk_Recoveries.xlsx','Write-Off Register')">Export Excel</button></div>
 <h1>Risk Recoveries</h1><p>As of ${esc(asOf)} | ${esc(labels.branch)} | ${esc(labels.officer)} | ${esc(filters.recovery_status)}</p>
 <p>Assets previously written off, including partial and full recoveries. Only valid customer receipts after write-off count as recoveries; reversed payments and internal fee credits are excluded.</p>
 <p>Written off: MWK ${money(totals.writtenOff)} | Recovered: MWK ${money(totals.recovered)} | Outstanding: MWK ${money(totals.outstanding)} | Excess recoveries: MWK ${money(totals.excess)}</p>
 <p>Historical amounts without an approval snapshot are reconstructed from the stored contract total less valid pre-write-off receipts. Missing dates or ambiguous receipts are marked Needs review and excluded from financial totals.</p>
 <h2>Write-Off Register</h2><div class="scroll"><table><thead><tr>${headers.map(h=>`<th>${esc(h)}</th>`).join('')}</tr></thead><tbody>${rows.map(row=>`<tr>${row.map((v,i)=>`<td>${v===null?(i>=8&&i<=11?'Not recorded':'Needs review'):typeof v==='number'?(i===15?(v*100).toFixed(2)+'%':money(v)):esc(v)}</td>`).join('')}</tr>`).join('')||'<tr><td colspan="20">No written-off assets match these filters.</td></tr>'}</tbody></table></div>
 ${data.sheets.slice(1,3).map(sheet=>`<h2>${esc(sheet.name)}</h2><div class="scroll"><table>${sheet.rows.map((row,r)=>`<tr>${row.map((v,c)=>`<td>${typeof v==='number'?(sheet.name==='Summary'&&r===13&&c===1?(v*100).toFixed(2)+'%':money(v)):esc(v)}</td>`).join('')}</tr>`).join('')}</table></div>`).join('')}
 <script type="application/json" id="risk-recovery-excel-data">${json}</script><script>${excelRuntime()}</script></body></html>`;
}
module.exports={normalizeRecoveryFilters,assetQuery,receiptQuery,aggregateReceipts,readReceiptBatch,calculateRecovery,generateWriteoffRecoveries};
