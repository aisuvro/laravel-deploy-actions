<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\Support\FailingAction;
use Aisuvro\LaravelDeployActions\Tests\TestCase;

class RunActionTest extends TestCase
{
    public function test_it_runs_an_action_and_returns_the_command_output(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/cache:clear')
            ->assertOk();

        $this->assertTrue($response->json('ok'));
        $this->assertSame('cache:clear', $response->json('action'));
        $this->assertSame('cache:clear', $response->json('command'));
        $this->assertSame(0, $response->json('exit_code'));
        $this->assertNotEmpty($response->json('output'));
    }

    public function test_it_runs_the_queue_restart_action(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/queue:restart')
            ->assertOk();

        $this->assertTrue($response->json('ok'));
        $this->assertSame('queue:restart', $response->json('action'));
        $this->assertSame('queue:restart', $response->json('command'));
        $this->assertSame(0, $response->json('exit_code'));
    }

    public function test_it_rejects_an_unknown_action(): void
    {
        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/does-not-exist')
            ->assertNotFound()
            ->assertJson(['message' => 'Unknown action.']);
    }

    public function test_it_rejects_an_action_that_is_not_available(): void
    {
        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/tenants:migrate')
            ->assertStatus(422)
            ->assertJson([
                'message' => 'That action is not available in this application.',
                'errors' => ['action' => ['That action is not available in this application.']],
            ]);
    }

    public function test_it_reports_a_failing_command_with_its_exit_code(): void
    {
        config()->set('deploy-actions.actions', [FailingAction::class]);

        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/failing-action')
            ->assertStatus(500);

        $this->assertFalse($response->json('ok'));
        $this->assertSame(3, $response->json('exit_code'));
        $this->assertSame('it did not work', $response->json('output'));
    }

    public function test_it_refuses_to_clear_the_config_cache_without_an_env_file(): void
    {
        // The test application has no .env file, so it could not boot from
        // one after the config cache was cleared.
        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/config:clear')
            ->assertStatus(500);

        $this->assertFalse($response->json('ok'));
        $this->assertStringContainsString('.env', $response->json('output'));
    }
}
