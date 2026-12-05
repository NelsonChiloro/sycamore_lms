<?php
// Uses only the disposable charge_framework_test database and existing bootstrap.
require __DIR__.'/contract_payment_bootstrap.php';
$ci->Payement_schedules_model=$model=new Payement_schedules_model();
require APPPATH.'models/Account_model.php';
require APPPATH.'models/Transactions_model.php';
class CI_Controller extends CI_Model {}
require APPPATH.'controllers/Loan.php';
check($ci->db->database==='charge_framework_test','Unsafe test database');
$ci->db->query('CREATE TABLE IF NOT EXISTS account (account_id INT AUTO_INCREMENT PRIMARY KEY,account_number VARCHAR(200),balance DECIMAL(18,2)) ENGINE=InnoDB');
$ci->db->query('CREATE TABLE IF NOT EXISTS loan_products (loan_product_id INT PRIMARY KEY,processing_fees DECIMAL(18,2)) ENGINE=InnoDB');
foreach(array('disbursed'=>"VARCHAR(5) DEFAULT 'No'") as $field=>$type) {
    if (!$ci->db->field_exists($field,'loan')) check($ci->db->query('ALTER TABLE loan ADD '.$field.' '.$type)!==false,'Test loan schema');
}
class FeeTeller {public function get_teller_account1(){return (object)array('account'=>'FEE-TEST-TELLER');}}
class BrokenFeeTransfer extends Account_model {
    public function transfer_funds1($sender,$recipient,$amount,$ref,$date) {
        parent::transfer_funds1($sender,$recipient,$amount,$ref,$date);
        $this->db->query('INSERT INTO missing_fee_test_table VALUES (1)');
        return 'success';
    }
}
class BrokenFeeReceipt extends Transactions_model {
    public function insert($data) {
        parent::insert($data);
        $this->db->query('INSERT INTO missing_fee_test_table VALUES (1)');
    }
}
class BrokenFeeDeposit extends Account_model {
    public function cash_transaction($teller,$account,$amount,$mode,$ref,$date) {
        $id=parent::cash_transaction($teller,$account,$amount,$mode,$ref,$date);
        $this->db->query('INSERT INTO missing_fee_test_table VALUES (1)');
        return $id;
    }
}
$ci->Tellering_model=new FeeTeller();
$ci->Account_model=new Account_model();
$ci->Transactions_model=new Transactions_model();
$fee=(new ReflectionClass('Loan'))->newInstanceWithoutConstructor();
try {
    $ci->db->insert('loan_products',array('loan_product_id'=>990020,'processing_fees'=>6));
    $ci->db->insert('account',array('account_number'=>'FEE-TEST-TELLER','balance'=>100000));
    foreach(array(990020,990021,990022,990023,990025) as $id) {
        $ci->db->insert('loan',array('loan_id'=>$id,'loan_number'=>'FEE-TEST-'.$id,'loan_status'=>'APPROVED',
            'disbursed'=>'No','loan_product'=>990020,'loan_principal'=>1000000));
        $ci->db->insert('account',array('account_number'=>'FEE-TEST-'.$id,'balance'=>0));
    }
    check($fee->cash_transaction(990020,'2026-05-11')===true,'Fee post failed');
    money($ci->db->where('account_number','FEE-TEST-TELLER')->get('account')->row()->balance,100000,'Teller net balance');
    money($ci->db->where('account_number','FEE-TEST-990020')->get('account')->row()->balance,0,'Loan net balance');
    check($ci->db->where_in('transaction_id',array('PF.IN.990020','PF.OUT.990020'))->count_all_results('transaction')===4,'Four balancing fee ledger rows');
    money($ci->db->where('loan_id',990020)->get('transactions')->row()->amount,60000,'Six percent fee');
    $fee->cash_transaction(990020,'2026-05-11');
    check($ci->db->where('loan_id',990020)->count_all_results('transactions')===1,'Retry duplicated fee');
    check($ci->db->where_in('transaction_id',array('PF.IN.990020','PF.OUT.990020'))->count_all_results('transaction')===4,'Retry duplicated ledger');
    $ci->Account_model=new BrokenFeeTransfer();
    $failed=false;try{$fee->cash_transaction(990021);}catch(Throwable $e){$failed=true;}
    check($failed,'Transfer database failure was ignored');
    check(!$ci->db->where_in('transaction_id',array('PF.IN.990021','PF.OUT.990021'))->count_all_results('transaction'),'Partial fee ledger escaped rollback');
    money($ci->db->where('account_number','FEE-TEST-TELLER')->get('account')->row()->balance,100000,'Failed fee changed teller');
    $ci->Account_model=new Account_model();
    $ci->Transactions_model=new BrokenFeeReceipt();
    $failed=false;try{$fee->cash_transaction(990022);}catch(Throwable $e){$failed=true;}
    check($failed,'Fee record database failure was ignored');
    check(!$ci->db->where_in('transaction_id',array('PF.IN.990022','PF.OUT.990022'))->count_all_results('transaction'),'Fee record failure left ledger');
    check(!$ci->db->where('loan_id',990022)->count_all_results('transactions'),'Failed fee record remained');
    $ci->Transactions_model=new Transactions_model();
    $ci->Account_model=new BrokenFeeDeposit();
    $failed=false;try{$fee->cash_transaction(990025);}catch(Throwable $e){$failed=true;}
    check($failed,'Deposit database failure was ignored');
    check(!$ci->db->where_in('transaction_id',array('PF.IN.990025','PF.OUT.990025'))->count_all_results('transaction'),'Deposit failure left ledger');
    $ci->Account_model=new Account_model();
    $ci->db->insert('transaction',array('account_number'=>'FEE-TEST-990023','transaction_id'=>'OLD-PARTIAL-FEE','credit'=>60000,'transaction_type'=>'other','reversed'=>'NO'));
    $failed=false;try{$fee->cash_transaction(990023);}catch(Throwable $e){$failed=true;}
    check($failed,'Historical partial fee silently reposted');
    echo "PASS: numeric return compatibility, complete fee posting, retry safety, deposit/transfer/record failure rollback and historical-posting guard.\n";

    // Supplied loan 7622 schedule, cash dates and amounts; refs are synthetic.
    $id=990024;$account='FIXTURE-7622';
    $ci->db->insert('loan',array('loan_id'=>$id,'loan_number'=>$account,'loan_status'=>'ACTIVE',
        'loan_date'=>'2026-04-24','loan_principal'=>1000000,'loan_amount_total'=>1435759.38,'next_payment_id'=>1));
    $due=array('2026-05-31','2026-06-30','2026-07-31','2026-08-31','2026-09-30','2026-10-31');
    $principal=array(126376.56,140277.99,155708.56,172836.51,191848.52,212951.86);
    $interest=array(47916.67,42229.72,35917.21,28910.33,21132.68,12499.50);
    $admin=array(35000,30576.82,25667.09,20217.29,14168.01,7453.32);
    $cover=array(30000,26208.70,22000.36,17329.11,12144.01,6388.56);
    foreach($due as $index=>$date) {
        $ci->db->insert('payement_schedules',array('loan_id'=>$id,'payment_number'=>$index+1,'payment_schedule'=>$date,
            'amount'=>239293.23,'paid_amount'=>0,'principal'=>$principal[$index],'interest'=>$interest[$index],
            'ploan_cover'=>$cover[$index],'padmin_fee'=>$admin[$index],
            'status'=>'PARTIAL PAID','partial_paid'=>'YES','loan_balance'=>1000000));
    }
    $cash=array('2026-07-30'=>345694.73,'2026-08-17'=>360000,'2026-08-28'=>12184.96,'2026-09-29'=>239293.23,'2026-10-22'=>239293.23);
    foreach($cash as $date=>$amount) {
        $ref='ACTUAL-FIXTURE-'.$date;
        $ci->db->insert('transactions',array('loan_id'=>$id,'payment_number'=>1,'ref'=>$ref,'amount'=>$amount,
            'transaction_type'=>1,'payment_reference'=>'BANK-'.$date,'payment_type'=>'bank','date_stamp'=>$date.' 10:15:00'));
        // Stale/missing allocation amounts must not replace the receipt amount.
        if ($date!=='2026-08-28') $ci->db->insert('transactions',array('loan_id'=>$id,'payment_number'=>1,'ref'=>$ref,
            'amount'=>1,'transaction_type'=>3,'date_stamp'=>$date.' 10:15:00'));
    }
    $ci->db->insert('transaction',array('account_number'=>$account,'transaction_id'=>'INTERNAL-FEE-FIXTURE','credit'=>60000,'transaction_type'=>'other','reversed'=>'NO'));
    $ci->db->insert('transactions',array('loan_id'=>$id,'payment_number'=>0,'ref'=>'GF.FIXTURE','amount'=>60000,'transaction_type'=>1,'date_stamp'=>'2026-05-11'));
    $receipts=$ci->db->where('loan_id',$id)->where('transaction_type',1)->order_by('transaction_id')->get('transactions')->result_array();
    $account_ledger=$ci->db->where('account_number',$account)->get('transaction')->result_array();
    $first=$model->repair_loan_payment_state($id);
    check(!isset($first['error']),json_encode($first));
    money($first['applied'],1196466.15,'Five receipts counted once');
    money($first['total_schedule_amount']-$first['applied'],239293.23,'Correct contract balance');
    $after=$ci->db->where('loan_id',$id)->order_by('payment_number')->get('payement_schedules')->result();
    foreach($after as $row)if((float)$row->paid_amount===0.0)check($row->status==='NOT PAID' && $row->partial_paid==='NO','Zero-paid installment incorrectly partial');
    $again=$model->repair_loan_payment_state($id);money($again['applied'],$first['applied'],'Repeated rebuild changed payments');
    check($receipts===$ci->db->where('loan_id',$id)->where('transaction_type',1)->order_by('transaction_id')->get('transactions')->result_array(),'Receipt records changed');
    check($account_ledger===$ci->db->where('account_number',$account)->get('transaction')->result_array(),'Account ledger changed');
    $duplicate=$receipts[0];unset($duplicate['transaction_id']);$ci->db->insert('transactions',$duplicate);
    check(isset($model->repair_loan_payment_state($id)['error']),'Duplicate receipt accepted');
    echo "PASS: five receipts, 239293.23 remaining, internal-fee exclusion, zero-paid status, receipt/ledger preservation, duplicate guard and repeat rebuild.\n";
} finally {
    $ci->db->where('id','990024')->where('type','Loan edit')->delete('approval_edits');
    foreach(array('transactions','payement_schedules','loan') as $table) {
        $ci->db->where_in('loan_id',array(990020,990021,990022,990023,990024,990025,990026))->delete($table);
    }
    $ci->db->where('loan_product_id',990020)->delete('loan_products');
    $ci->db->where_in('account_number',array('FEE-TEST-TELLER','FEE-TEST-990020','FEE-TEST-990021','FEE-TEST-990022','FEE-TEST-990023','FEE-TEST-990025'))->delete('account');
    $ci->db->where_in('account_number',array('FEE-TEST-TELLER','FEE-TEST-990020','FEE-TEST-990021','FEE-TEST-990022','FEE-TEST-990023','FEE-TEST-990025','FIXTURE-7622'))->delete('transaction');
}
