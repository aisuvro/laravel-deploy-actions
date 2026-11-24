<?php

namespace Aisuvro\LaravelDeployActions\Tests\Feature;

use Aisuvro\LaravelDeployActions\Tests\TestCase;
use Illuminate\Support\Facades\File;

/**
 * The storage link has to go before it can be made again: Laravel's
 * `storage:link` refuses to run when `public/storage` is a real directory,
 * and its `--force` flag only helps with symlinks.
 */
class StorageLinkActionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/deploy-actions-'.bin2hex(random_bytes(4));

        File::ensureDirectoryExists($this->root.'/public');
        File::ensureDirectoryExists($this->root.'/storage/app/public');

        $this->app->usePublicPath($this->root.'/public');
        $this->app->useStoragePath($this->root.'/storage');

        // The links are read from the configuration, which was filled in
        // before the paths were moved.
        config()->set('filesystems.links', [
            $this->root.'/public/storage' => $this->root.'/storage/app/public',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_it_replaces_a_real_directory_with_a_symlink(): void
    {
        File::ensureDirectoryExists($this->root.'/public/storage');
        File::put($this->root.'/public/storage/uploaded.txt', 'a file that was served');

        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/storage:link')
            ->assertOk();

        $this->assertTrue(is_link($this->root.'/public/storage'), 'public/storage should be a symlink again.');
        $this->assertSame(
            $this->root.'/storage/app/public',
            readlink($this->root.'/public/storage'),
        );

        // The removed directory is kept outside the webroot.
        $backups = glob($this->root.'/storage/app/deploy-actions-backups/*');

        $this->assertCount(1, $backups);
        $this->assertFileExists($backups[0].'/uploaded.txt');
    }

    public function test_it_replaces_an_existing_symlink(): void
    {
        symlink($this->root.'/storage/app/old', $this->root.'/public/storage');

        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/storage:link')
            ->assertOk();

        $this->assertTrue(is_link($this->root.'/public/storage'));
        $this->assertSame(
            $this->root.'/storage/app/public',
            readlink($this->root.'/public/storage'),
        );
    }

    public function test_it_leaves_the_target_directory_alone(): void
    {
        File::ensureDirectoryExists($this->root.'/storage/app/public');
        File::put($this->root.'/storage/app/public/kept.txt', 'the real file');

        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/storage:link')
            ->assertOk();

        $this->assertFileExists($this->root.'/storage/app/public/kept.txt');
    }

    public function test_it_removes_the_directory_when_the_delete_strategy_is_used(): void
    {
        config()->set('deploy-actions.storage_link.strategy', 'delete');

        File::ensureDirectoryExists($this->root.'/public/storage');
        File::put($this->root.'/public/storage/uploaded.txt', 'a file that was served');

        $this->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/deploy-actions/storage:link')
            ->assertOk();

        $this->assertTrue(is_link($this->root.'/public/storage'));
        $this->assertSame([], glob($this->root.'/storage/app/deploy-actions-backups/*'));
    }
}
