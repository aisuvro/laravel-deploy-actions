<?php

namespace Aisuvro\LaravelDeployActions\Http\Controllers;

use Aisuvro\LaravelDeployActions\Support\ActionResult;
use Aisuvro\LaravelDeployActions\Support\ArtisanCommandProbe;
use Aisuvro\LaravelDeployActions\Support\QueueInspector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;

/**
 * Inspects database-driver queues and manages failed jobs on the application.
 */
class QueueController extends Controller
{
    public function __construct(
        private readonly QueueInspector $inspector,
        private readonly ArtisanCommandProbe $probe,
    ) {}

    /**
     * Lists queued jobs, failed jobs, and job batches from the database.
     */
    public function index(Request $request): JsonResponse
    {
        $queue = $request->query('queue');
        $queueFilter = is_string($queue) ? $queue : null;

        $rawLimit = $request->query('limit');
        $limit = is_numeric($rawLimit) ? (int) $rawLimit : null;

        return response()->json([
            'ok' => true,
            ...$this->inspector->inspect($queueFilter, $limit),
        ]);
    }

    /**
     * Retries one failed job by UUID or all failed jobs.
     */
    public function retryFailed(Request $request): JsonResponse
    {
        $all = filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN);
        $id = trim((string) $request->input('id', ''));

        if (! $all && $id === '') {
            $message = 'A failed job ID is required unless retrying all failed jobs.';

            return response()->json([
                'message' => $message,
                'errors' => ['id' => [$message]],
            ], 422);
        }

        return $this->runQueueCommand('queue:retry', [
            'id' => $all ? ['all'] : [$id],
        ]);
    }

    /**
     * Deletes a single failed job from storage.
     */
    public function forgetFailed(Request $request): JsonResponse
    {
        $id = trim((string) $request->input('id', ''));

        if ($id === '') {
            $message = 'A failed job ID is required.';

            return response()->json([
                'message' => $message,
                'errors' => ['id' => [$message]],
            ], 422);
        }

        return $this->runQueueCommand('queue:forget', ['id' => $id]);
    }

    /**
     * Flushes all failed jobs from storage.
     */
    public function flushFailed(): JsonResponse
    {
        return $this->runQueueCommand('queue:flush');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function runQueueCommand(string $command, array $arguments = []): JsonResponse
    {
        if (! $this->probe->has($command)) {
            $message = 'That action is not available in this application.';

            return response()->json([
                'message' => $message,
                'errors' => ['action' => [$message]],
            ], 422);
        }

        $started = microtime(true);
        $exitCode = (int) Artisan::call($command, $arguments);
        $output = $this->trimOutput(trim((string) Artisan::output()));

        $result = new ActionResult(
            $command,
            $command,
            $exitCode,
            $output,
            (microtime(true) - $started) * 1000,
        );

        return response()->json([
            'ok' => $result->ok(),
            'message' => $result->ok() ? $result->action.' finished.' : 'The command failed.',
            ...$result->toArray(),
        ], $result->ok() ? 200 : 500);
    }

    private function trimOutput(string $output): string
    {
        $limit = (int) config('deploy-actions.max_output_bytes', 65536);

        if ($limit <= 0 || strlen($output) <= $limit) {
            return $output;
        }

        return substr($output, 0, $limit)."\n… output trimmed …";
    }
}
