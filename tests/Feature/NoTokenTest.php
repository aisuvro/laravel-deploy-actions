<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;

/**
 * Without a token the API is invisible: the routes are never registered, so
 * a request answers with a 404 instead of a 401.
 *
 * The switch is read while the provider boots, so the token has to be taken
 * away before the application is built.
 */
class NoTokenTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('deploy-actions.token', null);
        $app['config']->set('deploy-actions.tokens', []);
    }

    public function test_the_routes_do_not_exist_without_a_token(): void
    {
        $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertNotFound();
    }

    public function test_running_an_action_is_refused_as_well(): void
    {
        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/cache:clear')
            ->assertNotFound();
    }
}
