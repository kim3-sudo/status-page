<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Monitors check other applications over HTTP(S) and set the state of a service
// before the application is fully down.
//
// Each check is a GET request. A check passes when the response is 2xx or 3xx within
// the timeout and, if it took longer than the slow threshold, the response counts as
// slow. States, using the service status codes:
//
//   OPE  operational
//   DEG  degraded. Set after degrade_after failed checks in a row, or after
//        MONITOR_SLOW_AFTER slow checks in a row. This is the early warning.
//   MAJ  major outage. Set after down_after failed checks in a row.
//
// A passing, fast check returns the monitor to OPE.
//
// A change of state does three things in one transaction:
//   - in auto mode, opens, updates or resolves an incident for the monitor's service,
//     which also emails public subscribers. In notify mode nothing is opened,
//   - queues an alert to the monitor's owner, if the owner has an email address,
//   - stores the new state and the check result.
//
// monitor-run.php calls monitorRunDue() from cron.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/db_helpers.php';
require_once __DIR__ . '/html.php';
require_once __DIR__ . '/incidents.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/time.php';

const MONITOR_SLOW_AFTER = 3;
const MONITOR_BATCH_SIZE = 25;
const MONITOR_NAME_MAX = 64;
const MONITOR_URL_MAX = 255;
const MONITOR_SYSTEM_ACTOR = 0;

// How a monitor's state reaches the status page.
//   notify  emails the owner. It never opens an incident, and subscribers hear nothing.
//   auto    also opens an incident, and sets the service's status to the chosen
//           severity while the monitor is degraded or down.
const MONITOR_INCIDENT_MODES = ['notify', 'auto'];
const MONITOR_DEGRADED_SEVERITIES = ['DEG', 'MIN', 'MAJ'];
const MONITOR_DOWN_SEVERITIES = ['MAJ', 'MIN', 'DEG'];
const MONITOR_INCIDENT_STATUSES = ['INV' => 'Investigating', 'IDE' => 'Identified', 'MON' => 'Monitoring'];

/** Bad input from a monitor form. The message is safe to show. */
final class MonitorValidationException extends InvalidArgumentException
{
}

/**
 * Pure. Next state after one check. $prev has state, failures and slow. $limits has
 * degrade_after, down_after and slow_ms.
 *
 * @param array{state: string, failures: int, slow: int} $prev
 * @param array{degrade_after: int, down_after: int, slow_ms: int} $limits
 * @return array{state: string, failures: int, slow: int}
 */
function monitorNextState(array $prev, bool $ok, ?int $latencyMs, array $limits): array
{
    if ($ok) {
        $failures = 0;
        $slow = ($latencyMs !== null && $latencyMs > $limits['slow_ms']) ? (int)$prev['slow'] + 1 : 0;
        $state = $slow >= MONITOR_SLOW_AFTER ? 'DEG' : 'OPE';
    } else {
        $slow = 0;
        $failures = (int)$prev['failures'] + 1;
        if ($failures >= $limits['down_after']) {
            $state = 'MAJ';
        } elseif ($failures >= $limits['degrade_after']) {
            $state = 'DEG';
        } else {
            // A few failures are not yet a warning. Keep a slow streak's degraded state
            // rather than flapping it back to operational.
            $state = $prev['state'] === 'DEG' ? 'DEG' : 'OPE';
        }
    }
    return ['state' => $state, 'failures' => $failures, 'slow' => $slow];
}

/**
 * Pure. What a state change means for the incident and the alert: 'none', 'opened'
 * (from OPE), 'recovered' (to OPE), or 'changed' (between DEG and MAJ).
 */
function monitorTransitionKind(string $from, string $to): string
{
    if ($from === $to) {
        return 'none';
    }
    if ($to === 'OPE') {
        return 'recovered';
    }
    if ($from === 'OPE') {
        return 'opened';
    }
    return 'changed';
}

/** Pure. Human name for a monitor state. */
function monitorStateLabel(string $state): string
{
    return match ($state) {
        'DEG' => 'Degraded',
        'MAJ' => 'Major outage',
        default => 'Operational',
    };
}

