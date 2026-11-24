<?php

namespace Aisuvro\LaravelDeployActions\Console\Commands;

use Aisuvro\LaravelDeployActions\Actions\ActionRegistry;
use Illuminate\Console\Command;

/**
 * Shows the actions this application offers — the quick check before a
 * deploy panel is pointed at it.
 */
class ListActionsCommand extends Command
{
    protected $signature = 'deploy-actions:list';

    protected $description = 'List the deploy actions this application offers';

    public function handle(ActionRegistry $registry): int
    {
        $rows = [];

        foreach ($registry->all() as $action) {
            $rows[] = [
                $action->name(),
                $action->resolvedCommand() ?? '—',
                $action->isAvailable() ? 'yes' : 'no',
                $action->description(),
            ];
        }

        $this->table(['Action', 'Command', 'Available', 'Description'], $rows);

        return self::SUCCESS;
    }
}
