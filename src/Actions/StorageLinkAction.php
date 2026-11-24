<?php

namespace Aisuvro\LaravelDeployActions\Actions;

use Aisuvro\LaravelDeployActions\Support\ActionResult;
use Aisuvro\LaravelDeployActions\Support\ArtisanCommandProbe;
use Aisuvro\LaravelDeployActions\Support\StorageLinker;
use Illuminate\Support\Facades\Artisan;

/**
 * Removes the storage link and makes it again.
 *
 * The removal comes first on purpose: `storage:link` refuses to run when
 * `public/storage` is a real directory, and `--force` only recreates
 * symlinks.
 */
class StorageLinkAction extends ArtisanAction
{
    public function __construct(
        ArtisanCommandProbe $probe,
        private readonly StorageLinker $linker,
    ) {
        parent::__construct($probe);
    }

    public function name(): string
    {
        return 'storage:link';
    }

    public function label(): string
    {
        return 'Recreate the storage link';
    }

    public function description(): string
    {
        return 'Removes the existing public/storage link and links it to storage/app/public again.';
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return ['storage:link'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function arguments(): array
    {
        return ['--force' => true];
    }

    public function run(): ActionResult
    {
        $command = $this->resolvedCommand();

        if ($command === null) {
            return new ActionResult(
                $this->name(),
                null,
                1,
                '',
                0.0,
                [$this->label().' is not available in this application.'],
            );
        }

        $started = microtime(true);

        $notes = $this->linker->removeExistingLinks();

        $exitCode = Artisan::call($command, $this->arguments());

        $output = trim((string) Artisan::output());

        if ($notes !== []) {
            $output = implode("\n", $notes)."\n".$output;
        }

        return new ActionResult(
            $this->name(),
            $command,
            (int) $exitCode,
            $this->trimOutput($output),
            (microtime(true) - $started) * 1000,
            $notes,
        );
    }
}
