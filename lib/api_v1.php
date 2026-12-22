<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// REST API, version 1, mounted at /api/v1. The contract is in docs/api/openapi.yaml,
// and the rendered reference is in docs/api/index.html.
//
// Conventions
//   - JSON in and out. Successful bodies are {"data": ...}; lists also carry "meta".
//   - Errors are {"error": {"code": ..., "message": ...}} with the matching HTTP status.
//   - Authentication: "Authorization: Bearer <key>" only. A key in a URL or form field
//     is refused here, unlike the legacy endpoints in api/.
//   - Authorization is per route (apiV1Routes), checked against the key's scopes and
//     its owner's grants (lib/authz.php).
//   - Output times are ISO 8601 in UTC ("2026-12-21T15:00:00Z"). Input times are read in
//     the site timezone unless they carry an offset.
//
// Layout: routing, query and body parsing, and response shaping are pure, so they are
// unit tested. The handlers are the only code that reads or writes the database. Writes
// go through the same functions the admin portal uses (lib/incidents.php), so validation
// and audit logging are identical.
//
// Handlers return ['status' => int, 'headers' => array, 'body' => array]. api/v1/index.php
// sends the result with apiV1Send().

// api.php (authentication and apiAllows) is loaded by the front controller first. It is not
// required here, because it reads the site configuration and the pure parts of this file
// are unit tested without one.
require_once __DIR__ . '/authz.php';
require_once __DIR__ . '/incidents.php';
require_once __DIR__ . '/status.php';
require_once __DIR__ . '/status_model.php';
require_once __DIR__ . '/time.php';

const API_V1_PREFIX = '/api/v1';
const API_V1_LIST_DEFAULT_LIMIT = 50;
const API_V1_LIST_MAX_LIMIT = 200;
const API_V1_MAX_ID = 999999999;

