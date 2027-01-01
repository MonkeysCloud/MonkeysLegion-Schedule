<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Cli\Command;

use MonkeysLegion\Cli\Console\Attributes\Command as CommandAttr;
use MonkeysLegion\Cli\Console\Command;
use MonkeysLegion\Schedule\ScheduleManager;

#[CommandAttr(
    'schedule:optimize',
    'Cache all scheduled tasks for faster retrieval.'
)]
final class OptimizeCommand extends Command
{
    public function __construct(
        private readonly ScheduleManager $manager
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $this->workerLine('OPTIMIZER STARTED', 'green');

        try {
            $count = $this->manager->optimize();

            $this->workerLine("Optimization complete! Tasks cached: {$count}.", 'green');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->workerLine('OPTIMIZATION FAILED: ' . $e->getMessage(), 'red');

            if ($this->isVerbose()) {
                $this->cliLine()
                    ->add($e->getTraceAsString(), 'gray')
                    ->print();
            }

            return self::FAILURE;
        }
    }

    private function workerLine(string $message, string $color): void
    {
        $time = date('Y-m-d H:i:s');

        $this->cliLine()
            ->add("[{$time}] ", 'gray')
            ->add($message, $color, 'bold')
            ->print();
    }

    private function isVerbose(): bool
    {
        return $this->hasOption('v') || $this->hasOption('verbose');
    }
}
