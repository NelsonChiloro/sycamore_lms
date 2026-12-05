'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const XLSX=require('../bulk_report/public/vendor/xlsx.full.min.js');
const report=require('../bulk_report/exposureClassificationReport');
const days=[0,29,30,59,60,89,90,179,180];
const rows=days.map((day,i)=>({loan_id:i+1,loan_number:`000${i}`,customer_name:'=1+1 </script>',branch_name:'Mzuzu',product_name:'Shared',
    officer_name:'Officer',supervisor_name:'Manager',loan_principal:999999,unpaid_principal:100,accrued_charges:5,days_in_arrears:day}));
const rbm=report.summarize(rows,'RBM_ASSET_CLASSIFICATION');
assert.equal(rbm.denominator,900);assert.equal(rbm.numerator,900);assert.equal(rbm.provision,390);
assert.deepEqual(rbm.buckets.map(b=>b.count),[2,2,2,2,1]);
assert.equal(rbm.ratio,390/900*100);
assert.deepEqual(rbm.details.map(r=>r.rate),[0,0,20,20,50,50,75,75,100]);
const example=report.summarize([{unpaid_principal:70000000,accrued_charges:999999,days_in_arrears:0},{unpaid_principal:30000000,accrued_charges:88888,days_in_arrears:60}],'RBM_ASSET_CLASSIFICATION');
assert.equal(example.denominator,100000000);assert.equal(example.provision,15000000);assert.equal(example.ratio,15);
const ifrs=report.summarize(rows,'IFRS9_STAGE3_CLASSIFICATION');
assert.equal(ifrs.denominator,945);assert.equal(ifrs.numerator,315);assert.equal(ifrs.provision,210);
assert.deepEqual(ifrs.buckets.map(b=>b.count),[2,1]);
assert.equal(ifrs.details.some(r=>r.days<90),false);
assert.equal(report.summarize([{unpaid_principal:0,accrued_charges:10,days_in_arrears:180}],'RBM_ASSET_CLASSIFICATION').numerator,0);
assert.equal(report.summarize([{unpaid_principal:0,accrued_charges:10,days_in_arrears:180}],'IFRS9_STAGE3_CLASSIFICATION').numerator,10);
const rounded=report.summarize([1,2,3].map(loan_id=>({loan_id,unpaid_principal:.01,accrued_charges:0,days_in_arrears:60})),'RBM_ASSET_CLASSIFICATION');
assert.equal(rounded.provision,.03);assert.equal(rounded.details.reduce((s,r)=>s+r.provision,0),.03);
assert.equal(report.summarize([],'IFRS9_STAGE3_CLASSIFICATION').ratio,0);
assert.throws(()=>report.normalizeFilters({mode:'other'}));
assert.throws(()=>report.normalizeFilters({mode:'RBM_ASSET_CLASSIFICATION',branch:'1 OR 1=1'}));
const normalized=report.normalizeFilters({mode:'IFRS9_STAGE3_CLASSIFICATION',branch:'8',product:'2',officer:'4',supervisor:'3'});
assert.equal(normalized.officer,null);
const sql=report.buildQuery(normalized,'2026-11-18',[5,6]);
assert.deepEqual(sql.params,['2026-11-18','2026-11-18','2026-11-18','8','2',5,6]);
assert.ok(report.buildQuery(normalized,'2026-11-18',[]).sql.includes('AND 1=0'));
assert.throws(()=>report.buildQuery(normalized,'2026-02-30',[]));
if(process.argv.includes('--sql')) {
    const queries={all:report.buildQuery(report.normalizeFilters({mode:'RBM_ASSET_CLASSIFICATION'}),'2026-11-18'),
        filtered:report.buildQuery(report.normalizeFilters({mode:'IFRS9_STAGE3_CLASSIFICATION',branch:'990080',product:'990080',supervisor:'990180'}),'2026-11-18',[990180])};
    process.stdout.write(JSON.stringify(queries));
} else {
    for(const [mode,result] of [['RBM_ASSET_CLASSIFICATION',rbm],['IFRS9_STAGE3_CLASSIFICATION',ifrs]]) {
        const html=report.renderReport(result,report.normalizeFilters({mode}),'2026-11-18');
        const payloads={};for(const match of html.matchAll(/<script type="application\/json" id="([^"]+)">([\s\S]*?)<\/script>/g))payloads[match[1]]=match[2];
        const sandbox={window:{},XLSX:{...XLSX,writeFile(book){sandbox.book=book;}},document:{getElementById(id){return {textContent:payloads[id]};}}};
        vm.runInNewContext(fs.readFileSync(require.resolve('../bulk_report/public/reportExcelExport.js'),'utf8'),sandbox);
        sandbox.window.downloadReportExcel('summary-data','Summary.xlsx','Classification');
        const reopened=XLSX.read(XLSX.write(sandbox.book,{type:'buffer',bookType:'xlsx'}),{type:'buffer'});
        assert.ok(reopened.Sheets.Classification && reopened.Sheets.Summary);
        sandbox.window.downloadReportExcel('details-data','Details.xlsx','Loans');
        const details=XLSX.utils.sheet_to_json(sandbox.book.Sheets.Loans,{header:1});
        assert.equal(details.length,result.details.length+1);assert.equal(typeof details[1][8],'number');
        assert.equal(sandbox.book.Sheets.Loans.B2.f,undefined);
        assert.ok(html.includes(result.policy.title));
        if(mode==='RBM_ASSET_CLASSIFICATION')assert.ok(html.includes('RBM_PROVISION_20261127_30DPD')&&html.includes('Provision to Principal %'));
    }
    console.log('PASS: classification thresholds/rates, filtered portfolio denominators, principal vs accrued-charge basis, exact provision cents, validation and Excel summary/details.');
}
