<?php
require __DIR__.'/contract_payment_bootstrap.php';
$model=new Loan_model();$ci->Payement_schedules_model=$payment=new Payement_schedules_model();
$ids=array(990271,990272);
foreach(array('product_name'=>'VARCHAR(100)','product_code'=>'VARCHAR(30)','frequency'=>'VARCHAR(20)','method'=>'VARCHAR(30)','interest'=>'DECIMAL(12,2)','admin_fees'=>'DECIMAL(12,2)','loan_cover'=>'DECIMAL(12,2)','schedule_plan'=>'VARCHAR(30)') as $col=>$type)
 if(!$ci->db->field_exists($col,'loan_products'))check($ci->db->query('ALTER TABLE loan_products ADD '.$col.' '.$type)!==false,'Fixture product columns');
if(!$ci->db->field_exists('branch','loan'))$ci->db->query('ALTER TABLE loan ADD branch INT NULL');
try {
 $product=(object)array('loan_product_id'=>990099,'product_name'=>'Zitsamba 2 weeks','product_code'=>'Z2W','frequency'=>'Bi weekly','method'=>'Straight line','interest'=>0,'admin_fees'=>0,'loan_cover'=>0,'processing_fees'=>32,'schedule_plan'=>'no cutoff');
 $GLOBALS['loan_product_fixture']=$product;
 $ci->db->insert('loan_products',(array)$product);
 $ci->db->insert('loan',array('loan_id'=>$ids[0],'loan_number'=>'PRODUCT-Z2W','loan_status'=>'ACTIVE','loan_product'=>990099,'loan_principal'=>300000,'loan_amount_total'=>400000,'next_payment_id'=>2));
 for($n=1;$n<=8;$n++)$ci->db->insert('payement_schedules',array('loan_id'=>$ids[0],'payment_number'=>$n,'payment_schedule'=>'2026-08-01','amount'=>50000,'principal'=>37500,'interest'=>0,'padmin_fee'=>12500,'ploan_cover'=>0,'paid_amount'=>$n===1?50000:0,'status'=>$n===1?'PAID':'NOT PAID','partial_paid'=>'NO','paid_date'=>$n===1?'2026-08-02':null));
 $ci->db->insert('transactions',array('loan_id'=>$ids[0],'payment_number'=>1,'transaction_type'=>1,'amount'=>50000,'ref'=>'PRODUCT-PRIOR','date_stamp'=>'2026-08-02'));
 $model->add_loan_edit($ids[0],300000,8,990099,'2026-07-22',1,'individual','','',1,'Bi weekly');
 $result=$payment->repair_loan_payment_state($ids[0]);check(!isset($result['error']),json_encode($result));
 $r=$ci->db->select_sum('principal')->select_sum('padmin_fee')->select_sum('paid_amount')->select_sum('amount')->where('loan_id',$ids[0])->get('payement_schedules')->row();
 money($r->principal,300000,'Z2W original principal');money($r->padmin_fee,0,'Z2W admin must be zero');money($r->amount,396000,'Z2W configured financing charges retained');money($r->paid_amount,50000,'Restructure preserves real cash');
 foreach($ci->db->where('loan_id',$ids[0])->get('payement_schedules')->result() as $term){money($term->amount,49500,'Exact installment');money(Payement_schedules_model::financed_fee_for_schedule($term),12000,'Exactly 32 percent spread over eight installments');}
 $rows=$ci->db->where('loan_id',$ids[0])->get('payement_schedules')->result();$fees=0;foreach($rows as $row)$fees+=Payement_schedules_model::financed_fee_for_schedule($row);money($fees,96000,'Financed fees remain separately visible');
 $result=$payment->pay_loan_with_late_charges($ids[0],2,350000,'2026-09-01','PRODUCT-OVER');check($result['success'],json_encode($result));money($result['remaining_amount'],4000,'Excess retained');money($result['amount_allocated'],346000,'Only remaining balance applied');
 check(!$payment->pay_loan_with_late_charges($ids[0],2,300000,'2026-09-01','PRODUCT-OVER')['success'],'Duplicate payment accepted');
 $ci->db->insert('transactions',array('loan_id'=>$ids[0],'payment_number'=>2,'transaction_type'=>1,'amount'=>350000,'ref'=>'PRODUCT-OVER','date_stamp'=>'2026-09-01'));
 $result=$payment->repair_loan_payment_state($ids[0]);money($result['unapplied'],4000,'Rebuild preserves unapplied credit');money($result['total_txn_paid'],400000,'Full receipts counted once');
 $model->add_loan_rerun(300000,8,990099,'2026-07-22',1,'individual','PRODUCT-Z2W',$ids[0]);
 $result=$payment->repair_loan_payment_state($ids[0]);money($result['unapplied'],4000,'Z2W rerun credit preserved');
 money($ci->db->select_sum('padmin_fee')->where('loan_id',$ids[0])->get('payement_schedules')->row()->padmin_fee,0,'Z2W rerun admin');
 money($ci->db->where('loan_id',$ids[0])->get('loan')->row()->admin_fees_amount,0,'Z2W stored admin amount');
 money($model->repayment_schedule_product((object)array('product_name'=>'Zitsamba 2 weeks','interest'=>12,'processing_fees'=>32))->interest,12,'Configured interest is not waived');
 $ci->db->where('loan_product_id',990099)->update('loan_products',array('product_name'=>'Masamba (No Processing fee)','product_code'=>'MAS-NO','frequency'=>'Monthly','method'=>'Reducing Balance','interest'=>4.5,'admin_fees'=>3.5,'loan_cover'=>3,'processing_fees'=>0));
 $ci->db->insert('loan',array('loan_id'=>$ids[1],'loan_number'=>'PRODUCT-MASAMBA','loan_status'=>'ACTIVE','loan_product'=>990099,'loan_principal'=>10000000,'loan_amount_total'=>12000000));
 $model->add_loan_edit($ids[1],10000000,12,990099,'2026-11-25',1,'individual','','',1,'Monthly');
 $model->add_loan_rerun(10000000,12,990099,'2026-11-25',1,'individual','PRODUCT-MASAMBA',$ids[1]);
 $dates=$ci->db->where('loan_id',$ids[1])->order_by('payment_number')->get('payement_schedules')->result();check(count($dates)===12,'Monthly schedule missing');
 foreach($dates as $i=>$row){$raw=(new DateTime('2026-11-25'))->modify('+'.($i+1).' months')->format('Y-m-d');check($row->payment_schedule===loan_repayment_business_date($raw,'Masamba'),'Masamba wrong date '.$row->payment_schedule);}
 echo "PASS: actual Z2W restructure removes admin charges and preserves receipts; Masamba anchors each month to 25; excess payment, duplicate protection and repeat rebuild reconcile.\n";
} finally {
 foreach(array('transactions','payement_schedules','loan') as $table)$ci->db->where_in('loan_id',$ids)->delete($table);
 $ci->db->where('loan_product_id',990099)->delete('loan_products');unset($GLOBALS['loan_product_fixture']);
}
