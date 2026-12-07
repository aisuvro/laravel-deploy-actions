<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;

class ListActionsTest extends TestCase
{
    public function test_it_lists_the_built_in_actions(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertOk();

        $names = array_column($response->json('actions'), 'name');

        $this->assertSame([
            'storage:link',
            'cache:clear',
            'config:clear',
            'view:clear',
            'route:clear',
            'optimize:clear',
            'migrate',
            'tenants:migrate',
            'queue:restart',
        ], $names);
    }

    public function test_it_reports_an_action_as_unavailable_when_its_command_is_missing(): void
    {
        $actions = collect($this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->json('actions'))
            ->keyBy('name');

        // A plain application has no tenants.
        $this->assertFalse($actions['tenants:migrate']['available']);
        $this->assertNull($actions['tenants:migrate']['command']);

        $this->assertTrue($actions['cache:clear']['available']);
        $this->assertSame('cache:clear', $actions['cache:clear']['command']);

        $this->assertTrue($actions['queue:restart']['available']);
        $this->assertSame('queue:restart', $actions['queue:restart']['command']);
    }

    public function test_it_reports_the_config_clear_actions_as_unavailable_when_they_are_switched_off(): void
    {
        config()->set('deploy-actions.allow_config_clear', false);

        $actions = collect($this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->json('actions'))
            ->keyBy('name');

        $this->assertFalse($actions['config:clear']['available']);
        $this->assertFalse($actions['optimize:clear']['available']);
    }

    public function test_it_reports_the_application_it_is_running_in(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertOk();

        $this->assertSame('aisuvro/laravel-deploy-actions', $response->json('package'));
        $this->assertNotEmpty($response->json('laravel'));
    }
}
