<?php
define('BASEPATH',__DIR__.'/../system/');
class CI_Model {public $db;public function __construct(){}}
require __DIR__.'/../application/models/Payement_schedules_model.php';
class LegacyDb {
 public $deposit=6689;public $count=1;public $amount=127339;
 function query($sql,$args){return new class($this,strpos($sql,'SELECT 1 FROM')===0){private $db;private $adjust;function __construct($db,$adjust){$this->db=$db;$this->adjust=$adjust;}function row(){return null;}function result(){return array((object)array('ref'=>'TR-S226920251114','receipt_count'=>0,'amount'=>$this->db->amount,'date_stamp'=>'2025-10-31'));}};}
 function where(...$args){return $this;} function get($table){return new class($this,$table){private $db;private $table;function __construct($db,$table){$this->db=$db;$this->table=$table;}function row(){return (object)array('loan_number'=>'SCL202509154223');}function result(){return array_fill(0,$this->db->count,(object)array('credit'=>$this->db->deposit,'system_time'=>'2025-10-31 15:21:00'));}};}
}
$m=new Payement_schedules_model();$m->db=new LegacyDb();
if($m->valid_contract_receipts(3600)[0]->amount!==6689.0)throw new Exception('Cumulative cash overstated');
foreach(array(0,2) as $count){$m->db->count=$count;try{$m->valid_contract_receipts(3600);throw new Exception('Unsafe deposit accepted');}catch(RuntimeException $e){}}
$m->db->count=1;$m->db->deposit=150000;try{$m->valid_contract_receipts(3600);throw new Exception('Excess deposit accepted');}catch(RuntimeException $e){}
echo "PASS cumulative allocation uses actual deposit; missing, duplicate and excessive deposits blocked\n";
