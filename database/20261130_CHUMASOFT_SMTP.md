Chumasoft SMTP configuration — test deployment first
====================================================

All system senders now use `application/config/email.php`: chumasoft.com, port 465, SSL, authenticated as sycamoreotp@chumasoft.com. The From address is sycamoreotp@chumasoft.com and display name is Sycamore Credit. The old database `settings.email_*` values are no longer read for delivery, so an old infocustech-mw.com setting cannot silently reappear. No database migration is required.

Set the new password using `SYCAMORE_SMTP_PASSWORD` in the PHP process environment, or copy `application/config/email.local.php.example` to `application/config/email.local.php` on the TEST server and fill its password locally. The private file is excluded from Git. Restrict it to the PHP service/deployment account. Do not put the password in this document, a SQL migration, or tracked source. PHP does not automatically read the report service's Node `.env`.

Files to upload on the TEST server:

- application/config/email.php
- application/libraries/System_email.php
- application/libraries/Staff_otp_delivery.php
- application/controllers/User_access.php
- application/views/loan/kk.php (unused historical mail examples also use the shared sender)
- private email.local.php if not using the PHP environment

OTP code generation, verification, expiry, attempts, session gating, SMS and WhatsApp logic are unchanged. Password-reset email uses the same Staff_otp_delivery wrapper, and user-access notifications now use System_email directly. Notification HTML/branding continues to use settings; transport credentials no longer do. Existing unrelated HTTP endpoints on infocustech-mw.com were not changed.

The shared sender clears previous recipients/attachments before each message. It catches CodeIgniter's SMTP socket warnings and exceptions, returns a failure, and logs redacted internal errors. It never prints SMTP debugger output, passwords, message bodies or verification codes. The existing OTP screen continues to show its generic delivery-failure message.

Checks performed locally on 30 November 2026: a certificate-validated TLS connection to chumasoft.com:465 succeeded (TLS 1.3) and returned an Exim SMTP greeting. No authentication or message submission was attempted without the new password. Server-side outbound connectivity may differ, so repeat a sign-in email test on the test server after configuring the password. Confirm delivery to the agreed test recipient, From name/address, password recovery and an ordinary notification before applying the same changes to live.

Run `tests/system_email_test.php`, `tests/staff_otp_delivery_test.php` and `tests/staff_otp_login_test.php` with PHP. These tests use stubs and send no real email. Actual authenticated SMTP delivery remains pending the password and test recipient.

Mailbox correction: the cPanel account supplied later is sycamoreotp@chumasoft.com. Both SMTP username and From address now use this full address. Use that mailbox's password. The incomplete From address sycamoreotp@chumasoft is invalid and is now rejected before contacting SMTP. Error-only logging is enabled in application/config/config.php; upload that change to the test server too. Internal errors classify authentication rejection, sender/recipient rejection and TLS failures without logging the raw SMTP transcript. The previous local connectivity check does not establish authenticated delivery on the test server.
