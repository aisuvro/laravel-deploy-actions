<?php

namespace Aisuvro\LaravelDeployActions\Actions;

use Aisuvro\LaravelDeployActions\Contracts\DeployAction;

/**
 * The actions this application offers.
 */
class ActionRegistry
{
    /** @var list<DeployAction> */
    private array $actions;

    /**
     * @param  list<DeployAction>  $actions
     */
    public function __construct(array $actions = [])
    {
        $this->actions = array_values($actions);
    }

    public function add(DeployAction $action): void
    {
        $this->actions[] = $action;
    }

    /**
     * @return list<DeployAction>
     */
    public function all(): array
    {
        return $this->actions;
    }

    public function find(string $name): ?DeployAction
    {
        foreach ($this->actions as $action) {
            if ($action->name() === $name) {
                return $action;
            }
        }

        return null;
    }

    /**
     * The catalogue shown by the deploy panel before it has spoken to the
     * application: the name, the label and the command behind every action.
     *
     * @return list<array{name: string, label: string, description: string, command: ?string}>
     */
    public function catalogue(): array
    {
        return array_map(fn (DeployAction $action): array => [
            'name' => $action->name(),
            'label' => $action->label(),
            'description' => $action->description(),
            'command' => $action->commands()[0] ?? null,
        ], $this->actions);
    }
}
