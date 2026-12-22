<?php

namespace Tests\Integration;

use Db;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use SiteSettings;

/**
 * The monitor, notification and subscriber pipeline against a live database. Select the
 * engine with TEST_DB_DRIVER=mysql or TEST_DB_DRIVER=pgsql, as in the other integration
 * tests. The database named in the environment is wiped.
 */
final class MonitorPipelineTest extends TestCase
{
    private const NOW = 1782928800; // 2026-07-01 18:00:00 UTC
    private const OWNER_EMAIL = 'ops@example.com';

    private ?Db $db = null;
    private string $driver = '';
    private DateTimeZone $zone;

    protected function setUp(): void
    {
        $driver = getenv('TEST_DB_DRIVER') ?: '';
        if ($driver === '') {
            $this->markTestSkipped('TEST_DB_DRIVER not set; skipping monitor pipeline tests.');
        }
        $this->driver = $driver;
        $prefix = $driver === 'mysql' ? 'TEST_MYSQL_' : 'TEST_PGSQL_';
        $this->db = new Db(
            $driver,
            (string)getenv($prefix . 'HOST'),
            $driver === 'mysql' ? 3306 : 5432,
            (string)getenv($prefix . 'NAME'),
            (string)getenv($prefix . 'USER'),
            (string)getenv($prefix . 'PASS')
        );
        $this->zone = new DateTimeZone('America/New_York');

        $this->db->runScript((string)file_get_contents(PROJECT_ROOT . '/install/schema/' . $driver . '.sql'));
        $this->db->execute("INSERT INTO servicegroups (servicegroup_id, servicegroup_name) VALUES (1, 'Core')");
        $this->db->execute("INSERT INTO services (service_id, servicegroup_id, service_name) VALUES (1, 1, 'Mail'), (2, 1, 'Web')");
        // The root account takes id 1, so the monitor owner is id 2 as the tests expect.
        $this->db->insert('users', [
            'user_first_name' => 'Root', 'user_last_name' => 'User', 'user_email' => 'root@example.com',
            'user_password' => 'x', 'user_issuperuser' => 1, 'user_totpenabled' => 0,
        ], 'user_id');
        $this->db->insert('users', [
            'user_first_name' => 'Ops', 'user_last_name' => 'Owner', 'user_email' => self::OWNER_EMAIL,
            'user_password' => 'x', 'user_issuperuser' => 0, 'user_totpenabled' => 0,
        ], 'user_id');
        $this->setSetting('site_url', 'https://status.example.com');
        SiteSettings::clear();
    }

    protected function tearDown(): void
    {
        if ($this->db === null) {
            return;
        }
        $this->db->runScript($this->driver === 'mysql'
            ? 'SET FOREIGN_KEY_CHECKS = 0; DROP TABLE IF EXISTS monitors, notification_queue, subscribers, incident_service, incident_update, incident, services, servicegroups, service_status, incident_status, pes, settings, apikeys, user_permissions, users, log; SET FOREIGN_KEY_CHECKS = 1;'
            : 'DROP TABLE IF EXISTS monitors, notification_queue, subscribers, incident_service, incident_update, incident, services, servicegroups, service_status, incident_status, pes, settings, apikeys, user_permissions, users, log CASCADE;');
        SiteSettings::clear();
    }

    private function setSetting(string $key, string $value): void
    {
        $this->db->upsert('settings', ['setting_key' => $key, 'setting_value' => $value], ['setting_key']);
        SiteSettings::clear();
    }

