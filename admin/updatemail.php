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
// The password is never written to the log, and this page never shows it back.
$parsed = mailSettingsFromInput($_POST);
if ($parsed['error'] !== null) {
  writeToLog($db, 'Refused email settings change', $_SESSION['id'], 'WARN');
  adminKeepInput($_SESSION, 'updatemail.php', $_POST);
  adminFlash($_SESSION, 'danger', $parsed['error'], 'emailsettings');
  adminFinish('emailsettings');
}
if (defined('MAIL_PASSWORD') && array_key_exists('mail_password', $parsed['values'])) {
  unset($parsed['values']['mail_password']);
  adminFlash($_SESSION, 'warning', 'The password is set in templates/config.php, so the password field was ignored.');
}
try {
  // The password is encrypted before it reaches the database (lib/secrets.php).
  if (array_key_exists('mail_password', $parsed['values'])) {
    $parsed['values']['mail_password'] = secretStoreValue($parsed['values']['mail_password'], secretContextMailPassword());
  }
  $db->transaction(function (Db $db) use ($parsed): void {
    foreach ($parsed['values'] as $key => $value) {
      $db->upsert('settings', ['setting_key' => $key, 'setting_value' => $value], ['setting_key']);
    }
    writeToLog($db, 'Updated email settings', $_SESSION['id']);
  });
  SiteSettings::clear();
  adminFlash($_SESSION, 'success', 'Saved the email settings.');
} catch (SecretException $e) {
  error_log('status-page: email password not saved: ' . $e->getMessage());
  adminFlash($_SESSION, 'danger', 'The password could not be encrypted, so the email settings were not saved. ' . $e->getMessage());
} catch (PDOException $e) {
  error_log('status-page: email settings update failed: ' . $e->getMessage());
  adminFlash($_SESSION, 'danger', 'The email settings could not be saved.');
}
adminFinish('emailsettings');
