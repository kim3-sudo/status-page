# Changelog

## Unreleased

### Changed

- The admin portal opens on an overview. It lists open incidents and planned maintenance, the monitors that are not passing, and a warning when enabled monitors are overdue for a check, which usually means cron is not running `monitor-run.php`.
- An action returns to the panel it was taken in, with a message above the panels. Before, each action ended on its own result page. A refused form keeps what was typed, so it can be corrected without retyping. Messages that concern another panel link to it.
- The open panel is kept in the URL, so a reload or a shared link opens the same panel.
- Monitors: the edit form opens in a dialog, deleting a monitor asks for confirmation, and the last check time and its result are in separate columns. The cron line moved into a "How checks run" section.
- Post-Event Summaries and Monitors are top-level items in the menu. The "Email" item is now "Email settings", and the personal keys item is now "My API keys".
- On a phone the menu collapses behind a Menu button.
- Adding or planning an incident: each service group has a Select all button.
- The new service API key, a rotated personal key, the temporary password for a new user, and TOTP enrollment are still shown once on their own page. They are not kept in the session.

### Fixed

- The change-password form gave the wrong reason. A correct old password was reported as not correct, and a wrong old password with a long enough new password was reported as too short.

## 1.3.0 (Black Creek)

Database version 0.4.1. Software version 1.3.0 (Black Creek) (`lib/version.php`).

This release also includes the 0.3.3 changes listed below.

### Added

- Monitors (`lib/monitor.php`, `monitor-run.php`). A monitor checks an address over HTTP(S) on a schedule. It marks the service degraded after a few failed checks, down after more, and degraded when responses are slow. Every state change emails the owner. In automatic mode it also opens, updates or resolves an incident. Manage them under Monitoring in the admin portal (`monitors:manage`).
- Email (`lib/mailer.php`, `lib/notifications.php`, `send-notifications.php`). Outgoing mail uses PHPMailer 7.5 over SMTP or sendmail. Messages are queued in a transactional outbox, so a message is queued only if the change that caused it is saved. Failed sends are retried with backoff, and given up after six attempts. Configure it under System Settings, then Email. Send a test message from there.
- Public subscribers. A visitor subscribes from the status page and must confirm the address. Confirmed subscribers receive each new incident, update and planned maintenance, with an unsubscribe link in every email.
- Migration 0.4.0 (`install/migrations/0.4.0.php`) adds the `monitors`, `notification_queue` and `subscribers` tables and the mail settings. It keeps any existing setting values. It grants `monitors:manage` to existing admins who hold `services:write`.
- `MAIL_PASSWORD` in `templates/config.php` keeps the SMTP password out of the database.
- Monitors choose how their incidents are handled: notify only, or mark the status page automatically. In automatic mode, each monitor sets the status for the degraded and down states (degraded, minor outage or major outage), and the incident status (investigating, identified or monitoring).
- Secrets are encrypted at rest. The SMTP password and every TOTP secret are encrypted with AES-256-GCM, using a key in `templates/secrets.php` (or `SECRETS_KEY_FILE`). Each value is bound to its setting or user. See the README, Secrets.

### Changed

- Deleting a service that a monitor reports on is refused, the same as one with incident history.
- Migration 0.4.1 replaces the monitor publish flag with the handling mode. Existing monitors that published keep marking the status page automatically.
- The public status page shows a subscribe form once the public address is set.
- The admin API guide is the OpenAPI reference (`docs/api/index.html`, rendered by Redocly). The hand-written modal that described older endpoints is removed, and the API Keys pages link to the reference.
- `composer.json` requires `phpmailer/phpmailer` ^7.5.

### Fixed

- The two-factor sign-in wrote the first 14 characters of the TOTP secret into the audit log. It no longer logs any part of the secret.

#### From the 0.3.3 work: API and authorization

