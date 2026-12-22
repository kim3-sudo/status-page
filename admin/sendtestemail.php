<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/
?>
<?php
require('_guard.php');
adminRequirePermission($db, $adminActor, 'settings:manage');
include('../templates/_header.php');
?>
<div class="d-flex flex-row">
  <div class="container">
    <div class="row">
      <div class="col">
<?php
// Sends one message now, to the logged-in account's address. It does not use the queue,
// so the admin sees the mail server's answer at once.
$config = loadMailConfig($db);
$problem = mailConfigProblem($config);
$to = normalizeEmail((string)$db->value('SELECT user_email FROM users WHERE user_id = ?', [(int)$_SESSION['id']]));
if ($problem !== null) {
  echo '<p class="text-danger">' . e($problem) . '</p>';
} elseif (!isPlausibleEmail($to)) {
  echo '<p class="text-danger">Your account has no usable email address. Add one under your user details, then try again.</p>';
} else {
  try {
    mailSendMessage($config, $to, 'Test email from your status page', "This is a test. If you can read it, outgoing email from the status page works.\n");
    writeToLog($db, 'Sent a test email', $_SESSION['id']);
    echo '<p>Sent a test email to your account address. Check your inbox and spam folder.</p>';
  } catch (RuntimeException $e) {
    writeToLog($db, 'Test email failed', $_SESSION['id'], 'WARN');
    echo '<p class="text-danger">' . e($e->getMessage()) . ' See the server log for details.</p>';
  }
}
?>
      <a href="./" class="btn btn-primary">Admin Portal</a>
      <button class="btn btn-secondary" data-history-back>Go Back</button>
      </div>
    </div>
  </div>
</div>
<?php
include('../templates/_footer.php');
?>
