Customer reminder worker (partial rollout)
==========================================

Install 20261204_notification_channels.sql and 20261204_customer_notification_deliveries.sql on TEST first. Deploy Customer_reminders.php and Staff_otp_delivery.php. No production deployment or real message test was performed here.

Schedule on the application server, substituting the installed PHP executable:

    0 8 * * * /usr/bin/php /var/www/html/sycamore-test/public_html/index.php Customer_reminders run

The command is CLI only. It uses the server calendar date and settings row 1. Upcoming reminders select installments exactly before_notice_period days ahead; overdue reminders select installments exactly arrears_age days behind. Only ACTIVE, disbursed individual loans with an unpaid installment balance greater than one cent qualify. Part payments reduce the message amount. SMS uses Mithenga; email uses System_email. No penalties are mentioned. Each event/installment/calendar-day/channel has a unique delivery key, preventing duplicate sends on repeated/concurrent runs. Failed or uncertain sends are retained for manual review rather than automatically resent; accepted means provider acceptance, not confirmed delivery. Review customer_notification_deliveries and application logs.

This worker currently covers upcoming/overdue individual-customer reminders through SMS and email only. Group recipients need an agreed contact policy. WhatsApp remains blocked because the supplied approved template advertises late charges that were removed. Provide a corrected approved reminder template before enabling its delivery. Other event channel settings still need their corresponding event handlers and approved WhatsApp templates; saving them alone does not send those notifications. Login OTP behavior is unchanged.
