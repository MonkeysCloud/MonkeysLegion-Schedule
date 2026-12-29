<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Tests\Feature;

use MonkeysLegion\Logger\Logger;
use MonkeysLegion\Schedule\Discovery\AttributeScanner;
use MonkeysLegion\Schedule\Driver\CacheDriver;
use MonkeysLegion\Schedule\Driver\NullSchedule;
use MonkeysLegion\Schedule\Schedule;
use MonkeysLegion\Schedule\ScheduleManager;
use MonkeysLegion\Schedule\Support\CronParser;
use MonkeysLegion\Schedule\Task;
use MonkeysLegion\Schedule\Tests\Fixtures\ArrayCache;
use PHPUnit\Framework\TestCase;

final class SchedulerIntegrationTest extends TestCase
{
    private CacheDriver $driver;
    private Schedule $schedule;
    private CronParser $parser;

    protected function setUp(): void
    {
        $cache = ArrayCache::create();
        $this->driver = new CacheDriver($cache);
        $this->parser = new CronParser('UTC');
        $this->schedule = new Schedule(new ScheduleManager($cache, null, $this->driver));
    }

    public function testManualRegistrationAndRunning(): void
    {
        $executed = false;
        $this->schedule->call(function () use (&$executed) {
            $executed = true;
        })->everyMinute();

        $tasks = $this->schedule->getTasks();
        $this->assertCount(1, $tasks);

        foreach ($tasks as $task) {
            if ($task->isDue($this->parser)) {
                $task->execute();
            }
        }

        $this->assertTrue($executed);
    }

    public function testPublishedLoggerWorksForDebugTasks(): void
    {
        $logger = new Logger();
        $scanner = new AttributeScanner([''], __DIR__ . '/../Fixtures/Scanner');
        $manager = new ScheduleManager(null, $scanner, new NullSchedule(), $logger, debugMode: true);

        $discovered = $manager->all();
        $this->assertCount(2, $discovered);
        $this->assertSame($logger, $discovered[0]->logger);

        $task = $manager->call(fn() => 'logged');
        $this->assertSame($logger, $task->logger);
        $this->assertSame('logged', $task->execute());
    }

    public function testPendingAdHocTasksPushedAndPopped(): void
    {
        $task = new Task('echo pending');
        $this->driver->push($task);

        $pending = $this->schedule->getPendingTasks();
        $this->assertCount(1, $pending);
        $this->assertSame($task->id, $pending[0]->id);
        $this->assertSame(['output' => 'pending', 'error' => '', 'exit_code' => 0], $pending[0]->execute());
        $this->assertSame([], $this->schedule->getPendingTasks());
    }

    public function testSubMinuteTaskDetection(): void
    {
        $task = new Task('echo 1', '* * * * * *');
        $specificSecond = new Task('echo 1', '30 * * * * *');
        $now = new \DateTimeImmutable('2026-01-01 12:00:30 UTC');

        $this->assertTrue($this->parser->isDue($task->expression, $now));
        $this->assertTrue($this->parser->isDue($specificSecond->expression, $now));
        $this->assertFalse($this->parser->isDue($specificSecond->expression, $now->modify('+1 second')));
    }

    public function testFrequencySplicingWithSubMinute(): void
    {
        $task = new Task('echo 1', '* * * * *');
        $task->dailyAt('14:30');
        $this->assertSame('30 14 * * *', $task->expression);

        $subTask = new Task('echo 1', '* * * * * *');
        $subTask->dailyAt('14:30');
        $this->assertSame('* 30 14 * * *', $subTask->expression);
    }
}
