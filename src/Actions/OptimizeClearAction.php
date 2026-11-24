<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Removes every cache Laravel writes: the config cache, the compiled
 * views, the events, the routes and the application cache.
 */
class OptimizeClearAction extends ConfigCacheAction
{
    public function name(): string
    {
        return 'optimize:clear';
    }

    public function label(): string
    {
        return 'Clear every cache';
    }

    public function description(): string
    {
        return 'Removes the config, view, event and route caches as well as the application cache.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['optimize:clear'];
    }
}
