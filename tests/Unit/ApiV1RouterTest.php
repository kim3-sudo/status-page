<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/lib/authz.php';
require_once PROJECT_ROOT . '/lib/api_v1.php';

final class ApiV1RouterTest extends TestCase
{
    public function testMatchesAKnownRouteWithItsParameters(): void
    {
        $match = apiV1Match('GET', '/services/12');
        $this->assertSame(200, $match['status']);
        $this->assertSame('apiV1GetService', $match['route']['handler']);
        $this->assertSame(['id' => 12], $match['params']);
    }

    public function testAPathThatExistsUnderAnotherMethodIsNotFound(): void
    {
        $match = apiV1Match('DELETE', '/services');
        $this->assertSame(405, $match['status']);
        $this->assertSame(['GET'], $match['allow']);

        $both = apiV1Match('PUT', '/incidents');
        $this->assertSame(405, $both['status']);
        $this->assertSame(['GET', 'POST'], $both['allow']);
    }

    public function testUnknownPathsAreNotFound(): void
    {
        $this->assertSame(404, apiV1Match('GET', '/nope')['status']);
        $this->assertSame(404, apiV1Match('GET', '/')['status']);
        $this->assertSame(404, apiV1Match('GET', '/services/abc')['status']);
        $this->assertSame(404, apiV1Match('GET', '/services/0')['status']);
        $this->assertSame(404, apiV1Match('GET', '/services/-4')['status']);
        $this->assertSame(404, apiV1Match('GET', '/services/1.5')['status']);
        $this->assertSame(404, apiV1Match('GET', '/services/9999999999')['status']);
        $this->assertSame(404, apiV1Match('GET', '/services/1/extra')['status']);
    }

    public function testATrailingSlashIsIgnored(): void
    {
        $this->assertSame(200, apiV1Match('GET', '/services/')['status']);
        $this->assertSame(200, apiV1Match('get', '/status')['status'], 'the method is case-insensitive');
    }

    public function testEveryRouteHasAHandlerAKnownPermissionAndIsUnique(): void
    {
        $seen = [];
        foreach (apiV1Routes() as $route) {
            $this->assertTrue(function_exists($route['handler']), $route['handler'] . ' must exist');
            $this->assertTrue(authzIsKnown($route['permission']), $route['permission']);
            $this->assertTrue(AUTHZ_CATALOGUE[$route['permission']]['api'], $route['permission'] . ' must be usable by API keys');
            $key = $route['method'] . ' ' . $route['pattern'];
            $this->assertArrayNotHasKey($key, $seen, "duplicate route $key");
            $seen[$key] = true;
        }
    }

    public function testRoutePatternsMatchTheOpenApiPathKeys(): void
    {
        // Every route must be documented. The spec's path keys are checked here so the
        // two cannot drift apart. Paths in the spec are written as /v1 + pattern.
        $spec = (string)file_get_contents(PROJECT_ROOT . '/docs/api/openapi.yaml');
        preg_match_all('/^  \/v1(\/[^:\s]*):\s*$/m', $spec, $found);
        $documentedPaths = array_unique($found[1]);
        foreach (apiV1Routes() as $route) {
            $this->assertContains($route['pattern'], $documentedPaths, "{$route['method']} {$route['pattern']} is not in the OpenAPI spec");
        }
        $this->assertCount(count(array_unique(array_column(apiV1Routes(), 'pattern'))), $documentedPaths, 'the spec documents a path that is not routed');
    }

    public function testPathIsReadFromTheRewrittenRequest(): void
    {
        $server = ['SCRIPT_NAME' => '/api/v1/index.php', 'REQUEST_URI' => '/api/v1/services/3?x=1'];
        $this->assertSame('/services/3', apiV1PathFromRequest($server));
    }

    public function testPathIsReadFromASubdirectoryInstall(): void
    {
        $server = ['SCRIPT_NAME' => '/status-page/api/v1/index.php', 'REQUEST_URI' => '/status-page/api/v1/incidents/3'];
        $this->assertSame('/incidents/3', apiV1PathFromRequest($server));
    }

    public function testPathInfoIsUsedWhenThereIsNoRewrite(): void
    {
        $server = ['SCRIPT_NAME' => '/api/v1/index.php', 'REQUEST_URI' => '/api/v1/index.php/services', 'PATH_INFO' => '/services'];
        $this->assertSame('/services', apiV1PathFromRequest($server));

        $withoutPathInfo = ['SCRIPT_NAME' => '/api/v1/index.php', 'REQUEST_URI' => '/api/v1/index.php/status'];
        $this->assertSame('/status', apiV1PathFromRequest($withoutPathInfo));
    }