/**
 * Checks one URL with a GET request. Returns ['ok', 'latency_ms', 'http_status', 'error'].
 *
 * The response body is discarded, and the whole request is bounded by the timeout.
 * Only http and https are allowed. Redirects are followed, up to five.
 *
 * @return array{ok: bool, latency_ms: ?int, http_status: ?int, error: ?string}
 */
function monitorHttpCheck(string $url, int $timeoutSeconds): array
{
    $timeout = max(1, min(60, $timeoutSeconds));
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'latency_ms' => null, 'http_status' => null, 'error' => 'The check could not start.'];
    }
    curl_setopt_array($ch, [
        CURLOPT_HTTPGET => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => min($timeout, 10),
        CURLOPT_USERAGENT => 'status-page-monitor',
        CURLOPT_WRITEFUNCTION => static fn ($handle, string $data): int => strlen($data),
    ]);
    $ok = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $seconds = (float)curl_getinfo($ch, CURLINFO_TOTAL_TIME);
    $curlError = $ok === false ? curl_error($ch) : '';

    if ($ok === false) {
        return ['ok' => false, 'latency_ms' => null, 'http_status' => null, 'error' => mb_substr($curlError !== '' ? $curlError : 'The request failed.', 0, 255)];
    }
    $passed = $status >= 200 && $status < 400;
    return [
        'ok' => $passed,
        'latency_ms' => (int)round($seconds * 1000),
        'http_status' => $status,
        'error' => $passed ? null : "HTTP $status",
    ];
}

/** The limits that decide the next state, from a monitor row. */
function monitorLimits(array $monitor): array
{
    return [
        'degrade_after' => (int)$monitor['monitor_degrade_after'],
        'down_after' => (int)$monitor['monitor_down_after'],
        'slow_ms' => (int)$monitor['monitor_slow_ms'],
    ];
}

/**
 * Applies one check result to a monitor. Runs in one transaction. Returns the
 * transition kind and the new state.
 *
 * @param array<string, mixed> $monitor  A row from the monitors table.
 * @param array{ok: bool, latency_ms: ?int, http_status: ?int, error: ?string} $result
 * @return array{kind: string, state: string}
 */
function monitorApplyCheck(Db $db, array $monitor, array $result, int $now, DateTimeZone $zone): array
{
    return $db->transaction(function (Db $db) use ($monitor, $result, $now, $zone): array {
        $monitorId = (int)$monitor['monitor_id'];
        $name = (string)$monitor['monitor_name'];
        $prevState = (string)$monitor['monitor_state'];
        $next = monitorNextState(
            ['state' => $prevState, 'failures' => (int)$monitor['monitor_failures'], 'slow' => (int)$monitor['monitor_slow_checks']],
            $result['ok'],
            $result['latency_ms'],
            monitorLimits($monitor)
        );
        $kind = monitorTransitionKind($prevState, $next['state']);
        $incidentId = $monitor['monitor_incident_id'] !== null ? (int)$monitor['monitor_incident_id'] : null;

        if ($kind !== 'none') {
            $incidentId = monitorSyncIncident($db, $monitor, $next, $incidentId, $kind, $now, $zone);
            monitorQueueAlert($db, $monitor, $next, $kind, $result, $now, $zone);
            writeToLog($db, mb_substr("Monitor $monitorId $name: " . monitorStateLabel($prevState) . ' to ' . monitorStateLabel($next['state']), 0, 140), MONITOR_SYSTEM_ACTOR, 'INFO');
        }

        $db->execute(
            'UPDATE monitors SET monitor_state = ?, monitor_failures = ?, monitor_slow_checks = ?, monitor_incident_id = ?, monitor_next_check = ?, monitor_last_checked = ?, monitor_last_latency_ms = ?, monitor_last_http_status = ?, monitor_last_error = ? WHERE monitor_id = ?',
            [
                $next['state'],
                $next['failures'],
                $next['slow'],
                $incidentId,
                $now + (int)$monitor['monitor_interval_seconds'],
                $now,
                $result['latency_ms'],
                $result['http_status'],
                $result['error'] !== null ? mb_substr($result['error'], 0, 255) : null,
                $monitorId,
            ]
        );
        return ['kind' => $kind, 'state' => $next['state']];
    });
}