- REST API version 1 under `/api/v1` (`api/v1/index.php`, `lib/api_v1.php`). It covers status, service groups, services, incidents, incident updates and planned maintenance, with lists that filter and page, and it returns JSON with a consistent error format.
- API reference built from an OpenAPI 3.1 spec (`docs/api/openapi.yaml`) with Redocly. Build it with `npm run docs:build`; lint it with `npm run docs:lint`. The rendered page is `docs/api/index.html`.
- Authorization engine (`lib/authz.php`) on top of the existing authentication. It has a permission catalogue, denies by default, and reads each user's grants from the database on every request, so a revoked grant takes effect at once.
- Permissions for admin users: `incidents:write`, `services:write`, `pes:write`, `apikeys:manage`, `settings:manage`, `users:manage`, plus the superuser-only `users:credentials`, `users:grant` and `audit:policy`. Each admin page and action checks its permission. A user sees only the panels they may use.
- A superuser can set a user's permissions from the user's dialog (`admin/updateuserpermissions.php`).
- API keys can be scoped. The key form lists the permissions the admin holds, and a key can never have more than its owner.
- Migration 0.3.3 (`install/migrations/0.3.3.php`) adds the `user_permissions` table and `apikeys.apikeys_scopes`. It grants existing non-superuser admins the permissions they already had.
- Tests for the engine, the v1 router and validation, and a coverage test that fails when an admin entry point has no permission decision.

#### From the 0.3.3 work: changed

