<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;

/**
 * The API is switched off — the routes are never registered, so a request
 * answers with a 404 instead of a 401.
 *
 * The switch is read while the provider boots, so it has to be set before
 * the application is built.
 */
class DisabledApiTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('deploy-actions.enabled', false);
    }

    public function test_the_routes_do_not_exist_when_the_api_is_disabled(): void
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