/**
 * Opens, updates or resolves the incident for a monitor's service. Returns the incident
 * id after the change (null once resolved).
 *
 * In notify mode no incident is opened. An incident that was already open is still
 * updated and resolved, so it does not stay open forever.
 *
 * @param array{state: string, failures: int, slow: int} $next
 */
function monitorSyncIncident(Db $db, array $monitor, array $next, ?int $incidentId, string $kind, int $now, DateTimeZone $zone): ?int
{
    $name = (string)$monitor['monitor_name'];
    $serviceId = (int)$monitor['monitor_service_id'];
    $auto = (string)$monitor['monitor_incident_mode'] === 'auto';
    $status = (string)$monitor['monitor_incident_status'];
    $failures = (int)$next['failures'];

    if ($next['state'] === 'OPE') {
        if ($incidentId !== null) {
            addIncidentUpdate($db, $incidentId, [
                'status' => 'RES',
                'update' => '<p>' . e($name) . ' is passing its checks again.</p>',
            ], $zone, MONITOR_SYSTEM_ACTOR, $now);
        }
        return null;
    }

    // The status the monitor was set to choose for this state.
    $severity = $next['state'] === 'MAJ'
        ? (string)$monitor['monitor_down_severity']
        : (string)$monitor['monitor_degraded_severity'];

    if ($incidentId === null) {
        if (!$auto) {
            return null;
        }
        $detail = $next['state'] === 'MAJ'
            ? e($name) . ' has failed ' . $failures . ' checks in a row and appears to be unavailable.'
            : e($name) . ' is failing checks or responding slowly.';
        return createIncident($db, [
            'title' => "$name is having problems",
            'status' => $status,
            'update' => '<p>' . $detail . ' We are investigating.</p>',
            'severity' => $severity,
            'services' => [$serviceId],
        ], $zone, MONITOR_SYSTEM_ACTOR, $now);
    }

    $db->execute('UPDATE incident_service SET severity = ? WHERE incident_id = ? AND service_id = ?', [$severity, $incidentId, $serviceId]);
    $message = $next['state'] === 'MAJ'
        ? e($name) . ' has failed ' . $failures . ' checks in a row and appears to be unavailable.'
        : e($name) . ' is responding again, but is still slow or failing some checks.';
    addIncidentUpdate($db, $incidentId, [
        'status' => $status,
        'update' => '<p>' . $message . '</p>',
    ], $zone, MONITOR_SYSTEM_ACTOR, $now);
    return $incidentId;
}

/** Queues an alert to the monitor's owner. Nothing is queued when the owner has no email. */
function monitorQueueAlert(Db $db, array $monitor, array $next, string $kind, array $result, int $now, DateTimeZone $zone): void
{
    if ($monitor['monitor_owner_user_id'] === null) {
        error_log('status-page: monitor ' . $monitor['monitor_id'] . ' has no owner to alert');
        return;
    }
    $email = (string)$db->value('SELECT user_email FROM users WHERE user_id = ?', [(int)$monitor['monitor_owner_user_id']]);
    if (!isPlausibleEmail(normalizeEmail($email))) {
        error_log('status-page: monitor ' . $monitor['monitor_id'] . ' owner has no usable email address');
        return;
    }

    $name = (string)$monitor['monitor_name'];
    $label = monitorStateLabel($next['state']);
    $subject = $kind === 'recovered'
        ? "[Monitor] $name is passing its checks again"
        : "[Monitor] $name: $label";
    $when = epochToSiteLocal($now, $zone)->format('Y-m-d H:i T');
    $lines = [
        "$name is now: $label.",
        '',
        'URL: ' . (string)$monitor['monitor_url'],
        'Consecutive failed checks: ' . (int)$next['failures'],
        'Last result: ' . ($result['error'] ?? ('HTTP ' . ($result['http_status'] ?? '?') . ', ' . ($result['latency_ms'] ?? '?') . ' ms')),
        'Checked at: ' . $when,
    ];
    $siteUrl = siteBaseUrl($db);
    if ($siteUrl !== '') {
        $lines[] = '';
        $lines[] = 'Monitors: ' . $siteUrl . '/admin/';
    }
    queueNotification($db, $email, $subject, implode("\n", $lines) . "\n", $now);
}

