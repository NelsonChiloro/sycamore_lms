'use strict';
// Only isolated fixture tables on the dedicated test database are modified.
const assert=require('assert');
const mysql=require('../bulk_report/node_modules/mysql2/promise');
const fs=require('fs');
const {normalizeFilters,buildQuery,summarize}=require('../bulk_report/exposureClassificationReport');
(async()=>{
 const db=await mysql.createConnection({host:'127.0.0.1',port:3407,user:'root',password:'',database:'charge_framework_test'});
 const tables=['loan','loan_products','branches','employees','individual_customers','groups','payement_schedules','menuitems','access'];
 const rewrite=sql=>tables.reduce((s,t)=>s.replace(new RegExp('\\b'+t+'\\b','g'),'classification_test_'+t),sql);
 const query=(sql,params=[])=>db.query(rewrite(sql),params);
 try {
  assert.equal((await db.query('SELECT DATABASE() AS db'))[0][0].db,'charge_framework_test');
  await query('CREATE TABLE loan (loan_id INT PRIMARY KEY,loan_number VARCHAR(50),loan_product INT,loan_added_by INT,loan_status VARCHAR(20),branch VARCHAR(50),loan_customer INT,customer_type VARCHAR(20),disbursed VARCHAR(5))');
  await query('CREATE TABLE loan_products (loan_product_id INT PRIMARY KEY,product_name VARCHAR(50))');
  await query('CREATE TABLE branches (id INT PRIMARY KEY,Code VARCHAR(50),BranchCode INT,BranchName VARCHAR(50))');
  await query('CREATE TABLE employees (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50),Supervisor INT)');
  await query('CREATE TABLE individual_customers (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50))');
  await query('CREATE TABLE `groups` (group_id INT PRIMARY KEY,group_name VARCHAR(50))');
  await query('CREATE TABLE payement_schedules (loan_id INT,payment_schedule DATE,amount DECIMAL(18,2),principal DECIMAL(18,2),paid_amount DECIMAL(18,2))');
  await query("INSERT INTO branches VALUES (8,'MZ',3,'Mzuzu'),(3,'BT',0,'Blantyre')");
  await query("INSERT INTO loan_products VALUES (36,'Test product')");
  await query("INSERT INTO employees VALUES (10,'Officer','Test',20),(20,'Supervisor','Test',NULL)");
  await query("INSERT INTO individual_customers VALUES (1,'Customer','Test')");
  for(let id=1;id<=5;id++) await query('INSERT INTO loan VALUES (?,?,36,10,?,?,1,?,?)',[id,'TEST'+id,id===4?'CLOSED':'ACTIVE',id===2?'MZ':'8','individual',id===5?'No':'Yes']);
  await query("INSERT INTO payement_schedules VALUES (1,'2026-08-20',120,100,60),(1,'2026-11-25',120,100,0),(1,'2026-12-25',120,100,0),(2,'2026-11-25',120,100,0),(3,'2026-01-01',120,100,120),(4,'2026-01-01',120,100,0),(5,'2026-01-01',120,100,0)");
  const filters=normalizeFilters({mode:'RBM_ASSET_CLASSIFICATION',branch:8,product:36,supervisor:20});
  const statement=buildQuery(filters,'2026-11-18',[10]);
  const [rows]=await query(statement.sql,statement.params);
  assert.equal(rows.length,3);const overdue=rows.find(r=>r.loan_id===1);
  assert.equal(Number(overdue.unpaid_principal),260);assert.equal(Number(overdue.accrued_charges),20);assert.equal(overdue.days_in_arrears,90);
  assert.ok(rows.every(r=>r.branch_name==='Mzuzu'));
  const rbm=summarize(rows,'RBM_ASSET_CLASSIFICATION'),ifrs=summarize(rows,'IFRS9_STAGE3_CLASSIFICATION');
  assert.equal(rbm.denominator,360);assert.equal(rbm.numerator,360);assert.equal(rbm.provision,195);
  assert.equal(ifrs.denominator,400);assert.equal(ifrs.numerator,280);assert.equal(ifrs.ratio,70);assert.equal(ifrs.provision,140);
  const empty=buildQuery(filters,'2026-11-18',[]);assert.equal((await query(empty.sql,empty.params))[0].length,0);
  await query('CREATE TABLE menuitems (id INT AUTO_INCREMENT PRIMARY KEY,mid INT,label VARCHAR(200),method VARCHAR(200),fa_icon VARCHAR(50),sortt INT,inside VARCHAR(5))');
  await query('CREATE TABLE access (id INT AUTO_INCREMENT PRIMARY KEY,roleid INT,controllerid INT,added_by INT)');
  await query("INSERT INTO menuitems VALUES (155,40,'Original','reports/rbm_classification_report',NULL,10,'No')");
  await query('INSERT INTO access (roleid,controllerid,added_by) VALUES (1,155,1),(2,155,1)');
  const migration=fs.readFileSync(require.resolve('../database/20261118_classification_report_menus.sql'),'utf8');
  for(let run=0;run<2;run++) for(const sql of migration.split(';')) if(sql.trim()) await query(sql);
  assert.equal((await query('SELECT * FROM menuitems'))[0].length,3);
  assert.equal((await query('SELECT * FROM access'))[0].length,6);
  assert.equal((await query('SELECT label,sortt FROM menuitems WHERE id=155'))[0][0].label,'Original');
  console.log('PASS: MySQL exposure/arrears queries, legacy branch identifiers, supervisor filters, future-month charge exclusion, portfolio ratios and idempotent menu permissions.');
 } finally {
  for(const table of tables) await db.query('DROP TABLE IF EXISTS classification_test_'+table);
  await db.end();
 }
})().catch(error=>{console.error(error);process.exitCode=1;});
