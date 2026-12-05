<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Secrets belong in server environment variables or the ignored local override.
$config['mithenga_base_url'] = getenv('MITHENGA_BASE_URL') ?: 'https://mithenga.com/api';
$config['mithenga_api_version'] = getenv('MITHENGA_API_VERSION') ?: 'v1';
$config['mithenga_account_id'] = getenv('MITHENGA_ACCOUNT_ID') ?: '31';
$config['mithenga_api_key'] = getenv('MITHENGA_API_KEY') ?: '';
$config['sms_sender_id'] = getenv('MITHENGA_SMS_SENDER_ID') ?: 'SycamoreCr';
$config['whatsapp_template'] = getenv('WHATSAPP_TEMPLATE_STAFF_LOGIN_OTP') ?: 'sygenius_otp';
$config['whatsapp_language'] = getenv('WHATSAPP_TEMPLATE_STAFF_LOGIN_OTP_LANGUAGE') ?: 'en';
$config['sms_enabled'] = true;
$local = __DIR__ . '/staff_otp.local.php';
if (is_file($local)) { require $local; }
