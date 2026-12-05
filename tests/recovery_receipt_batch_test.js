'use strict';
const assert=require('assert');
const {readReceiptBatch,aggregateReceipts,receiptQuery}=require('../bulk_report/writeoffRecoveries');
(async()=>{
 const ids=Array.from({length:308},(_,i)=>i+1),raw=[],ledger=[];
 for(const id of ids)for(let n=1;n<=20;n++){
  const ref=`LOAN-${id}-PAY-${n}`,base={loan_id:id,loan_number:`ACCOUNT-${id}`,ref,amount:100.01,paid_at:'2026-11-01 10:00:00',payment_number:n,payment_method:'cash',captured_by:'Teller'};
  raw.push({...base,transaction_type:1},{...base,transaction_type:3});
  ledger.push({transaction_id:ref,account_number:base.loan_number,credit:100.01,transaction_type:'deposit',reversed:'No'});
 }
 let reads=0;
 const db={query(options,params,callback){reads++;const sql=options.sql;assert.ok(!/EXISTS|GROUP BY|SELECT SUM/i.test(sql),'Correlated receipt query returned');
  if(sql.includes('FROM transactions t')){callback(null,raw);return;}
  assert.ok(params.length<=1000);const refs=new Set(params);callback(null,ledger.filter(r=>refs.has(r.transaction_id)));
 }};
 const start=Date.now(),receipts=await readReceiptBatch(db,ids,true);
 assert.equal(receipts.length,6160);assert.equal(reads,8);assert.equal(receipts.reduce((s,r)=>s+Math.round(r.amount*100),0),6160*10001);
 const ref=raw[0].ref;
 assert.equal(aggregateReceipts(raw.slice(0,2),[{...ledger[0],reversed:'Yes'}]).length,0);
 assert.equal(aggregateReceipts([{...raw[1],amount:60}], [{...ledger[0],transaction_type:'other',credit:60}]).length,0);
 const dup=aggregateReceipts([raw[0],raw[0],raw[1]],ledger.slice(0,1));assert.equal(dup[0].receipt_count,2);
 const fallback=aggregateReceipts([raw[1]],ledger.slice(0,1));assert.equal(fallback[0].legacy_credit,100.01);assert.equal(fallback[0].receipt_count,0);
 assert.ok(!/EXISTS/.test(receiptQuery(ids).sql));
 console.log(`PASS: 308 loans / 6,160 receipts / 12,320 receipt-allocation rows reconciled in ${reads} batched reads (${Date.now()-start} ms); reversals, duplicate detection and internal fee exclusions preserved.`);
})().catch(e=>{console.error(e);process.exitCode=1});
