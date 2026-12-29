<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Tests\Fixtures;

use MonkeysLegion\Cache\CacheManager;
use MonkeysLegion\Database\Cache\CacheManagerBridge;

final class ArrayCache
{
    public static function create(): CacheManagerBridge
    {
        return new CacheManagerBridge(new CacheManager([
            'default' => 'array',
            'stores' => ['array' => ['driver' => 'array']],
        ]));
    }
}