    public function testRootAndEmptyPathsBecomeSlash(): void
    {
        $this->assertSame('/', apiV1PathFromRequest(['SCRIPT_NAME' => '/api/v1/index.php', 'REQUEST_URI' => '/api/v1/']));
        $this->assertSame('/', apiV1PathFromRequest(['SCRIPT_NAME' => '/api/v1/index.php', 'REQUEST_URI' => '/api/v1']));
        $this->assertSame('/', apiV1PathFromRequest([]));
    }

    public function testJsonBodyMustBeAnObject(): void
    {
        $this->assertSame(['title' => 'x'], apiV1Body('application/json; charset=utf-8', '{"title":"x"}', []));
        $this->assertSame([], apiV1Body('application/json', '', []));
        $this->assertSame([], apiV1Body('application/json', '  ', []));
        $this->assertBodyError(400, 'malformed_json', fn () => apiV1Body('application/json', '{"title":', []));
        $this->assertBodyError(400, 'malformed_json', fn () => apiV1Body('application/json', '["a"]', []));
        $this->assertBodyError(400, 'malformed_json', fn () => apiV1Body('application/json', '"text"', []));
    }

    public function testFormBodiesAreUsedAsPosted(): void
    {
        $form = ['title' => 'x', 'services' => ['1', '2']];
        $this->assertSame($form, apiV1Body('application/x-www-form-urlencoded', '', $form));
        $this->assertSame($form, apiV1Body('multipart/form-data; boundary=abc', '', $form));
        $this->assertSame($form, apiV1Body('', '', $form));
    }

    public function testOtherContentTypesAreRefused(): void
    {
        $this->assertBodyError(415, 'unsupported_media_type', fn () => apiV1Body('text/plain', 'x', []));
    }

    public function testFieldsAreCoercedAndChecked(): void
    {
        $clean = apiV1Fields(
            ['title' => 'Db down', 'severity' => 2, 'services' => [1, 2], 'start' => null],
            ['title' => 'string', 'severity' => 'string', 'services' => 'list', 'start' => 'string', 'message' => 'string']
        );
        $this->assertSame(['title' => 'Db down', 'severity' => '2', 'services' => [1, 2], 'start' => '', 'message' => ''], $clean);
    }

