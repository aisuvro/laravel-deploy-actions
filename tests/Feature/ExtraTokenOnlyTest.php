<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;

/**
 * An application that only has the list of extra tokens — and no single one
 * — still gets the API. The deploy panel writes both while a token is being
 * rotated.
 */
class ExtraTokenOnlyTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('deploy-actions.token', null);
        $app['config']->set('deploy-actions.tokens', ['second-token']);
    }

    public function test_the_api_is_registered_and_accepts_the_extra_token(): void
    {
        $this->withHeader('Authorization', 'Bearer second-token')
            ->getJson('/deploy-actions')
            ->assertOk()
            ->assertJson(['ok' => true]);
    }
}
