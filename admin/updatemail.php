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
// The password is never written to the log, and this page never shows it back.
$parsed = mailSettingsFromInput($_POST);
if ($parsed['error'] !== null) {
  writeToLog($db, 'Refused email settings change', $_SESSION['id'], 'WARN');
  echo '<p class="text-danger">' . e($parsed['error']) . '</p>';
} elseif (defined('MAIL_PASSWORD') && array_key_exists('mail_password', $parsed['values'])) {
  unset($parsed['values']['mail_password']);
  echo '<p>The password is set in templates/config.php, so the password field was ignored.</p>';
}

if ($parsed['error'] === null) {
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
    echo '<p>Saved the email settings.</p>';
  } catch (SecretException $e) {
    error_log('status-page: email password not saved: ' . $e->getMessage());
    echo '<p class="text-danger">Error: the password could not be encrypted. ' . e($e->getMessage()) . '</p>';
  } catch (PDOException $e) {
    error_log('status-page: email settings update failed: ' . $e->getMessage());
    echo '<p class="text-danger">Error: the email settings could not be saved.</p>';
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
