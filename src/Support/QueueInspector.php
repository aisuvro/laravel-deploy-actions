<?php

namespace Aisuvro\LaravelDeployActions\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads the application's database queue tables (`jobs`, `failed_jobs`, and
 * `job_batches`) without unserializing arbitrary PHP command payloads.
 */
class QueueInspector
{
    /**
     * @return array<string, mixed>
     */
    public function inspect(?string $queueFilter = null, ?int $limit = null): array
    {
        $queueFilter = $queueFilter !== null ? trim($queueFilter) : null;

        if ($queueFilter === '') {
            $queueFilter = null;
        }

        $defaultConnection = (string) config('queue.default', 'sync');
        $activeConfig = config("queue.connections.{$defaultConnection}");
        $driver = is_array($activeConfig) ? ($activeConfig['driver'] ?? null) : null;
        $isDatabaseDriver = $driver === 'database';

        $dbQueueConfig = $isDatabaseDriver
            ? (is_array($activeConfig) ? $activeConfig : [])
            : (is_array(config('queue.connections.database')) ? config('queue.connections.database') : []);

        $jobsDbConnection = $this->normalizeConnection($dbQueueConfig['connection'] ?? null);
        $jobsTable = (string) ($dbQueueConfig['table'] ?? 'jobs');

        $failedDbConnection = $this->normalizeConnection(config('queue.failed.database'));
        $failedTable = (string) config('queue.failed.table', 'failed_jobs');
        $failedDriver = config('queue.failed.driver');

        $batchDbConnection = $this->normalizeConnection(config('queue.batching.database'));
        $batchTable = (string) config('queue.batching.table', 'job_batches');

        $resolvedLimit = $this->resolveLimit($limit);
        $now = time();

        $hasJobsTable = $jobsTable !== '' && Schema::connection($jobsDbConnection)->hasTable($jobsTable);
        $hasFailedTable = $failedTable !== '' && Schema::connection($failedDbConnection)->hasTable($failedTable);
        $hasBatchesTable = $batchTable !== '' && Schema::connection($batchDbConnection)->hasTable($batchTable);

        $queues = $this->collectQueues(
            $hasJobsTable ? [$jobsDbConnection, $jobsTable] : null,
            $hasFailedTable ? [$failedDbConnection, $failedTable] : null,
        );

        $jobsData = $hasJobsTable
            ? $this->readJobs($jobsDbConnection, $jobsTable, $queueFilter, $resolvedLimit, $now)
            : [
                'summary' => [
                    'total' => 0,
                    'pending' => 0,
                    'reserved' => 0,
                    'delayed' => 0,
                ],
                'rows' => [],
            ];

        $failedData = $hasFailedTable
            ? $this->readFailedJobs($failedDbConnection, $failedTable, $queueFilter, $resolvedLimit)
            : ['total' => 0, 'rows' => []];

        $batchesData = $hasBatchesTable
            ? $this->readBatches($batchDbConnection, $batchTable, $resolvedLimit)
            : ['total' => 0, 'rows' => []];

        return [
            'default_connection' => $defaultConnection,
            'driver' => $driver,
            'is_database_driver' => $isDatabaseDriver,
            'failed_driver' => $failedDriver,
            'queue_filter' => $queueFilter,
            'limit' => $resolvedLimit,
            'tables' => [
                'jobs' => $hasJobsTable,
                'failed_jobs' => $hasFailedTable,
                'job_batches' => $hasBatchesTable,
            ],
            'queues' => $queues,
            'summary' => [
                'pending' => $jobsData['summary']['pending'],
                'reserved' => $jobsData['summary']['reserved'],
                'delayed' => $jobsData['summary']['delayed'],
                'total_jobs' => $jobsData['summary']['total'],
                'failed_jobs' => $failedData['total'],
                'batches' => $batchesData['total'],
            ],
            'jobs' => $jobsData['rows'],
            'failed_jobs' => $failedData['rows'],
            'batches' => $batchesData['rows'],
        ];
    }

