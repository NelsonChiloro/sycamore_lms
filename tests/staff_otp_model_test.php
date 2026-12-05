<?php
require __DIR__ . '/contract_payment_bootstrap.php';
require APPPATH . 'models/Staff_otp_model.php';
$ci->db->query('CREATE TABLE IF NOT EXISTS user_access (Employee INT PRIMARY KEY) ENGINE=InnoDB');
$ci->db->query('INSERT IGNORE INTO user_access (Employee) VALUES (987654)');
$ddl = file_get_contents(__DIR__ . '/../database/20261130_staff_login_otp.sql');
foreach (explode(';', $ddl) as $statement) { if (trim($statement) !== '') { check($ci->db->query($statement) !== false, 'OTP migration'); } }
$model = new Staff_otp_model();
$employee = 987654;
$reset = function() use ($ci, $employee) { $ci->db->where('employee_id', $employee)->delete('staff_login_otp'); };
$reset();
check($model->ready(), 'Schema detected');
check($model->issue($employee, 'sms', '123456', 'first'), 'Issue code');
$row = $ci->db->where('employee_id', $employee)->get('staff_login_otp')->row();
check($row->code_hash !== '123456' && password_verify('123456', $row->code_hash), 'Only hashed code stored');
check(!$model->issue($employee, 'email', '234567', 'second'), 'Resend cooldown');
check(!$model->verify($employee, 'wrong-session', '123456'), 'Session binding');
check(!$model->verify($employee, 'first', '111111'), 'Wrong code rejected');
check($model->verify($employee, 'first', '123456'), 'Valid code accepted');
check(!$model->verify($employee, 'first', '123456'), 'No replay');
$reset();
check($model->issue($employee, 'email', '123456', 'expired'), 'New code');
$ci->db->where('employee_id', $employee)->update('staff_login_otp', array('expires_at' => date('Y-m-d H:i:s', time()-1)));
check(!$model->verify($employee, 'expired', '123456'), 'Expiry enforced');
$reset();
check($model->issue($employee, 'email', '123456', 'locked'), 'Attempt test');
for ($n=0;$n<5;$n++) { check(!$model->verify($employee, 'locked', '000000'), 'Invalid attempt'); }
check(!$model->verify($employee, 'locked', '123456'), 'Locked after five attempts');
$reset();
for ($n=0;$n<5;$n++) {
    $ci->db->where('employee_id', $employee)->update('staff_login_otp', array('created_at' => date('Y-m-d H:i:s', time()-120)));
    check($model->issue($employee, 'email', '123456', 'rate'.$n), 'Allowed send');
}
$ci->db->where('employee_id', $employee)->update('staff_login_otp', array('created_at' => date('Y-m-d H:i:s', time()-120)));
check(!$model->issue($employee, 'email', '123456', 'rate6'), 'Account-wide send cap');
check(!$model->verify($employee, 'rate0', '123456'), 'Resend invalidates previous codes');
$reset();
echo "PASS staff OTP: hashing, session binding, expiry, replay, attempts and account-wide resend limits\n";
