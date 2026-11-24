<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_a_request_without_a_token_is_rejected(): void
    {
        $this->getJson('/deploy-actions')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_a_request_with_the_wrong_token_is_rejected(): void
    {
        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/deploy-actions')
            ->assertUnauthorized();
    }

    public function test_a_request_with_the_configured_token_is_accepted(): void
    {
        $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_the_api_is_unusable_when_no_token_is_configured(): void
    {
        config()->set('deploy-actions.token', null);

        $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertStatus(503)
            ->assertJson(['message' => 'Deploy actions are not configured on this server.']);
    }

    public function test_a_token_in_the_x_deploy_token_header_is_accepted(): void
    {
        $this->withHeader('X-Deploy-Token', 'test-token')
            ->getJson('/deploy-actions')
            ->assertOk();
    }

    public function test_a_token_in_the_query_string_is_rejected(): void
    {
        $this->getJson('/deploy-actions?token=test-token')
            ->assertUnauthorized();
    }

    public function test_an_additional_token_is_accepted(): void
    {
        config()->set('deploy-actions.tokens', ['second-token']);

        $this->withHeader('Authorization', 'Bearer second-token')
            ->getJson('/deploy-actions')
            ->assertOk();
    }
}