    /**
     * @param  array{0: ?string, 1: string}|null  $jobsSource
     * @param  array{0: ?string, 1: string}|null  $failedSource
     * @return list<string>
     */
    private function collectQueues(?array $jobsSource, ?array $failedSource): array
    {
        $names = [];

        if ($jobsSource !== null) {
            [$conn, $table] = $jobsSource;

            foreach (DB::connection($conn)->table($table)->distinct()->pluck('queue') as $queue) {
                $name = trim((string) $queue);

                if ($name !== '') {
                    $names[$name] = true;
                }
            }
        }

        if ($failedSource !== null) {
            [$conn, $table] = $failedSource;

            foreach (DB::connection($conn)->table($table)->distinct()->pluck('queue') as $queue) {
                $name = trim((string) $queue);

                if ($name !== '') {
                    $names[$name] = true;
                }
            }
        }

        $list = array_keys($names);
        sort($list);

        return $list;
    }

    /**
     * @return array{summary: array{total: int, pending: int, reserved: int, delayed: int}, rows: list<array<string, mixed>>}
     */
    private function readJobs(?string $connection, string $table, ?string $queueFilter, int $limit, int $now): array
    {
        $baseQuery = function () use ($connection, $table, $queueFilter) {
            $query = DB::connection($connection)->table($table);

            if ($queueFilter !== null) {
                $query->where('queue', $queueFilter);
            }

            return $query;
        };

        $total = (int) $baseQuery()->count();
        $reserved = (int) $baseQuery()->whereNotNull('reserved_at')->count();
        $delayed = (int) $baseQuery()->whereNull('reserved_at')->where('available_at', '>', $now)->count();
        $pending = (int) $baseQuery()->whereNull('reserved_at')->where('available_at', '<=', $now)->count();

        $rows = $baseQuery()
            ->orderBy('available_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'queue', 'payload', 'attempts', 'reserved_at', 'available_at', 'created_at']);

        $mapped = [];

        foreach ($rows as $row) {
            $meta = $this->parsePayload((string) $row->payload);
            $reservedAt = $row->reserved_at !== null ? (int) $row->reserved_at : null;
            $availableAt = (int) $row->available_at;

            $status = match (true) {
                $reservedAt !== null => 'reserved',
                $availableAt > $now => 'delayed',
                default => 'pending',
            };

            $mapped[] = [
                'id' => (int) $row->id,
                'uuid' => $meta['uuid'],
                'queue' => (string) $row->queue,
                'display_name' => $meta['display_name'],
                'job' => $meta['job'],
                'attempts' => (int) $row->attempts,
                'max_tries' => $meta['max_tries'],
                'timeout' => $meta['timeout'],
                'status' => $status,
                'reserved_at' => $this->formatTimestamp($reservedAt),
                'available_at' => $this->formatTimestamp($availableAt),
                'created_at' => $this->formatTimestamp((int) $row->created_at),
            ];
        }

        return [
            'summary' => [
                'total' => $total,
                'pending' => $pending,
                'reserved' => $reserved,
                'delayed' => $delayed,
            ],
            'rows' => $mapped,
        ];
    }

    /**
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    private function readFailedJobs(?string $connection, string $table, ?string $queueFilter, int $limit): array
    {
        $baseQuery = function () use ($connection, $table, $queueFilter) {
            $query = DB::connection($connection)->table($table);

            if ($queueFilter !== null) {
                $query->where('queue', $queueFilter);
            }

            return $query;
        };

        $total = (int) $baseQuery()->count();

        $rows = $baseQuery()
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at']);

        $mapped = [];

        foreach ($rows as $row) {
            $meta = $this->parsePayload((string) $row->payload);

            $mapped[] = [
                'id' => (int) $row->id,
                'uuid' => (string) $row->uuid,
                'connection' => (string) $row->connection,
                'queue' => (string) $row->queue,
                'display_name' => $meta['display_name'],
                'job' => $meta['job'],
                'exception' => $this->trimException((string) $row->exception),
                'failed_at' => $this->formatDateValue($row->failed_at),
            ];
        }

        return [
            'total' => $total,
            'rows' => $mapped,
        ];
    }

    /**
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    private function readBatches(?string $connection, string $table, int $limit): array
    {
        $total = (int) DB::connection($connection)->table($table)->count();

        $rows = DB::connection($connection)
            ->table($table)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get([
                'id',
                'name',
                'total_jobs',
                'pending_jobs',
                'failed_jobs',
                'cancelled_at',
                'created_at',
                'finished_at',
            ]);

        $mapped = [];

        foreach ($rows as $row) {
            $totalJobs = (int) $row->total_jobs;
            $pendingJobs = (int) $row->pending_jobs;
            $failedJobs = (int) $row->failed_jobs;
            $cancelledAt = $row->cancelled_at !== null ? (int) $row->cancelled_at : null;
            $finishedAt = $row->finished_at !== null ? (int) $row->finished_at : null;

            $status = match (true) {
                $cancelledAt !== null => 'cancelled',
                $finishedAt !== null && $failedJobs > 0 => 'failed',
                $finishedAt !== null => 'finished',
                $failedJobs > 0 => 'failing',
                default => 'running',
            };

            $mapped[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'total_jobs' => $totalJobs,
                'pending_jobs' => $pendingJobs,
                'failed_jobs' => $failedJobs,
                'processed_jobs' => max(0, $totalJobs - $pendingJobs),
                'status' => $status,
                'cancelled_at' => $this->formatTimestamp($cancelledAt),
                'created_at' => $this->formatTimestamp((int) $row->created_at),
                'finished_at' => $this->formatTimestamp($finishedAt),
            ];
        }

        return [
            'total' => $total,
            'rows' => $mapped,
        ];
    }

    /**
     * Extracts safe metadata from the JSON job payload without unserializing
     * `data.command`.
     *
     * @return array{uuid: ?string, display_name: string, job: ?string, max_tries: ?int, timeout: ?int}
     */
    private function parsePayload(string $raw): array
    {
        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [
                'uuid' => null,
                'display_name' => 'Unknown job',
                'job' => null,
                'max_tries' => null,
                'timeout' => null,
            ];
        }

        $displayName = is_string($decoded['displayName'] ?? null) && $decoded['displayName'] !== ''
            ? $decoded['displayName']
            : (is_string($decoded['job'] ?? null) && $decoded['job'] !== '' ? $decoded['job'] : 'Unknown job');

        return [
            'uuid' => is_string($decoded['uuid'] ?? null) ? $decoded['uuid'] : null,
            'display_name' => $displayName,
            'job' => is_string($decoded['job'] ?? null) ? $decoded['job'] : null,
            'max_tries' => isset($decoded['maxTries']) && is_numeric($decoded['maxTries']) ? (int) $decoded['maxTries'] : null,
            'timeout' => isset($decoded['timeout']) && is_numeric($decoded['timeout']) ? (int) $decoded['timeout'] : null,
        ];
    }

    private function trimException(string $exception): string
    {
        $limit = (int) config('deploy-actions.queue.max_exception_bytes', 4096);
        $trimmed = trim($exception);

        if ($limit <= 0 || strlen($trimmed) <= $limit) {
            return $trimmed;
        }

        return substr($trimmed, 0, $limit)."\n… exception trimmed …";
    }

    private function resolveLimit(?int $limit): int
    {
        $default = max(1, (int) config('deploy-actions.queue.default_limit', 50));
        $max = max(1, (int) config('deploy-actions.queue.max_limit', 200));

        if ($limit === null) {
            return min($max, $default);
        }

        return min($max, max(1, $limit));
    }

    private function normalizeConnection(mixed $connection): ?string
    {
        if (! is_string($connection)) {
            return null;
        }

        $trimmed = trim($connection);

        return $trimmed === '' ? null : $trimmed;
    }

    private function formatTimestamp(?int $timestamp): ?string
    {
        if ($timestamp === null || $timestamp <= 0) {
            return null;
        }

        return Carbon::createFromTimestamp($timestamp)->toIso8601String();
    }

    private function formatDateValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return $this->formatTimestamp((int) $value);
        }

        try {
            return Carbon::parse((string) $value)->toIso8601String();
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