/**
 * Runs the checks that are due. $check is called with (url, timeout) and returns a
 * check result. Returns counts of checks run, state changes, and errors.
 *
 * @param callable(string, int): array{ok: bool, latency_ms: ?int, http_status: ?int, error: ?string} $check
 * @return array{checked: int, changed: int, errors: int}
 */
function monitorRunDue(Db $db, DateTimeZone $zone, callable $check, int $now, int $limit = MONITOR_BATCH_SIZE): array
{
    $counts = ['checked' => 0, 'changed' => 0, 'errors' => 0];
    $due = $db->all(
        'SELECT * FROM monitors WHERE monitor_enabled AND monitor_next_check <= ? ORDER BY monitor_next_check, monitor_id LIMIT ' . max(1, $limit),
        [$now]
    );
    foreach ($due as $monitor) {
        $counts['checked']++;
        $result = $check((string)$monitor['monitor_url'], (int)$monitor['monitor_timeout_seconds']);
        try {
            $applied = monitorApplyCheck($db, $monitor, $result, $now, $zone);
            if ($applied['kind'] !== 'none') {
                $counts['changed']++;
            }
        } catch (Throwable $e) {
            // One monitor must not hold up the others. Skip it until its next interval.
            $counts['errors']++;
            error_log('status-page: monitor ' . $monitor['monitor_id'] . ' check could not be saved: ' . $e->getMessage());
            try {
                $db->execute(
                    'UPDATE monitors SET monitor_next_check = ? WHERE monitor_id = ?',
                    [$now + (int)$monitor['monitor_interval_seconds'], (int)$monitor['monitor_id']]
                );
            } catch (Throwable $inner) {
                error_log('status-page: could not reschedule monitor ' . $monitor['monitor_id'] . ': ' . $inner->getMessage());
            }
        }
    }
    return $counts;
}

