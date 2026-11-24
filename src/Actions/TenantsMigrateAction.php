<?php

namespace Aisuvro\LaravelDeployActions\Actions;

/**
 * Runs the migrations of every tenant.
 *
 * stancl/tenancy calls the command `tenants:migrate`; the singular form is
 * accepted as well, because a few packages use that spelling.
 */
class TenantsMigrateAction extends ArtisanAction
{
    public function name(): string
    {
        return 'tenants:migrate';
    }

    public function label(): string
    {
        return 'Run the tenant migrations';
    }

    public function description(): string
    {
        return 'Runs the pending migrations of every tenant. Only available when the application has tenants.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['tenants:migrate', 'tenant:migrate'];
    }
}
