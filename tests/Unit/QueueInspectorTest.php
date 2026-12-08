<?php

namespace Aisuvro\LaravelDeployActions\Tests\Unit;

use Aisuvro\LaravelDeployActions\Support\QueueInspector;
use Aisuvro\LaravelDeployActions\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class QueueInspectorTest extends TestCase
{
    private function createQueueTables(): void
    {
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('connection');
            $table->string('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        Schema::create('job_batches', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });
    }

    public function test_it_handles_missing_queue_tables_gracefully(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('queue.default', 'database');

        $result = app(QueueInspector::class)->inspect();

        $this->assertTrue($result['is_database_driver']);
        $this->assertSame([
            'jobs' => false,
            'failed_jobs' => false,
            'job_batches' => false,
        ], $result['tables']);
        $this->assertSame([], $result['jobs']);
        $this->assertSame([], $result['failed_jobs']);
        $this->assertSame([], $result['batches']);
        $this->assertSame(0, $result['summary']['total_jobs']);
    }

    public function test_it_inspects_jobs_failed_jobs_and_batches_without_unserializing(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.connection', 'sqlite');
        config()->set('queue.failed.database', 'sqlite');
        config()->set('queue.batching.database', 'sqlite');
        config()->set('deploy-actions.queue.max_exception_bytes', 32);

        $this->createQueueTables();

        $now = time();

        // Pending job
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode([
                'uuid' => 'job-pending-1',
                'displayName' => 'App\\Jobs\\SendWelcomeEmail',
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'maxTries' => 3,
                'timeout' => 60,
                'data' => ['command' => 'O:15:"NonExistentEvil":0:{}'],
            ]),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $now - 10,
            'created_at' => $now - 20,
        ]);

        // Reserved job
        DB::table('jobs')->insert([
            'queue' => 'emails',
            'payload' => json_encode([
                'uuid' => 'job-reserved-2',
                'displayName' => 'App\\Jobs\\DigestJob',
            ]),
            'attempts' => 1,
            'reserved_at' => $now - 5,
            'available_at' => $now - 10,
            'created_at' => $now - 15,
        ]);

        // Delayed job
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode([
                'uuid' => 'job-delayed-3',
                'displayName' => 'App\\Jobs\\RetryBilling',
            ]),
            'attempts' => 2,
            'reserved_at' => null,
            'available_at' => $now + 300,
            'created_at' => $now - 5,
        ]);

        DB::table('failed_jobs')->insert([
            'uuid' => 'failed-uuid-1',
            'connection' => 'database',
            'queue' => 'emails',
            'payload' => json_encode([
                'uuid' => 'failed-uuid-1',
                'displayName' => 'App\\Jobs\\SendInvoice',
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            ]),
            'exception' => str_repeat('RuntimeException: SMTP down. ', 5),
            'failed_at' => date('Y-m-d H:i:s', $now - 30),
        ]);

        DB::table('job_batches')->insert([
            [
                'id' => 'batch-1',
                'name' => 'Import invoices',
                'total_jobs' => 10,
                'pending_jobs' => 4,
                'failed_jobs' => 1,
                'failed_job_ids' => '["failed-uuid-1"]',
                'options' => null,
                'cancelled_at' => null,
                'created_at' => $now - 60,
                'finished_at' => null,
            ],
            [
                'id' => 'batch-2',
                'name' => 'Nightly sync',
                'total_jobs' => 5,
                'pending_jobs' => 0,
                'failed_jobs' => 0,
                'failed_job_ids' => '[]',
                'options' => null,
                'cancelled_at' => null,
                'created_at' => $now - 120,
                'finished_at' => $now - 100,
            ],
        ]);

        $result = app(QueueInspector::class)->inspect();

        $this->assertSame(['default', 'emails'], $result['queues']);
        $this->assertSame([
            'pending' => 1,
            'reserved' => 1,
            'delayed' => 1,
            'total_jobs' => 3,
            'failed_jobs' => 1,
            'batches' => 2,
        ], $result['summary']);

        $statuses = array_column($result['jobs'], 'status', 'uuid');
        $this->assertSame('pending', $statuses['job-pending-1']);
        $this->assertSame('reserved', $statuses['job-reserved-2']);
        $this->assertSame('delayed', $statuses['job-delayed-3']);

        $this->assertStringContainsString('… exception trimmed …', $result['failed_jobs'][0]['exception']);
        $this->assertSame('failing', $result['batches'][0]['status']);
        $this->assertSame('finished', $result['batches'][1]['status']);

        // Filtering by queue restricts jobs & failed_jobs while keeping all discovered queue names.
        $filtered = app(QueueInspector::class)->inspect('emails', 1);
        $this->assertSame(['default', 'emails'], $filtered['queues']);
        $this->assertCount(1, $filtered['jobs']);
        $this->assertSame('job-reserved-2', $filtered['jobs'][0]['uuid']);
        $this->assertCount(1, $filtered['failed_jobs']);
    }
}
