<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Removes the cached configuration.
 */
class ClearConfigAction extends ConfigCacheAction
{
    public function name(): string
    {
        return 'config:clear';
    }

    public function label(): string
    {
        return 'Clear the cached configuration';
    }

    public function description(): string
    {
        return 'Removes bootstrap/cache/config.php so the next request reads the .env file again.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['config:clear'];
    }
}
