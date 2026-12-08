<?php

namespace Aisuvro\LaravelDeployActions;

use Aisuvro\LaravelDeployActions\Actions\ActionRegistry;
use Aisuvro\LaravelDeployActions\Actions\ClearCacheAction;
use Aisuvro\LaravelDeployActions\Actions\ClearCompiledViewsAction;
use Aisuvro\LaravelDeployActions\Actions\ClearConfigAction;
use Aisuvro\LaravelDeployActions\Actions\ClearRouteCacheAction;
use Aisuvro\LaravelDeployActions\Actions\MigrateAction;
use Aisuvro\LaravelDeployActions\Actions\OptimizeClearAction;
use Aisuvro\LaravelDeployActions\Actions\QueueRestartAction;
use Aisuvro\LaravelDeployActions\Actions\StorageLinkAction;
use Aisuvro\LaravelDeployActions\Actions\TenantsMigrateAction;
use Aisuvro\LaravelDeployActions\Console\Commands\GenerateTokenCommand;
use Aisuvro\LaravelDeployActions\Console\Commands\ListActionsCommand;
use Aisuvro\LaravelDeployActions\Contracts\DeployAction;
use Aisuvro\LaravelDeployActions\Http\Controllers\DeployActionController;
use Aisuvro\LaravelDeployActions\Http\Controllers\QueueController;
use Aisuvro\LaravelDeployActions\Http\Middleware\AuthenticateDeployToken;
use Aisuvro\LaravelDeployActions\Http\Middleware\ThrottleDeployActions;
use Aisuvro\LaravelDeployActions\Support\ArtisanCommandProbe;
use Aisuvro\LaravelDeployActions\Support\QueueInspector;
use Aisuvro\LaravelDeployActions\Support\StorageLinker;
use Illuminate\Contracts\Container\Container;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class DeployActionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/deploy-actions.php', 'deploy-actions');

        $this->app->singleton(ArtisanCommandProbe::class);
        $this->app->singleton(QueueInspector::class);
        $this->app->singleton(StorageLinker::class);
        $this->app->singleton(ActionRegistry::class, fn (Container $app): ActionRegistry => $this->buildRegistry($app));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateTokenCommand::class,
                ListActionsCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/deploy-actions.php' => config_path('deploy-actions.php'),
            ], 'deploy-actions-config');
        }

        if (! config('deploy-actions.enabled', true)) {
            return;
        }

        // Without a token the API is invisible: the routes are never
        // registered, so a request answers 404 instead of 401. An API that
        // exists but cannot be used is still an API somebody can probe —
        // and an application that installs this package without a token
        // (the deploy panel itself does) would otherwise answer on a URL
        // it never meant to publish.
        if (! $this->hasToken()) {
            return;
        }

        $this->registerRoutes();
    }

    /**
     * The built-in actions, plus the ones the application added.
     */
    private function buildRegistry(Container $app): ActionRegistry
    {
        $probe = $app->make(ArtisanCommandProbe::class);

        $actions = [
            new StorageLinkAction($probe, $app->make(StorageLinker::class)),
            new ClearCacheAction($probe),
            new ClearConfigAction($probe),
            new ClearCompiledViewsAction($probe),
            new ClearRouteCacheAction($probe),
            new OptimizeClearAction($probe),
            new MigrateAction($probe),
            new TenantsMigrateAction($probe),
            new QueueRestartAction($probe),
        ];

        foreach ((array) config('deploy-actions.actions', []) as $extra) {
            if (is_string($extra) && class_exists($extra)) {
                $action = $app->make($extra);

                if ($action instanceof DeployAction) {
                    $actions[] = $action;
                }
            }
        }

        return new ActionRegistry($actions);
    }

    /**
     * Whether this application accepts a token at all.
     *
     * Both the single token and the list of extra tokens count, so an
     * application that only has `DEPLOY_ACTIONS_TOKENS` set still gets the
     * API.
     */
    private function hasToken(): bool
    {
        if (trim((string) config('deploy-actions.token')) !== '') {
            return true;
        }

        foreach ((array) config('deploy-actions.tokens', []) as $token) {
            if (trim((string) $token) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * The API's routes.
     *
     * They are registered straight onto the router: the application needs
     * no `api` middleware group, no session and no CSRF token, because the
     * API is stateless and authenticates with the bearer token alone.
     */
    private function registerRoutes(): void
    {
        $prefix = trim((string) config('deploy-actions.prefix', 'deploy-actions'), '/');

        // The routes are not in the `web` group, so they carry no session
        // and no CSRF token. This is only for the applications that put the
        // web group on everything.
        if (class_exists(PreventRequestForgery::class)) {
            PreventRequestForgery::except([$prefix.'/*']);
        }

        // A cached route file already carries these routes; registering them
        // again would put every one of them in the file twice.
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware([
            // The throttle comes first: a request with a wrong token has to
            // count towards the limit, otherwise the API could be guessed
            // at without any restriction.
            ThrottleDeployActions::class,
            AuthenticateDeployToken::class,
        ])->prefix($prefix)->group(function () {
            Route::get('/', [DeployActionController::class, 'index'])
                ->name('deploy-actions.v1.index');

            Route::get('/queue/jobs', [QueueController::class, 'index'])
                ->name('deploy-actions.v1.queue.index');

            Route::post('/queue/failed/retry', [QueueController::class, 'retryFailed'])
                ->name('deploy-actions.v1.queue.failed.retry');

            Route::post('/queue/failed/forget', [QueueController::class, 'forgetFailed'])
                ->name('deploy-actions.v1.queue.failed.forget');

            Route::post('/queue/failed/flush', [QueueController::class, 'flushFailed'])
                ->name('deploy-actions.v1.queue.failed.flush');

            Route::post('/{action}', [DeployActionController::class, 'run'])
                ->name('deploy-actions.v1.run');
        });
    }
}
