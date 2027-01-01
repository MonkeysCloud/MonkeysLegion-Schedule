<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule;

use Closure;
use MonkeysLegion\Database\Cache\Contracts\CacheInterface;
use MonkeysLegion\Schedule\Contracts\ScheduleDriver;
use MonkeysLegion\Schedule\Discovery\AttributeScanner;
use MonkeysLegion\Schedule\Contracts\LockProvider;
use MonkeysLegion\Schedule\Support\CacheLockProvider;
use MonkeysLegion\Schedule\Support\JobFactory;
use Psr\Log\LoggerInterface;

class ScheduleManager
{
    /** @var array<Task> */
    private array $tasks = [];

    /** @var array<string, array<Closure>> */
    private array $listeners = [];

    public function __construct(
        private readonly ?CacheInterface $cache,
        private readonly ?AttributeScanner $scanner,
        private readonly ScheduleDriver $driver,
        private ?LoggerInterface $logger = null,
        private readonly bool $debugMode = false,
        private ?LockProvider $lockProvider = null
    ) {
        if ($this->cache) {
            $this->lockProvider = new CacheLockProvider($this->cache);
        }
        if ($this->debugMode && !$this->scanner) {
            throw new \InvalidArgumentException('AttributeScanner is required in debug mode for dynamic discovery.');
        } else if (!$this->debugMode && !$this->cache) {
            throw new \InvalidArgumentException('CacheInterface is required in production mode for caching tasks.');
        }
        if (!$this->debugMode) {
            $this->logger = null; // Disable dev logging in production mode
        }
        $this->boot();
    }

    private function boot(): void
    {
        $this->tasks = ($this->debugMode ? null : $this->cachedTasks()) ?? $this->scanner?->scan() ?? [];

        if ($this->logger) {
            foreach ($this->tasks as $task) {
                $task->logger ??= $this->logger;
            }
        }
    }

    /**
     * Find all tasks marked with #[Scheduled] and keep them in the cache.
     * Run this on every deploy: the cached list is used until it is replaced.
     *
     * @return int The number of tasks found
     */
    public function optimize(): int
    {
        if (!$this->cache) {
            throw new \RuntimeException('A cache is required to store the scheduled tasks.');
        }

        $tasks = ($this->scanner ?? new AttributeScanner())->scan();
        $stored = $this->cache->set(
            Task::CACHE_KEY_TASKS,
            array_map(static fn(Task $task): array => $task->toArray(), $tasks),
            86400 * 365
        );

        if (!$stored) {
            throw new \RuntimeException('The scheduled tasks could not be written to the cache.');
        }

        return count($tasks);
    }

    /**
     * The tasks stored by optimize(), or null when there is no usable list.
     *
     * @return array<Task>|null
     */
    private function cachedTasks(): ?array
    {
        $cached = $this->cache?->get(Task::CACHE_KEY_TASKS);

        if (!is_array($cached)) {
            return null;
        }

        $tasks = [];
        foreach ($cached as $task) {
            // Lists written before 1.2.2 hold objects, which some caches do not restore.
            if (!is_array($task)) {
                return null;
            }
            $tasks[] = Task::fromArray($task);
        }

        return $tasks;
    }

    /**
     * Manual Registration: Add a Closure task.
     */
    public function call(Closure $action, ?string $name = null): Task
    {
        $task = new Task(
            action: $action,
            expression: '* * * * *', // Default to every minute
            name: $name,
            logger: $this->logger
        );

        $this->tasks[] = $task;
        return $task;
    }

    /**
     * Manual Registration: Add a Shell/CLI command.
     */
    public function command(string $command, ?string $name = null): Task
    {
        $task = new Task(
            action: $command,
            expression: '* * * * *',
            name: $name,
            logger: $this->logger
        );

        $this->tasks[] = $task;
        return $task;
    }

    /**
     * Manual Registration: Add an invokable class task.
     */
    public function job(string $job, string $method = '__invoke'): Task
    {
        return $this->call(function () use ($job, $method) {
            return JobFactory::make($job)->$method();
        }, $job);
    }

    /**
     * The Reactivity Point: 
     * Get all tasks + any ad-hoc tasks pushed to the driver.
     * * @return array<Task>
     */
    public function getDueTasks(): array
    {
        // 1. Get the static scheduled tasks
        $allTasks = $this->tasks;

        // 2. Merge with dynamic "Pushed" tasks from Redis/DB via the Driver
        $pending = $this->driver->popPendingTasks();

        return array_merge($allTasks, $pending);
    }

    /**
     * Access the driver for state updates or lock clearing.
     */
    public function driver(): ScheduleDriver
    {
        return $this->driver;
    }

    /**
     * Push a task for immediate (ad-hoc) execution via the driver.
     */
    public function push(Task $task): void
    {
        $this->driver->push($task);
    }

    /**
     * Get and clear all pending/ad-hoc tasks from the driver.
     * @return array<Task>
     */
    public function getPendingTasks(): array
    {
        return $this->driver->popPendingTasks();
    }

    /**
     * Register a listener for a system-wide event.
     */
    public function listen(string $event, Closure $callback): void
    {
        $this->listeners[$event][] = $callback;
    }

    /**
     * Dispatch an event to all registered listeners.
     */
    public function dispatch(object $event): void
    {
        $class = get_class($event);
        foreach ($this->listeners[$class] ?? [] as $callback) {
            $callback($event);
        }
    }

    /**
     * Get all registered tasks (useful for schedule:list).
     */
    public function all(): array
    {
        return $this->tasks;
    }

    /**
     * Get a task by its ID.
     */
    public function getTask(string $id): ?Task
    {
        foreach ($this->tasks as $task) {
            if ($task->id === $id) {
                return $task;
            }
        }

        return null;
    }

    public function getLockProvider(): ?LockProvider
    {
        return $this->lockProvider;
    }
}
