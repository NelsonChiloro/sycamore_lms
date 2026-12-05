<?php
// Dedicated disposable database only. Never point this at an application DB.
error_reporting(E_ALL & ~E_DEPRECATED);
define('BASEPATH',__DIR__.'/../system/');
define('APPPATH',__DIR__.'/../application/');
define('ENVIRONMENT','development');
function is_php($v){return version_compare(PHP_VERSION,$v,'>=');}
function log_message($level,$message){}
function show_error($message){throw new RuntimeException($message);}
require BASEPATH.'database/DB.php';
require BASEPATH.'core/Model.php';

require APPPATH.'models/Payement_schedules_model.php';
require APPPATH.'models/Loan_model.php';
function check_exist_in_table($table,$field,$value) {
    if(isset($GLOBALS['loan_product_fixture']))return $GLOBALS['loan_product_fixture'];
    if($table!=='loan_products' || (int)$value!==990099)throw new RuntimeException('Unexpected product fixture');
    return (object)array('interest'=>0,'processing_fees'=>25,'admin_fees'=>0,'loan_cover'=>0,'frequency'=>'Weekly','product_name'=>'Zitsamba','product_code'=>'ZtSBT');
}
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function money($a,$b,$message){check(abs($a-$b)<.01,$message.': '.$a.' vs '.$b);}
class TestLoad { public function model($name){} }
class TestSession {public $role=1;public function userdata($key){return $key==='RoleName'?$this->role:1;}}
$ci=new stdClass();
function &get_instance(){global $ci;return $ci;}
$ci->load=new TestLoad(); $ci->session=new TestSession();
$ci->db=DB(array('hostname'=>'127.0.0.1','port'=>(int)(getenv('CHARGE_TEST_PORT')?:3407),
    'username'=>'root','password'=>'','database'=>'charge_framework_test','dbdriver'=>'mysqli',
    'dbprefix'=>'','pconnect'=>false,'db_debug'=>false,'char_set'=>'utf8mb4','dbcollat'=>'utf8mb4_unicode_ci'),true);
check($ci->db->database==='charge_framework_test','Unsafe test DB');
$ddl=array(
    'CREATE TABLE IF NOT EXISTS loan (loan_id INT PRIMARY KEY,loan_status VARCHAR(20),loan_principal DECIMAL(18,2),loan_amount_total DECIMAL(18,2),next_payment_id INT)',
    'CREATE TABLE IF NOT EXISTS payement_schedules (id INT PRIMARY KEY AUTO_INCREMENT,loan_id INT,payment_number INT,payment_schedule DATE,amount DECIMAL(18,2),paid_amount DECIMAL(18,2),principal DECIMAL(18,2),interest DECIMAL(18,2),padmin_fee DECIMAL(18,2),ploan_cover DECIMAL(18,2),total_late_charge DECIMAL(18,2) DEFAULT 0,loan_balance DECIMAL(18,2),status VARCHAR(20),partial_paid VARCHAR(5),paid_date DATETIME NULL)',
    'CREATE TABLE IF NOT EXISTS transactions (transaction_id INT PRIMARY KEY AUTO_INCREMENT,loan_id INT,payment_number INT,ref VARCHAR(200),amount DECIMAL(18,2),transaction_type INT,description VARCHAR(250),payment_proof VARCHAR(20),added_by INT,date_stamp DATETIME,reference VARCHAR(200),payment_reference VARCHAR(255),payment_type VARCHAR(10),method INT)',
    'CREATE TABLE IF NOT EXISTS transaction (id INT PRIMARY KEY AUTO_INCREMENT,transaction_id VARCHAR(200),reversed VARCHAR(10))'
);
foreach($ddl as $sql)check($ci->db->query($sql)!==false,'Test schema');
if (!$ci->db->field_exists('paid_off','loan')) $ci->db->query("ALTER TABLE loan ADD paid_off VARCHAR(5) DEFAULT 'NO'");
if (!$ci->db->field_exists('loan_number','loan')) $ci->db->query('ALTER TABLE loan ADD loan_number VARCHAR(200) NULL');
foreach(array('account_number'=>'VARCHAR(200)','credit'=>'DECIMAL(18,2)','system_time'=>'DATETIME','transaction_type'=>"VARCHAR(20) DEFAULT 'other'",'debit'=>'DECIMAL(18,2)','balance'=>'DECIMAL(18,2)') as $field=>$type) {
    if (!$ci->db->field_exists($field,'transaction')) $ci->db->query('ALTER TABLE transaction ADD '.$field.' '.$type.' NULL');
}
foreach(array('loan_product'=>'INT','loan_customer'=>'INT','customer_type'=>'VARCHAR(20)','loan_date'=>'DATE','loan_period'=>'INT',
    'worthness_file'=>'VARCHAR(100)','narration'=>'TEXT','period_type'=>'VARCHAR(20)','loan_amount_term'=>'DECIMAL(18,2)',
    'loan_interest'=>'DECIMAL(18,2)','loan_interest_amount'=>'DECIMAL(18,2)','admin_fee'=>'DECIMAL(18,2)',
    'admin_fees_amount'=>'DECIMAL(18,2)','loan_cover'=>'DECIMAL(18,2)','loan_cover_amount'=>'DECIMAL(18,2)','loan_added_by'=>'INT','counter'=>'INT') as $field=>$type) {
    if(!$ci->db->field_exists($field,'loan'))check($ci->db->query('ALTER TABLE loan ADD '.$field.' '.$type.' NULL')!==false,'Loan generator schema');
}
foreach(array('customer'=>'INT','customer_type'=>'VARCHAR(20)','loan_date'=>'DATE') as $field=>$type) {
    if(!$ci->db->field_exists($field,'payement_schedules'))check($ci->db->query('ALTER TABLE payement_schedules ADD '.$field.' '.$type.' NULL')!==false,'Schedule generator schema');
}