/**
 * Checks a monitor's settings before they are saved. Returns the cleaned values, keyed
 * as the monitors table columns (without the monitor_ prefix).
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function monitorValidate(Db $db, array $input): array
{
    $name = trim((string)($input['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > MONITOR_NAME_MAX || preg_match('/[\x00-\x1f]/', $name)) {
        throw new MonitorValidationException('Enter a monitor name of up to ' . MONITOR_NAME_MAX . ' characters.');
    }

    $url = trim((string)($input['url'] ?? ''));
    $parts = $url === '' || mb_strlen($url) > MONITOR_URL_MAX ? false : parse_url($url);
    if ($parts === false || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
        throw new MonitorValidationException('Enter an http or https address of up to ' . MONITOR_URL_MAX . ' characters.');
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        throw new MonitorValidationException('Remove the username and password from the address. Monitors do not sign in.');
    }

    $serviceId = (int)($input['service_id'] ?? 0);
    if ($serviceId <= 0 || (int)$db->value('SELECT COUNT(*) FROM services WHERE service_id = ?', [$serviceId]) === 0) {
        throw new MonitorValidationException('Choose the service this monitor reports on.');
    }

    $ownerId = (int)($input['owner_user_id'] ?? 0);
    if ($ownerId > 0 && (int)$db->value('SELECT COUNT(*) FROM users WHERE user_id = ?', [$ownerId]) === 0) {
        throw new MonitorValidationException('The owner account does not exist.');
    }

    $interval = monitorInt($input['interval_seconds'] ?? null, 30, 86400, 'Check interval must be between 30 seconds and 24 hours.');
    $timeout = monitorInt($input['timeout_seconds'] ?? null, 1, 60, 'Timeout must be between 1 and 60 seconds.');
    if ($timeout >= $interval) {
        throw new MonitorValidationException('The timeout must be shorter than the check interval.');
    }
    $degrade = monitorInt($input['degrade_after'] ?? null, 1, 50, 'Mark degraded after 1 to 50 failed checks.');
    $down = monitorInt($input['down_after'] ?? null, $degrade, 100, 'Mark down after at least as many failed checks as the degraded threshold, up to 100.');
    $slow = monitorInt($input['slow_ms'] ?? null, 100, 60000, 'The slow threshold must be between 100 and 60000 milliseconds.');

    $mode = (string)($input['incident_mode'] ?? '');
    if (!in_array($mode, MONITOR_INCIDENT_MODES, true)) {
        throw new MonitorValidationException('Choose how incidents are handled: notify only, or mark the status page automatically.');
    }
    $degradedSeverity = (string)($input['degraded_severity'] ?? '');
    if (!in_array($degradedSeverity, MONITOR_DEGRADED_SEVERITIES, true)) {
        throw new MonitorValidationException('Choose the status to set while the monitor is degraded: degraded, minor outage or major outage.');
    }
    $downSeverity = (string)($input['down_severity'] ?? '');
    if (!in_array($downSeverity, MONITOR_DOWN_SEVERITIES, true)) {
        throw new MonitorValidationException('Choose the status to set while the monitor is down: major outage, minor outage or degraded.');
    }
    $incidentStatus = (string)($input['incident_status'] ?? '');
    if (!array_key_exists($incidentStatus, MONITOR_INCIDENT_STATUSES)) {
        throw new MonitorValidationException('Choose the incident status: investigating, identified or monitoring.');
    }

    return [
        'name' => $name,
        'url' => $url,
        'service_id' => $serviceId,
        'owner_user_id' => $ownerId > 0 ? $ownerId : null,
        'interval_seconds' => $interval,
        'timeout_seconds' => $timeout,
        'degrade_after' => $degrade,
        'down_after' => $down,
        'slow_ms' => $slow,
        'incident_mode' => $mode,
        'degraded_severity' => $degradedSeverity,
        'down_severity' => $downSeverity,
        'incident_status' => $incidentStatus,
        'enabled' => !empty($input['enabled']) ? 1 : 0,
    ];
}

/** Whole-number input within a range, or a validation error with $message. */
function monitorInt(mixed $value, int $min, int $max, string $message): int
{
    $text = trim((string)$value);
    if ($text === '' || !preg_match('/^-?\d+$/', $text)) {
        throw new MonitorValidationException($message);
    }
    $number = (int)$text;
    if ($number < $min || $number > $max) {
        throw new MonitorValidationException($message);
    }
    return $number;
}

/** Adds a monitor. Returns its id. */
function createMonitor(Db $db, array $input, int $actorId, int $now): int
{
    $v = monitorValidate($db, $input);
    writeToLog($db, 'Requested monitor: ' . $v['name'], $actorId);
    return $db->transaction(function (Db $db) use ($v, $actorId, $now): int {
        $id = $db->insert('monitors', [
            'monitor_name' => $v['name'],
            'monitor_url' => $v['url'],
            'monitor_service_id' => $v['service_id'],
            'monitor_owner_user_id' => $v['owner_user_id'],
            'monitor_enabled' => $v['enabled'],
            'monitor_incident_mode' => $v['incident_mode'],
            'monitor_degraded_severity' => $v['degraded_severity'],
            'monitor_down_severity' => $v['down_severity'],
            'monitor_incident_status' => $v['incident_status'],
            'monitor_interval_seconds' => $v['interval_seconds'],
            'monitor_timeout_seconds' => $v['timeout_seconds'],
            'monitor_degrade_after' => $v['degrade_after'],
            'monitor_down_after' => $v['down_after'],
            'monitor_slow_ms' => $v['slow_ms'],
            'monitor_state' => 'OPE',
            'monitor_failures' => 0,
            'monitor_slow_checks' => 0,
            'monitor_next_check' => $now,
        ], 'monitor_id');
        writeToLog($db, 'Created monitor ' . $id . ': ' . $v['name'], $actorId);
        return $id;
    });
}

