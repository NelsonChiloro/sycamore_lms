<?php
require __DIR__.'/contract_payment_bootstrap.php';
$model=new Loan_model();
$ci->db->query('ALTER TABLE loan MODIFY loan_id INT NOT NULL AUTO_INCREMENT');
foreach(array('funds_source'=>'INT','batch'=>'VARCHAR(100)','from_group'=>'VARCHAR(10)','group_id'=>'INT') as $col=>$type)if(!$ci->db->field_exists($col,'loan'))check($ci->db->query('ALTER TABLE loan ADD '.$col.' '.$type.' NULL')!==false,'Creation fixture column');
$ci->db->query('CREATE TABLE IF NOT EXISTS account (account_id INT AUTO_INCREMENT PRIMARY KEY,account_number VARCHAR(200),balance DECIMAL(18,2)) ENGINE=InnoDB');
foreach(array('client_id'=>'INT','account_type'=>'INT','account_type_product'=>'INT','added_by'=>'INT') as $col=>$type)if(!$ci->db->field_exists($col,'account'))check($ci->db->query('ALTER TABLE account ADD '.$col.' '.$type.' NULL')!==false,'Account fixture column');
$GLOBALS['loan_product_fixture']=(object)array('loan_product_id'=>990099,'product_name'=>'Zitsamba 2 weeks','product_code'=>'Z2W','frequency'=>'Bi weekly','method'=>'Straight line','interest'=>0,'admin_fees'=>0,'loan_cover'=>0,'processing_fees'=>32);
$id=null;$account=null;
try {
 $id=$model->add_amortization_biweekly(300000,396000,990099,8,'2026-07-22',1,'individual','','',1,7);
 check((int)$id>0,'Loan creation failed');$loan=$ci->db->where('loan_id',$id)->get('loan')->row();$account=$loan->loan_number;
 money($loan->loan_amount_total,396000,'Exact new loan total');money($loan->loan_amount_term,49500,'Installment');money($loan->admin_fees_amount,0,'Zero admin');
 $rows=$ci->db->where('loan_id',$id)->order_by('payment_number')->get('payement_schedules')->result();check(count($rows)===8,'Eight installments required');
 foreach($rows as $row){money($row->principal,37500,'Original principal portion');money($row->padmin_fee,0,'No admin');money(Payement_schedules_model::financed_fee_for_schedule($row),12000,'Exactly 32 percent processing fee portion');money($row->amount,49500,'No additional periodic fee');}
 $method=new ReflectionMethod($model,'processing_inclusive_schedule_amount');money($method->invoke($model,300000,400873.85,$model->repayment_schedule_product($GLOBALS['loan_product_fixture'])),396000,'Ignore already inflated input');
 money($method->invoke($model,300000,375000,(object)array('product_name'=>'Other','processing_fees'=>25)),375000,'Other products retain their existing calculation');
 echo "PASS: new Z2W loan has exactly 96,000 processing fee, 396,000 contract and eight 49,500 installments; existing-input inflation is not compounded.\n";
} finally {
 if($id){$ci->db->where('loan_id',$id)->delete('payement_schedules');$ci->db->where('loan_id',$id)->delete('loan');}
 if($account)$ci->db->where('account_number',$account)->delete('account');unset($GLOBALS['loan_product_fixture']);
}
