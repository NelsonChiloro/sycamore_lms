<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** One-time removal. Customer receipts and account ledger entries are preserved. */
class Retire_late_charges_model extends CI_Model {
    public function run($apply=false,$archive_path=null) {
        $tables=array('loan_charge_policy','loan_charge_state','loan_payment_components','loan_penalty_reconstructions','loan_history_date_repairs');
        $archive=null;$summary=array('applied'=>$apply,'loans'=>array(),'removed_tables'=>array());
        if($apply) {
            $directory=realpath(dirname((string)$archive_path));$root=realpath(APPPATH.'..');
            if(!$directory || strncasecmp($directory.DIRECTORY_SEPARATOR,$root.DIRECTORY_SEPARATOR,strlen($root)+1)===0)
                throw new RuntimeException('Choose an existing private archive directory outside the web application.');
            $archive=fopen($directory.DIRECTORY_SEPARATOR.basename($archive_path),'x');
            if(!$archive)throw new RuntimeException('A new private archive file is required.');
        }
        $write=function($record)use($archive){
            if(!$archive)return;$json=json_encode($record,JSON_THROW_ON_ERROR)."\n";
            if(fwrite($archive,$json)!==strlen($json) || !fflush($archive))throw new RuntimeException('Archive could not be saved; no removal is permitted.');
        };
        $this->load->model('Payement_schedules_model');
        $this->db->trans_begin();
        try {
            $write(array('kind'=>'header','database'=>$this->db->database,'created_at'=>date('c')));
            $ids=array();
            foreach($tables as $table)if($this->db->table_exists($table)) {
                $schema=$this->db->query('SHOW CREATE TABLE '.$table)->row_array();
                $write(array('kind'=>'retired_table_schema','table'=>$table,'schema'=>$schema));
                for($offset=0;;$offset+=500) {
                    $records=$this->db->limit(500,$offset)->get($table)->result_array();
                    if(!$records)break;
                    $write(array('kind'=>'retired_table_rows','table'=>$table,'rows'=>$records));
                    if(in_array($table,array('loan_charge_state','loan_payment_components'),true))foreach($records as $r)$ids[(int)$r['loan_id']]=true;
                }
                $summary['removed_tables'][]=$table;
            }
            foreach($this->db->select('loan_id')->where('total_late_charge !=',0)->get('payement_schedules')->result() as $r)$ids[(int)$r->loan_id]=true;
            foreach($this->db->select('loan_id')->where('description','charge_policy_v1')->where_in('transaction_type',array(2,3))->get('transactions')->result() as $r)$ids[(int)$r->loan_id]=true;
            foreach(array_keys($ids) as $id) {
                $loan=$this->db->query('SELECT * FROM loan WHERE loan_id=? FOR UPDATE',array($id))->row_array();
                if(!$loan)throw new RuntimeException('Orphaned framework loan '.$id.' requires review.');
                $write(array('kind'=>'loan_before_removal','loan'=>$loan,
                    'schedules'=>$this->db->where('loan_id',$id)->get('payement_schedules')->result_array(),
                    'transactions'=>$this->db->where('loan_id',$id)->get('transactions')->result_array()));
                // Only allocations created by this framework become contract cash.
                // Receipt rows (type 1) and account ledger credits are never changed.
                $this->db->where('loan_id',$id)->where('description','charge_policy_v1')->where('transaction_type',2)
                    ->update('transactions',array('transaction_type'=>3,'description'=>'Contract repayment: retired late-charge allocation'));
                $schedules=$this->db->where('loan_id',$id)->get('payement_schedules')->result();
                if(!$schedules)throw new RuntimeException('Loan '.$id.' has no schedules; review before removal.');
                if($schedules) {
                    $result=$this->Payement_schedules_model->repair_loan_payment_state($id);
                    if(isset($result['error']))throw new RuntimeException('Loan '.$id.': '.$result['error']);
                    $summary['loans'][]=$result;
                }
                $this->db->where('loan_id',$id)->where('description','charge_policy_v1')->where('transaction_type',3)
                    ->update('transactions',array('description'=>'Contract repayment: retired framework'));
            }
            $this->db->where('total_late_charge !=',0)->update('payement_schedules',array('total_late_charge'=>0));
            if(!$this->db->trans_status())throw new RuntimeException('Removal failed; all balance changes rolled back.');
            $write(array('kind'=>'reconciliation_complete','summary'=>$summary));
            if($apply)$this->db->trans_commit();else $this->db->trans_rollback();
        }catch(Throwable $e){$this->db->trans_rollback();if($archive)fclose($archive);throw $e;}
        if($archive)fclose($archive);
        // MySQL DDL commits implicitly: run only after every reconciliation succeeds.
        if($apply)foreach($summary['removed_tables'] as $table)
            if(!$this->db->query('DROP TABLE IF EXISTS '.$table))throw new RuntimeException('Balances reconciled, but could not remove '.$table.'. Retry removal with a new archive.');
        unset($this->db->data_cache['table_names']);
        return $summary;
    }
}
