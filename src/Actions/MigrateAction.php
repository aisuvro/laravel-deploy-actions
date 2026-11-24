<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Runs the pending migrations.
 */
class MigrateAction extends ArtisanAction
{
    public function name(): string
    {
        return 'migrate';
    }

    public function label(): string
    {
        return 'Run the migrations';
    }

    public function description(): string
    {
        return 'Runs every pending migration, without asking for confirmation.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['migrate'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function arguments(): array
    {
        return ['--force' => true];
    }
}
