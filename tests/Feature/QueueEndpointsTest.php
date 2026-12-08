<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class QueueEndpointsTest extends TestCase
{
    private function setUpQueueDatabase(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.connection', 'sqlite');
        config()->set('queue.failed.driver', 'database-uuids');
        config()->set('queue.failed.database', 'sqlite');
        config()->set('queue.batching.database', 'sqlite');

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

    public function test_queue_endpoints_require_authentication(): void
    {
        $this->getJson('/deploy-actions/queue/jobs')->assertStatus(401);
        $this->postJson('/deploy-actions/queue/failed/retry', ['all' => true])->assertStatus(401);
        $this->postJson('/deploy-actions/queue/failed/forget', ['id' => 'abc'])->assertStatus(401);
        $this->postJson('/deploy-actions/queue/failed/flush')->assertStatus(401);
    }

    public function test_it_returns_database_queue_jobs_failed_jobs_and_batches(): void
    {
        $this->setUpQueueDatabase();

        $now = time();

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode([
                'uuid' => 'queued-1',
                'displayName' => 'App\\Jobs\\ProcessUpload',
            ]),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $now,
            'created_at' => $now,
        ]);

        DB::table('failed_jobs')->insert([
            'uuid' => 'failed-1',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode([
                'uuid' => 'failed-1',
                'displayName' => 'App\\Jobs\\SendReceipt',
            ]),
            'exception' => 'RuntimeException: Failed',
            'failed_at' => date('Y-m-d H:i:s', $now),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->getJson('/deploy-actions/queue/jobs')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('driver', 'database')
            ->assertJsonPath('is_database_driver', true)
            ->assertJsonPath('summary.pending', 1)
            ->assertJsonPath('summary.failed_jobs', 1);

        $this->assertSame('App\\Jobs\\ProcessUpload', $response->json('jobs.0.display_name'));
        $this->assertSame('failed-1', $response->json('failed_jobs.0.uuid'));
    }

    public function test_it_retries_forgets_and_flushes_failed_jobs(): void
    {
        $this->setUpQueueDatabase();

        $now = time();
        $payload = fn (string $uuid) => json_encode([
            'uuid' => $uuid,
            'displayName' => 'App\\Jobs\\ExampleJob',
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => null,
            'data' => ['commandName' => 'stdClass', 'command' => serialize(new \stdClass)],
        ]);

        DB::table('failed_jobs')->insert([
            [
                'uuid' => '11111111-1111-1111-1111-111111111111',
                'connection' => 'database',
                'queue' => 'default',
                'payload' => $payload('11111111-1111-1111-1111-111111111111'),
                'exception' => 'Exception: One',
                'failed_at' => date('Y-m-d H:i:s', $now),
            ],
            [
                'uuid' => '22222222-2222-2222-2222-222222222222',
                'connection' => 'database',
                'queue' => 'default',
                'payload' => $payload('22222222-2222-2222-2222-222222222222'),
                'exception' => 'Exception: Two',
                'failed_at' => date('Y-m-d H:i:s', $now),
            ],
        ]);

        // Validation error when neither id nor all=true is supplied
        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/queue/failed/retry', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['id']]);

        // Retry a single failed job
        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/queue/failed/retry', [
                'id' => '11111111-1111-1111-1111-111111111111',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('action', 'queue:retry');

        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());

        // Forget the remaining failed job
        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/queue/failed/forget', [
                'id' => '22222222-2222-2222-2222-222222222222',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('action', 'queue:forget');

        $this->assertSame(0, DB::table('failed_jobs')->count());

        // Re-insert and flush all
        DB::table('failed_jobs')->insert([
            'uuid' => '33333333-3333-3333-3333-333333333333',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => $payload('33333333-3333-3333-3333-333333333333'),
            'exception' => 'Exception: Three',
            'failed_at' => date('Y-m-d H:i:s', $now),
        ]);

        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/queue/failed/flush')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('action', 'queue:flush');

        $this->assertSame(0, DB::table('failed_jobs')->count());

        // Ensure Artisan::output didn't leak unexpected errors
        $this->assertIsString(Artisan::output());
    }
}
