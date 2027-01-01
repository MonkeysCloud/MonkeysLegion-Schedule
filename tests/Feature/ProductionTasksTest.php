<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Tests\Feature;

use MonkeysLegion\DI\Container;
use MonkeysLegion\Schedule\Cli\Command\OptimizeCommand;
use MonkeysLegion\Schedule\Discovery\AttributeScanner;
use MonkeysLegion\Schedule\Driver\NullSchedule;
use MonkeysLegion\Schedule\ScheduleManager;
use MonkeysLegion\Schedule\Task;
use MonkeysLegion\Schedule\Tests\Fixtures\ArrayCache;
use PHPUnit\Framework\TestCase;

final class ProductionTasksTest extends TestCase
{
    protected function tearDown(): void
    {
        Container::resetInstance();
    }

    public function testTasksAreReadFromTheCodeWhenNothingIsCached(): void
    {
        $this->assertCount(2, $this->manager(ArrayCache::create())->all());
    }

    public function testOptimizeStoresPlainValuesThatRestoreTheSameTasks(): void
    {
        $cache = ArrayCache::create();
        $manager = $this->manager($cache);

        $this->assertSame(0, (new OptimizeCommand($manager))());

        $stored = $cache->get(Task::CACHE_KEY_TASKS);
        $this->assertSame($stored, json_decode((string) json_encode($stored), true));
        // No scanner: these can only come from the cache.
        $restored = new ScheduleManager($cache, null, new NullSchedule());
        $this->assertEquals($manager->all(), $restored->all());
    }

    public function testAnUnusableCachedListIsIgnored(): void
    {
        $cache = ArrayCache::create();
        $cache->set(Task::CACHE_KEY_TASKS, [new \stdClass()]);

        $this->assertCount(2, $this->manager($cache)->all());
    }

    public function testAClosureCannotBeCached(): void
    {
        $this->expectException(\RuntimeException::class);
        (new Task(fn() => 1))->toArray();
    }

    public function testAJobGetsItsServicesFromTheContainer(): void
    {
        $container = new Container();
        $container->set(\ArrayObject::class, new \ArrayObject(['ready']));
        Container::setInstance($container);

        $this->assertSame('ready', (new Task([NeedsAService::class, 'run']))->execute());
        $this->assertSame('ready', $this->manager(ArrayCache::create())->job(NeedsAService::class, 'run')->execute());
    }

    private function manager(\MonkeysLegion\Database\Cache\Contracts\CacheInterface $cache): ScheduleManager
    {
        return new ScheduleManager($cache, new AttributeScanner([''], __DIR__ . '/../Fixtures/Scanner'), new NullSchedule());
    }
}

final readonly class NeedsAService
{
    /** @param \ArrayObject<int, string> $service */
    public function __construct(private \ArrayObject $service) {}

    public function run(): string
    {
        return $this->service[0];
    }
}
