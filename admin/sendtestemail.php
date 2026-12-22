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
// Sends one message now, to the logged-in account's address. It does not use the queue,
// so the admin sees the mail server's answer at once.
$config = loadMailConfig($db);
$problem = mailConfigProblem($config);
$to = normalizeEmail((string)$db->value('SELECT user_email FROM users WHERE user_id = ?', [(int)$_SESSION['id']]));
if ($problem !== null) {
  adminFlash($_SESSION, 'danger', $problem);
} elseif (!isPlausibleEmail($to)) {
  adminFlash($_SESSION, 'danger', 'Your account has no usable email address. Add one under your user details, then try again.', 'adminuser');
} else {
  try {
    mailSendMessage($config, $to, 'Test email from your status page', "This is a test. If you can read it, outgoing email from the status page works.\n");
    writeToLog($db, 'Sent a test email', $_SESSION['id']);
    adminFlash($_SESSION, 'success', 'Sent a test email to your account address. Check your inbox and spam folder.');
  } catch (RuntimeException $e) {
    writeToLog($db, 'Test email failed', $_SESSION['id'], 'WARN');
    adminFlash($_SESSION, 'danger', $e->getMessage() . ' See the server log for details.');
  }
}
adminFinish('emailsettings');
