<?php
define('BASEPATH', __DIR__.'/../system/');
require __DIR__.'/../application/libraries/System_email.php';
function check($value, $message) { if (!$value) { throw new RuntimeException($message); } }
$config=array(); require __DIR__.'/../application/config/email.php';
check($config['smtp_host']==='chumasoft.com' && $config['smtp_port']===465 && $config['smtp_crypto']==='ssl', 'New SSL SMTP configuration');
check($config['smtp_user']==='sycamoreotp@chumasoft.com' && $config['from_email']==='sycamoreotp@chumasoft.com' && $config['from_name']==='Sycamore Credit', 'Authenticated sender');
$config['smtp_pass']='test-password-not-a-real-secret';
class MailConfig {
    public $settings;
    public function load($name,$section) {}
    public function item($name) { return $this->settings; }
}
class MailProbe {
    public $config; public $cleared=false; public $mode='success'; public $sender;
    public function initialize($config) { $this->config=$config; }
    public function clear($attachments) { $this->cleared=$attachments; }
    public function from($email,$name) { $this->sender=array($email,$name); }
    public function to(...$args) {} public function subject(...$args) {} public function message(...$args) {}
    public function print_debugger($include) { return '535 Authentication failed SENSITIVE SMTP DATA'; }
    public function send($debug) {
        if($this->mode==='warning') { fopen(__DIR__.'/no-such-directory/smtp-warning-test','r'); return false; }
        if($this->mode==='exception') { throw new RuntimeException('SENSITIVE SMTP DATA'); }
        return true;
    }
}
class MailLoader { public function library($name) {} }
$ci=(object)array('config'=>new MailConfig(),'load'=>new MailLoader(),'email'=>new MailProbe());
$ci->config->settings=$config;
function &get_instance() { global $ci; return $ci; }
$logs=array();
function log_message($level,$message) { global $logs; $logs[]=$message; }
// Old database credentials must never be consulted by the shared sender.
function get_by_id(...$args) { throw new RuntimeException('Legacy SMTP lookup'); }
$mail=new System_email();
check($mail->send('staff@example.invalid','Subject','Body'), 'Send succeeds');
check($ci->email->cleared && $ci->email->config['newline']==="\r\n" && $ci->email->config['smtp_pass']===$config['smtp_pass'], 'Fresh message and SMTP authentication');
check($ci->email->sender===array('sycamoreotp@chumasoft.com','Sycamore Credit'), 'Correct sender');
$ci->email->mode='warning';ob_start();$sent=$mail->send('staff@example.invalid','Subject','Body');$output=ob_get_clean();
check(!$sent && $output==='' && count($logs)>=2, 'Warnings logged internally without output');
check(strpos(implode(' ', $logs), 'authentication rejected')!==false && strpos(implode(' ', $logs), 'SENSITIVE')===false, 'Safe SMTP failure classification');
$ci->email->mode='exception';ob_start();$sent=$mail->send('staff@example.invalid','Subject','Body');$output=ob_get_clean();
check(!$sent && $output==='' && strpos(implode(' ',$logs),'SENSITIVE')===false, 'Exceptions do not disclose details');
check(strpos(implode(' ',$logs),$config['smtp_pass'])===false, 'No password in logs');
$ci->config->settings['smtp_pass']='';check(!$mail->send('staff@example.invalid','Subject','Body'), 'Missing credentials fail closed');
$ci->config->settings=$config;check(!$mail->send("bad\r\nBcc:other@example.invalid",'Subject','Body'), 'Recipient injection rejected');
$ci->config->settings['from_email']='sycamoreotp@chumasoft';
check(!$mail->send('staff@example.invalid','Subject','Body'), 'Incomplete sender rejected before SMTP');
echo "PASS centralized SMTP sender, authentication, clearing, private error logging and missing-secret handling\n";
