<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Renders the fields of a monitor form, for both adding and editing a monitor. The
// caller supplies the form's action and the values. Field names match
// monitorValidate() in lib/monitor.php.

require_once __DIR__ . '/../lib/html.php';

/**
 * @param array<string, mixed>  $m       Current values. Missing keys get the defaults.
 * @param list<array<string, mixed>> $services  Rows with service_id and service_name.
 * @param list<array<string, mixed>> $owners    Rows with user_id, user_first_name, user_last_name.
 */
function renderMonitorForm(string $action, string $prefix, array $m, array $services, array $owners, int $defaultOwnerId): string
{
    $v = fn (string $key, mixed $default): string => (string)($m[$key] ?? $default);
    $checked = fn (string $key, bool $default): string => (($m[$key] ?? $default) ? ' checked' : '');
    $ownerId = (int)($m['monitor_owner_user_id'] ?? $defaultOwnerId);
    $serviceId = (int)($m['monitor_service_id'] ?? 0);
    $id = fn (string $field): string => $prefix . $field;
    // Options for a select: value => label, with the current value selected.
    $select = function (string $field, string $key, array $options, string $default) use ($m, $id): string {
        $current = (string)($m[$key] ?? $default);
        $html = '<select class="form-select" id="' . e($id($field)) . '" name="' . e($field) . '">';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . e((string)$value) . '"' . ((string)$value === $current ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        return $html . '</select>';
    };

    $html = '<form action="' . e($action) . '" method="post" class="monitor-form">';
    if (isset($m['monitor_id'])) {
        $html .= '<input type="hidden" name="monitor_id" value="' . e((string)$m['monitor_id']) . '">';
    }

    $html .= '<div class="row g-3">';
    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('name')) . '">Name<span class="required">*</span></label>'
        . '<input class="form-control" type="text" id="' . e($id('name')) . '" name="name" maxlength="64" required value="' . e($v('monitor_name', '')) . '"></div>';
    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('url')) . '">Address to check<span class="required">*</span></label>'
        . '<input class="form-control" type="url" id="' . e($id('url')) . '" name="url" maxlength="255" required placeholder="https://app.example.com/health" value="' . e($v('monitor_url', '')) . '"></div>';

    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('service')) . '">Reports on service<span class="required">*</span></label>'
        . '<select class="form-select" id="' . e($id('service')) . '" name="service_id" required>';
    $html .= '<option value="">Choose a service…</option>';
    foreach ($services as $s) {
        $sel = (int)$s['service_id'] === $serviceId ? ' selected' : '';
        $html .= '<option value="' . e((string)$s['service_id']) . '"' . $sel . '>' . e((string)$s['service_name']) . '</option>';
    }
    $html .= '</select></div>';

    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('owner')) . '">Alerts go to</label>'
        . '<select class="form-select" id="' . e($id('owner')) . '" name="owner_user_id" aria-describedby="' . e($id('ownerhelp')) . '">';
    $html .= '<option value="">Nobody (no alert email)</option>';
    foreach ($owners as $o) {
        $sel = (int)$o['user_id'] === $ownerId ? ' selected' : '';
        $label = trim((string)$o['user_first_name'] . ' ' . (string)$o['user_last_name']);
        $label = $label !== '' ? $label : 'User ' . $o['user_id'];
        $html .= '<option value="' . e((string)$o['user_id']) . '"' . $sel . '>' . e($label) . '</option>';
    }
    $html .= '</select><small id="' . e($id('ownerhelp')) . '" class="text-muted">The account gets an email when the state changes, if it has an email address.</small></div>';

    $html .= '<div class="col-md-3"><label class="form-label" for="' . e($id('interval')) . '">Check every (seconds)</label>'
        . '<input class="form-control" type="number" min="30" max="86400" id="' . e($id('interval')) . '" name="interval_seconds" value="' . e($v('monitor_interval_seconds', 60)) . '"></div>';
    $html .= '<div class="col-md-3"><label class="form-label" for="' . e($id('timeout')) . '">Timeout (seconds)</label>'
        . '<input class="form-control" type="number" min="1" max="60" id="' . e($id('timeout')) . '" name="timeout_seconds" value="' . e($v('monitor_timeout_seconds', 10)) . '"></div>';
    $html .= '<div class="col-md-3"><label class="form-label" for="' . e($id('degrade')) . '">Degraded after failed checks</label>'
        . '<input class="form-control" type="number" min="1" max="50" id="' . e($id('degrade')) . '" name="degrade_after" value="' . e($v('monitor_degrade_after', 2)) . '"></div>';
    $html .= '<div class="col-md-3"><label class="form-label" for="' . e($id('down')) . '">Down after failed checks</label>'
        . '<input class="form-control" type="number" min="1" max="100" id="' . e($id('down')) . '" name="down_after" value="' . e($v('monitor_down_after', 4)) . '"></div>';
    $html .= '<div class="col-md-3"><label class="form-label" for="' . e($id('slow')) . '">Slow after (ms)</label>'
        . '<input class="form-control" type="number" min="100" max="60000" id="' . e($id('slow')) . '" name="slow_ms" value="' . e($v('monitor_slow_ms', 2000)) . '"></div>';

    $html .= '<fieldset class="col-12 border rounded p-3"><legend class="float-none w-auto px-2 fs-6">Incidents from this monitor</legend>';
    $html .= '<div class="row g-3">';
    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('incident_mode')) . '">Handling</label>'
        . $select('incident_mode', 'monitor_incident_mode', [
            'notify' => 'Notify only: email the owner, do not change the status page',
            'auto' => 'Mark the status page automatically',
        ], 'notify') . '</div>';
    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('incident_status')) . '">Incident status</label>'
        . $select('incident_status', 'monitor_incident_status', MONITOR_INCIDENT_STATUSES, 'INV') . '</div>';
    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('degraded_severity')) . '">Status set while degraded</label>'
        . $select('degraded_severity', 'monitor_degraded_severity', [
            'DEG' => 'Degraded performance',
            'MIN' => 'Minor outage',
            'MAJ' => 'Major outage',
        ], 'DEG') . '</div>';
    $html .= '<div class="col-md-6"><label class="form-label" for="' . e($id('down_severity')) . '">Status set while down</label>'
        . $select('down_severity', 'monitor_down_severity', [
            'MAJ' => 'Major outage',
            'MIN' => 'Minor outage',
            'DEG' => 'Degraded performance',
        ], 'MAJ') . '</div>';
    $html .= '</div>';
    $html .= '<p class="text-muted small mt-2 mb-0">Notify only changes nothing on the status page and emails no subscribers. Automatic marking opens an incident, sets the service to the status above, posts updates, and resolves the incident when checks pass again. Subscribers are emailed about each incident.</p>';
    $html .= '</fieldset>';

    $html .= '<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="' . e($id('enabled')) . '" name="enabled" value="1"' . $checked('monitor_enabled', true) . '>'
        . '<label class="form-check-label" for="' . e($id('enabled')) . '">Checking is on</label></div></div>';
    $html .= '</div>';

    $html .= '<p class="text-muted small mt-2 mb-2">A check passes when the address answers with a status from 200 to 399 within the timeout. '
        . 'A response slower than the slow threshold, three times in a row, marks the service degraded. '
        . 'Failed checks mark it degraded, then down, at the counts you set.</p>';
    $html .= '<button class="btn btn-primary" type="submit">' . (isset($m['monitor_id']) ? 'Save monitor' : 'Add monitor') . '</button>';
    $html .= '</form>';
    return $html;
}
