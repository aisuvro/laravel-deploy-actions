<?php

namespace Aisuvro\LaravelDeployActions\Tests\Support;

use Aisuvro\LaravelDeployActions\Contracts\DeployAction;
use Aisuvro\LaravelDeployActions\Support\ActionResult;

/**
 * An action that always fails — it stands in for a command that exits with
 * an error.
 */
class FailingAction implements DeployAction
{
    public function name(): string
    {
        return 'failing-action';
    }

    public function label(): string
    {
        return 'An action that fails';
    }

    public function description(): string
    {
        return 'Always exits with an error.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return [];
    }

    public function resolvedCommand(): ?string
    {
        return null;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function run(): ActionResult
    {
        return new ActionResult($this->name(), null, 3, 'it did not work', 1.5);
    }
}
