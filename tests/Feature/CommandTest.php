<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Tests\Feature;

use MonkeysLegion\Schedule\Cli\Command\ClearLocksCommand;
use MonkeysLegion\Schedule\Cli\Command\ListCommand;
use MonkeysLegion\Schedule\Cli\Command\RunnerCommand;
use MonkeysLegion\Schedule\Cli\Command\TestCommand;
use MonkeysLegion\Schedule\Driver\CacheDriver;
use MonkeysLegion\Schedule\Schedule;
use MonkeysLegion\Schedule\ScheduleManager;
use MonkeysLegion\Schedule\Support\CronParser;
use MonkeysLegion\Schedule\Tests\Fixtures\ArrayCache;
use PHPUnit\Framework\TestCase;

final class CommandTest extends TestCase
{
    private Schedule $schedule;
    private CronParser $parser;

    protected function setUp(): void
    {
        $cache = ArrayCache::create();
        $this->parser = new CronParser('UTC');
        $this->schedule = new Schedule(new ScheduleManager($cache, null, new CacheDriver($cache)));
    }

    public function testListCommand(): void
    {
        $this->schedule->call(fn() => 'test')->everyMinute()->name('test-task');
        $this->schedule->call(fn() => 'tick')->everySecond()->name('sub-minute-task');

        $command = new ListCommand($this->schedule, $this->parser);

        $this->assertSame(0, $command());
    }

    public function testRunnerExecutesDueTaskAndReleasesLock(): void
    {
        $executed = false;
        $task = $this->schedule->call(function () use (&$executed): void {
            $executed = true;
        })->everyMinute()->name('due-task')->withoutOverlapping();
        $lockProvider = $this->schedule->getLockProvider();
        $this->assertNotNull($lockProvider);

        $command = new RunnerCommand($this->schedule, $this->parser);

        $this->assertSame(0, $command());
        $this->assertTrue($executed);
        $this->assertFalse($lockProvider->isLocked($task));
    }

    public function testTestCommand(): void
    {
        $executed = false;
        $this->schedule->call(function () use (&$executed) {
            $executed = true;
            return 'done';
        })->name('test-task');

        $command = new TestCommand($this->schedule);

        $this->assertSame(0, $this->runWithArguments($command, 'schedule:test', 'test-task'));
        $this->assertTrue($executed);
    }

    public function testClearLocksCommand(): void
    {
        $task = $this->schedule->call(fn() => 'test')->name('locked-task')->withoutOverlapping();
        $lockProvider = $this->schedule->getLockProvider();
        $this->assertNotNull($lockProvider);
        $this->assertTrue($lockProvider->lock($task));
        $this->assertTrue($lockProvider->isLocked($task));

        $command = new ClearLocksCommand($this->schedule);

        $this->assertSame(0, $this->runWithArguments($command, 'schedule:clear-locks', 'locked-task'));
        $this->assertFalse($lockProvider->isLocked($task));
    }

    private function runWithArguments(callable $command, string ...$args): int
    {
        global $argv;
        $originalArgv = $argv;
        try {
            $argv = ['ml', ...$args];
            return $command();
        } finally {
            $argv = $originalArgv;
        }
    }
}
