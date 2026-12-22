<?php

namespace Tests\Unit;

use MonitorValidationException;
use PHPUnit\Framework\TestCase;

/**
 * The monitor state machine and its input checks. Everything here is pure: no database
 * and no network. The HTTP check is pointed at a port nothing listens on, so it fails
 * at once.
 */
final class MonitorStateTest extends TestCase
{
    private const LIMITS = ['degrade_after' => 2, 'down_after' => 4, 'slow_ms' => 2000];

    private function step(string $state, int $failures, int $slow, bool $ok, ?int $latency = 100): array
    {
        return monitorNextState(['state' => $state, 'failures' => $failures, 'slow' => $slow], $ok, $latency, self::LIMITS);
    }

    public function testAFastPassingCheckLeavesTheServiceOperational(): void
    {
        $this->assertSame(['state' => 'OPE', 'failures' => 0, 'slow' => 0], $this->step('OPE', 0, 0, true));
    }

    public function testOneFailureIsNotYetAWarning(): void
    {
        $next = $this->step('OPE', 0, 0, false, null);
        $this->assertSame('OPE', $next['state']);
        $this->assertSame(1, $next['failures']);
    }

    public function testTheServiceIsMarkedDegradedBeforeItIsDown(): void
    {
        $first = $this->step('OPE', 0, 0, false, null);
        $second = $this->step($first['state'], $first['failures'], $first['slow'], false, null);
        $this->assertSame('DEG', $second['state']);
        $this->assertSame(2, $second['failures']);
    }

    public function testTheServiceIsMarkedDownAfterTheDownThreshold(): void
    {
        $state = ['state' => 'OPE', 'failures' => 0, 'slow' => 0];
        $seen = [];
        for ($i = 0; $i < 4; $i++) {
            $state = $this->step($state['state'], $state['failures'], $state['slow'], false, null);
            $seen[] = $state['state'];
        }
        $this->assertSame(['OPE', 'DEG', 'DEG', 'MAJ'], $seen);
    }

    public function testAPassingCheckReturnsADownServiceToOperational(): void
    {
        $next = $this->step('MAJ', 9, 0, true, 150);
        $this->assertSame(['state' => 'OPE', 'failures' => 0, 'slow' => 0], $next);
    }

    public function testThreeSlowChecksInARowDegradeTheService(): void
    {
        $state = ['state' => 'OPE', 'failures' => 0, 'slow' => 0];
        $states = [];
        for ($i = 0; $i < 3; $i++) {
            $state = $this->step($state['state'], $state['failures'], $state['slow'], true, 2500);
            $states[] = $state['state'];
        }
        $this->assertSame(['OPE', 'OPE', 'DEG'], $states);
    }

    public function testAFastCheckResetsTheSlowStreak(): void
    {
        $slow = $this->step('OPE', 0, 2, true, 2500);
        $this->assertSame(3, $slow['slow']);
        $fast = $this->step($slow['state'], $slow['failures'], $slow['slow'], true, 200);
        $this->assertSame(0, $fast['slow']);
        $this->assertSame('OPE', $fast['state']);
    }

    public function testAFailureInsideASlowStreakKeepsTheDegradedState(): void
    {
        $next = $this->step('DEG', 0, 3, false, null);
        $this->assertSame('DEG', $next['state']);
        $this->assertSame(1, $next['failures']);
        $this->assertSame(0, $next['slow']);
    }

    public function testTransitionKindsDescribeTheChange(): void
    {
        $this->assertSame('none', monitorTransitionKind('DEG', 'DEG'));
        $this->assertSame('opened', monitorTransitionKind('OPE', 'DEG'));
        $this->assertSame('opened', monitorTransitionKind('OPE', 'MAJ'));
        $this->assertSame('changed', monitorTransitionKind('DEG', 'MAJ'));
        $this->assertSame('changed', monitorTransitionKind('MAJ', 'DEG'));
        $this->assertSame('recovered', monitorTransitionKind('MAJ', 'OPE'));
        $this->assertSame('recovered', monitorTransitionKind('DEG', 'OPE'));
    }

    public function testStateLabelsAreReadable(): void
    {
        $this->assertSame('Operational', monitorStateLabel('OPE'));
        $this->assertSame('Degraded', monitorStateLabel('DEG'));
        $this->assertSame('Major outage', monitorStateLabel('MAJ'));
    }

    public function testWholeNumberInputIsCheckedAgainstItsRange(): void
    {
        $this->assertSame(60, monitorInt('60', 30, 86400, 'bad'));
        $this->assertSame(5, monitorInt(' 5 ', 1, 10, 'bad'));
        foreach (['', '0', '61', '6.5', 'abc', null] as $value) {
            try {
                monitorInt($value, 1, 60, 'out of range');
                $this->fail('Expected a validation error for ' . var_export($value, true));
            } catch (MonitorValidationException $e) {
                $this->assertSame('out of range', $e->getMessage());
            }
        }
    }

    public function testAClosedPortFailsTheHttpCheckQuickly(): void
    {
        $started = microtime(true);
        $result = monitorHttpCheck('http://127.0.0.1:1/', 3);
        $this->assertFalse($result['ok']);
        $this->assertNull($result['http_status']);
        $this->assertNotEmpty($result['error']);
        $this->assertLessThan(5.0, microtime(true) - $started);
    }

    public function testOnlyHttpAndHttpsAreCheckedAsMonitorTargets(): void
    {
        $result = monitorHttpCheck('file:///etc/passwd', 3);
        $this->assertFalse($result['ok']);
    }
}
