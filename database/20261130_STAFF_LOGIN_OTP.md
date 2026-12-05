Staff login verification
========================

Deploy the SQL first: run `20261130_staff_login_otp.sql` against the intended application database. It creates two InnoDB tables for hashed, expiring codes and per-account request locking. No existing customer, loan or staff records are modified. The login fails closed if these tables are missing.

Upload these application files:

- `application/controllers/Auth.php`
- `application/models/Staff_otp_model.php`
- `application/libraries/Staff_otp_delivery.php`
- `application/config/staff_otp.php`
- `application/views/staff_otp.php`
- Private `application/config/staff_otp.local.php`, unless the API key is already supplied to PHP through the server environment. This local file is ignored by Git and must be transferred separately and kept private. Never add it to a commit.

The integration uses MITHENGA_BASE_URL, MITHENGA_API_VERSION, MITHENGA_ACCOUNT_ID, MITHENGA_API_KEY, MITHENGA_SMS_SENDER_ID, WHATSAPP_TEMPLATE_STAFF_LOGIN_OTP and WHATSAPP_TEMPLATE_STAFF_LOGIN_OTP_LANGUAGE. Environment values are read by PHP, not automatically from the Node report service's `.env`. Defaults are account 31, approved sender `SycamoreCr`, template `sygenius_otp`, language `en`. A private local override can assign these same config keys as shown in `staff_otp.php`.

Read-only Mithenga API checks on 30 November 2026 confirmed `SycamoreCr` is approved for both Airtel and TNM. The supplied `SycamoreCred` does not appear in that approved sender list. `sygenius_otp` is approved in English, takes one BODY parameter, and advertises ten-minute expiry. Ensure any existing environment sender setting uses `SycamoreCr` too. No messages were sent during these checks.

Staff choose email, SMS or WhatsApp after submitting a correct password. Their registered `employees.EmailAddress` and `employees.PhoneNumber` supply destinations; the form cannot supply a different recipient. Missing/invalid contact methods are disabled. Codes expire after ten minutes, accept five guesses per code, and work only for the initiating session. Resending invalidates previous codes. There is a one-minute cooldown, five requests per account per 15 minutes, and ten verification guesses per account per 15 minutes across browsers. Failures never grant access. Account authorization/password is rechecked before verification completes. Existing sessions remain active; verification applies to new sign-ins.

Email transport has been superseded by the shared Chumasoft SMTP configuration in application/config/email.php and System_email.php. See 20261130_CHUMASOFT_SMTP.md for the required files and private password setup. OTP and password recovery no longer read database SMTP settings. Verification logic remains unchanged. Authenticated delivery remains to be verified on the test server after the new password is supplied; automated tests use mail stubs.

The supplied Mithenga dashboard reports MWK 0. Top up before testing SMS/WhatsApp. A successful API response means accepted for delivery, not confirmed receipt. No real OTPs have been sent by this implementation's tests. After deployment test all three methods with a staff test account, including resend and a wrong code, and confirm that password verification alone cannot open Admin. Verify SMTP reachability/credentials if email fails; verify credit, sender approval, account connection and template approval if Mithenga fails.

Automated verification:

- `tests/staff_otp_login_test.php`: password alone grants no access; request forgery, wrong code and revoked account are rejected; successful verification creates the existing authenticated session.
- `tests/staff_otp_delivery_test.php`: phone normalization, SMS/WhatsApp payloads, SMTP configuration and failed delivery, with no messages sent.
- `tests/staff_otp_model_test.php`: isolated disposable MySQL database only; hashed storage, expiry, single use, resend invalidation and account-wide rate limits.
