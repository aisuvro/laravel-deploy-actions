<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Empties the application cache.
 */
class ClearCacheAction extends ArtisanAction
{
    public function name(): string
    {
        return 'cache:clear';
    }

    public function label(): string
    {
        return 'Clear the application cache';
    }

    public function description(): string
    {
        return 'Empties the cache the application writes to.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['cache:clear'];
    }
}
