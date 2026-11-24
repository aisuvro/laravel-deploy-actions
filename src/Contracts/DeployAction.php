<?php

namespace Aisuvro\LaravelDeployActions\Contracts;

use Aisuvro\LaravelDeployActions\Support\ActionResult;

/**
 * One thing the deploy panel is allowed to do to the application.
 */
interface DeployAction
{
    /** The stable key the panel sends back, e.g. `cache:clear`. */
    public function name(): string;

    /** The human readable name shown in the panel. */
    public function label(): string;

    /** One line explaining what the action does. */
    public function description(): string;

    /**
     * The Artisan commands that can carry out this action, in the order they
     * are preferred. The first one that is registered in this application is
     * the one that runs.
     *
     * @return list<string>
     */
    public function commands(): array;

    /**
     * The command that will actually run, or null when the application has
     * none of them.
     */
    public function resolvedCommand(): ?string;

    /** Whether this action can be carried out in this application at all. */
    public function isAvailable(): bool;

    /** Carries the action out. */
    public function run(): ActionResult;
}
