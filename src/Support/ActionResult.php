<?php

namespace Aisuvro\LaravelDeployActions\Support;

/**
 * What an action did.
 */
final class ActionResult
{
    /**
     * @param  list<string>  $notes
     */
    public function __construct(
        public readonly string $action,
        public readonly ?string $command,
        public readonly int $exitCode,
        public readonly string $output,
        public readonly float $durationMs,
        public readonly array $notes = [],
    ) {}

    public function ok(): bool
    {
        return $this->exitCode === 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action,
            'command' => $this->command,
            'exit_code' => $this->exitCode,
            'output' => $this->output,
            'duration_ms' => round($this->durationMs, 1),
            'notes' => $this->notes,
        ];
    }
}
