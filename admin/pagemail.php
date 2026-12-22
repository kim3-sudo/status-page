<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/
?>
<?php require('_guard.php');
adminRequirePermission($db, $adminActor, 'settings:manage'); ?>
<div class="container collapse notransition" id="emailsettings" data-bs-parent="#adminpanels">
  <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
  <h1 class="my-3">Email</h1>
  <p>Email carries incident updates to subscribers, confirmation links, and monitor alerts to the account that owns each monitor. Messages are queued and sent by <code>send-notifications.php</code> from cron.</p>
<?php
$mailconfig = loadMailConfig($db);
$mailproblem = mailConfigProblem($mailconfig);
$mailcounts = notificationCounts($db);
$mailsubscribers = (int)$db->value('SELECT COUNT(*) FROM subscribers WHERE subscriber_confirmed IS NOT NULL AND subscriber_unsubscribed IS NULL');
$passwordinconfig = defined('MAIL_PASSWORD');
?>
  <div class="rounded border p-3 my-2">
    <p class="mb-1"><strong>Status:</strong> <?=$mailproblem === null ? 'Ready to send.' : e($mailproblem)?></p>
    <p class="mb-1"><strong>Queue:</strong> <?=(int)$mailcounts['PENDING']?> waiting, <?=(int)$mailcounts['FAILED']?> failed for good, <?=(int)$mailcounts['SENT']?> sent.</p>
    <p class="mb-1"><strong>Confirmed subscribers:</strong> <?=$mailsubscribers?></p>
    <p class="mb-0"><strong>Encryption key:</strong> <?=e(secretsKeyStatus())?>. It protects the SMTP password and two-factor secrets. Keep a copy with your database backups. Without it, those secrets cannot be read.</p>
  </div>

  <form action="updatemail.php" method="post" class="rounded border p-3 my-3">
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label" for="mailtransport">Outgoing mail</label>
        <select class="form-select" id="mailtransport" name="mail_transport">
<?php
$activetransport = getSetting($db, 'mail_transport');
foreach (['off' => 'Off', 'smtp' => 'SMTP server', 'sendmail' => 'Local sendmail'] as $value => $label) {
  echo '<option value="' . $value . '"' . ($activetransport === $value ? ' selected' : '') . '>' . $label . '</option>';
}
?>
        </select>
      </div>
      <div class="col-md-5">
        <label class="form-label" for="mailhost">SMTP host</label>
        <input class="form-control" type="text" id="mailhost" name="mail_host" maxlength="255" value="<?=e(getSetting($db, 'mail_host'))?>" placeholder="smtp.example.com">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="mailport">Port</label>
        <input class="form-control" type="number" min="1" max="65535" id="mailport" name="mail_port" value="<?=e(getSetting($db, 'mail_port'))?>">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="mailencryption">Encryption</label>
        <select class="form-select" id="mailencryption" name="mail_encryption">
<?php
$activeencryption = getSetting($db, 'mail_encryption');
foreach (['starttls' => 'STARTTLS (port 587)', 'tls' => 'TLS (port 465)', 'none' => 'None (not recommended)'] as $value => $label) {
  echo '<option value="' . $value . '"' . ($activeencryption === $value ? ' selected' : '') . '>' . $label . '</option>';
}
?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="mailusername">SMTP username</label>
        <input class="form-control" type="text" id="mailusername" name="mail_username" maxlength="255" autocomplete="off" value="<?=e(getSetting($db, 'mail_username'))?>">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="mailpassword">SMTP password</label>
        <input class="form-control" type="password" id="mailpassword" name="mail_password" maxlength="255" autocomplete="new-password" placeholder="<?=$passwordinconfig ? 'Set in templates/config.php' : 'Leave blank to keep the current password'?>"<?=$passwordinconfig ? ' disabled' : ''?>>
        <small class="text-muted">The password is stored in the database. You can keep it out of the database by defining <code>MAIL_PASSWORD</code> in templates/config.php.</small>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="mailfromaddress">From address</label>
        <input class="form-control" type="email" id="mailfromaddress" name="mail_from_address" maxlength="255" value="<?=e(getSetting($db, 'mail_from_address'))?>" placeholder="status@example.com">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="mailfromname">From name</label>
        <input class="form-control" type="text" id="mailfromname" name="mail_from_name" maxlength="100" value="<?=e(getSetting($db, 'mail_from_name'))?>">
      </div>
      <div class="col-12">
        <label class="form-label" for="siteurl">Public address of this status page</label>
        <input class="form-control" type="url" id="siteurl" name="site_url" maxlength="255" value="<?=e(getSetting($db, 'site_url'))?>" placeholder="https://status.example.com" aria-describedby="siteurlhelp">
        <small id="siteurlhelp" class="text-muted">Links in emails point here. Subscriptions stay closed until this is set.</small>
      </div>
    </div>
    <button class="btn btn-primary mt-3" type="submit">Save email settings</button>
  </form>

  <form action="sendtestemail.php" method="post" class="my-3">
    <button class="btn btn-secondary" type="submit">Send a test email to my account</button>
  </form>

  <p class="text-muted small">Add these lines to cron. Monitor checks run every minute, and the mail queue is sent every minute:</p>
  <pre class="small"><code>* * * * *  php /path/to/status-page/monitor-run.php
* * * * *  php /path/to/status-page/send-notifications.php</code></pre>
</div>
