'use strict';
const assert=require('assert');const {diagnose}=require('../bulk_report/diagnoseRiskRecovery');
(async()=>{
 let calls=[],logs=[];
 const read=async(sql)=>{const text=typeof sql==='string'?sql:sql.sql;calls.push(text);assert.ok(/^(SELECT|SHOW) /.test(text),'Diagnostic attempted a write');if(text.startsWith('SELECT DATABASE'))return [{database_name:'isolated_fixture'}];if(text==='SHOW COLUMNS FROM reports')return [{Field:'error_message'}];if(text.startsWith('SELECT id,status'))return [{id:5,status:'failed',error_message:'Original failure'}];return [];};
 await diagnose(read,v=>logs.push(v));assert.ok(logs.some(l=>l.includes('Original failure')));assert.ok(logs.some(l=>l.includes('rendering succeeded')));
 const error=Object.assign(new Error('Unknown column fixture_column'),{code:'ER_BAD_FIELD_ERROR'});logs=[];
 await assert.rejects(diagnose(async(sql,p)=>{if(typeof sql==='object'&&sql.sql.startsWith('SELECT l.loan_id'))throw error;return read(sql,p);},v=>logs.push(v)),e=>e===error);
 assert.ok(logs.some(l=>l.startsWith('Failed read:')));
 console.log('PASS: recovery diagnostic is read-only, reports stored errors, renders the actual generator and preserves the original database failure.');
})().catch(e=>{console.error(e);process.exitCode=1});
