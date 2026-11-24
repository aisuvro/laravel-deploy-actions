<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;

/**
 * The API is rate limited.
 *
 * The limiter runs before the token is checked, so a request with a wrong
 * token counts towards the limit — otherwise the token could be guessed at
 * without any restriction.
 */
class ThrottleTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('deploy-actions.rate_limit.max_attempts', 2);
        $app['config']->set('deploy-actions.rate_limit.decay_seconds', 60);
    }

    public function test_wrong_tokens_are_rate_limited(): void
    {
        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/deploy-actions')
            ->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/deploy-actions')
            ->assertUnauthorized();

        // The third attempt is over the limit.
        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/deploy-actions')
            ->assertStatus(429)
            ->assertJson(['message' => 'Too many requests. Try again in 60 seconds.']);
    }

    public function test_the_limit_is_counted_per_token(): void
    {
        // The right token is over the limit twice.
        $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions')
            ->assertOk();

        // A different token has its own counter.
        config()->set('deploy-actions.tokens', ['second-token']);

        $this->withHeader('Authorization', 'Bearer second-token')
            ->getJson('/deploy-actions')
            ->assertOk();
    }
}
