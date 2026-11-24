<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Removes the compiled Blade templates.
 */
class ClearCompiledViewsAction extends ArtisanAction
{
    public function name(): string
    {
        return 'view:clear';
    }

    public function label(): string
    {
        return 'Clear the compiled views';
    }

    public function description(): string
    {
        return 'Removes the compiled Blade templates so the next request compiles them again.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['view:clear'];
    }
}
