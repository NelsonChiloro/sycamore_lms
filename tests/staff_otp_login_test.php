<?php
error_reporting(E_ALL & ~E_DEPRECATED);
class CI_Controller {}
require __DIR__.'/../application/controllers/Auth.php';
function check($value,$message) { if (!$value) { throw new RuntimeException($message); } }
class OtpRedirect extends RuntimeException {}
function redirect($url) { throw new OtpRedirect($url); }
function log_activity($event) {}
function show_error($message,$status=500) { throw new RuntimeException($message,$status); }
class LoginSession {
    public $data=array();
    public function userdata($key) { return $this->data[$key] ?? null; }
    public function set_userdata($key,$value) { $this->data[$key]=$value; }
    public function unset_userdata($key) { unset($this->data[$key]); }
    public function sess_regenerate($destroy) {}
}
class LoginInput {
    public $values=array('username'=>'staff','password'=>'password'); public $verb='post';
    public function post($key) { return $this->values[$key] ?? null; }
    public function method() { return $this->verb; }
}
class LoginValidation { public function set_rules(...$args) {} public function set_error_delimiters(...$args) {} public function run() { return true; } }
class LoginUser {
    public $authorized=true; public $updates=0;
    public function login_user($username,$hash) { return !$this->authorized ? null : array('Employee'=>42,'AccessCode'=>'staff','Firstname'=>'Test','Lastname'=>'Staff','RoleName'=>'Officer','Role'=>2,'profile_photo'=>'','server_date'=>'2026-11-30'); }
    public function update($id,$data) { $this->updates++; }
}
class LoginOtp {
    public $accept=false; public $invalidated=false;
    public function ready() { return true; }
    public function issue(...$args) { return true; }
    public function verify(...$args) { return $this->accept; }
    public function invalidate(...$args) { $this->invalidated=true; }
}
class LoginDelivery {
    public $success=true;
    public function available($user) { return array('email'=>true,'sms'=>true,'whatsapp'=>true); }
    public function send(...$args) { return $this->success; }
}
class LoginLoader {
    public $lastView;
    public function model($name) {} public function library($name) {}
    public function view($name,$data) { $this->lastView=$data; }
}
class LoginDates { public function get_active() { return (object)array('s_date'=>'2026-11-30'); } }
class LoginAccess { public function get_all_acces($role) { return array('permission'); } }
class LoginToaster { public function success($msg) {} }
$auth=(new ReflectionClass(Auth::class))->newInstanceWithoutConstructor();
$auth->session=new LoginSession();$auth->input=new LoginInput();$auth->form_validation=new LoginValidation();
$auth->User_access_model=new LoginUser();$auth->Staff_otp_model=new LoginOtp();$auth->staff_otp_delivery=new LoginDelivery();
$auth->load=new LoginLoader();$auth->Sytem_date_model=new LoginDates();$auth->Access_model=new LoginAccess();$auth->toaster=new LoginToaster();
try { $auth->authenticate(); } catch(OtpRedirect $e) { check($e->getMessage()==='auth/otp','Password redirects to OTP'); }
check(!$auth->session->userdata('user_id') && !$auth->session->userdata('access') && !$auth->User_access_model->updates,'Password alone grants no access');
$auth->input->verb='get';$auth->otp();
$pending=$auth->session->userdata('staff_otp_pending');
$auth->input->verb='post';$auth->input->values=array('form_token'=>'forged','action'=>'send','channel'=>'sms');
try { $auth->otp(); throw new RuntimeException('CSRF accepted'); } catch(RuntimeException $e) { check($e->getCode()===403,'CSRF rejected'); }
$auth->input->values['form_token']=$pending['form_token'];$auth->otp();
check(!empty($auth->session->userdata('staff_otp_pending')['challenge']), 'Delivery stores pending challenge');
$auth->input->values['action']='verify';$auth->input->values['code']='000000';$auth->otp();
check(!$auth->session->userdata('user_id'),'Wrong code grants no access');
$auth->Staff_otp_model->accept=true;
try { $auth->otp(); } catch(OtpRedirect $e) { check($e->getMessage()==='admin/index','Verified redirect'); }
check($auth->session->userdata('user_id')===42 && $auth->session->userdata('access')===array('permission'),'OTP grants access');
check(!$auth->session->userdata('staff_otp_pending'),'Pending state consumed');
$auth->session->data=array('staff_otp_pending'=>$pending);$auth->User_access_model->authorized=false;
try { $auth->otp(); } catch(OtpRedirect $e) { check($e->getMessage()==='auth/index','Revoked account denied'); }
check(!$auth->session->userdata('user_id'),'Revoked account grants no access');
echo "PASS login gate: password alone, CSRF, invalid OTP, successful OTP and revoked account\n";