    public function testFieldsRejectArraysBooleansAndNonListValues(): void
    {
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1Fields(['title' => ['x']], ['title' => 'string']));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1Fields(['title' => true], ['title' => 'string']));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1Fields(['services' => '1,2'], ['services' => 'list']));
    }

    public function testWholeNumbersAreBounded(): void
    {
        $this->assertSame(1, apiV1WholeNumber('1', 'n', 1));
        $this->assertSame(200, apiV1WholeNumber(200, 'n', 1, 200));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1WholeNumber('201', 'n', 1, 200));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1WholeNumber('0', 'n', 1));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1WholeNumber('x', 'n', 0));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1WholeNumber(['1'], 'n', 0));
    }

    public function testIncidentListQueryDefaultsAndRejections(): void
    {
        $query = apiV1IncidentListQuery([]);
        $this->assertSame(['status' => 'all', 'service_id' => null, 'limit' => 50, 'offset' => 0], $query);

        $query = apiV1IncidentListQuery(['status' => 'open', 'service_id' => '4', 'limit' => '200', 'offset' => '10']);
        $this->assertSame(['status' => 'open', 'service_id' => 4, 'limit' => 200, 'offset' => 10], $query);

        $this->assertBodyError(422, 'validation_failed', fn () => apiV1IncidentListQuery(['status' => 'later']));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1IncidentListQuery(['limit' => '201']));
        $this->assertBodyError(422, 'validation_failed', fn () => apiV1IncidentListQuery(['offset' => '-1']));
    }

    public function testTimesAreIso8601InUtc(): void
    {
        $this->assertSame('1970-01-01T00:00:00Z', apiV1Time(0));
        $this->assertSame('2026-12-21T15:30:05Z', apiV1Time(strtotime('2026-12-21T15:30:05Z')));
    }

    public function testErrorResponseHasTheDocumentedShape(): void
    {
        $response = apiV1ErrorResponse(401, 'unauthorized', 'Nope.', ['WWW-Authenticate' => 'Bearer']);
        $this->assertSame(401, $response['status']);
        $this->assertSame(['WWW-Authenticate' => 'Bearer'], $response['headers']);
        $this->assertSame(['error' => ['code' => 'unauthorized', 'message' => 'Nope.']], $response['body']);
    }

    public function testServiceShapeReportsTheLabelAndRoundsUptime(): void
    {
        $shape = apiV1ServiceShape([
            'id' => 2, 'name' => 'Mail', 'description' => null, 'link' => null, 'group_id' => 1,
            'status' => 'MIN', 'uptime' => 99.98765,
        ]);
        $this->assertSame('Minor Outage', $shape['status']['label']);
        $this->assertSame('MIN', $shape['status']['code']);
        $this->assertSame(99.988, $shape['uptime_percent']);
    }

    public function testIncidentListFiltersPagesAndOrders(): void
    {
        $incidents = $this->fixtureIncidents();

        $all = apiV1PageIncidents($incidents, apiV1IncidentListQuery([]));
        $this->assertSame(3, $all['total'], 'the incident with no updates is never listed');
        $this->assertSame([3, 2, 1], array_column($all['items'], 'id'), 'newest start first');
        $this->assertArrayNotHasKey('updates', $all['items'][0], 'lists leave out updates');

        $open = apiV1PageIncidents($incidents, apiV1IncidentListQuery(['status' => 'open']));
        $this->assertSame([3, 1], array_column($open['items'], 'id'));

        $resolved = apiV1PageIncidents($incidents, apiV1IncidentListQuery(['status' => 'resolved']));
        $this->assertSame([2], array_column($resolved['items'], 'id'));

        $service = apiV1PageIncidents($incidents, apiV1IncidentListQuery(['service_id' => '5']));
        $this->assertSame([3, 2], array_column($service['items'], 'id'));

        $paged = apiV1PageIncidents($incidents, apiV1IncidentListQuery(['limit' => '1', 'offset' => '1']));
        $this->assertSame([2], array_column($paged['items'], 'id'));
        $this->assertSame(3, $paged['total'], 'total ignores paging');
    }

    public function testIncidentDetailListsUpdatesNewestFirstAndServicesByIdAndSeverity(): void
    {
        $t = strtotime('2026-12-21T10:00:00Z');
        $incident = [
            'id' => 9, 'description' => 'Two updates', 'status' => 'MON', 'status_name' => 'Monitoring',
            'start' => $t, 'services' => [6 => 'MIN', 5 => 'DEG'],
            'updates' => [
                ['id' => 10, 'ts' => $t, 'status' => 'IDE', 'status_name' => 'Identified', 'description' => '<p>First</p>'],
                ['id' => 11, 'ts' => $t + 60, 'status' => 'MON', 'status_name' => 'Monitoring', 'description' => '<p>Second</p>'],
            ],
        ];
        $shape = apiV1IncidentShape($incident, true);

        $this->assertSame('Monitoring', $shape['status']['label']);
        $this->assertSame([['id' => 5, 'severity' => 'DEG'], ['id' => 6, 'severity' => 'MIN']], $shape['services']);
        $this->assertSame([11, 10], array_column($shape['updates'], 'id'));
        $this->assertSame('<p>Second</p>', $shape['updates'][0]['body_html']);
        $this->assertSame('2026-12-21T10:00:00Z', $shape['started_at']);
        $this->assertSame('2026-12-21T10:01:00Z', $shape['updates'][0]['timestamp']);
    }

    public function testIncidentWithoutStartHasNullStartedAt(): void
    {
        $incident = $this->fixtureIncidents()[3];
        $this->assertNull(apiV1IncidentShape($incident, false)['started_at']);
    }

    /** @return list<array<string, mixed>> */
    private function fixtureIncidents(): array
    {
        $t = strtotime('2026-12-20T10:00:00Z');
        return [
            [
                'id' => 1, 'description' => 'Oldest open', 'status' => 'IDE', 'status_name' => 'Identified',
                'start' => $t, 'services' => [1 => 'MIN'],
                'updates' => [['id' => 10, 'ts' => $t, 'status' => 'IDE', 'status_name' => 'Identified', 'description' => '<p>First</p>']],
            ],
            [
                'id' => 2, 'description' => 'Resolved', 'status' => 'RES', 'status_name' => 'Resolved',
                'start' => $t + 3600, 'services' => [5 => 'MAJ'],
                'updates' => [['id' => 11, 'ts' => $t + 3600, 'status' => 'RES', 'status_name' => 'Resolved', 'description' => '<p>Done</p>']],
            ],
            [
                'id' => 3, 'description' => 'Newest open', 'status' => 'MON', 'status_name' => 'Monitoring',
                'start' => $t + 7200, 'services' => [5 => 'DEG', 6 => 'MIN'],
                'updates' => [
                    ['id' => 12, 'ts' => $t + 7200, 'status' => 'INV', 'status_name' => 'Investigating', 'description' => '<p>Looking</p>'],
                ],
            ],
            [
                'id' => 4, 'description' => 'Never updated', 'status' => 'IDE', 'status_name' => 'Identified',
                'start' => null, 'services' => [], 'updates' => [],
            ],
        ];
    }

    /** Asserts that $callable throws an ApiV1Exception with the given status and code. */
    private function assertBodyError(int $status, string $code, callable $callable): void
    {
        try {
            $callable();
        } catch (\ApiV1Exception $e) {
            $this->assertSame($status, $e->httpStatus);
            $this->assertSame($code, $e->errorCode);
            return;
        }
        $this->fail("Expected an ApiV1Exception with code $code");
    }
}