/** A request problem with its HTTP status and a stable error code. The message is safe to show. */
final class ApiV1Exception extends RuntimeException
{
    public function __construct(public readonly int $httpStatus, public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}

/**
 * The route table. This is the only list of endpoints. docs/api/openapi.yaml must
 * describe each entry, and tests/Unit/ApiV1RouterTest.php checks that they match.
 *
 * @return list<array{method: string, pattern: string, handler: string, permission: string}>
 */
function apiV1Routes(): array
{
    return [
        ['method' => 'GET', 'pattern' => '/status', 'handler' => 'apiV1GetStatus', 'permission' => 'status:read'],
        ['method' => 'GET', 'pattern' => '/service-groups', 'handler' => 'apiV1ListServiceGroups', 'permission' => 'services:read'],
        ['method' => 'GET', 'pattern' => '/services', 'handler' => 'apiV1ListServices', 'permission' => 'services:read'],
        ['method' => 'GET', 'pattern' => '/services/{id}', 'handler' => 'apiV1GetService', 'permission' => 'services:read'],
        ['method' => 'GET', 'pattern' => '/incidents', 'handler' => 'apiV1ListIncidents', 'permission' => 'incidents:read'],
        ['method' => 'POST', 'pattern' => '/incidents', 'handler' => 'apiV1CreateIncident', 'permission' => 'incidents:write'],
        ['method' => 'GET', 'pattern' => '/incidents/{id}', 'handler' => 'apiV1GetIncident', 'permission' => 'incidents:read'],
        ['method' => 'POST', 'pattern' => '/incidents/{id}/updates', 'handler' => 'apiV1AddIncidentUpdate', 'permission' => 'incidents:write'],
        ['method' => 'POST', 'pattern' => '/maintenance', 'handler' => 'apiV1ScheduleMaintenance', 'permission' => 'incidents:write'],
    ];
}

/**
 * Pure. Matches a method and path to a route.
 *
 * Returns status 200 with 'route' and 'params' on a match, 405 with 'allow' when the path
 * exists under other methods, or 404.
 *
 * @return array{status: int, route: ?array, params: array<string, int>, allow: list<string>}
 */
function apiV1Match(string $method, string $path): array
{
    $path = $path === '' ? '/' : $path;
    if ($path !== '/') {
        $path = rtrim($path, '/');
    }
    $method = strtoupper($method);

    $allow = [];
    foreach (apiV1Routes() as $route) {
        $params = apiV1MatchPattern($route['pattern'], $path);
        if ($params === null) {
            continue;
        }
        if ($route['method'] === $method) {
            return ['status' => 200, 'route' => $route, 'params' => $params, 'allow' => []];
        }
        $allow[] = $route['method'];
    }

    if ($allow !== []) {
        return ['status' => 405, 'route' => null, 'params' => [], 'allow' => array_values(array_unique($allow))];
    }
    return ['status' => 404, 'route' => null, 'params' => [], 'allow' => []];
}

/**
 * Pure. Matches one path against a pattern such as /services/{id}. Placeholders take
 * whole decimal numbers only. Returns the captured parameters, or null when the path
 * does not match.
 *
 * @return ?array<string, int>
 */
function apiV1MatchPattern(string $pattern, string $path): ?array
{
    $patternParts = explode('/', trim($pattern, '/'));
    $pathParts = explode('/', trim($path, '/'));
    if (count($patternParts) !== count($pathParts)) {
        return null;
    }

    $params = [];
    foreach ($patternParts as $i => $part) {
        $value = $pathParts[$i];
        if (preg_match('/^\{(\w+)\}$/', $part, $name) === 1) {
            if (!ctype_digit($value) || strlen($value) > strlen((string)API_V1_MAX_ID) || (int)$value > API_V1_MAX_ID || (int)$value < 1) {
                return null;
            }
            $params[$name[1]] = (int)$value;
        } elseif ($part !== $value) {
            return null;
        }
    }
    return $params;
}

/**
 * Pure. The path a request asked for, relative to /api/v1. Works with a rewrite to
 * index.php (Apache .htaccess or nginx try_files), with a direct request to
 * index.php/services (PATH_INFO), and with a plain request to index.php.
 *
 * @param array<string, mixed> $server  $_SERVER
 */
function apiV1PathFromRequest(array $server): string
{
    if (!empty($server['PATH_INFO']) && is_string($server['PATH_INFO'])) {
        return $server['PATH_INFO'];
    }

    $uri = parse_url((string)($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $uri = is_string($uri) && $uri !== '' ? $uri : '/';

    $base = rtrim(dirname((string)($server['SCRIPT_NAME'] ?? API_V1_PREFIX . '/index.php')), '/');
    if ($base !== '' && str_starts_with($uri, $base)) {
        $uri = substr($uri, strlen($base));
    }
    if (str_starts_with($uri, '/index.php')) {
        $uri = substr($uri, strlen('/index.php'));
    }
    return $uri === '' ? '/' : $uri;
}

/**
 * Pure. The request body as an array. JSON must be an object. Form fields are used as
 * posted. An empty body is an empty array.
 *
 * @param array<string, mixed> $form  $_POST
 * @return array<string, mixed>
 */
function apiV1Body(string $contentType, string $raw, array $form): array
{
    $type = strtolower(trim(explode(';', $contentType)[0]));
    if ($type === 'application/json') {
        if (trim($raw) === '') {
            return [];
        }
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiV1Exception(400, 'malformed_json', 'The request body is not valid JSON.');
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new ApiV1Exception(400, 'malformed_json', 'The request body must be a JSON object.');
        }
        return $data;
    }
    if ($type === '' || $type === 'application/x-www-form-urlencoded' || $type === 'multipart/form-data') {
        return $form;
    }
    throw new ApiV1Exception(415, 'unsupported_media_type', 'Send the body as application/json.');
}

/**
 * Pure. Reads a request body against a field spec and returns clean values.
 *
 * Spec values: 'string' (text or a number, sent as text; missing means '') or 'list'
 * (an array; missing means []). Anything else is a validation error. Business rules
 * (known status, real service ids, and so on) are checked by lib/incidents.php.
 *
 * @param array<string, mixed>  $body
 * @param array<string, string> $spec
 * @return array<string, mixed>
 */
function apiV1Fields(array $body, array $spec): array
{
    $clean = [];
    foreach ($spec as $name => $kind) {
        $value = $body[$name] ?? null;
        if ($kind === 'list') {
            if ($value === null) {
                $clean[$name] = [];
            } elseif (is_array($value)) {
                $clean[$name] = array_values($value);
            } else {
                throw new ApiV1Exception(422, 'validation_failed', "$name must be a list.");
            }
            continue;
        }
        if ($value === null) {
            $clean[$name] = '';
        } elseif (is_string($value) || is_int($value) || is_float($value)) {
            $clean[$name] = (string)$value;
        } else {
            throw new ApiV1Exception(422, 'validation_failed', "$name must be text.");
        }
    }
    return $clean;
}

/**
 * Pure. Reads the query for the incident list.
 *
 * @param array<string, mixed> $query
 * @return array{status: string, service_id: ?int, limit: int, offset: int}
 */
function apiV1IncidentListQuery(array $query): array
{
    $status = isset($query['status']) ? (string)$query['status'] : 'all';
    if (!in_array($status, ['open', 'resolved', 'all'], true)) {
        throw new ApiV1Exception(422, 'validation_failed', 'status must be open, resolved or all.');
    }
    return [
        'status' => $status,
        'service_id' => isset($query['service_id']) ? apiV1WholeNumber($query['service_id'], 'service_id', 1) : null,
        'limit' => isset($query['limit']) ? apiV1WholeNumber($query['limit'], 'limit', 1, API_V1_LIST_MAX_LIMIT) : API_V1_LIST_DEFAULT_LIMIT,
        'offset' => isset($query['offset']) ? apiV1WholeNumber($query['offset'], 'offset', 0) : 0,
    ];
}

/**
 * Pure. Reads a whole number from a query or path value, within [$min, $max]. Throws
 * a validation error on anything else.
 */
function apiV1WholeNumber(mixed $value, string $name, int $min, ?int $max = null): int
{
    $text = is_scalar($value) ? (string)$value : '';
    $max ??= API_V1_MAX_ID;
    if ($text === '' || !ctype_digit($text) || strlen($text) > strlen((string)API_V1_MAX_ID)) {
        throw new ApiV1Exception(422, 'validation_failed', "$name must be a whole number.");
    }
    $number = (int)$text;
    if ($number < $min || $number > $max) {
        throw new ApiV1Exception(422, 'validation_failed', "$name must be between $min and $max.");
    }
    return $number;
}

/** Pure. ISO 8601 in UTC, as the API reports every time. */
function apiV1Time(int $epoch): string
{
    return gmdate('Y-m-d\TH:i:s\Z', $epoch);
}

/** Pure. A response for an error. */
function apiV1ErrorResponse(int $status, string $code, string $message, array $headers = []): array
{
    return [
        'status' => $status,
        'headers' => $headers,
        'body' => ['error' => ['code' => $code, 'message' => $message]],
    ];
}

/** Pure. A service as the API reports it. */
function apiV1ServiceShape(array $service): array
{
    $summary = serviceStatusSummary($service['status']);
    return [
        'id' => $service['id'],
        'name' => $service['name'],
        'description' => $service['description'],
        'link' => $service['link'],
        'group_id' => $service['group_id'],
        'status' => [
            'code' => $service['status'],
            'label' => $summary['brief'],
            'description' => $summary['description'],
        ],
        'uptime_percent' => round((float)$service['uptime'], 3),
    ];
}

/**
 * Pure. An incident as the API reports it. Updates are included on detail responses
 * only. Their body is the stored HTML, which has been cleaned on write.
 *
 * @param array<string, mixed> $incident  An incident from loadStatusInputs().
 */
function apiV1IncidentShape(array $incident, bool $withUpdates): array
{
    $services = [];
    foreach ($incident['services'] as $serviceId => $severity) {
        $services[] = ['id' => (int)$serviceId, 'severity' => (string)$severity];
    }
    usort($services, fn (array $a, array $b): int => $a['id'] <=> $b['id']);

    $shape = [
        'id' => $incident['id'],
        'title' => $incident['description'],
        'status' => ['code' => $incident['status'], 'label' => $incident['status_name']],
        'started_at' => $incident['start'] === null ? null : apiV1Time($incident['start']),
        'services' => $services,
    ];

    if ($withUpdates) {
        $updates = $incident['updates'];
        usort($updates, fn (array $a, array $b): int => [$b['ts'], $b['id']] <=> [$a['ts'], $a['id']]);
        $shape['updates'] = array_map(fn (array $u): array => [
            'id' => $u['id'],
            'timestamp' => apiV1Time($u['ts']),
            'status' => ['code' => $u['status'], 'label' => $u['status_name']],
            'body_html' => $u['description'],
        ], $updates);
    }
    return $shape;
}

/**
 * Pure. Filters and pages the incident list, newest first (by start, then id).
 *
 * @param list<array<string, mixed>> $incidents  From loadStatusInputs().
 * @param array{status: string, service_id: ?int, limit: int, offset: int} $query
 * @return array{items: list<array<string, mixed>>, total: int}
 */
function apiV1PageIncidents(array $incidents, array $query): array
{
    $matching = [];
    foreach ($incidents as $incident) {
        if ($incident['start'] === null) {
            continue;
        }
        $open = $incident['status'] !== 'RES';
        if ($query['status'] === 'open' && !$open) {
            continue;
        }
        if ($query['status'] === 'resolved' && $open) {
            continue;
        }
        if ($query['service_id'] !== null && !array_key_exists($query['service_id'], $incident['services'])) {
            continue;
        }
        $matching[] = $incident;
    }

    usort($matching, fn (array $a, array $b): int => [$b['start'], $b['id']] <=> [$a['start'], $a['id']]);

    return [
        'items' => array_map(
            fn (array $i): array => apiV1IncidentShape($i, false),
            array_slice($matching, $query['offset'], $query['limit'])
        ),
        'total' => count($matching),
    ];
}

/**
 * Sends a handler's response. Adds the JSON content type and no-store caching, then
 * writes the body.
 *
 * @param array{status: int, headers?: array<string, string>, body: array} $response
 */
function apiV1Send(array $response): void
{
    http_response_code($response['status']);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    foreach ($response['headers'] ?? [] as $name => $value) {
        header($name . ': ' . $value);
    }
    echo json_encode($response['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
}

/**
 * Runs one API v1 request and returns its response. Routing and authentication come
 * first, then authorization for the route's permission. Only then is the body read.
 *
 * @param array<string, mixed> $server
 * @param array<string, mixed> $get
 * @param array<string, mixed> $post
 */
function apiV1Handle(Db $db, DateTimeZone $zone, array $server, array $get, array $post, string $rawBody, int $now): array
{
    $method = strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET'));
    $match = apiV1Match($method, apiV1PathFromRequest($server));

    if ($match['status'] === 404) {
        return apiV1ErrorResponse(404, 'not_found', 'There is no endpoint at this address.');
    }
    if ($match['status'] === 405) {
        return apiV1ErrorResponse(405, 'method_not_allowed', 'This endpoint does not accept that method.', ['Allow' => implode(', ', $match['allow'])]);
    }

    $principal = apiAuthenticatePrincipal($db, 'API v1', true, $server, $get, $post);
    if ($principal === null) {
        return apiV1ErrorResponse(401, 'unauthorized', 'A valid API key is required. Send it as "Authorization: Bearer <key>".', ['WWW-Authenticate' => 'Bearer']);
    }

    $route = $match['route'];
    if (!apiAllows($db, $principal, $route['permission'])) {
        return apiV1ErrorResponse(403, 'forbidden', "This key does not have the {$route['permission']} permission.");
    }

    try {
        $body = in_array($method, ['POST', 'PUT', 'PATCH'], true)
            ? apiV1Body((string)($server['CONTENT_TYPE'] ?? ''), $rawBody, $post)
            : [];
        return ($route['handler'])($db, $zone, $principal, $match['params'], $get, $body, $now);
    } catch (ApiV1Exception $e) {
        return apiV1ErrorResponse($e->httpStatus, $e->errorCode, $e->getMessage());
    } catch (IncidentValidationException $e) {
        return apiV1ErrorResponse(422, 'validation_failed', $e->getMessage());
    }
}

/**
 * The status page's uptime window, in epoch seconds. It is the same window the page
 * uses, so the API and the page report the same numbers.
 */
function apiV1WindowStart(Db $db, int $now): int
{
    $days = max(0, (int)getSetting($db, 'incident_to_show_timerange'));
    return $now - $days * 86400;
}

/** Handler: GET /status. The overall status and each group's status. */
function apiV1GetStatus(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $snapshot = buildStatusSnapshot(loadStatusInputs($db, $zone), $now, apiV1WindowStart($db, $now));
    $overall = serviceStatusSummary($snapshot['banner']);
    return [
        'status' => 200,
        'headers' => [],
        'body' => ['data' => [
            'status' => ['code' => $snapshot['banner'], 'label' => $overall['brief'], 'description' => $overall['description']],
            'groups' => array_map(fn (array $g): array => [
                'id' => $g['id'],
                'name' => $g['name'],
                'status' => ['code' => $g['status'], 'label' => serviceStatusSummary($g['status'])['brief']],
            ], $snapshot['groups']),
            'generated_at' => apiV1Time($now),
        ]],
    ];
}

/** Handler: GET /service-groups. */
function apiV1ListServiceGroups(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $snapshot = buildStatusSnapshot(loadStatusInputs($db, $zone), $now, apiV1WindowStart($db, $now));
    $groups = array_map(fn (array $g): array => [
        'id' => $g['id'],
        'name' => $g['name'],
        'status' => ['code' => $g['status'], 'label' => serviceStatusSummary($g['status'])['brief']],
        'service_ids' => array_map(fn (array $s): int => $s['id'], $g['services']),
    ], $snapshot['groups']);
    return ['status' => 200, 'headers' => [], 'body' => ['data' => $groups]];
}

/** Handler: GET /services. Optional group_id filter. */
function apiV1ListServices(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $groupId = isset($query['group_id']) ? apiV1WholeNumber($query['group_id'], 'group_id', 1) : null;
    $windowStart = apiV1WindowStart($db, $now);
    $snapshot = buildStatusSnapshot(loadStatusInputs($db, $zone), $now, $windowStart);

    $services = [];
    foreach ($snapshot['services'] as $service) {
        if ($groupId !== null && $service['group_id'] !== $groupId) {
            continue;
        }
        $services[] = apiV1ServiceShape($service);
    }
    return [
        'status' => 200,
        'headers' => [],
        'body' => [
            'data' => $services,
            'meta' => ['window_start' => apiV1Time($windowStart), 'window_end' => apiV1Time($now), 'total' => count($services)],
        ],
    ];
}

/** Handler: GET /services/{id}. The service, and its incidents that started in the uptime window. */
function apiV1GetService(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $windowStart = apiV1WindowStart($db, $now);
    $inputs = loadStatusInputs($db, $zone);
    $snapshot = buildStatusSnapshot($inputs, $now, $windowStart);
    $id = $params['id'];
    if (!isset($snapshot['services'][$id])) {
        return apiV1ErrorResponse(404, 'not_found', 'There is no service with that id.');
    }

    $recent = [];
    foreach ($inputs['incidents'] as $incident) {
        if (array_key_exists($id, $incident['services']) && $incident['start'] !== null && $incident['start'] >= $windowStart) {
            $recent[] = apiV1IncidentShape($incident, false);
        }
    }
    usort($recent, fn (array $a, array $b): int => [$b['started_at'], $b['id']] <=> [$a['started_at'], $a['id']]);

    $data = apiV1ServiceShape($snapshot['services'][$id]);
    $data['recent_incidents'] = $recent;
    return ['status' => 200, 'headers' => [], 'body' => ['data' => $data]];
}

/** Handler: GET /incidents. Filters: status, service_id. Paging: limit, offset. */
function apiV1ListIncidents(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $listQuery = apiV1IncidentListQuery($query);
    $page = apiV1PageIncidents(loadStatusInputs($db, $zone)['incidents'], $listQuery);
    return [
        'status' => 200,
        'headers' => [],
        'body' => [
            'data' => $page['items'],
            'meta' => ['total' => $page['total'], 'limit' => $listQuery['limit'], 'offset' => $listQuery['offset']],
        ],
    ];
}

/** Finds one incident in the loaded status inputs, or null. */
function apiV1FindIncident(array $incidents, int $id): ?array
{
    foreach ($incidents as $incident) {
        if ($incident['id'] === $id) {
            return $incident;
        }
    }
    return null;
}

/** Handler: GET /incidents/{id}. The incident with all its updates, newest first. */
function apiV1GetIncident(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $incident = apiV1FindIncident(loadStatusInputs($db, $zone)['incidents'], $params['id']);
    if ($incident === null) {
        return apiV1ErrorResponse(404, 'not_found', 'There is no incident with that id.');
    }
    return ['status' => 200, 'headers' => [], 'body' => ['data' => apiV1IncidentShape($incident, true)]];
}

/**
 * Handler: POST /incidents. Body: title, status, update, severity (MAJ, MIN or DEG),
 * services (ids), and optionally start (a site-local or offset time).
 */
function apiV1CreateIncident(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $fields = apiV1Fields($body, ['title' => 'string', 'status' => 'string', 'update' => 'string', 'severity' => 'string', 'services' => 'list', 'start' => 'string']);
    $id = createIncident($db, [
        'title' => $fields['title'],
        'status' => $fields['status'],
        'update' => $fields['update'],
        'severity' => $fields['severity'],
        'services' => $fields['services'],
        'start' => $fields['start'],
    ], $zone, $actor->userId, $now);

    $incident = apiV1FindIncident(loadStatusInputs($db, $zone)['incidents'], $id);
    return [
        'status' => 201,
        'headers' => ['Location' => API_V1_PREFIX . "/incidents/$id"],
        'body' => ['data' => apiV1IncidentShape($incident, true)],
    ];
}

/** Handler: POST /incidents/{id}/updates. Body: status, update, and optionally timestamp. */
function apiV1AddIncidentUpdate(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $id = $params['id'];
    if (apiV1FindIncident(loadStatusInputs($db, $zone)['incidents'], $id) === null) {
        return apiV1ErrorResponse(404, 'not_found', 'There is no incident with that id.');
    }
    $fields = apiV1Fields($body, ['status' => 'string', 'update' => 'string', 'timestamp' => 'string']);
    addIncidentUpdate($db, $id, [
        'status' => $fields['status'],
        'update' => $fields['update'],
        'timestamp' => $fields['timestamp'],
    ], $zone, $actor->userId, $now);

    $incident = apiV1FindIncident(loadStatusInputs($db, $zone)['incidents'], $id);
    return [
        'status' => 201,
        'headers' => ['Location' => API_V1_PREFIX . "/incidents/$id"],
        'body' => ['data' => apiV1IncidentShape($incident, true)],
    ];
}

/** Handler: POST /maintenance. Body: title, message, start, end, services (ids). */
function apiV1ScheduleMaintenance(Db $db, DateTimeZone $zone, Principal $actor, array $params, array $query, array $body, int $now): array
{
    $fields = apiV1Fields($body, ['title' => 'string', 'message' => 'string', 'start' => 'string', 'end' => 'string', 'services' => 'list']);
    $id = scheduleMaintenance($db, [
        'title' => $fields['title'],
        'message' => $fields['message'],
        'start' => $fields['start'],
        'end' => $fields['end'],
        'services' => $fields['services'],
    ], $zone, $actor->userId, $now);

    $incident = apiV1FindIncident(loadStatusInputs($db, $zone)['incidents'], $id);
    return [
        'status' => 201,
        'headers' => ['Location' => API_V1_PREFIX . "/incidents/$id"],
        'body' => ['data' => apiV1IncidentShape($incident, true)],
    ];
}
