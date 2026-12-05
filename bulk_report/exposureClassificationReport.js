'use strict';
const moment = require('moment');
const {excelRuntime} = require('./riskRecoveryReport');

const MODES = Object.freeze({
    RBM_ASSET_CLASSIFICATION: {title:'RBM Asset Classification', minimumDays:0, basis:'Unpaid principal', policyVersion:'RBM_PROVISION_20261127_30DPD'},
    IFRS9_STAGE3_CLASSIFICATION: {title:'IFRS 9: Stage 3 Classification', minimumDays:90, basis:'Gross carrying amount'}
});
const BUCKETS = Object.freeze([
    {name:'Doubtful', from:90, to:179, rate:50},
    {name:'Loss', from:180, to:null, rate:100}
]);
const RBM_BUCKETS = Object.freeze([
    {name:'Standard',from:0,to:29,rate:0},
    {name:'Special Mention',from:30,to:59,rate:20},
    {name:'Substandard',from:60,to:89,rate:50},
    {name:'Doubtful',from:90,to:179,rate:75},
    {name:'Loss',from:180,to:null,rate:100}
]);
const escape = value => String(value == null ? '' : value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = value => Number(value).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
function normalizeFilters(input={}) {
    if (!MODES[input.mode]) throw new Error('Invalid classification report.');
    const result={mode:input.mode};
    for(const key of ['branch','product','officer','supervisor']) {
        const raw=input[key];
        if(raw==null || raw==='' || raw==='All') result[key]=null;
        else {
            if(!['string','number'].includes(typeof raw) || !/^[1-9]\d*$/.test(String(raw))) throw new Error(`Invalid ${key} selection.`);
            result[key]=String(raw);
        }
    }
    if(result.supervisor) result.officer=null;
    return result;
}
function cents(value) {
    const result=Math.round(Number(value || 0)*100);
    if(!Number.isSafeInteger(result) || result<0) throw new Error('Invalid classification exposure.');
    return result;
}
function summarize(rows,mode) {
    const policy=MODES[mode];if(!policy) throw new Error('Invalid report mode.');
    const rbm=mode==='RBM_ASSET_CLASSIFICATION';
    const buckets=(rbm?RBM_BUCKETS:BUCKETS).filter(b=>b.from>=policy.minimumDays).map(b=>({...b,count:0,cents:0,provisionCents:0}));
    let denominator=0, portfolioCount=0;const details=[];
    for(const row of rows) {
        const principal=cents(row.unpaid_principal), charges=cents(row.accrued_charges);
        const exposure=principal+(mode==='IFRS9_STAGE3_CLASSIFICATION'?charges:0);
        denominator+=exposure;if(exposure>0) portfolioCount++;
        const days=Math.max(0,Number(row.days_in_arrears || 0));
        const bucket=buckets.find(b=>days>=b.from && (b.to===null || days<=b.to));
        if(!bucket || exposure===0) continue;
        const previous=bucket.provisionCents;bucket.cents+=exposure;bucket.count++;
        bucket.provisionCents=rbm?previous+Math.round(exposure*bucket.rate/100):Math.round(bucket.cents*bucket.rate/100);
        // Cumulative rounding makes detailed provisions reconcile to each bucket.
        details.push({...row,days,principal:principal/100,charges:charges/100,exposure:exposure/100,
            classification:bucket.name,rate:bucket.rate,provision:(bucket.provisionCents-previous)/100});
    }
    const numerator=buckets.reduce((sum,b)=>sum+b.cents,0);
    const provisionCents=buckets.reduce((sum,b)=>sum+b.provisionCents,0);
    return {policy,buckets,details,portfolioCount,denominator:denominator/100,numerator:numerator/100,
        ratio:denominator>0?(rbm?provisionCents:numerator)/denominator*100:0,
        provision:provisionCents/100};
}

function buildQuery(filters,asOf,supervisorIds=null) {
    if(!moment(asOf,'YYYY-MM-DD',true).isValid()) throw new Error('Invalid report date.');
    // Use the application's established charge-first principal calculation and
    // month-end accrual cutoff. Future-month unearned charges are excluded.
    const principal='GREATEST(COALESCE(ps.principal,0)-GREATEST(COALESCE(ps.paid_amount,0)-(COALESCE(ps.amount,0)-COALESCE(ps.principal,0)),0),0)';
    const charges='GREATEST((COALESCE(ps.amount,0)-COALESCE(ps.principal,0))-COALESCE(ps.paid_amount,0),0)';
    const branch=`(SELECT rb.id FROM branches rb WHERE CAST(rb.id AS CHAR)=TRIM(CAST(l.branch AS CHAR))
        OR CAST(rb.Code AS CHAR)=TRIM(CAST(l.branch AS CHAR)) OR CAST(rb.BranchCode AS CHAR)=TRIM(CAST(l.branch AS CHAR))
        ORDER BY CASE WHEN CAST(rb.id AS CHAR)=TRIM(CAST(l.branch AS CHAR)) THEN 0
        WHEN CAST(rb.Code AS CHAR)=TRIM(CAST(l.branch AS CHAR)) THEN 1 ELSE 2 END, rb.id LIMIT 1)`;
    const params=[asOf,asOf,asOf];
    let sql=`SELECT l.loan_id,l.loan_number,l.loan_product,l.loan_added_by,l.loan_status,
        COALESCE(lp.product_name,'Unknown product') AS product_name,COALESCE(b.BranchName,'Unmapped branch') AS branch_name,
        TRIM(CONCAT(COALESCE(e.Firstname,''),' ',COALESCE(e.Lastname,''))) AS officer_name,
        TRIM(CONCAT(COALESCE(s.Firstname,''),' ',COALESCE(s.Lastname,''))) AS supervisor_name,
        CASE WHEN LOWER(l.customer_type) IN ('group','groups') THEN COALESCE(g.group_name,'Unknown group')
            ELSE TRIM(CONCAT(COALESCE(ic.Firstname,''),' ',COALESCE(ic.Lastname,''))) END AS customer_name,
        COALESCE(m.unpaid_principal,0) AS unpaid_principal,COALESCE(m.accrued_charges,0) AS accrued_charges,
        COALESCE(m.days_in_arrears,0) AS days_in_arrears
        FROM loan l LEFT JOIN loan_products lp ON lp.loan_product_id=l.loan_product
        LEFT JOIN branches b ON b.id=${branch}
        LEFT JOIN employees e ON e.id=l.loan_added_by LEFT JOIN employees s ON s.id=e.Supervisor
        LEFT JOIN individual_customers ic ON ic.id=l.loan_customer AND LOWER(l.customer_type) IN ('individual','member')
        LEFT JOIN \`groups\` g ON g.group_id=l.loan_customer AND LOWER(l.customer_type) IN ('group','groups')
        LEFT JOIN (SELECT ps.loan_id,SUM(${principal}) AS unpaid_principal,
            SUM(CASE WHEN ps.payment_schedule<=LAST_DAY(DATE(?)) THEN ${charges} ELSE 0 END) AS accrued_charges,
            COALESCE(MAX(CASE WHEN ps.payment_schedule<DATE(?) AND ROUND(COALESCE(ps.amount,0)-COALESCE(ps.paid_amount,0),2)>0
                THEN DATEDIFF(DATE(?),ps.payment_schedule) END),0) AS days_in_arrears
            FROM payement_schedules ps GROUP BY ps.loan_id) m ON m.loan_id=l.loan_id
        WHERE UPPER(l.loan_status)='ACTIVE' AND l.disbursed='Yes'`;
    for(const [key,column] of [['branch','b.id'],['product','l.loan_product']]) if(filters[key]) {sql+=` AND ${column}=?`;params.push(filters[key]);}
    if(filters.supervisor) {
        if(!supervisorIds || !supervisorIds.length) sql+=' AND 1=0';
        else {
            if(supervisorIds.some(id=>!Number.isSafeInteger(Number(id)) || Number(id)<=0)) throw new Error('Invalid supervisor officer mapping.');
            sql+=` AND l.loan_added_by IN (${supervisorIds.map(()=>'?').join(',')})`;params.push(...supervisorIds);
        }
    } else if(filters.officer) {sql+=' AND l.loan_added_by=?';params.push(filters.officer);}
    sql+=' ORDER BY days_in_arrears DESC,l.loan_number,l.loan_id';
    return {sql,params};
}

function renderReport(result,filters,asOf) {
    const ifrs=filters.mode==='IFRS9_STAGE3_CLASSIFICATION';
    const baseLabel=ifrs?'Gross Carrying Amount':'Outstanding Principal';
    const summaryHeaders=['Classification','Number of Loans',`${baseLabel} (MWK)`,'% of Filtered Portfolio','Required Provision (%)','Provision Amount (MWK)'];
    const summaryRows=result.buckets.map(b=>[`${b.name} (${b.from}${b.to===null?'+':'–'+b.to} days)`,b.count,b.cents/100,
        result.denominator>0?(b.cents/100)/result.denominator*100:0,b.rate,b.provisionCents/100]);
    summaryRows.push(['TOTAL',result.details.length,result.numerator,result.denominator?result.numerator/result.denominator*100:0,'',result.provision]);
    const detailHeaders=['Loan #','Customer','Branch','Product','Loan Officer','Supervisor','Days in Arrears','Classification','Unpaid Principal (MWK)',
        ...(ifrs?['Accrued Charges (MWK)','Gross Carrying Amount (MWK)']:[]),'Provision (%)','Provision Amount (MWK)'];
    const detailRows=result.details.map(r=>[String(r.loan_number),r.customer_name,r.branch_name,r.product_name,r.officer_name,r.supervisor_name,r.days,r.classification,r.principal,
        ...(ifrs?[r.charges,r.exposure]:[]),r.rate,r.provision]);
    const metadata=[['Report',result.policy.title],['As of',asOf],['Portfolio basis',result.policy.basis],
        ['Filtered portfolio',result.denominator],['Classified exposure',result.numerator],[ifrs?'Classification ratio (%)':'Provision to Principal (%)',result.ratio],['Required provision',result.provision],
        ['Filters',JSON.stringify(filters.labels||filters)],...(!ifrs?[['Policy version',result.policy.policyVersion]]:[])];
    const json=value=>JSON.stringify(value).replace(/</g,'\\u003c');
    const table=(headers,rows)=>`<table><thead><tr>${headers.map(h=>`<th>${escape(h)}</th>`).join('')}</tr></thead><tbody>${rows.map(row=>`<tr>${row.map((v,i)=>`<td>${typeof v==='number'?(/Number of Loans|Days in Arrears/.test(headers[i])?v.toLocaleString('en-US'):money(v)):escape(v)}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
    const filename=ifrs?'IFRS9_Stage3_Classification':'RBM_Asset_Classification';
    return `<!doctype html><html><head><meta charset="utf-8"><title>${escape(result.policy.title)}</title>
    <style>body{font-family:Arial,sans-serif;margin:24px;color:#222}h1,h2{color:#205c46}table{border-collapse:collapse;width:100%;margin:16px 0}th,td{border:1px solid #ccc;padding:8px;text-align:right}th{background:#205c46;color:white}td:first-child{text-align:left}.meta{padding:16px;background:#f0f5f0}.ratio{font-size:28px;font-weight:bold;color:#205c46}button{background:#205c46;color:white;padding:10px;border:0;margin:5px;cursor:pointer}.scroll{overflow:auto}@media print{.toolbar{display:none}}</style></head><body>
    <div class="toolbar"><button onclick="window.print()">Print / Save PDF</button><button onclick="downloadReportExcel('summary-data','${filename}_Summary.xlsx','Classification')">Export Summary</button><button onclick="downloadReportExcel('details-data','${filename}_Details.xlsx','Loans')">Export Details</button></div>
    <h1>${escape(result.policy.title)}</h1>${!ifrs?`<p>Policy: ${escape(result.policy.policyVersion)} — provisioning starts at 30 days past due; 0-29 days is 0%.</p>`:''}<div class="meta">As of ${escape(asOf)} — active disbursed loans<br>
    Branch: ${escape(filters.labels?.branch||'All')} | Product: ${escape(filters.labels?.product||'All')} | Officer: ${escape(filters.labels?.officer||'All')} | Supervisor: ${escape(filters.labels?.supervisor||'All')}<br>
    Portfolio basis: ${escape(result.policy.basis)}. Accrued charges use the existing portfolio month-end rule (unpaid interest, admin fees and loan cover).</div>
    <h2>${ifrs?'Classification ratio':'Provision to Principal %'}</h2><p>MWK ${money(ifrs?result.numerator:result.provision)} ÷ MWK ${money(result.denominator)} × 100</p><p class="ratio">${result.denominator>0?result.ratio.toFixed(2)+'%':'N/A — no outstanding portfolio exposure'}</p>
    <p>Total filtered portfolio: ${result.portfolioCount} loans. Classified loans: ${result.details.length}. Required provision: MWK ${money(result.provision)}.</p>
    <h2>Classification Summary</h2><div class="scroll">${table(summaryHeaders,summaryRows)}</div>
    <h2>Loan Details</h2>${!detailRows.length?'<p>No loans meet the selected classification threshold.</p>':''}<div class="scroll">${table(detailHeaders,detailRows)}</div>
    <script type="application/json" id="summary-data">${json({headers:summaryHeaders,rows:summaryRows,numberColumns:[2,3,4,5],summary:metadata})}</script>
    <script type="application/json" id="details-data">${json({headers:detailHeaders,rows:detailRows,numberColumns:ifrs?[8,9,10,12]:[8,10],summary:metadata})}</script>
    <script>${excelRuntime()}</script></body></html>`;
}

async function generateExposureClassificationReport(input,id,trackers,db,resolveSupervisor) {
    const filters=normalizeFilters(input), asOf=moment().utcOffset(120).format('YYYY-MM-DD');
    trackers[id].percentage=10;
    filters.labels={};
    for(const [key,table,column,label] of [['branch','branches','id','BranchName'],['product','loan_products','loan_product_id','product_name'],
        ['officer','employees','id',"TRIM(CONCAT(COALESCE(Firstname,''),' ',COALESCE(Lastname,'')))"],
        ['supervisor','employees','id',"TRIM(CONCAT(COALESCE(Firstname,''),' ',COALESCE(Lastname,'')))"]]) {
        if(!filters[key]){filters.labels[key]='All';continue;}
        const found=await new Promise((resolve,reject)=>db.query({sql:`SELECT ${label} AS label FROM ${table} WHERE ${column}=?`,timeout:120000},[filters[key]],(error,data)=>error?reject(error):resolve(data)));
        filters.labels[key]=found[0]?.label||`Unknown ${key}`;
    }
    const ids=filters.supervisor?await resolveSupervisor(filters.supervisor):null;
    const statement=buildQuery(filters,asOf,ids);
    const rows=await new Promise((resolve,reject)=>db.query({sql:statement.sql,timeout:120000},statement.params,(error,data)=>error?reject(error):resolve(data)));
    trackers[id].percentage=80;
    const result=summarize(rows,filters.mode);
    const html=renderReport(result,filters,asOf);trackers[id].percentage=95;
    return html;
}
module.exports={MODES,normalizeFilters,summarize,buildQuery,renderReport,generateExposureClassificationReport};