    /** @return array<string, mixed> */
    private function monitorInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Mail API',
            'url' => 'https://mail.example.com/health',
            'service_id' => 1,
            'owner_user_id' => 2,
            'interval_seconds' => 60,
            'timeout_seconds' => 5,
            'degrade_after' => 2,
            'down_after' => 4,
            'slow_ms' => 2000,
            'incident_mode' => 'auto',
            'degraded_severity' => 'DEG',
            'down_severity' => 'MAJ',
            'incident_status' => 'INV',
            'enabled' => '1',
        ], $overrides);
    }

    private function monitor(int $id): array
    {
        return $this->db->one('SELECT * FROM monitors WHERE monitor_id = ?', [$id]);
    }

    private function check(int $id, bool $ok, int $now): array
    {
        $result = ['ok' => $ok, 'latency_ms' => $ok ? 120 : null, 'http_status' => $ok ? 200 : 503, 'error' => $ok ? null : 'HTTP 503'];
        return monitorApplyCheck($this->db, $this->monitor($id), $result, $now, $this->zone);
    }

    private function alertsTo(string $recipient): array
    {
        return $this->db->all('SELECT notification_subject, notification_body FROM notification_queue WHERE notification_recipient = ? ORDER BY notification_id', [$recipient]);
    }

    public function testFailuresDegradeThenTakeTheServiceDown(): void
    {
        $id = createMonitor($this->db, $this->monitorInput(), 2, self::NOW);

        $this->assertSame('none', $this->check($id, false, self::NOW + 60)['kind']);
        $this->assertSame('OPE', $this->monitor($id)['monitor_state']);

        $second = $this->check($id, false, self::NOW + 120);
        $this->assertSame(['kind' => 'opened', 'state' => 'DEG'], $second);
        $afterDegraded = $this->monitor($id);
        $this->assertNotNull($afterDegraded['monitor_incident_id']);
        $this->assertSame('DEG', $this->db->value('SELECT severity FROM incident_service WHERE incident_id = ? AND service_id = 1', [(int)$afterDegraded['monitor_incident_id']]));

        $this->check($id, false, self::NOW + 180);
        $down = $this->check($id, false, self::NOW + 240);
        $this->assertSame(['kind' => 'changed', 'state' => 'MAJ'], $down);
        $incidentId = (int)$this->monitor($id)['monitor_incident_id'];
        $this->assertSame('MAJ', $this->db->value('SELECT severity FROM incident_service WHERE incident_id = ? AND service_id = 1', [$incidentId]));

        $alerts = $this->alertsTo(self::OWNER_EMAIL);
        $this->assertCount(2, $alerts, 'One alert for degraded, one for down');
        $this->assertStringContainsString('Degraded', (string)$alerts[0]['notification_subject']);
        $this->assertStringContainsString('Major outage', (string)$alerts[1]['notification_subject']);
    }

    public function testRecoveryResolvesTheIncidentAndSendsAnAlert(): void
    {
        $id = createMonitor($this->db, $this->monitorInput(), 2, self::NOW);
        for ($i = 1; $i <= 4; $i++) {
            $this->check($id, false, self::NOW + $i * 60);
        }
        $incidentId = (int)$this->monitor($id)['monitor_incident_id'];

        $recovered = $this->check($id, true, self::NOW + 400);
        $this->assertSame(['kind' => 'recovered', 'state' => 'OPE'], $recovered);
        $this->assertNull($this->monitor($id)['monitor_incident_id']);
        $this->assertSame('RES', $this->db->value('SELECT incident_status_short FROM incident WHERE incident_id = ?', [$incidentId]));

        $last = $this->alertsTo(self::OWNER_EMAIL);
        $this->assertStringContainsString('passing its checks again', (string)end($last)['notification_subject']);
    }

    public function testNotifyOnlyMonitorsNeverOpenAnIncidentOrEmailSubscribers(): void
    {
        requestSubscription($this->db, 'watcher@example.com', self::NOW);
        confirmSubscription($this->db, $this->token('watcher@example.com'), self::NOW + 1);
        $id = createMonitor($this->db, $this->monitorInput(['incident_mode' => 'notify']), 2, self::NOW);
        for ($i = 1; $i <= 4; $i++) {
            $this->check($id, false, self::NOW + $i * 60);
        }
        $this->assertSame('MAJ', $this->monitor($id)['monitor_state']);
        $this->assertNull($this->monitor($id)['monitor_incident_id']);
        $this->assertSame(0, (int)$this->db->value('SELECT COUNT(*) FROM incident'));
        $this->assertCount(2, $this->alertsTo(self::OWNER_EMAIL), 'The owner is still told');
        $this->assertCount(1, $this->alertsTo('watcher@example.com'), 'Only the confirmation: no status email');
    }

    public function testTheChosenSeveritiesAndIncidentStatusAreUsed(): void
    {
        $id = createMonitor($this->db, $this->monitorInput([
            'degraded_severity' => 'MIN',
            'down_severity' => 'DEG',
            'incident_status' => 'IDE',
        ]), 2, self::NOW);
        $this->check($id, false, self::NOW + 60);
        $this->check($id, false, self::NOW + 120);
        $incidentId = (int)$this->monitor($id)['monitor_incident_id'];
        $this->assertSame('IDE', $this->db->value('SELECT incident_status_short FROM incident WHERE incident_id = ?', [$incidentId]));
        $this->assertSame('MIN', $this->db->value('SELECT severity FROM incident_service WHERE incident_id = ? AND service_id = 1', [$incidentId]));

        $this->check($id, false, self::NOW + 180);
        $this->check($id, false, self::NOW + 240);
        $this->assertSame('DEG', $this->db->value('SELECT severity FROM incident_service WHERE incident_id = ? AND service_id = 1', [$incidentId]));
        $this->assertSame('IDE', $this->db->value('SELECT incident_status_short FROM incident WHERE incident_id = ?', [$incidentId]));
    }

    public function testAnUnknownIncidentChoiceIsRefused(): void
    {
        foreach ([
            ['incident_mode', 'broadcast'],
            ['degraded_severity', 'OPE'],
            ['down_severity', 'PLA'],
            ['incident_status', 'RES'],
        ] as [$field, $value]) {
            try {
                createMonitor($this->db, $this->monitorInput([$field => $value]), 2, self::NOW);
                $this->fail("$field=$value should be refused");
            } catch (\MonitorValidationException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(0, (int)$this->db->value('SELECT COUNT(*) FROM monitors'));
    }

    public function testAMonitorWithoutAnEmailAddressQueuesNothingForTheOwner(): void
    {
        $this->db->execute("UPDATE users SET user_email = '' WHERE user_id = 2");
        $id = createMonitor($this->db, $this->monitorInput(), 2, self::NOW);
        for ($i = 1; $i <= 4; $i++) {
            $this->check($id, false, self::NOW + $i * 60);
        }
        $this->assertSame(0, (int)$this->db->value('SELECT COUNT(*) FROM notification_queue'));
        $this->assertSame('MAJ', $this->monitor($id)['monitor_state'], 'The state still changes');
    }

    public function testSubscribersReceiveUpdatesOnlyAfterConfirming(): void
    {
        $this->assertTrue(requestSubscription($this->db, '  Reader@Example.COM ', self::NOW)['ok']);
        $confirmation = $this->alertsTo('reader@example.com');
        $this->assertCount(1, $confirmation);
        preg_match('/token=([a-f0-9]{64})/', (string)$confirmation[0]['notification_body'], $m);
        $token = $m[1];

        createIncident($this->db, [
            'title' => 'Before confirming', 'status' => 'INV', 'update' => '<p>Nothing yet.</p>', 'severity' => 'MIN', 'services' => [2],
        ], $this->zone, 2, self::NOW);
        $this->assertCount(1, $this->alertsTo('reader@example.com'), 'Unconfirmed addresses get only the confirmation link');

        $this->assertTrue(confirmSubscription($this->db, $token, self::NOW + 60));

        createIncident($this->db, [
            'title' => 'Database slow', 'status' => 'INV', 'update' => '<p>We are looking into it.</p>', 'severity' => 'MIN', 'services' => [2],
        ], $this->zone, 2, self::NOW + 120);
        $updates = $this->alertsTo('reader@example.com');
        $this->assertCount(2, $updates);
        $this->assertStringContainsString('Database slow', (string)$updates[1]['notification_subject']);
        $this->assertStringContainsString('We are looking into it.', (string)$updates[1]['notification_body']);
        $this->assertStringContainsString('unsubscribe.php?token=' . $token, (string)$updates[1]['notification_body']);

        $this->assertTrue(unsubscribeSubscription($this->db, $token, self::NOW + 180));
        $this->assertFalse(unsubscribeSubscription($this->db, $token, self::NOW + 181), 'A second unsubscribe changes nothing');
        createIncident($this->db, [
            'title' => 'After leaving', 'status' => 'INV', 'update' => '<p>Not for you.</p>', 'severity' => 'MIN', 'services' => [2],
        ], $this->zone, 2, self::NOW + 240);
        $this->assertCount(2, $this->alertsTo('reader@example.com'));
    }

    public function testSignUpsAreRateLimitedAndGiveTheSameAnswer(): void
    {
        $first = requestSubscription($this->db, 'busy@example.com', self::NOW);
        $second = requestSubscription($this->db, 'busy@example.com', self::NOW + 30);
        $this->assertSame($first, $second, 'The reply does not depend on the address');
        $this->assertCount(1, $this->alertsTo('busy@example.com'), 'No second confirmation within the cooldown');

        $this->assertTrue(requestSubscription($this->db, 'busy@example.com', self::NOW + 900)['ok']);
        $this->assertCount(2, $this->alertsTo('busy@example.com'));
    }

    public function testAnAlreadySubscribedAddressGetsNoNewEmail(): void
    {
        requestSubscription($this->db, 'member@example.com', self::NOW);
        $token = $this->token('member@example.com');
        confirmSubscription($this->db, $token, self::NOW + 10);

        requestSubscription($this->db, 'member@example.com', self::NOW + 2000);
        $this->assertCount(1, $this->alertsTo('member@example.com'));
    }

    public function testSignUpIsClosedUntilThePublicAddressIsSet(): void
    {
        $this->setSetting('site_url', '');
        $result = requestSubscription($this->db, 'someone@example.com', self::NOW);
        $this->assertFalse($result['ok']);
        $this->assertSame([], $this->alertsTo('someone@example.com'));
    }

    public function testAConfirmationLinkExpiresAfterAWeek(): void
    {
        requestSubscription($this->db, 'late@example.com', self::NOW);
        $token = $this->token('late@example.com');
        $this->assertFalse(confirmSubscription($this->db, $token, self::NOW + 8 * 86400));
    }

    public function testAFailingMessageIsRetriedWithBackoffThenGivenUp(): void
    {
        queueNotification($this->db, self::OWNER_EMAIL, 'Subject', 'Body', self::NOW);
        $failing = static function (): void {
            throw new \RuntimeException('The mail server did not accept the message.');
        };

        $first = dispatchNotifications($this->db, $failing, self::NOW);
        $this->assertSame(['sent' => 0, 'retry' => 1, 'failed' => 0], $first);
        $this->assertSame(0, dispatchNotifications($this->db, $failing, self::NOW + 30)['retry'], 'Not due yet');

        $now = self::NOW;
        $final = null;
        for ($attempt = 2; $attempt <= 6; $attempt++) {
            $now += 100000;
            $final = dispatchNotifications($this->db, $failing, $now);
        }
        $this->assertSame(['sent' => 0, 'retry' => 0, 'failed' => 1], $final);
        $row = $this->db->one('SELECT notification_status, notification_attempts, notification_last_error FROM notification_queue');
        $this->assertSame('FAILED', $row['notification_status']);
        $this->assertSame(6, (int)$row['notification_attempts']);
        $this->assertStringContainsString('did not accept', (string)$row['notification_last_error']);
    }

    public function testASentMessageIsMarkedSent(): void
    {
        queueNotification($this->db, self::OWNER_EMAIL, 'Subject', 'Body', self::NOW);
        $sent = [];
        $counts = dispatchNotifications($this->db, function (string $to, string $subject) use (&$sent): void {
            $sent[] = [$to, $subject];
        }, self::NOW);
        $this->assertSame(['sent' => 1, 'retry' => 0, 'failed' => 0], $counts);
        $this->assertSame([[self::OWNER_EMAIL, 'Subject']], $sent);
        $this->assertSame('SENT', $this->db->value('SELECT notification_status FROM notification_queue'));
        $this->assertSame(['PENDING' => 0, 'FAILED' => 0, 'SENT' => 1], notificationCounts($this->db));
    }

    public function testOnlyDueMonitorsAreChecked(): void
    {
        $due = createMonitor($this->db, $this->monitorInput(['name' => 'Due']), 2, self::NOW);
        $later = createMonitor($this->db, $this->monitorInput(['name' => 'Later']), 2, self::NOW);
        $this->db->execute('UPDATE monitors SET monitor_next_check = ? WHERE monitor_id = ?', [self::NOW + 3600, $later]);

        $checked = [];
        $counts = monitorRunDue($this->db, $this->zone, function (string $url, int $timeout) use (&$checked): array {
            $checked[] = $url;
            return ['ok' => true, 'latency_ms' => 80, 'http_status' => 200, 'error' => null];
        }, self::NOW);

        $this->assertSame(['checked' => 1, 'changed' => 0, 'errors' => 0], $counts);
        $this->assertSame(['https://mail.example.com/health'], $checked);
        $this->assertSame(self::NOW + 60, (int)$this->monitor($due)['monitor_next_check']);
        $this->assertSame(self::NOW + 3600, (int)$this->monitor($later)['monitor_next_check']);
    }

    public function testDisabledMonitorsAreNotChecked(): void
    {
        createMonitor($this->db, $this->monitorInput(['enabled' => '']), 2, self::NOW);
        $counts = monitorRunDue($this->db, $this->zone, static fn (): array => ['ok' => true, 'latency_ms' => 1, 'http_status' => 200, 'error' => null], self::NOW);
        $this->assertSame(0, $counts['checked']);
    }

    public function testDeletingAMonitorLeavesANoteOnItsOpenIncident(): void
    {
        $id = createMonitor($this->db, $this->monitorInput(), 2, self::NOW);
        $this->check($id, false, self::NOW + 60);
        $this->check($id, false, self::NOW + 120);
        $incidentId = (int)$this->monitor($id)['monitor_incident_id'];

        $this->assertTrue(deleteMonitor($this->db, $id, 2, $this->zone, self::NOW + 200));
        $this->assertSame(0, (int)$this->db->value('SELECT COUNT(*) FROM monitors'));
        $this->assertSame('MON', $this->db->value('SELECT incident_status_short FROM incident WHERE incident_id = ?', [$incidentId]));
        $this->assertStringContainsString('turned off', (string)$this->db->value('SELECT incident_update_description FROM incident_update WHERE incident_update_incident_id = ? ORDER BY incident_update_id DESC LIMIT 1', [$incidentId]));
    }

    public function testInvalidMonitorInputIsRefusedWithoutSaving(): void
    {
        $this->expectException(\MonitorValidationException::class);
        createMonitor($this->db, $this->monitorInput(['url' => 'ftp://mail.example.com/']), 2, self::NOW);
    }

    public function testMigration041EncryptsSecretsInPlaceAndIsIdempotent(): void
    {
        $this->setSetting('mail_password', 'plain-smtp-secret');
        $this->db->execute("UPDATE users SET user_totpsecret = 'JBSWY3DPEHPK3PXP' WHERE user_id = 1");

        $migrate = require PROJECT_ROOT . '/install/migrations/0.4.1.php';
        $migrate($this->db);
        $migrate($this->db);

        $stored = (string)$this->db->value("SELECT setting_value FROM settings WHERE setting_key = 'mail_password'");
        $this->assertTrue(secretIsEncrypted($stored));
        $this->assertStringNotContainsString('plain-smtp-secret', $stored);
        $this->assertSame('plain-smtp-secret', secretReadValue($stored, secretContextMailPassword()));

        $totp = (string)$this->db->value('SELECT user_totpsecret FROM users WHERE user_id = 1');
        $this->assertTrue(secretIsEncrypted($totp));
        $this->assertSame('JBSWY3DPEHPK3PXP', secretReadValue($totp, secretContextTotp(1)));

        $this->assertFalse($this->db->hasColumn('monitors', 'monitor_publish'), 'the publish column is gone');
    }

    public function testTheMigrationCanRunTwiceKeepsSettingsAndGrantsTheNewPermission(): void
    {
        $this->setSetting('mail_host', 'kept.example.com');
        $this->db->insert('users', [
            'user_first_name' => 'Ada', 'user_last_name' => 'Admin', 'user_email' => 'ada@example.com',
            'user_password' => 'x', 'user_issuperuser' => 0, 'user_totpenabled' => 0,
        ], 'user_id');
        $this->db->execute("INSERT INTO user_permissions (user_id, permission) VALUES (3, 'services:write')");

        $migrate = require PROJECT_ROOT . '/install/migrations/0.4.0.php';
        $migrate($this->db);
        $migrate($this->db);

        SiteSettings::clear();
        $this->assertSame('kept.example.com', getSetting($this->db, 'mail_host'));
        $this->assertSame('off', getSetting($this->db, 'mail_transport'));
        $this->assertTrue($this->db->hasTable('monitors'));
        $this->assertSame(1, (int)$this->db->value("SELECT COUNT(*) FROM user_permissions WHERE user_id = 3 AND permission = 'monitors:manage'"));
        $this->assertSame(0, (int)$this->db->value("SELECT COUNT(*) FROM user_permissions WHERE user_id = 2 AND permission = 'monitors:manage'"));
    }

    private function token(string $email): string
    {
        $body = (string)$this->db->value('SELECT notification_body FROM notification_queue WHERE notification_recipient = ? ORDER BY notification_id DESC LIMIT 1', [$email]);
        preg_match('/token=([a-f0-9]{64})/', $body, $m);
        return $m[1];
    }
}
