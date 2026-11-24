<?php

namespace Aisuvro\LaravelDeployActions\Support;

use Illuminate\Support\Facades\File;

/**
 * Removes the storage links so `storage:link` can put them back.
 *
 * Laravel's `storage:link` refuses to run when `public/storage` is a real
 * directory — the error is "The [public/storage] link already exists" — and
 * its `--force` flag only helps with symlinks. A deployment that wipes and
 * re-extracts the public folder therefore leaves a stale directory or a
 * dangling symlink behind, and the link has to go before it can be made
 * again.
 */
class StorageLinker
{
    /**
     * Remove every link configured in `filesystems.links`.
     *
     * @return list<string> what was removed, one note per link
     */
    public function removeExistingLinks(): array
    {
        $notes = [];

        foreach ($this->links() as $link => $target) {
            if (! $this->isInsidePublicPath($link)) {
                continue;
            }

            if (is_link($link)) {
                unlink($link);

                $notes[] = "Removed the symlink {$link}.";

                continue;
            }

            if (is_dir($link)) {
                $notes[] = $this->removeDirectory($link);
            }
        }

        return $notes;
    }

    /**
     * The links this application is supposed to have.
     *
     * @return array<string, string>
     */
    public function links(): array
    {
        $links = config('filesystems.links');

        if (is_array($links) && $links !== []) {
            return $links;
        }

        return [public_path('storage') => storage_path('app/public')];
    }

    /**
     * A link outside the public folder is none of this package's business.
     */
    public function isInsidePublicPath(string $path): bool
    {
        $public = realpath(public_path());

        if ($public === false) {
            return false;
        }

        $resolved = realpath(dirname($path));

        if ($resolved === false) {
            return false;
        }

        return $resolved === $public || str_starts_with($resolved, $public.DIRECTORY_SEPARATOR);
    }

    /**
     * Move the stale directory out of the webroot, or delete it.
     */
    private function removeDirectory(string $link): string
    {
        if (config('deploy-actions.storage_link.strategy') === 'delete') {
            File::deleteDirectory($link);

            return "Deleted the directory {$link}.";
        }

        $backup = $this->backupPath($link);

        File::ensureDirectoryExists(dirname($backup));

        // A rename across filesystems fails, so fall back to a copy.
        if (! @rename($link, $backup)) {
            File::copyDirectory($link, $backup);
            File::deleteDirectory($link);
        }

        return "Moved {$link} to {$backup}.";
    }

    /**
     * Where a removed directory is kept. It sits outside the webroot, so
     * the files it holds are not served any more.
     */
    public function backupPath(string $link): string
    {
        return storage_path('app/deploy-actions-backups/'.basename($link).'-'.date('Ymd-His'));
    }
}
