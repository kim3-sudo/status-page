# Status Page

A simple status page client running a modern software dependency stack.

This software is *very* sloppily written in some places. Function over form. Large amounts of it could be cleaned up and better documented. For one, moving most of it to object-oriented code from procedural style would be a good start. It's on the ol' to-do list of things that will probably never happen, but I'm open to PRs - just see the [Contributing guidelines](https://github.com/kim3-sudo/status-page/blob/main/CONTRIBUTING.md) before submitting your PR so it shows up correctly.

I'm not gonna push a KoFi or sponsorship on this project. That's not its purpose. It's to be useful. If you want to be helpful, contribute, don't donate. If you have gobs of money, give it to the [IRC](https://www.rescue.org/) instead.

## Accessibility

This software aims to be accessible to the WCAG 2.1 level A guidelines for accessibility. It also fulfills some of the level AA guidelines but is not fully AA compliant.

Requests to improve the accessibility of the software should be submitted as a GitHub issue.

## License

The code in this repository is licensed under the [MIT License](https://github.com/kim3-sudo/status-page/blob/main/LICENSE) by Sejin Kim.

## Prerequisites

- Operating System
  + Rocky Linux (>=9) OR
  + CentOS Linux (>=7) OR
  + RHEL (>=7) OR
  + Unofficial support: Ubuntu Server (>=20.04 LTS)
  + Unofficial support: Debian Server (>=12)
  + Unofficial support: Fedora Server (>=38)
- Web Server
  + Apache (=2) OR
  + Nginx (1.20-1.21)
- PHP Processors
  + PHP (>=8.1) AND
  + the `pdo` extension, plus `pdo_mysql` for MySQL/MariaDB or `pdo_pgsql` for PostgreSQL
- Composer
- SQL Database (pick one)
  + MariaDB (>=10.5) OR
  + MySQL (>=8) OR
  + PostgreSQL (>=14), with the database created using UTF8 encoding

Windows, macOS, and other types of Linux (including Ubuntu Server) are not officially supported, but you may have success with these operating systems. Future official support for these operating systems may be added in the future. Unofficial support indicates that the software may work, but it has not been officially validated.

NOTE: Version >0.1.0 (Depolo) requires PHP version 8.1. Previous versions only required PHP version 8.0.

The test suite was run on PHP 8.4 and 8.5, against MariaDB 13 and PostgreSQL 16. PHP 8.1 to 8.3 and older database releases have not been tested with this version.

## Installation

1. Install the prerequisites.
2. Clone the repository into your web directory, probably `/var/www/html`.
```bash
git clone https://github.com/kim3-sudo/status-page.git
```
3. Use Composer to install the external package dependencies, pinned by `composer.lock`.
```bash
composer install
```
4. In MySQL, MariaDB, or PostgreSQL, create a database and a user with at least `CREATE`, `DROP`, `INSERT`, `DELETE`, `SELECT`, and `UPDATE` privileges. For PostgreSQL, the database must use UTF8 encoding. Remember, scoping your permissions is better for security!
5. In a web browser, navigate to your web directory, into the `install` directory - for example, https://your-host.tld/install.
6. Choose the database engine (MySQL/MariaDB or PostgreSQL), provide the connection details on the installation page, then press *Install Now*.
7. The installer will create the database schema and generate a config file. Place the config file into a file called `config.php` inside of the `templates` directory. An example file is provided under `templates/config.php.template`, but you don't have to use this if you copy the file over.
8. Clean up by removing the entire `install` directory.
9. :tada:

## Upgrading

Some database upgrades cannot be undone. Version 0.3.1 removes the plaintext API keys, and version 0.3.2 drops two columns that are no longer used. Once `php upgrade.php` has applied 0.3.1 or 0.3.2, an older release cannot run against the database. Back up first and keep the backup until you have confirmed the new version works. Version 0.3.3 only adds a table and a column, so an older release can still run. Every existing admin keeps the permissions they had. A superuser can narrow them afterwards. Version 0.4.0 (Black Creek) only adds tables and settings, so an older release can still run. Admins who manage services receive the new `monitors:manage` permission. A superuser can narrow it afterwards.

To upgrade an existing install in place:

1. Back up your database first. Migrations are written to be safe to re-run, but a restore point is still the only way back from 0.3.1 or 0.3.2.
2. Pull the new version into your web directory.
```bash
git pull
```
3. Update Composer dependencies.
```bash
composer install
```
4. Run the upgrade script from the command line on the server. This applies any pending database migrations and updates the recorded software/database version — it is safe to re-run if it's interrupted partway through.
```bash
php upgrade.php
```
   If the same API key is stored twice, the 0.3.1 migration stops and changes nothing. Delete one of the two entries in the admin portal (Service API Keys or My API keys). The remaining entry keeps the key working. Then run `php upgrade.php` again.
5. If the script reports that no superuser exists, it prints the SQL to grant one. Only a superuser can change the audit policy.
6. Schedule the audit log cleanup (see [Audit log retention](#audit-log-retention)).

## Configuration

By in large, configuration is handled in the software itself, rather than in local configuration files. When you installed the software, you should have set a **root password**. This password is different from the root of the server that the software is running on. Use this, along with the `root@localhost` **username** to log into the **admin portal**. Then, on the left-side, go to **System Settings**. Here, you can set individual system settings by entering the parameter, then clicking on **Submit** to save the setting.

## API

The status API (`api/service`) and the incident API (`api/incident`) authenticate with an API key. Create a key in the admin portal under **Service API Keys**. The key is shown once, and only a hash of it is stored, so a lost key cannot be recovered. Create a new one instead.

Send the key in the `Authorization` header:

```bash
curl -H "Authorization: Bearer YOUR_API_KEY" https://your-host.tld/api/service/
```

Earlier releases took the key from an `authkey` URL parameter. That still works in this release, and each use writes a warning to the audit log. It is deprecated because URLs are written to web server logs. Move your clients to the header before the next release removes it. The incident API's POST form also still accepts an `authkey` field.

If Apache passes PHP through CGI or FastCGI, it does not forward the `Authorization` header by default. Add `CGIPassAuthorization On` to the virtual host. With nginx and PHP-FPM, add `fastcgi_param HTTP_AUTHORIZATION $http_authorization;` to the PHP location block.

The incident API's list response still includes `incident_describes_ids`, a comma-separated list of affected service IDs. It is now built from the `incident_service` table. Service status (`service_status_short`) is no longer stored; it is computed when the API is called.

### REST API (version 1)

Version 1 of the API lives under `/api/v1`. It reads and writes services, service groups, incidents, updates and maintenance, and it returns JSON. The full reference is in [`docs/api/index.html`](docs/api/index.html) (also served at `/docs/api/`). It is built from [`docs/api/openapi.yaml`](docs/api/openapi.yaml).

Authenticate with the `Authorization` header only. Version 1 refuses keys in a URL or a form field.

```bash
curl -H "Authorization: Bearer YOUR_API_KEY" https://your-host.tld/api/v1/services
```

Each key has permissions (scopes), and a key can only use the permissions its owner holds. The endpoints need `status:read`, `services:read`, `incidents:read` or `incidents:write`. Every account can read the status, services and incidents. Creating or changing incidents needs `incidents:write`.

`/api/v1` needs a rewrite to `api/v1/index.php`. Apache uses the `.htaccess` file in that directory, which needs `AllowOverride` enabled. With nginx, add this to the server block:

```nginx
location /api/v1/ {
    try_files $uri /api/v1/index.php?$query_string;
}
```

To rebuild the reference after editing the spec, run `npm install` once, then `npm run docs:build`. `npm run docs:lint` checks the spec.

## Monitoring

A monitor checks another application's address on a schedule. When the checks fail, or the application answers slowly, the status page marks the service it reports on as degraded or down, before the application is fully down. The monitor's owner gets an email when the state changes. Monitors are managed under Monitoring in the admin portal. This needs the `monitors:manage` permission.

A check is an HTTP GET. It passes when the response is 200 to 399 within the timeout. Each monitor has four settings:

- **Degraded after** failed checks in a row (default 2). This is the early warning.
- **Down after** failed checks in a row (default 4).
- **Slow after** a response time in milliseconds (default 2000). Three slow checks in a row mark the service degraded.
- **Post incidents**. When this is on, the monitor opens an incident on the status page and emails subscribers. When a check passes again, the incident is resolved.

Only `http` and `https` addresses are accepted, and they may not contain a username or password. The server makes these requests itself, so a monitor can reach addresses that only the server can see. Give `monitors:manage` only to people you trust with that.

Checks run from cron. Add this line:

```
* * * * *  php /var/www/html/monitor-run.php
```

The script refuses web requests. A lock file stops a slow run from overlapping the next one. Each monitor is checked at its own interval, not on every run.

## Email

Email carries three things: updates to public subscribers, confirmation links, and monitor alerts to the account that owns each monitor. Set it up under System Settings, then Email settings:

1. Choose an outgoing mail method. `SMTP server` is the usual choice. `Local sendmail` uses the server's own mail program.
2. Enter the SMTP host, port and encryption. Save, then use **Send a test email to my account** to check it.
3. Enter the public address of the status page. Subscriptions stay closed until this is set, because the links in each email are built from it.

Messages are queued in the database and sent from cron. Add this line:

```
* * * * *  php /var/www/html/send-notifications.php
```

If a message cannot be delivered, it is retried with a delay that doubles each time, from one minute up to four hours. After six failed attempts it is marked failed and stays in the queue for inspection. The script leaves the queue alone while email is off or incomplete, and says why.

The SMTP password is stored in the `settings` table. To keep it out of the database, define `MAIL_PASSWORD` in `templates/config.php`. When it is defined, the password field on the Email page is ignored.

Visitors subscribe from a form on the status page. The form sends a confirmation link, valid for seven days. An address receives updates only after it confirms. Each email has an unsubscribe link, which asks for a button press before it acts. Each address can receive at most one confirmation every ten minutes.

## Secrets

Two secrets are stored in the database: the SMTP password, and each administrator's two-factor (TOTP) secret. Both are encrypted with AES-256-GCM before they are stored. Each value is bound to the setting or user it belongs to, so a copied value does not decrypt elsewhere.

The key is created when you run `php upgrade.php` to 0.4.1, or the first time a secret is saved. It lives in `templates/secrets.php`, and the file returns the key as a PHP value, so a web request for it shows nothing. The file is created readable only by its owner. To keep the key elsewhere, define `SECRETS_KEY_FILE` in `templates/config.php`.

**Back up the key file with your database.** Without it, the SMTP password cannot be read, and nobody who has two-factor sign-in can complete it. The site will not show a secret it cannot decrypt. Two-factor users would have to be re-enrolled by an administrator. Restoring a database backup without its matching key file has the same effect.

## Audit log retention

Every action is recorded in the `log` table. Entries older than the `log_retention_days` setting are removed by a command-line script. The default is 90 days. Set the value to `0` to keep everything. The setting lives in the `settings` table; it is not yet on the System Settings page.

Run the cleanup from cron, for example once a day:

```
15 3 * * *  php /var/www/html/prune-log.php
```

The script works only from the command line and refuses web requests.

## Software Versions

We use semantic versioning.