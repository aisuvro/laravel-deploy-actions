<?php

namespace Aisuvro\LaravelDeployActions\Actions;

use Aisuvro\LaravelDeployActions\Support\ActionResult;

/**
 * The base for the actions that clear the config cache.
 *
 * Clearing the config cache deletes bootstrap/cache/config.php, so the NEXT
 * request boots from the .env file instead. On a host without shell access
 * a broken .env means every request fails and there is nobody around to fix
 * it — so these actions refuse to run unless the application can boot from
 * the .env file afterwards.
 */
abstract class ConfigCacheAction extends ArtisanAction
{
    public function isAvailable(): bool
    {
        if (! config('deploy-actions.allow_config_clear', true)) {
            return false;
        }

        return parent::isAvailable();
    }

    public function run(): ActionResult
    {
        $command = $this->resolvedCommand();

        if ($command === null) {
            return new ActionResult(
                $this->name(),
                null,
                1,
                '',
                0.0,
                [$this->label().' is not available in this application.'],
            );
        }

        $refusal = $this->refusal();

        if ($refusal !== null) {
            return new ActionResult($this->name(), $command, 1, $refusal, 0.0, [$refusal]);
        }

        return parent::run();
    }

    /**
     * Why this action must not run, or null when it may.
     */
    protected function refusal(): ?string
    {
        if (! config('deploy-actions.allow_config_clear', true)) {
            return 'Clearing the config cache is switched off (DEPLOY_ACTIONS_ALLOW_CONFIG_CLEAR).';
        }

        if (! file_exists(base_path('.env'))) {
            return 'There is no .env file, so the application could not boot after the config cache was cleared.';
        }

        if (blank(config('app.key'))) {
            return 'The application key is missing, so the application could not boot after the config cache was cleared.';
        }

        return null;
    }
}
