-- Status Page schema for MySQL and MariaDB. Used by install/run.php on FRESH
-- installs only: it drops and recreates every table. Upgrades of existing
-- installs go through install/migrations/ instead. Keep this file in step with
-- install/schema/pgsql.sql.
--
-- Timestamps are stored in UTC for rows where incident_update_utc is true.
-- Rows without that flag are site-local (see lib/time.php).

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS monitors, notification_queue, subscribers, incident_service, incident_update, incident, services, servicegroups,
  service_status, incident_status, pes, settings, apikeys, user_permissions, users, log;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE log (
  log_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  log_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
  log_entry VARCHAR(140),
  log_user_id INT NOT NULL,
  log_type VARCHAR(4) DEFAULT 'INFO'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  user_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  user_first_name VARCHAR(64) DEFAULT NULL,
  user_last_name VARCHAR(64) DEFAULT NULL,
  user_email VARCHAR(100) DEFAULT NULL,
  user_password VARCHAR(255) DEFAULT NULL,
  user_issuperuser BOOLEAN DEFAULT FALSE,
  user_totpenabled BOOLEAN DEFAULT FALSE,
  user_totpsecret VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissions granted to non-superuser accounts (lib/authz.php). Superusers hold every
-- permission without rows here.
CREATE TABLE user_permissions (
  user_id INT NOT NULL,
  permission VARCHAR(64) NOT NULL,
  PRIMARY KEY (user_id, permission),
  CONSTRAINT user_permissions_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  setting_key VARCHAR(32) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(1337) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pes (
  pes_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  pes_issue_summary VARCHAR(5000) DEFAULT NULL,
  pes_issue_service_impact VARCHAR(5000) DEFAULT NULL,
  pes_date DATE DEFAULT curdate(),
  pes_title VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE incident_status (
  incident_status_code VARCHAR(3) NOT NULL PRIMARY KEY,
  incident_status_description VARCHAR(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_status (
  service_status_code VARCHAR(3) NOT NULL PRIMARY KEY,
  service_status_description VARCHAR(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE servicegroups (
  servicegroup_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  servicegroup_name VARCHAR(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE services (
  service_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  service_name VARCHAR(64) DEFAULT NULL,
  servicegroup_id INT DEFAULT NULL,
  service_description VARCHAR(144) DEFAULT NULL,
  service_link VARCHAR(120) DEFAULT NULL,
  KEY servicegroup_id (servicegroup_id),
  CONSTRAINT services_ibfk_1 FOREIGN KEY (servicegroup_id) REFERENCES servicegroups (servicegroup_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which services an incident affects is stored in incident_service. Service status
-- is derived from incidents when it is read, so services has no status column.
CREATE TABLE incident (
  incident_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  incident_date DATE DEFAULT curdate(),
  incident_description VARCHAR(255) DEFAULT NULL,
  incident_status_short VARCHAR(3) DEFAULT NULL,
  KEY incident_status_short (incident_status_short),
  CONSTRAINT incident_ibfk_1 FOREIGN KEY (incident_status_short) REFERENCES incident_status (incident_status_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE incident_update (
  incident_update_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  incident_update_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
  incident_update_status_short VARCHAR(3) DEFAULT NULL,
  incident_update_description VARCHAR(2000) DEFAULT NULL,
  incident_update_incident_id INT DEFAULT NULL,
  incident_update_is_planned_maint VARCHAR(2) DEFAULT NULL,
  incident_update_utc BOOLEAN NOT NULL DEFAULT FALSE,
  KEY incident_update_status_short (incident_update_status_short),
  KEY incident_update_incident_id (incident_update_incident_id),
  CONSTRAINT incident_update_ibfk_1 FOREIGN KEY (incident_update_status_short) REFERENCES incident_status (incident_status_code),
  CONSTRAINT incident_update_ibfk_2 FOREIGN KEY (incident_update_incident_id) REFERENCES incident (incident_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX incident_update_incident_time ON incident_update (incident_update_incident_id, incident_update_timestamp);

-- Which services an incident affects, and how severely. One row per pair.
CREATE TABLE incident_service (
  incident_id INT NOT NULL,
  service_id INT NOT NULL,
  severity VARCHAR(3) NOT NULL DEFAULT 'MIN',
  PRIMARY KEY (incident_id, service_id),
  KEY incident_service_service_id (service_id),
  CONSTRAINT incident_service_ibfk_1 FOREIGN KEY (incident_id) REFERENCES incident (incident_id),
  CONSTRAINT incident_service_ibfk_2 FOREIGN KEY (service_id) REFERENCES services (service_id),
  CONSTRAINT incident_service_ibfk_3 FOREIGN KEY (severity) REFERENCES service_status (service_status_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE apikeys (
  apikeys_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  apikeys_user_id INT DEFAULT NULL,
  apikeys_key_hash VARCHAR(64) DEFAULT NULL,
  apikeys_nickname VARCHAR(128) DEFAULT NULL,
  apikeys_is_personal BOOLEAN DEFAULT NULL,
  apikeys_scopes VARCHAR(512) DEFAULT NULL,
  UNIQUE KEY apikeys_key_hash_unique (apikeys_key_hash),
  CONSTRAINT users_ibfk_9 FOREIGN KEY (apikeys_user_id) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Monitors check other applications over HTTP(S). A monitor drives the state of one
-- service: its state moves between OPE, DEG and MAJ as checks pass or fail.
-- monitor_next_check and the other timestamps are Unix epoch seconds.
CREATE TABLE monitors (
  monitor_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  monitor_name VARCHAR(64) NOT NULL,
  monitor_url VARCHAR(255) NOT NULL,
  monitor_service_id INT NOT NULL,
  monitor_owner_user_id INT DEFAULT NULL,
  monitor_enabled BOOLEAN NOT NULL DEFAULT TRUE,
  monitor_incident_mode VARCHAR(8) NOT NULL DEFAULT 'notify',
  monitor_degraded_severity VARCHAR(3) NOT NULL DEFAULT 'DEG',
  monitor_down_severity VARCHAR(3) NOT NULL DEFAULT 'MAJ',
  monitor_incident_status VARCHAR(3) NOT NULL DEFAULT 'INV',
  monitor_interval_seconds INT NOT NULL DEFAULT 60,
  monitor_timeout_seconds INT NOT NULL DEFAULT 10,
  monitor_degrade_after INT NOT NULL DEFAULT 2,
  monitor_down_after INT NOT NULL DEFAULT 4,
  monitor_slow_ms INT NOT NULL DEFAULT 2000,
  monitor_state VARCHAR(3) NOT NULL DEFAULT 'OPE',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Outgoing email. Rows are written inside the transaction that causes them, then sent
-- by send-notifications.php. A row that keeps failing is marked FAILED.
CREATE TABLE notification_queue (
  notification_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  notification_recipient VARCHAR(255) NOT NULL,
  notification_subject VARCHAR(255) NOT NULL,
  notification_body TEXT NOT NULL,
  notification_status VARCHAR(8) NOT NULL DEFAULT 'PENDING',
  notification_attempts INT NOT NULL DEFAULT 0,
  notification_next_attempt BIGINT NOT NULL DEFAULT 0,
  notification_last_error VARCHAR(255) DEFAULT NULL,
  notification_created BIGINT NOT NULL,
  notification_sent BIGINT DEFAULT NULL,
  KEY notification_due (notification_status, notification_next_attempt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Public subscribers. A subscriber receives incident emails only after confirming the
-- address, and can unsubscribe at any time using the token in each email.
CREATE TABLE subscribers (
  subscriber_id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
  subscriber_email VARCHAR(255) NOT NULL,
  subscriber_token VARCHAR(64) NOT NULL,
  subscriber_token_issued BIGINT NOT NULL,
  subscriber_confirmed BIGINT DEFAULT NULL,
  subscriber_unsubscribed BIGINT DEFAULT NULL,
  subscriber_created BIGINT NOT NULL,
  UNIQUE KEY subscriber_email_unique (subscriber_email),
  UNIQUE KEY subscriber_token_unique (subscriber_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO incident_status (incident_status_code, incident_status_description) VALUES
  ('IDE', 'Identified'), ('INV', 'Investigating'), ('MON', 'Monitoring'),
  ('PLA', 'Planned Maintenance'), ('RES', 'Resolved');

INSERT INTO service_status (service_status_code, service_status_description) VALUES
  ('DEG', 'Degraded'), ('MAJ', 'Major Outage'), ('MIN', 'Minor Outage'),
  ('OPE', 'Operational'), ('PLA', 'Planned Maintenance');
