<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verify sign-in - Finance Realm</title>
<link href="<?php echo base_url('admin_assets/css/app.min.css'); ?>" rel="stylesheet"></head>
<body><main class="container" style="max-width:520px;margin:60px auto"><div class="card"><div class="card-body">
<h2>Verify your sign-in</h2><p>Choose where to receive your verification code. We use the contact details registered on your staff profile.</p>
<?php foreach (array('error' => 'danger', 'message' => 'success') as $key => $style): if (!empty($$key)): ?>
<div role="alert" class="alert alert-<?php echo $style; ?>"><?php echo htmlspecialchars($$key, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; endforeach; ?>
<?php if ($ready): ?>
<?php echo form_open('auth/otp'); ?>
<input type="hidden" name="form_token" value="<?php echo htmlspecialchars($pending['form_token'], ENT_QUOTES, 'UTF-8'); ?>">
<div class="form-group"><label for="channel">Send code by</label><select class="form-control" name="channel" id="channel" required>
<?php foreach (array('email'=>'Email', 'sms'=>'SMS', 'whatsapp'=>'WhatsApp') as $channel=>$label): ?>
<option value="<?php echo $channel; ?>" <?php echo empty($available[$channel]) ? 'disabled' : ''; ?> <?php echo ($pending['channel'] ?? '') === $channel ? 'selected' : ''; ?>><?php echo $label . (empty($available[$channel]) ? ' (unavailable)' : ''); ?></option>
<?php endforeach; ?></select></div><button class="btn btn-primary" name="action" value="send">Send / resend code</button></form>
<?php if (!empty($pending['challenge'])): ?>
<?php echo form_open('auth/otp'); ?>
<input type="hidden" name="form_token" value="<?php echo htmlspecialchars($pending['form_token'], ENT_QUOTES, 'UTF-8'); ?>">
<div class="form-group m-t-20"><label for="code">Six-digit code</label><input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></div>
<button class="btn btn-success" name="action" value="verify">Verify and sign in</button></form>
<?php endif; endif; ?>
<p class="m-t-20"><a href="<?php echo site_url('auth/logout'); ?>">Cancel sign-in</a></p>
</div></div></main></body></html>
