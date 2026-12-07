<?php

namespace Aisuvro\LaravelDeployActions\Tests\Unit;

use Aisuvro\LaravelDeployActions\Actions\ActionRegistry;
use Aisuvro\LaravelDeployActions\Tests\Support\FailingAction;
use Aisuvro\LaravelDeployActions\Tests\TestCase;

class ActionRegistryTest extends TestCase
{
    public function test_it_finds_an_action_by_name(): void
    {
        $registry = app(ActionRegistry::class);

        $this->assertNotNull($registry->find('cache:clear'));
        $this->assertSame('cache:clear', $registry->find('cache:clear')?->name());

        $this->assertNotNull($registry->find('queue:restart'));
        $this->assertSame('queue:restart', $registry->find('queue:restart')?->name());
    }

    public function test_it_returns_null_for_an_unknown_action(): void
    {
        $this->assertNull(app(ActionRegistry::class)->find('there-is-no-such-action'));
    }

    public function test_it_lists_the_extra_actions_after_the_built_in_ones(): void
    {
        $registry = new ActionRegistry([new FailingAction]);
        $registry->add(new FailingAction);

        $this->assertCount(2, $registry->all());
        $this->assertSame('failing-action', $registry->all()[0]->name());
    }

    public function test_the_catalogue_carries_the_command_behind_every_action(): void
    {
        $catalogue = app(ActionRegistry::class)->catalogue();

        $this->assertSame('storage:link', $catalogue[0]['command']);
        $this->assertSame('Recreate the storage link', $catalogue[0]['label']);

        $last = end($catalogue);
        $this->assertSame('queue:restart', $last['name']);
        $this->assertSame('queue:restart', $last['command']);
        $this->assertSame('Restart the queue workers', $last['label']);
    }
}
