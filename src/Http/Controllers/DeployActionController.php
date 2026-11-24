<?php

namespace Aisuvro\LaravelDeployActions\Http\Controllers;

use Aisuvro\LaravelDeployActions\Actions\ActionRegistry;
use Aisuvro\LaravelDeployActions\Contracts\DeployAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The API the deploy panel talks to.
 */
class DeployActionController extends Controller
{
    public function __construct(private readonly ActionRegistry $registry) {}

    /**
     * The actions this application offers.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'package' => 'aisuvro/laravel-deploy-actions',
            'laravel' => app()->version(),
            'actions' => array_map(fn (DeployAction $action): array => [
                'name' => $action->name(),
                'label' => $action->label(),
                'description' => $action->description(),
                'command' => $action->resolvedCommand(),
                'available' => $action->isAvailable(),
            ], $this->registry->all()),
        ]);
    }

    /**
     * Carries one action out.
     */
    public function run(Request $request, string $action): JsonResponse
    {
        $found = $this->registry->find($action);

        if ($found === null) {
            return response()->json(['message' => 'Unknown action.'], 404);
        }

        if (! $found->isAvailable()) {
            $message = 'That action is not available in this application.';

            return response()->json([
                'message' => $message,
                'errors' => ['action' => [$message]],
            ], 422);
        }

        $result = $found->run();

        return response()->json([
            'ok' => $result->ok(),
            'message' => $result->ok() ? $result->action.' finished.' : 'The command failed.',
            ...$result->toArray(),
        ], $result->ok() ? 200 : 500);
    }
}
