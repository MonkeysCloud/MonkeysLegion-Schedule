<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Tests\Unit;

use PHPUnit\Framework\TestCase;
use MonkeysLegion\Schedule\Task;

class FrequencyTraitTest extends TestCase
{
    public function testEveryMinuteFluentMapping(): void
    {
        $task = new Task('foo', '* * * * *');
        $task->everyMinute();

        $this->assertEquals('* * * * *', $task->expression);
    }

    public function testDailyFluentMappingAtMidnight(): void
    {
        $task = new Task('foo', '* * * * *');
        $task->daily();

        $this->assertEquals('0 0 * * *', $task->expression);
    }

    public function testHourlyFluentMappingAtMinuteZero(): void
    {
        $task = new Task('foo', '* * * * *');
        $task->hourly();

        $this->assertEquals('0 * * * *', $task->expression);
    }

    public function testAtTimeFluentMappingForDailyTasks(): void
    {
        $task = new Task('foo', '* * * * *');
        $task->at('14:30');

        $this->assertEquals('30 14 * * *', $task->expression);
    }

    public function testWeekdaysFluentMapping(): void
    {
        $task = new Task('foo', '* * * * *');
        $task->weekdays();

        $this->assertEquals('* * * * 1-5', $task->expression);
    }

    public function testChainingFluentFrequencies(): void
    {
        $task = new Task('foo', '* * * * *');
        $task->weekdays()->at('10:00');

        $this->assertEquals('0 10 * * 1-5', $task->expression);
    }
    public function testLastDayOfMonthUsesActualMonthEnd(): void
    {
        $task = (new Task('foo', '* * * * *'))->lastDayOfMonth('14:30');
        $parser = new \MonkeysLegion\Schedule\Support\CronParser();
        foreach (['2024-02-29', '2025-02-28', '2025-04-30', '2025-05-31'] as $day) {
            $date = new \DateTimeImmutable("$day 14:30 UTC");
            self::assertFalse($parser->isDue($task->expression, $date->modify('-1 day')));
            self::assertTrue($parser->isDue($task->expression, $date));
            self::assertEquals($date, $parser->nextRun($task->expression, $date->modify('-1 day')));
        }
    }
}
