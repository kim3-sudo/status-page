<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Upgrades a 0.3.2 database to 0.3.3. Adds per-user permissions and API key scopes
// (lib/authz.php).
//
// 1. Creates user_permissions: one row per permission granted to a user. Superusers
//    hold every permission without rows here.
// 2. Adds apikeys.apikeys_scopes. NULL means the key carries its owner's permissions,
//    so every key that exists today keeps working unchanged.
// 3. Grants each existing non-superuser account the permissions in
//    AUTHZ_UPGRADE_GRANTS. Those are the permissions every admin already had, so no one
//    loses access in the upgrade. A superuser can narrow them afterwards.
//
// Every step checks whether it has already run, so re-running after an interrupted
// upgrade is safe.

require_once __DIR__ . '/../../lib/authz.php';

return function (Db $db): void {
  if (!$db->hasTable('user_permissions')) {
    if ($db->driver() === 'mysql') {
      $db->runScript(
        'CREATE TABLE IF NOT EXISTS user_permissions (
          user_id INT NOT NULL,
          permission VARCHAR(64) NOT NULL,
          PRIMARY KEY (user_id, permission),
          CONSTRAINT user_permissions_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
      );
    } else {
      $db->runScript(
        'CREATE TABLE IF NOT EXISTS user_permissions (
          user_id INTEGER NOT NULL REFERENCES users (user_id) ON DELETE CASCADE,
          permission VARCHAR(64) NOT NULL,
          PRIMARY KEY (user_id, permission)
        )'
      );
    }
  }

  if (!$db->hasColumn('apikeys', 'apikeys_scopes')) {
    $db->runScript('ALTER TABLE apikeys ADD COLUMN apikeys_scopes VARCHAR(512) DEFAULT NULL');
  }

  foreach ($db->all('SELECT user_id, user_issuperuser FROM users') as $user) {
    if (in_array($user['user_issuperuser'], [1, '1', true, 't', 'true'], true)) {
      continue;
    }
    foreach (AUTHZ_UPGRADE_GRANTS as $permission) {
      $db->upsert(
        'user_permissions',
        ['user_id' => (int)$user['user_id'], 'permission' => $permission],
        ['user_id', 'permission'],
        false
      );
    }
  }
};