/** Changes a monitor's settings. Its current state is kept. */
function updateMonitor(Db $db, int $monitorId, array $input, int $actorId, int $now): void
{
    if ((int)$db->value('SELECT COUNT(*) FROM monitors WHERE monitor_id = ?', [$monitorId]) === 0) {
        throw new MonitorValidationException('That monitor does not exist.');
    }
    $v = monitorValidate($db, $input);
    writeToLog($db, 'Requested change to monitor ' . $monitorId, $actorId);
    $db->transaction(function (Db $db) use ($monitorId, $v, $actorId, $now): void {
        $db->execute(
            'UPDATE monitors SET monitor_name = ?, monitor_url = ?, monitor_service_id = ?, monitor_owner_user_id = ?, monitor_enabled = ?, monitor_incident_mode = ?, monitor_degraded_severity = ?, monitor_down_severity = ?, monitor_incident_status = ?, monitor_interval_seconds = ?, monitor_timeout_seconds = ?, monitor_degrade_after = ?, monitor_down_after = ?, monitor_slow_ms = ?, monitor_next_check = ? WHERE monitor_id = ?',
            [
                $v['name'], $v['url'], $v['service_id'], $v['owner_user_id'], $v['enabled'], $v['incident_mode'], $v['degraded_severity'], $v['down_severity'], $v['incident_status'],
                $v['interval_seconds'], $v['timeout_seconds'], $v['degrade_after'], $v['down_after'], $v['slow_ms'],
                $now, $monitorId,
            ]
        );
        writeToLog($db, 'Updated monitor ' . $monitorId . ': ' . $v['name'], $actorId);
    });
}

/**
 * Deletes a monitor. An incident it opened stays, with an update saying that automatic
 * monitoring has stopped, so nobody assumes it will resolve itself.
 */
function deleteMonitor(Db $db, int $monitorId, int $actorId, DateTimeZone $zone, int $now): bool
{
    $monitor = $db->one('SELECT monitor_name, monitor_incident_id FROM monitors WHERE monitor_id = ?', [$monitorId]);
    if ($monitor === null) {
        return false;
    }
    writeToLog($db, 'Requested deletion of monitor ' . $monitorId, $actorId);
    $db->transaction(function (Db $db) use ($monitorId, $monitor, $actorId, $zone, $now): void {
        if ($monitor['monitor_incident_id'] !== null) {
            addIncidentUpdate($db, (int)$monitor['monitor_incident_id'], [
                'status' => 'MON',
                'update' => '<p>Automatic monitoring for this service has been turned off. Its status may need to be updated by hand.</p>',
            ], $zone, $actorId, $now);
        }
        $db->execute('DELETE FROM monitors WHERE monitor_id = ?', [$monitorId]);
        writeToLog($db, 'Deleted monitor ' . $monitorId . ': ' . (string)$monitor['monitor_name'], $actorId);
    });
    return true;
}

/** Monitors for the admin page, with their service and owner's display name. */
function monitorListRows(Db $db): array
{
    return $db->all(
        'SELECT m.*, s.service_name, u.user_first_name, u.user_last_name
         FROM monitors m
         INNER JOIN services s ON s.service_id = m.monitor_service_id
         LEFT JOIN users u ON u.user_id = m.monitor_owner_user_id
         ORDER BY m.monitor_name ASC, m.monitor_id ASC'
    );
}

/** Accounts that can own a monitor. Names only: the admin page does not show addresses. */
function monitorOwnerChoices(Db $db): array
{
    return $db->all('SELECT user_id, user_first_name, user_last_name FROM users ORDER BY user_first_name, user_last_name, user_id');
}
