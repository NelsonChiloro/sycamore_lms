'use strict';
// Read-only database diagnosis. Does not create jobs, files, receipts or allocations.
const fs=require('fs');
const path=require('path');
async function diagnose(runQuery,log=console.log) {
    const classification=require('./exposureClassificationReport');
    log('RBM policy loaded: '+(classification.MODES.RBM_ASSET_CLASSIFICATION.policyVersion||'OLD / unversioned'));
    const sample=classification.summarize([29,30,60,90,180].map(days_in_arrears=>({days_in_arrears,unpaid_principal:100,accrued_charges:0})),'RBM_ASSET_CLASSIFICATION');
    log('RBM boundary rates: '+JSON.stringify(sample.details.map(r=>({days:r.days,rate:r.rate}))));
    const database=await runQuery('SELECT DATABASE() AS database_name',[]);
    log('Configured database: '+database[0].database_name);
    const columns=await runQuery('SHOW COLUMNS FROM reports',[]);
    const hasError=columns.some(c=>c.Field==='error_message');
    log('Stored error messages supported: '+hasError);
    const recent=await runQuery("SELECT id,status,completed_time"+(hasError?',error_message':'')+" FROM reports WHERE report_type='RISK_RECOVERY_REPORT' ORDER BY id DESC LIMIT 1",[]);
    log('Latest recovery job: '+JSON.stringify(recent));
    const adapter={query(options,params,callback){
        const sql=typeof options==='string'?options:options.sql;
        const start=Date.now(),label=sql.slice(0,100).replace(/\s+/g,' ');
        log('Starting read: '+label);
        const heartbeat=setInterval(()=>log('Still waiting ('+Math.round((Date.now()-start)/1000)+' seconds): '+label),10000);
        heartbeat.unref();
        runQuery(options,params).then(rows=>{
            clearInterval(heartbeat);log('Read completed in '+(Date.now()-start)+' ms; rows: '+rows.length);callback(null,rows);
        },error=>{
            clearInterval(heartbeat);log('Failed read: '+label);callback(error);
        });
    }};
    const {generateRiskRecoveryReport}=require('./riskRecoveryReport');
    const html=await generateRiskRecoveryReport({recovery_status:'all'},1,{1:{}},adapter);
    log('Report data and rendering succeeded ('+Buffer.byteLength(html)+' bytes).');
    try {fs.accessSync(path.join(__dirname,'reports'),fs.constants.W_OK);log('Report output directory is writable.');}
    catch(error){throw new Error('Report output directory is missing or not writable: '+path.join(__dirname,'reports'));}
    log('If the website still fails, verify its Node process uses this directory and restart that process.');
}
if(require.main===module) {
    const {query}=require('./databaseHelpers');
    setTimeout(()=>{console.error('Diagnosis stopped after 3 minutes. Copy the last Starting read / Still waiting lines and the PM2 error log.');process.exit(1);},180000).unref();
    diagnose(query).then(()=>process.exit(0),error=>{
        console.error('Recovery diagnosis FAILED: '+(error.code?error.code+': ':'')+(error.sqlMessage||error.message));
        if(error.stack)console.error(error.stack.split('\n').slice(1,5).join('\n'));
        process.exit(1);
    });
}
module.exports={diagnose};
