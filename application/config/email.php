<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Shared by all system email senders. Never fall back to legacy settings.email_*.
$config['protocol'] = 'smtp';
$config['smtp_host'] = 'chumasoft.com';
$config['smtp_port'] = 465;
$config['smtp_crypto'] = 'ssl';
$config['smtp_user'] = 'sycamoreotp@chumasoft.com';
$config['smtp_pass'] = getenv('SYCAMORE_SMTP_PASSWORD') ?: '';
$config['smtp_timeout'] = 15;
$config['smtp_keepalive'] = false;
$config['mailtype'] = 'html';
$config['charset'] = 'utf-8';
$config['newline'] = "\r\n";
$config['crlf'] = "\r\n";
$config['from_email'] = 'sycamoreotp@chumasoft.com';
$config['from_name'] = 'Sycamore Credit';

// Optional private server file containing only $config['smtp_pass'] = '...';
$private = __DIR__ . '/email.local.php';
if (is_file($private)) { require $private; }
