<?php
require __DIR__.'/contract_payment_bootstrap.php';
$model=new Payement_schedules_model();
$ids=array(990241,990242,990243,990244);
try {
 foreach(array('ACTIVE','CLOSED','WRITTEN_OFF','APPROVED') as $i=>$status)$ci->db->insert('loan',array('loan_id'=>$ids[$i],'loan_number'=>'ISOLATION-'.$ids[$i],'loan_status'=>$status,'loan_principal'=>100,'loan_amount_total'=>100));
 $ci->db->insert('payement_schedules',array('loan_id'=>$ids[0],'payment_number'=>1,'payment_schedule'=>'2026-01-01','amount'=>100,'principal'=>100,'paid_amount'=>0,'interest'=>0,'padmin_fee'=>0,'ploan_cover'=>0,'status'=>'NOT PAID'));
 $ci->db->insert('transactions',array('loan_id'=>$ids[0],'payment_number'=>1,'ref'=>'ISOLATION-CASH','amount'=>40,'transaction_type'=>1,'date_stamp'=>'2026-01-01 10:00:00'));
 $before=$ci->db->select('loan_id,loan_status')->order_by('loan_id')->get('loan')->result_array();
 $result=$model->repair_loan_payment_state($ids[0]);check(!isset($result['error']),json_encode($result));
 $after=$ci->db->select('loan_id,loan_status')->order_by('loan_id')->get('loan')->result_array();
 check($before===$after,'Rebuilding one partially paid loan changed another loan status.');
 // Fully repaid target must close without altering other records.
 $ci->db->where('ref','ISOLATION-CASH')->update('transactions',array('amount'=>100));
 $result=$model->repair_loan_payment_state($ids[0]);check(!isset($result['error']),json_encode($result));
 $expected=$before;foreach($expected as &$row)if((int)$row['loan_id']===$ids[0])$row['loan_status']='CLOSED';unset($row);
 $after=$ci->db->select('loan_id,loan_status')->order_by('loan_id')->get('loan')->result_array();check($after===$expected,'Closure changed unrelated loan statuses.');
 echo "PASS: repair and closure update only the selected loan; every unrelated status is preserved.\n";
}finally{
 // Restore unrelated fixture statuses even when exercising the old defective code.
 if(isset($before))foreach($before as $row)$ci->db->where('loan_id',$row['loan_id'])->update('loan',array('loan_status'=>$row['loan_status']));
 $ci->db->where_in('loan_id',$ids)->delete('transactions');$ci->db->where_in('loan_id',$ids)->delete('payement_schedules');$ci->db->where_in('loan_id',$ids)->delete('loan');
}
