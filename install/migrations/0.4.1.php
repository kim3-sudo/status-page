<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Upgrades a 0.4.0 database to 0.4.1. Two changes:
//
// 1. Monitors choose how their incidents are handled. The old publish flag becomes
//    monitor_incident_mode: monitors that published become 'auto', and the rest become
//    'notify'. The new columns hold the status each state sets and the incident status.
// 2. Secrets are encrypted (lib/secrets.php). The encryption key file is created if it
//    is missing, and the SMTP password and every TOTP secret are encrypted in place.
//    Values that are already encrypted are left alone.
//
// Every step checks whether it has already run, so re-running after an interrupted
// upgrade is safe.

require_once __DIR__ . '/../../lib/secrets.php';

return function (Db $db): void {
  $columns = [
    'monitor_incident_mode' => "VARCHAR(8) NOT NULL DEFAULT 'notify'",
    'monitor_degraded_severity' => "VARCHAR(3) NOT NULL DEFAULT 'DEG'",
    'monitor_down_severity' => "VARCHAR(3) NOT NULL DEFAULT 'MAJ'",
    'monitor_incident_status' => "VARCHAR(3) NOT NULL DEFAULT 'INV'",
  ];
  foreach ($columns as $name => $definition) {
    if (!$db->hasColumn('monitors', $name)) {
      $db->runScript("ALTER TABLE monitors ADD COLUMN $name $definition");
    }
  }

  if ($db->hasColumn('monitors', 'monitor_publish')) {
    // WHERE on the boolean itself works on both MySQL and PostgreSQL.
    $db->execute("UPDATE monitors SET monitor_incident_mode = 'auto' WHERE monitor_publish");
    $db->runScript('ALTER TABLE monitors DROP COLUMN monitor_publish');
  }

  // Creates the key file if it does not exist yet. Throws if it cannot be written, so the
  // upgrade stops before any secret is touched.
  secretsKeyForWriting();

  $password = $db->one("SELECT setting_value FROM settings WHERE setting_key = 'mail_password'");
  if ($password !== null && (string)$password['setting_value'] !== '' && !secretIsEncrypted((string)$password['setting_value'])) {
    $db->execute(
      'UPDATE settings SET setting_value = ? WHERE setting_key = ?',
      [secretStoreValue((string)$password['setting_value'], secretContextMailPassword()), 'mail_password']
    );
  }

  foreach ($db->all("SELECT user_id, user_totpsecret FROM users WHERE user_totpsecret IS NOT NULL AND user_totpsecret <> ''") as $user) {
    if (secretIsEncrypted((string)$user['user_totpsecret'])) {
      continue;
    }
    $db->execute(
      'UPDATE users SET user_totpsecret = ? WHERE user_id = ?',
      [secretStoreValue((string)$user['user_totpsecret'], secretContextTotp((int)$user['user_id'])), (int)$user['user_id']]
    );
  }
};
