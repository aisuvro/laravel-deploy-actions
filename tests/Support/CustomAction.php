<?php

namespace Aisuvro\LaravelDeployActions\Tests\Support;

use Aisuvro\LaravelDeployActions\Contracts\DeployAction;
use Aisuvro\LaravelDeployActions\Support\ActionResult;

/**
 * An action the application added itself.
 */
class CustomAction implements DeployAction
{
    public function name(): string
    {
        return 'custom-action';
    }

    public function label(): string
    {
        return 'A custom action';
    }

    public function description(): string
    {
        return 'An action the application added itself.';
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
        return new ActionResult($this->name(), null, 0, 'the custom action ran', 0.5);
    }
}
