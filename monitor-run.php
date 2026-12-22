<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Runs the monitor checks that are due, and records any change of state. Run it from
// cron every minute:
//
//   * * * * *  php /path/to/status-page/monitor-run.php
//
// A lock file stops a slow run from overlapping the next one. CLI only.

if (php_sapi_name() !== 'cli') {
  http_response_code(403);
  die('This script must be run from the command line: php monitor-run.php');
}

require_once __DIR__ . '/lib/bootstrap.php';

$lockfile = sys_get_temp_dir() . '/status-page-monitor.lock';
$lock = fopen($lockfile, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
  echo "Another monitor run is still in progress.\n";
  exit(0);
}

$counts = monitorRunDue($db, $siteZone, 'monitorHttpCheck', time());
echo "Checked {$counts['checked']} monitor(s); {$counts['changed']} changed state; {$counts['errors']} error(s).\n";
flock($lock, LOCK_UN);
fclose($lock);
exit($counts['errors'] > 0 ? 1 : 0);
