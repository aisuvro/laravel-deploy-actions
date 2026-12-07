<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Signals any running queue workers to restart after their current job.
 */
class QueueRestartAction extends ArtisanAction
{
    public function name(): string
    {
        return 'queue:restart';
    }

    public function label(): string
    {
        return 'Restart the queue workers';
    }

    public function description(): string
    {
        return 'Signals running queue workers to restart cleanly after finishing their current job.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['queue:restart'];
    }
}
