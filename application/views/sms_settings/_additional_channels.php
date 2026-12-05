<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<hr><h3>Email and WhatsApp notifications</h3>
<p>Select channels independently for each notification. The reminder lead days and overdue days above apply to all three channels.</p>
<div class="table-responsive"><table class="table table-bordered">
<thead><tr><th>Notification</th><th>Email</th><th>WhatsApp</th></tr></thead><tbody>
<?php foreach (Sms_settings_model::notification_events() as $event=>$label): ?>
<tr><th scope="row"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></th>
<?php foreach (array('email'=>'Email','whatsapp'=>'WhatsApp') as $channel=>$channel_label): $field=$channel.'_'.$event; ?>
<td><label class="sr-only" for="<?php echo $field; ?>"><?php echo $channel_label.' '.htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></label>
<select id="<?php echo $field; ?>" name="<?php echo $field; ?>" class="form-control" required>
<?php foreach(array('No','Yes') as $choice): ?><option value="<?php echo $choice; ?>" <?php echo ($$field ?? 'No')===$choice ? 'selected' : ''; ?>><?php echo $choice; ?></option><?php endforeach; ?>
</select><?php echo form_error($field); ?></td>
<?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<p class="text-muted">These settings save notification preferences. Automatic repayment reminders require a delivery scheduler; saving preferences does not start automatic sending. Staff login OTP choices remain independent.</p>