- Superuser-only actions (audit policy, changing other users' passwords, resetting their 2FA, and changing permissions) use the authorization engine. They no longer read the session's superuser flag. A session is still required, and it is checked against the database on every request.
- The legacy `api/incident` and `api/service` endpoints check permissions (`incidents:read`, `incidents:write`, `services:read`). Existing keys keep their owner's permissions, so they behave as before.
- A non-superuser can no longer change or delete a superuser account, and nobody can delete their own account.
- New admin accounts start with read-only API access. Other permissions are granted by a superuser.
- The service key revoke buttons list every service key. Before, they listed only the logged-in admin's own keys, which broke Revoke for keys created by others.
- The `api/v1` reference documents the permission each endpoint needs and the scopes a key can hold.

#### From the 0.3.3 work: fixed

- The per-user dialogs in the admin portal were rendered once for each user, which duplicated the service key dialogs. They are now rendered once.
- Keys and users shown in the admin portal are checked on the server, not only hidden in the page.

#### Upgrade notes for 0.3.3

- Back up the database, then run `php upgrade.php`. Migration 0.3.3 is additive. Existing admins keep their access.
- Node.js is only needed to rebuild the API reference. The site itself does not need it.
- Apache needs `AllowOverride` for `api/v1/.htaccess`, or the rewrite must go in the virtual host. nginx needs the `try_files` rule shown in the README.

### Upgrade notes

- Back up the database, then run `php upgrade.php`. Migration 0.4.0 is additive. Existing settings keep their values.
- Migration 0.4.1 creates the encryption key file. Back it up with the database. It encrypts the SMTP password and TOTP secrets in place.
- After `php upgrade.php`, set up email under System Settings, then add the `monitor-run.php` and `send-notifications.php` lines to cron. Email stays off until it is configured.

## 1.2.1 ("Wakatomika")

Database version 0.3.2 (unchanged). Software version 1.2.1 (Wakatomika) (`lib/version.php`).

### Added

- PostgreSQL support alongside MySQL and MariaDB. The installer asks which engine to use. Both engines use the same code, through the `Db` class (`lib/db.php`).
- Uptime and status are computed from incidents when they are read, so the status page, its badges, and the API always agree. Only major and minor outages count against uptime.
- Incident and maintenance writes run in one transaction, and their audit entries follow the audit policy. Under the default strict policy, a write that cannot be audited is rolled back.
- Audit policy setting (`audit_policy`): strict (the default) or soft. Only superusers can change it.
- HTML in incident updates is cleaned on write and again on display. Plain text is escaped.
- `Authorization: Bearer` header for the status and incident APIs.
- Audit log retention: the `log_retention_days` setting (default 90, `0` keeps everything) and the `prune-log.php` command-line script.
- Migration 0.3.1 stores API keys as SHA-256 hashes, and migration 0.3.2 removes two unused columns.
- Each incident is listed by its start time. Open incidents appear before resolved ones, and open incidents stay listed however old they are.
- The welcome message reappears when its text changes. "Don't show for 24 hours" is keyed to that text.

### Changed

- API key lookups use the stored hash. Keys are no longer stored in plain text.
- The `authkey` URL parameter is deprecated. It still works in this release, and each use writes a warning to the audit log. Use the `Authorization: Bearer` header.
- Time zone handling: stored times are UTC, marked with `incident_update_utc`. Existing rows stay site-local.
- Admin pages escape the values they display, including values inside form fields.
- The admin page fragments (`admin/page*.php` and the style guides) answer 404 when requested directly.
- `templates/_api.php` and `templates/_version.php` moved to `lib/api.php` and `lib/version.php`. Logic files no longer live in `templates/`.
- Scripts that ran inline are in `assets/js/script.js` (public and shared) and `assets/js/admin.js` (admin). Inline `onclick`, `onchange`, and `onkeyup` handlers were removed.
- The Google tag loads from `www.googletagmanager.com`.
- The audit log no longer records the first eight characters of a new API key. It records a fingerprint instead.

### Removed

- `services.service_status_short`. Status is derived, not stored.
- `incident.incident_describes_ids`. The incident API builds the same comma-separated field from `incident_service`.
- The 96-character limit on services per incident. It existed only to fit the removed CSV column.
- The empty `admin/pes.php` file.

### Fixed

- Accessibility (see `ACCESSIBILITY_AUDIT.md`): the text editors no longer trap the keyboard and have names; focus is visible on every control; status labels, Get Help and the footer links show on narrow screens; unnamed buttons, links and fields are labelled; page titles differ per page; and text contrast, headings and form grouping are corrected. Tab no longer indents inside the editors.
- Post-event summaries can be submitted again. The two required fields were hidden.
- API endpoints that could not run because of parse errors.
- SQL injection through the `service_id` parameter of the service API.
- Unchecked service IDs in the incident API's POST.
- Uptime could fall below 0% or go outside the 0-100 range. The status page could also crash on a `min()` call over an empty list.
- Resolving one of two open incidents no longer clears a service that the other incident still affects.
- The maintenance banner was chosen at random between windows. It now follows the active maintenance window.
- Admin pages escape stored text. Before, a setting containing a quote could break out of a form field.
- The "Details" modal for each service group showed the first group.
- A misspelled `data-bs-dismiss` attribute stopped the close button of the API key deletion dialog from working.
- The "change own password" form checked a field it never sent, so a mismatch got the wrong message.
- The search box matched only the first service in each group.

### Upgrade notes

- Back up the database before upgrading. Migrations 0.3.1 and 0.3.2 cannot be reversed.
- Run `php upgrade.php` from the command line. It is safe to run again.
- Update clients to send the API key in the `Authorization` header before the next release removes the URL parameter.
- Configure Apache (`CGIPassAuthorization On`) or nginx (`fastcgi_param HTTP_AUTHORIZATION`) so PHP receives the header. See the README.
- Schedule `prune-log.php` from cron, or set `log_retention_days` to `0`.
- If no superuser exists, the upgrade prints the SQL to create one.
- If any API key is stored twice, migration 0.3.1 stops. Delete one of the duplicate entries and run the upgrade again.

## 0.0.1c ("Burtnett")

- Updated the installer to show successful installation message. Previous messaging indicating successful installation was possibly ambiguous.
- Update the table reference in the PES query to use the `pes` table instead of the `post_event_summary` table. Previous attempts to add a PES were unsuccessful as the table name was incorrect. Instead, a SQL error message was thrown and the PES was not saved.

## 0.0.1b ("Grove Church")

- Updated the installer to drop foreign-key constraints before attempting to drop tables. Previous behavior was the installer failing on the table drop stage of installation due to a foreign key constraint. Instead, all foreign keys are dropped before the installer attempts to drop any tables.
- Updated the README to reflect an email-format for the root user. Previous documentation indicated that the root user login was just `root`, where it should have been `root@localhost`.

## 0.0.1a ("Hopewell")

- Initial commit

## Updating Version Numbers

On a new version release, the database schema is updated (under `settings`), the installer form will report that it is installing a new version, the installer runner will insert a new version number into the database, and a new release will be published in the repository. 
