<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Sends queued email: subscriber updates, monitor alerts and confirmation links. Run it
// from cron every minute:
//
//   * * * * *  php /path/to/status-page/send-notifications.php
//
// Email is set up under System Settings. If it is off or incomplete, this script
// leaves the queue alone and says why. CLI only.

if (php_sapi_name() !== 'cli') {
  http_response_code(403);
  die('This script must be run from the command line: php send-notifications.php');
}

require_once __DIR__ . '/lib/bootstrap.php';

$config = loadMailConfig($db);
$problem = mailConfigProblem($config);
if ($problem !== null) {
  fwrite(STDERR, "Not sending: $problem\n");
  exit(1);
}

$counts = dispatchNotifications(
  $db,
  static fn (string $to, string $subject, string $body) => mailSendMessage($config, $to, $subject, $body),
  time()
);
echo "Sent {$counts['sent']}; {$counts['retry']} will be retried; {$counts['failed']} failed for good.\n";
exit($counts['failed'] > 0 ? 1 : 0);
