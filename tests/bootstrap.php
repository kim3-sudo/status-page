<?php
require_once __DIR__ . '/../vendor/autoload.php';

define('PROJECT_ROOT', dirname(__DIR__));

require_once PROJECT_ROOT . '/lib/db.php';
require_once PROJECT_ROOT . '/lib/html.php';
require_once PROJECT_ROOT . '/lib/status.php';
require_once PROJECT_ROOT . '/lib/time.php';
require_once PROJECT_ROOT . '/lib/uptime.php';
require_once PROJECT_ROOT . '/lib/audit.php';
require_once PROJECT_ROOT . '/lib/apikeys.php';
require_once PROJECT_ROOT . '/lib/status_model.php';
require_once PROJECT_ROOT . '/lib/sanitize.php';
require_once PROJECT_ROOT . '/lib/incidents.php';
require_once PROJECT_ROOT . '/lib/notifications.php';
require_once PROJECT_ROOT . '/lib/monitor.php';
require_once PROJECT_ROOT . '/lib/secrets.php';

// Tests never touch the real key file. Each test process gets its own temporary one.
if (!defined('SECRETS_KEY_FILE')) {
    define('SECRETS_KEY_FILE', sys_get_temp_dir() . '/status-page-test-' . getmypid() . '-secrets.php');
    register_shutdown_function(static function (): void {
        @unlink(SECRETS_KEY_FILE);
    });
}
