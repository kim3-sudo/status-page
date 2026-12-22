<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Upgrades a 0.3.3 database to 0.4.0 (Black Creek). Adds monitors, email notifications
// and public subscribers.
//
// 1. Creates monitors, notification_queue and subscribers.
// 2. Adds the mail and site_url settings with their defaults. Existing values are kept.
//    Mail is off by default, so nothing is sent until an admin configures it.
// 3. Grants monitors:manage to each existing non-superuser account that already holds
//    services:write. Those are the admins who run the status page's services, so they
//    keep the ability to manage monitors for them. Anyone else can be granted it later.
//
// Every step checks whether it has already run, so re-running after an interrupted
// upgrade is safe.

require_once __DIR__ . '/../../lib/authz.php';
require_once __DIR__ . '/../../lib/mailer.php';

return function (Db $db): void {
  if ($db->driver() === 'mysql') {
    $db->runScript(
      'CREATE TABLE IF NOT EXISTS monitors (
        monitor_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
        monitor_name VARCHAR(64) NOT NULL,
        monitor_url VARCHAR(255) NOT NULL,
        monitor_service_id INT NOT NULL,
        monitor_owner_user_id INT DEFAULT NULL,
        monitor_enabled BOOLEAN NOT NULL DEFAULT TRUE,
        monitor_publish BOOLEAN NOT NULL DEFAULT TRUE,
        monitor_interval_seconds INT NOT NULL DEFAULT 60,
        monitor_timeout_seconds INT NOT NULL DEFAULT 10,
        monitor_degrade_after INT NOT NULL DEFAULT 2,
        monitor_down_after INT NOT NULL DEFAULT 4,
        monitor_slow_ms INT NOT NULL DEFAULT 2000,
        monitor_state VARCHAR(3) NOT NULL DEFAULT \'OPE\',
        monitor_failures INT NOT NULL DEFAULT 0,
        monitor_slow_checks INT NOT NULL DEFAULT 0,
        monitor_incident_id INT DEFAULT NULL,
        monitor_next_check BIGINT NOT NULL DEFAULT 0,
        monitor_last_checked BIGINT DEFAULT NULL,
        monitor_last_latency_ms INT DEFAULT NULL,
        monitor_last_http_status INT DEFAULT NULL,
        monitor_last_error VARCHAR(255) DEFAULT NULL,
        KEY monitors_due (monitor_enabled, monitor_next_check),
        KEY monitors_service (monitor_service_id),
        CONSTRAINT monitors_service_fk FOREIGN KEY (monitor_service_id) REFERENCES services (service_id),
        CONSTRAINT monitors_owner_fk FOREIGN KEY (monitor_owner_user_id) REFERENCES users (user_id) ON DELETE SET NULL,
        CONSTRAINT monitors_state_fk FOREIGN KEY (monitor_state) REFERENCES service_status (service_status_code),
        CONSTRAINT monitors_incident_fk FOREIGN KEY (monitor_incident_id) REFERENCES incident (incident_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $db->runScript(
      'CREATE TABLE IF NOT EXISTS notification_queue (
        notification_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
        notification_recipient VARCHAR(255) NOT NULL,
        notification_subject VARCHAR(255) NOT NULL,
        notification_body TEXT NOT NULL,
        notification_status VARCHAR(8) NOT NULL DEFAULT \'PENDING\',
        notification_attempts INT NOT NULL DEFAULT 0,
        notification_next_attempt BIGINT NOT NULL DEFAULT 0,
        notification_last_error VARCHAR(255) DEFAULT NULL,
        notification_created BIGINT NOT NULL,
        notification_sent BIGINT DEFAULT NULL,
        KEY notification_due (notification_status, notification_next_attempt)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $db->runScript(
      'CREATE TABLE IF NOT EXISTS subscribers (
        subscriber_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
        subscriber_email VARCHAR(255) NOT NULL,
        subscriber_token VARCHAR(64) NOT NULL,
        subscriber_token_issued BIGINT NOT NULL,
        subscriber_confirmed BIGINT DEFAULT NULL,
        subscriber_unsubscribed BIGINT DEFAULT NULL,
        subscriber_created BIGINT NOT NULL,
        UNIQUE KEY subscriber_email_unique (subscriber_email),
        UNIQUE KEY subscriber_token_unique (subscriber_token)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
  } else {
    $db->runScript(
      'CREATE TABLE IF NOT EXISTS monitors (
        monitor_id SERIAL PRIMARY KEY,
        monitor_name VARCHAR(64) NOT NULL,
        monitor_url VARCHAR(255) NOT NULL,
        monitor_service_id INTEGER NOT NULL REFERENCES services (service_id),
        monitor_owner_user_id INTEGER DEFAULT NULL REFERENCES users (user_id) ON DELETE SET NULL,
        monitor_enabled BOOLEAN NOT NULL DEFAULT TRUE,
        monitor_publish BOOLEAN NOT NULL DEFAULT TRUE,
        monitor_interval_seconds INTEGER NOT NULL DEFAULT 60,
        monitor_timeout_seconds INTEGER NOT NULL DEFAULT 10,
        monitor_degrade_after INTEGER NOT NULL DEFAULT 2,
        monitor_down_after INTEGER NOT NULL DEFAULT 4,
        monitor_slow_ms INTEGER NOT NULL DEFAULT 2000,
        monitor_state VARCHAR(3) NOT NULL DEFAULT \'OPE\' REFERENCES service_status (service_status_code),
        monitor_failures INTEGER NOT NULL DEFAULT 0,
        monitor_slow_checks INTEGER NOT NULL DEFAULT 0,
        monitor_incident_id INTEGER DEFAULT NULL REFERENCES incident (incident_id),
        monitor_next_check BIGINT NOT NULL DEFAULT 0,
        monitor_last_checked BIGINT DEFAULT NULL,
        monitor_last_latency_ms INTEGER DEFAULT NULL,
        monitor_last_http_status INTEGER DEFAULT NULL,
        monitor_last_error VARCHAR(255) DEFAULT NULL
      )'
    );
    $db->runScript('CREATE INDEX IF NOT EXISTS monitors_due ON monitors (monitor_enabled, monitor_next_check)');
    $db->runScript('CREATE INDEX IF NOT EXISTS monitors_service ON monitors (monitor_service_id)');
    $db->runScript(
      'CREATE TABLE IF NOT EXISTS notification_queue (
        notification_id SERIAL PRIMARY KEY,
        notification_recipient VARCHAR(255) NOT NULL,
        notification_subject VARCHAR(255) NOT NULL,
        notification_body TEXT NOT NULL,
        notification_status VARCHAR(8) NOT NULL DEFAULT \'PENDING\',
        notification_attempts INTEGER NOT NULL DEFAULT 0,
        notification_next_attempt BIGINT NOT NULL DEFAULT 0,
        notification_last_error VARCHAR(255) DEFAULT NULL,
        notification_created BIGINT NOT NULL,
        notification_sent BIGINT DEFAULT NULL
      )'
    );
    $db->runScript('CREATE INDEX IF NOT EXISTS notification_due ON notification_queue (notification_status, notification_next_attempt)');
    $db->runScript(
      'CREATE TABLE IF NOT EXISTS subscribers (
        subscriber_id SERIAL PRIMARY KEY,
        subscriber_email VARCHAR(255) NOT NULL UNIQUE,
        subscriber_token VARCHAR(64) NOT NULL UNIQUE,
        subscriber_token_issued BIGINT NOT NULL,
        subscriber_confirmed BIGINT DEFAULT NULL,
        subscriber_unsubscribed BIGINT DEFAULT NULL,
        subscriber_created BIGINT NOT NULL
      )'
    );
  }

  foreach (mailDefaultSettings() as $key => $default) {
    $existing = $db->one('SELECT setting_key FROM settings WHERE setting_key = ?', [$key]);
    if ($existing === null) {
      $db->upsert('settings', ['setting_key' => $key, 'setting_value' => $default], ['setting_key'], false);
    }
  }

  foreach ($db->all('SELECT u.user_id, u.user_issuperuser FROM users u INNER JOIN user_permissions p ON p.user_id = u.user_id AND p.permission = ?', ['services:write']) as $user) {
    if (in_array($user['user_issuperuser'], [1, '1', true, 't', 'true'], true)) {
      continue;
    }
    $db->upsert(
      'user_permissions',
      ['user_id' => (int)$user['user_id'], 'permission' => 'monitors:manage'],
      ['user_id', 'permission'],
      false
    );
  }
};
