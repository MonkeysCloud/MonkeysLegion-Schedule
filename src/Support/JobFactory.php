<?php

declare(strict_types=1);

namespace MonkeysLegion\Schedule\Support;

use MonkeysLegion\DI\Container;

/**
 * Creates the class behind a scheduled task.
 */
final class JobFactory
{
    /**
     * A class that needs services gets them from the application's container.
     */
    public static function make(string $class): object
    {
        if (!class_exists($class)) {
            throw new \RuntimeException("Class {$class} not found.");
        }

        $constructor = (new \ReflectionClass($class))->getConstructor();

        if ($constructor === null || $constructor->getNumberOfRequiredParameters() === 0) {
            return new $class();
        }

        $job = Container::instance()->get($class);

        return is_object($job) ? $job : throw new \RuntimeException("The container did not return an object for {$class}.");
    }
}
