<?php

namespace Aisuvro\LaravelDeployActions\Actions;

use Aisuvro\LaravelDeployActions\Contracts\DeployAction;
use Aisuvro\LaravelDeployActions\Support\ActionResult;
use Aisuvro\LaravelDeployActions\Support\ArtisanCommandProbe;
use Illuminate\Support\Facades\Artisan;

/**
 * An action that is carried out by an Artisan command.
 */
abstract class ArtisanAction implements DeployAction
{
    public function __construct(protected readonly ArtisanCommandProbe $probe) {}

    abstract public function name(): string;

    public function label(): string
    {
        return $this->name();
    }

    public function description(): string
    {
        return '';
    }

    /**
     * @return list<string>
     */
    abstract public function commands(): array;

    /**
     * The command that will actually run, or null when the application has
     * none of them.
     */
    public function resolvedCommand(): ?string
    {
        foreach ($this->commands() as $command) {
            if ($this->probe->has($command)) {
                return $command;
            }
        }

        return null;
    }

    public function isAvailable(): bool
    {
        return $this->resolvedCommand() !== null;
    }

    /**
     * The arguments the command is called with.
     *
     * @return array<string, mixed>
     */
    protected function arguments(): array
    {
        return [];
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

        $exitCode = Artisan::call($command, $this->arguments());

        $output = trim((string) Artisan::output());

        return new ActionResult(
            $this->name(),
            $command,
            (int) $exitCode,
            $this->trimOutput($output),
            (microtime(true) - $started) * 1000,
        );
    }

    /**
     * A command that prints a lot is trimmed, so one noisy command cannot
     * fill up the deploy panel's log.
     */
    protected function trimOutput(string $output): string
    {
        $limit = (int) config('deploy-actions.max_output_bytes', 65536);

        if ($limit <= 0 || strlen($output) <= $limit) {
            return $output;
        }

        return substr($output, 0, $limit)."\n… output trimmed …";
    }
}
