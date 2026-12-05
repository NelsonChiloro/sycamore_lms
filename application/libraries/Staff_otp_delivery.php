<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Staff_otp_delivery
{
    private $ci;
    private $settings;
    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->config->load('staff_otp', true);
        $this->settings = $this->ci->config->item('staff_otp');
    }

    public static function phone($value)
    {
        $number = preg_replace('/[\s()+.\-]/', '', trim((string)$value));
        if (strpos($number, '00') === 0) { $number = substr($number, 2); }
        if (preg_match('/^0[89][0-9]{8}$/', $number)) { $number = '265' . substr($number, 1); }
        if (preg_match('/^[89][0-9]{8}$/', $number)) { $number = '265' . $number; }
        if (preg_match('/^2650[89][0-9]{8}$/', $number)) { $number = '265' . substr($number, 4); }
        return preg_match('/^[1-9][0-9]{9,14}$/', $number) ? $number : '';
    }

    public function available($user)
    {
        return array(
            'email' => (bool)filter_var($user['EmailAddress'] ?? '', FILTER_VALIDATE_EMAIL),
            'sms' => !empty($this->settings['sms_enabled']) && $this->settings['mithenga_api_key'] !== '' && self::phone($user['PhoneNumber'] ?? '') !== '',
            'whatsapp' => $this->settings['mithenga_api_key'] !== '' && self::phone($user['PhoneNumber'] ?? '') !== '',
        );
    }

    public function send($channel, $user, $code)
    {
        $available = $this->available($user);
        if (empty($available[$channel])) { return false; }
        if ($channel === 'email') {
            return $this->email($user['EmailAddress'], 'Your sign-in verification code',
                '<p>Your Finance Realm sign-in code is <strong>' . $code . '</strong>.</p><p>It expires in ten minutes. Do not share this code.</p>');
        }
        $body = array('to' => self::phone($user['PhoneNumber']));
        if ($channel === 'whatsapp') {
            $path = '/accounts/' . rawurlencode($this->settings['mithenga_account_id']) . '/messages/send';
            $body['template'] = array('name' => $this->settings['whatsapp_template'], 'language' => $this->settings['whatsapp_language'], 'params' => array($code));
        } else {
            $path = '/sms/messages';
            $body = array('sender_id' => $this->settings['sms_sender_id'], 'to' => array($body['to']),
                'text' => 'Your Finance Realm sign-in code is ' . $code . '. Valid for 10 minutes. Do not share it.');
        }
        return $this->post($path, $body);
    }

    public function send_customer_message($channel, $customer, $subject, $text, $template = null)
    {
        if ($channel === 'email') { return $this->email($customer['EmailAddress'] ?? '', $subject, '<p>'.nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')).'</p>'); }
        $phone = self::phone($customer['PhoneNumber'] ?? '');
        if (!$phone || !$this->settings['mithenga_api_key']) { return false; }
        if ($channel === 'sms') { return $this->post('/sms/messages', array('sender_id'=>$this->settings['sms_sender_id'], 'to'=>array($phone), 'text'=>$text)); }
        if ($channel === 'whatsapp' && $template) { return $this->post('/accounts/'.rawurlencode($this->settings['mithenga_account_id']).'/messages/send', array('to'=>$phone,'template'=>$template)); }
        log_message('error', 'Customer notification not sent: approved channel template missing.');
        return false;
    }

    protected function post($path, $body)
    {
        if (!function_exists('curl_init')) { return false; }
        $url = rtrim($this->settings['mithenga_base_url'], '/') . '/' . trim($this->settings['mithenga_api_version'], '/') . $path;
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') { return false; }
        $curl = curl_init($url);
        curl_setopt_array($curl, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-API-Key: ' . $this->settings['mithenga_api_key'])));
        $response = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $data = json_decode((string)$response, true);
        $success = $status >= 200 && $status < 300 && is_array($data) && empty($data['error']) && (!isset($data['success']) || $data['success'] !== false)
            && ($path !== '/sms/messages' || (int)($data['accepted'] ?? 0) === 1);
        if (!$success) {
            $reason = isset($data['code']) && is_string($data['code']) && preg_match('/^[A-Z0-9_]{1,60}$/', $data['code']) ? $data['code'] : 'UNAVAILABLE';
            log_message('error', 'Staff OTP delivery failed: Mithenga HTTP ' . (int)$status . ' ' . $reason);
        }
        return $success;
    }

    public function email($to, $subject, $html)
    {
        $this->ci->load->library('System_email');
        return $this->ci->system_email->send($to, $subject, $html);
    }
}
