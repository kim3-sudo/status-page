<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Permission is hereby granted, free of charge, to any person obtaining a copy of 
  this software and associated documentation files (the “Software”), to deal in 
  the Software without restriction, including without limitation the rights to 
  use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies 
  of the Software, and to permit persons to whom the Software is furnished to do 
  so, subject to the following conditions:

  The above copyright notice and this permission notice shall be included in all 
  copies or substantial portions of the Software.

  THE SOFTWARE IS PROVIDED “AS IS”, WITHOUT WARRANTY OF ANY KIND, EXPRESS OR 
  IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, 
  FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE 
  AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER 
  LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, 
  OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE 
  SOFTWARE.
*/

// Single source of truth for the app's version numbers. install/run.php,
// install/index.php, and upgrade.php all read these constants instead of
// each hardcoding their own literal — the SAML integration previously
// shipped without either version being bumped because nothing enforced
// that they come from one place.

if (!defined('SOFTWARE_VERSION')) {
  define('SOFTWARE_VERSION', '1.3.0 (Black Creek)');
}

// DATABASE_VERSION tracks the schema/settings shape, independently of
// SOFTWARE_VERSION — a release can ship with no database changes at all.
// 0.2.0: SAML integration added expected `settings` rows; see
//        install/migrations/0.2.0.php.
// 0.3.0: UTC flag on incident updates, the incident_service join table, and
//        the audit_policy setting; see install/migrations/0.3.0.php.
// 0.3.1: API keys stored as SHA-256 hashes (the plaintext column is removed) and
//        the log_retention_days setting; see install/migrations/0.3.1.php.
// 0.3.2: services.service_status_short and incident.incident_describes_ids removed;
//        see install/migrations/0.3.2.php.
// 0.3.3: user_permissions table, apikeys.apikeys_scopes, and the grants that keep
//        existing admins' access unchanged; see install/migrations/0.3.3.php.
// 0.4.0: monitors, notification_queue and subscribers tables, the mail and site_url
//        settings, and the monitors:manage grant; see install/migrations/0.4.0.php.
// 0.4.1: monitors choose how their incidents are handled and which statuses to set;
//        secrets (SMTP password, TOTP secrets) are encrypted with a key file. See
//        install/migrations/0.4.1.php.
if (!defined('DATABASE_VERSION')) {
  define('DATABASE_VERSION', '0.4.1');
}
