<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class System_email
{
    private $ci;
    public function __construct() { $this->ci = get_instance(); }

    public function send($to, $subject, $html)
    {
        $this->ci->config->load('email', true);
        $config = $this->ci->config->item('email');
        if (empty($config['smtp_pass']) || empty($config['smtp_user'])) {
            log_message('error', 'System email not sent: SMTP credentials are not configured.');
            return false;
        }
        if (!is_string($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            log_message('error', 'System email not sent: invalid recipient address.');
            return false;
        }
        if (!filter_var($config['from_email'] ?? '', FILTER_VALIDATE_EMAIL)
            || !filter_var($config['smtp_user'], FILTER_VALIDATE_EMAIL)) {
            log_message('error', 'System email not sent: invalid SMTP username or sender address.');
            return false;
        }
        // CI3's fsockopen emits warnings on connection failure. Capture them here
        // so PHP error pages cannot reveal SMTP details to the signed-out user.
        set_error_handler(function ($severity, $message) {
            $reason = preg_match('/connection refused/i', $message) ? 'connection refused'
                : (preg_match('/timed? out/i', $message) ? 'connection timed out' : 'transport warning');
            log_message('error', 'System email SMTP: ' . $reason . '.');
            return true;
        }, E_WARNING | E_NOTICE);
        try {
            $this->ci->load->library('email');
            $this->ci->email->initialize($config);
            $this->ci->email->clear(true);
            $this->ci->email->from($config['from_email'], $config['from_name']);
            $this->ci->email->to($to);
            $this->ci->email->subject($subject);
            $this->ci->email->message($html);
            $sent = (bool)$this->ci->email->send(false);
            if (!$sent) {
                $debug = $this->ci->email->print_debugger(array());
                // Classify the response, but never write the raw SMTP transcript.
                $reason = preg_match('/\b535\b|authentication failed|unable to authenticate|password.*not accepted/i', $debug) ? 'authentication rejected'
                    : (preg_match('/\b55[01347]\b|sender.*reject|recipient.*reject/i', $debug) ? 'sender or recipient rejected'
                    : (preg_match('/certificate|crypto|SSL|TLS/i', $debug) ? 'TLS connection failed' : 'connection or delivery failed'));
                log_message('error', 'System email SMTP send failed on chumasoft.com:465: ' . $reason . '.');
            }
            return $sent;
        } catch (Throwable $error) {
            // Never log exception text, message bodies, credentials or SMTP dumps.
            log_message('error', 'System email SMTP transport failed (' . get_class($error) . ').');
            return false;
        } finally {
            restore_error_handler();
        }
    }
}
