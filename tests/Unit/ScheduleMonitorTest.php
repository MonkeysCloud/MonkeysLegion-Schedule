<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Tests\Unit;

use DateTimeImmutable;
use MonkeysLegion\Schedule\Monitor\ScheduleMonitor;
use MonkeysLegion\Schedule\Monitor\TaskHealth;
use MonkeysLegion\Schedule\Task;
use PHPUnit\Framework\TestCase;

final class ScheduleMonitorTest extends TestCase
{
    public function testHealthTracksRunsByTaskId(): void
    {
        $task = new Task('echo monitored', name: 'monitored');
        $monitor = new ScheduleMonitor();
        $neverRun = $monitor->check($task);
        $this->assertSame($task->id, $neverRun->name);
        $this->assertSame(TaskHealth::STATUS_NEVER_RUN, $neverRun->status);

        for ($i = 0; $i < 3; $i++) {
            $monitor->recordRun($task->id, false, 0.1, 'test failure');
        }
        $failed = $monitor->check($task);
        $this->assertSame(TaskHealth::STATUS_UNHEALTHY, $failed->status);
        $this->assertSame(3, $failed->failureCount);
        $this->assertSame('test failure', $failed->lastError);

        $monitor->recordRun($task->id, true, 0.1);
        $healthy = $monitor->check($task);
        $this->assertSame(TaskHealth::STATUS_HEALTHY, $healthy->status);
        $this->assertSame(0, $healthy->failureCount);
        $this->assertNull($healthy->lastError);

        $overdue = $monitor->check($task, new DateTimeImmutable('+3 hours'));
        $this->assertTrue($overdue->overdue);
        $this->assertSame(TaskHealth::STATUS_DEGRADED, $overdue->status);
        $this->assertSame([], $monitor->unhealthy([$task]));
        $this->assertSame([0], array_keys($monitor->unhealthy([$task, new Task('echo never-run')])));
    }
}
