<?php
defined('BASEPATH') OR exit('No direct script access allowed');
class Customer_reminders extends CI_Controller
{
    public function run()
    {
        if (PHP_SAPI !== 'cli') { show_404(); return; }
        $this->load->library('Staff_otp_delivery');
        $settings=$this->db->where('id',1)->get('sms_settings')->row();
        if (!$settings || !$this->db->table_exists('customer_notification_deliveries')) { throw new RuntimeException('Install customer notification migration first.'); }
        $today=date('Y-m-d');
        foreach(array('before_notice','arrears') as $event) {
            $days=max(0,(int)($event==='before_notice' ? $settings->before_notice_period : $settings->arrears_age));
            $due=date('Y-m-d',strtotime(($event==='before_notice'?'+':'-').$days.' days',strtotime($today)));
            $rows=$this->db->query("SELECT ps.id schedule_id,ps.payment_schedule,ps.amount,ps.paid_amount,l.loan_number,ic.Firstname,ic.Lastname,ic.EmailAddress,ic.PhoneNumber FROM payement_schedules ps JOIN loan l ON l.loan_id=ps.loan_id JOIN individual_customers ic ON ic.id=l.loan_customer AND l.customer_type='individual' WHERE l.loan_status='ACTIVE' AND l.disbursed='Yes' AND ps.payment_schedule=? AND ps.amount-COALESCE(ps.paid_amount,0)>0.01",array($due))->result_array();
            foreach($rows as $row) foreach(array('sms','email','whatsapp') as $channel) {
                $field=$channel==='sms'?$event:$channel.'_'.$event;
                if (($settings->$field ?? 'No')!=='Yes') { continue; }
                // Only approved, accurate templates may be sent. The current
                // provider reminder advertises removed late charges.
                if ($channel==='whatsapp') { log_message('error','WhatsApp customer reminder pending corrected approved template.'); continue; }
                $key=hash('sha256',$event.':'.$row['schedule_id'].':'.$today.':'.$channel);
                $ok=$this->db->query("INSERT IGNORE INTO customer_notification_deliveries (delivery_key,event,channel,schedule_id,created_at,status) VALUES (?,?,?,?,NOW(),'sending')",array($key,$event,$channel,$row['schedule_id']));
                if (!$ok || $this->db->affected_rows()!==1) { continue; }
                $amount=number_format(max(0,(float)$row['amount']-(float)$row['paid_amount']),2);
                $text='Dear '.trim($row['Firstname'].' '.$row['Lastname']).', your loan '.$row['loan_number'].' repayment of MWK '.$amount.' '.($event==='arrears'?'was due':'is due').' on '.$row['payment_schedule'].'. Please pay or contact Sycamore Credit if you need assistance. Ignore this reminder if already paid.';
                try { $sent=$this->staff_otp_delivery->send_customer_message($channel,$row,'Loan repayment reminder',$text); }
                catch(Throwable $e) { $sent=false; log_message('error','Customer reminder transport failed.'); }
                $this->db->where('delivery_key',$key)->update('customer_notification_deliveries',array('status'=>$sent?'accepted':'failed'));
            }
        }
        echo "Customer reminder run completed. Review customer_notification_deliveries for delivery results.\n";
    }
}
