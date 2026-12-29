<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Support;

use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

class CronParser
{
    public function __construct(
        private readonly string $timezone = 'UTC'
    ) {}

    public function isDue(string $expression, ?DateTimeImmutable $now = null): bool
    {
        $date = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone($this->timezone));
        [$cron, $seconds] = $this->parse($expression);

        return ($seconds === null || in_array((int) $date->format('s'), $seconds, true))
            && $cron->isDue($date, $this->timezone);
    }

    /**
     * Get the next run date for a given expression (Great for schedule:list).
     */
    public function nextRun(string $expression, ?DateTimeImmutable $now = null): DateTimeImmutable
    {
        $date = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone($this->timezone));
        [$cron, $seconds] = $this->parse($expression);

        // The upstream parser only resolves whole minutes. For a six-field
        // schedule, first look for a remaining matching second in this minute.
        if ($seconds !== null && $cron->isDue($date, $this->timezone)) {
            $currentSecond = (int) $date->format('s');
            foreach ($seconds as $second) {
                if ($second > $currentSecond) {
                    return $date->setTimestamp($date->getTimestamp() + $second - $currentSecond);
                }
            }
        }

        $next = $cron->getNextRunDate($date, 0, false, $this->timezone);
        return DateTimeImmutable::createFromMutable($next)->setTimestamp($next->getTimestamp() + ($seconds[0] ?? 0));
    }

    /** @return array{CronExpression, non-empty-list<int>|null} */
    private function parse(string $expression): array
    {
        $expression = trim($expression);
        $parts = explode(' ', $expression);
        if (count($parts) !== 6) {
            return [new CronExpression($expression), null];
        }

        $secondPart = array_shift($parts);
        $cron = new CronExpression(implode(' ', $parts));
        if ($secondPart === '*') {
            return [$cron, range(0, 59)];
        }
        if (preg_match('/^\*\/([1-9][0-9]*)$/D', $secondPart, $matches) === 1) {
            return [$cron, range(0, 59, min(60, (int) $matches[1]))];
        }
        if (preg_match('/^[0-9]{1,2}$/D', $secondPart) === 1 && (int) $secondPart <= 59) {
            return [$cron, [(int) $secondPart]];
        }

        throw new InvalidArgumentException("Invalid cron seconds field: {$secondPart}");
    }
}
