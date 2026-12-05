<?php
require __DIR__.'/contract_payment_bootstrap.php';
require APPPATH.'models/Retire_late_charges_model.php';
$ci->Payement_schedules_model=$model=new Payement_schedules_model();
$archive=sys_get_temp_dir().'/sycamore-retirement-test-'.uniqid().'.jsonl';
$id=990230;
try {
    // Test the actual old schema, but only on the guarded fixture database.
    foreach(array('20261022_late_charge_framework.sql','20261022_historical_penalties.sql','20261022_bulk_history_dates.sql','20261123_writeoff_assets.sql','20261127_writeoff_breakdown.sql') as $file){
        $sql=preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/../database/'.$file));
        foreach(explode(';',$sql) as $statement)if(trim($statement))check($ci->db->query($statement)!==false,'Fixture migration');
    }
    $ci->db->insert('loan',array('loan_id'=>$id,'loan_number'=>'RETIRE-TEST','loan_status'=>'ACTIVE','loan_principal'=>200,'loan_amount_total'=>240,'next_payment_id'=>1));
    for($n=1;$n<=2;$n++)$ci->db->insert('payement_schedules',array('loan_id'=>$id,'payment_number'=>$n,'payment_schedule'=>'2026-01-0'.$n,
        'amount'=>120,'principal'=>100,'interest'=>10,'padmin_fee'=>5,'ploan_cover'=>5,'paid_amount'=>$n===1?80:0,'total_late_charge'=>500,'status'=>'NOT PAID','partial_paid'=>'NO'));
    foreach(array(array(1,100),array(3,80),array(2,20)) as $r)$ci->db->insert('transactions',array('loan_id'=>$id,'payment_number'=>1,
        'ref'=>'RETIRE-CASH','amount'=>$r[1],'transaction_type'=>$r[0],'description'=>'charge_policy_v1','date_stamp'=>'2026-01-10 10:00:00'));
    $ci->db->insert('transactions',array('loan_id'=>$id,'payment_number'=>0,'ref'=>'INTERNAL-FEE','amount'=>60,'transaction_type'=>1,'date_stamp'=>'2026-01-10 10:00:00'));
    $ci->db->insert('loan_charge_state',array('loan_id'=>$id,'payment_number'=>1,'accrued_through'=>'2026-11-01'));
    $retire=new Retire_late_charges_model();$preview=$retire->run();
    money($ci->db->where('loan_id',$id)->where('payment_number',1)->get('payement_schedules')->row()->paid_amount,80,'Preview changed schedule');
    check($ci->db->table_exists('loan_charge_state'),'Preview dropped a table');
    $done=$retire->run(true,$archive);check(is_file($archive) && filesize($archive)>100,'Private archive missing');
    check(!$ci->db->table_exists('loan_charge_state') && !$ci->db->table_exists('loan_payment_components'),'Framework tables still active');
    $rows=$ci->db->where('loan_id',$id)->order_by('payment_number')->get('payement_schedules')->result();
    money($rows[0]->paid_amount,100,'Penalty cash not restored / receipt double-counted');money($rows[1]->paid_amount,0,'Internal fee counted');
    money($rows[0]->total_late_charge,0,'Penalty not removed');
    $result=$model->pay_loan_with_late_charges($id,1,140,'2026-01-11 10:00:00','NEW-CASH');check($result['success'],json_encode($result));
    check($model->is_loan_fully_paid($id),'Exact sequential contract payment did not close');
    $over=$model->pay_loan_with_late_charges($id,1,1,'2026-01-11','TOO-MUCH');check($over['success'],'Overpayment rejected');money($over['remaining_amount'],1,'Excess credit missing');
    $model->get_all_by_id($id);check(!$ci->db->table_exists('loan_charge_state'),'Read recreated module tables');
    $repeat=$retire->run();check(count($repeat['removed_tables'])===0,'Removal not repeatable');
    // Snapshot should remain after recovery and status transitions.
    $migration=preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/../database/20261123_writeoff_assets.sql'));
    check($ci->db->query(trim($migration))!==false,'Write-off schema');
    $ci->db->where('loan_id',$id)->update('loan',array('loan_status'=>'ACTIVE'));
    $ci->db->where('loan_id',$id)->update('payement_schedules',array('paid_amount'=>0));
    (new Loan_model())->update($id,array('loan_status'=>'WRITTEN_OFF'));
    money($ci->db->where('loan_id',$id)->get('loan_writeoff_assets')->row()->amount_written_off,240,'Write-off snapshot');
    $parts=$ci->db->where('loan_id',$id)->get('loan_writeoff_breakdown')->row();money($parts->principal_written_off,200,'Principal write-off snapshot');money($parts->interest_written_off,20,'Interest write-off snapshot');money($parts->other_charges_written_off,20,'Charges write-off snapshot');
    check($model->pay_loan_with_late_charges($id,1,100,'2026-01-12','RECOVERY')['success'],'Written-off loan rejected recovery');
    check($ci->db->where('loan_id',$id)->get('loan')->row()->loan_status==='WRITTEN_OFF','Recovery lost write-off history');
    echo "PASS: preview rollback, private backup, table removal, penalty cash restoration, fee exclusion, exact repayments without module tables, read safety and write-off snapshot/recovery.\n";
} finally {
    if($ci->db->table_exists('loan_writeoff_breakdown'))$ci->db->where('loan_id',$id)->delete('loan_writeoff_breakdown');
    foreach(array('loan_writeoff_assets','transactions','payement_schedules','loan') as $table)if($ci->db->table_exists($table))$ci->db->where('loan_id',$id)->delete($table);
    if(is_file($archive))unlink($archive);
}
