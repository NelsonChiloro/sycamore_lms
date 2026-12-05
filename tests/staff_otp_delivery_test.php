<?php
define('BASEPATH', __DIR__.'/../system/');
require __DIR__.'/../application/libraries/Staff_otp_delivery.php';
function check($value, $message) { if (!$value) { throw new RuntimeException($message); } }
class OtpConfig {
    public function load($name, $section) {}
    public function item($name) { return array('mithenga_api_key'=>'test-only', 'sms_enabled'=>true, 'sms_sender_id'=>'SycamoreCr', 'mithenga_account_id'=>'31', 'whatsapp_template'=>'sygenius_otp', 'whatsapp_language'=>'en'); }
}
$ci=(object)array('config'=>new OtpConfig());
function &get_instance() { global $ci; return $ci; }
class DeliveryProbe extends Staff_otp_delivery {
    public $path; public $body;
    protected function post($path, $body) { $this->path=$path; $this->body=$body; return true; }
    public function email($to, $subject, $html) { $this->body=array($to,$subject,$html); return true; }
}
$delivery=new DeliveryProbe();
foreach(array('0991234567','991234567','+265 99 123 4567','00265991234567','2650991234567') as $phone) {
    check(Staff_otp_delivery::phone($phone)==='265991234567','Normalize '.$phone);
}
check(Staff_otp_delivery::phone('not a phone')==='', 'Invalid number');
$user=array('EmailAddress'=>'staff@example.invalid','PhoneNumber'=>'0991234567');
check($delivery->send('sms',$user,'123456'), 'SMS delivery adapter');
check($delivery->path==='/sms/messages' && $delivery->body['to']===array('265991234567') && $delivery->body['sender_id']==='SycamoreCr', 'SMS API contract');
check(strpos($delivery->body['text'],'123456')!==false, 'SMS code');
check($delivery->send('whatsapp',$user,'654321'), 'WhatsApp adapter');
check($delivery->path==='/accounts/31/messages/send' && $delivery->body['template']===array('name'=>'sygenius_otp','language'=>'en','params'=>array('654321')), 'WhatsApp template contract');
check($delivery->send('email',$user,'654321'), 'Email adapter');
check(!$delivery->send('other',$user,'123456'), 'Unknown channel');
echo "PASS staff OTP delivery contracts and phone normalization; no messages sent\n";

class SharedMailProbe {
    public $args;
    public function send(...$args) { $this->args=$args; return true; }
}
class MailLoader { public function library($name) {} }
$ci->load=new MailLoader();$ci->system_email=new SharedMailProbe();
$transport=new Staff_otp_delivery();
check($transport->email('staff@example.invalid','Test','Test'), 'OTP email delegates to shared transport');
check($ci->system_email->args===array('staff@example.invalid','Test','Test'), 'Shared email arguments unchanged');
echo "PASS OTP delegates email to shared SMTP transport\n";