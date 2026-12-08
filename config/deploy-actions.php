<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Register the routes
    |--------------------------------------------------------------------------
    |
    | Turning this off removes the API entirely — the routes are never
    | registered, so a request answers with a 404 instead of a 401. That is
    | the difference between "the API is switched off" and "the API is
    | switched off but still there".
    |
    | The routes are only registered when a token is configured as well, so
    | an application that installs the package without a token does not
    | publish the URL at all.
    |
    */

    'enabled' => env('DEPLOY_ACTIONS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | URL prefix
    |--------------------------------------------------------------------------
    |
    | The prefix is part of the URL the deploy panel calls. Changing it
    | after `route:cache` has been run leaves a stale URI behind, so clear
    | the route cache whenever this value changes.
    |
    */

    'prefix' => env('DEPLOY_ACTIONS_PREFIX', 'deploy-actions'),

    /*
    |--------------------------------------------------------------------------
    | The bearer token
    |--------------------------------------------------------------------------
    |
    | The token is compared in constant time against the Authorization
    | header. With no token configured the API is not registered at all, so
    | a request answers 404 — the URL does not exist.
    |
    | The 503 answer is the safety net for the case where the routes are
    | cached and the token is removed afterwards: the route file still
    | carries the URL, but nobody can use it.
    |
    */

    'token' => env('DEPLOY_ACTIONS_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Additional tokens
    |--------------------------------------------------------------------------
    |
    | A comma separated list, for the window where the old token and the
    | new one both have to work — the panel rotates the token and the app
    | is only updated on the next deploy.
    |
    */

    'tokens' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('DEPLOY_ACTIONS_TOKENS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Rate limiting
    |--------------------------------------------------------------------------
    |
    | The limiter counts per token rather than per IP, so one busy deploy
    | panel cannot lock out the operator of another application that
    | happens to share the server.
    |
    */

    'rate_limit' => [
        'max_attempts' => (int) env('DEPLOY_ACTIONS_RATE_LIMIT', 30),
        'decay_seconds' => (int) env('DEPLOY_ACTIONS_RATE_DECAY', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Clearing the config cache
    |--------------------------------------------------------------------------
    |
    | `config:clear` deletes bootstrap/cache/config.php, so the NEXT
    | request boots from the .env file instead. On a host without shell
    | access a broken .env means every request fails and there is nobody
    | around to fix it — so the action refuses to run unless the .env is
    | there and the application key is set.
    |
    */

    'allow_config_clear' => env('DEPLOY_ACTIONS_ALLOW_CONFIG_CLEAR', true),

    /*
    |--------------------------------------------------------------------------
    | What to do with an existing public/storage
    |--------------------------------------------------------------------------
    |
    | `storage:link` refuses to touch a real directory and its --force
    | flag only helps with symlinks, so the link has to be removed first.
    | 'backup' moves it out of the webroot and keeps it, 'delete' removes
    | it for good.
    |
    */

    'storage_link' => [
        'strategy' => env('DEPLOY_ACTIONS_STORAGE_LINK_STRATEGY', 'backup'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Extra actions
    |--------------------------------------------------------------------------
    |
    | Class names of additional actions, each implementing the DeployAction
    | contract. The built-in actions are always there; this is for the
    | commands that are specific to one application.
    |
    */

    'actions' => [
        //
    ],

    /*
    |--------------------------------------------------------------------------
    | Captured output
    |--------------------------------------------------------------------------
    |
    | A command that prints a lot is trimmed to this many characters
    | before it is returned, so one noisy command cannot fill up the
    | deploy panel's log.
    |
    */

    'max_output_bytes' => (int) env('DEPLOY_ACTIONS_MAX_OUTPUT', 65536),

    /*
    |--------------------------------------------------------------------------
    | Database queue inspection
    |--------------------------------------------------------------------------
    |
    | Bounds how many rows and how much exception text the queue inspector
    | returns per request so large tables cannot time out or overflow logs.
    |
    */

    'queue' => [
        'default_limit' => (int) env('DEPLOY_ACTIONS_QUEUE_LIMIT', 50),
        'max_limit' => (int) env('DEPLOY_ACTIONS_QUEUE_MAX_LIMIT', 200),
        'max_exception_bytes' => (int) env('DEPLOY_ACTIONS_QUEUE_MAX_EXCEPTION', 4096),
    ],

];
