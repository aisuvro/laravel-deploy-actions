<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Removes the cached routes.
 */
class ClearRouteCacheAction extends ArtisanAction
{
    public function name(): string
    {
        return 'route:clear';
    }

    public function label(): string
    {
        return 'Clear the cached routes';
    }

    public function description(): string
    {
        return 'Removes the compiled route file so the next request reads the route files again.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['route:clear'];
    }
}
