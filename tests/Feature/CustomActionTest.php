<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\Support\CustomAction;
use Aisuvro\LaravelDeployActions\Tests\TestCase;

/**
 * An application can add its own actions.
 */
class CustomActionTest extends TestCase
{
    public function test_an_application_can_register_its_own_action(): void
    {
        config()->set('deploy-actions.actions', [CustomAction::class]);

        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertOk();

        $names = array_column($response->json('actions'), 'name');

        $this->assertContains('custom-action', $names);
    }

    public function test_a_custom_action_can_be_run(): void
    {
        config()->set('deploy-actions.actions', [CustomAction::class]);

        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/custom-action')
            ->assertOk();

        $this->assertTrue($response->json('ok'));
        $this->assertSame('custom-action', $response->json('action'));
        $this->assertSame('the custom action ran', $response->json('output'));
    }
}
