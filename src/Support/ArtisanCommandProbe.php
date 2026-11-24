<?php

namespace Aisuvro\LaravelDeployActions\Support;

use Illuminate\Support\Facades\Artisan;

/**
 * Answers "is this Artisan command registered in this application?".
 *
 * `Artisan::all()` resolves to the console kernel's `all()`, which returns
 * the Symfony command map keyed by command name. The kernel's bootstrap is
 * guarded by `hasBeenBootstrapped()`, so asking from an HTTP request does
 * not register the providers a second time.
 *
 * The map is built once per request: it instantiates every registered
 * command, which is the same work `php artisan list` does.
 */
class ArtisanCommandProbe
{
    /** @var array<string, true>|null */
    private ?array $names = null;

    public function has(string $command): bool
    {
        return isset($this->names()[$command]);
    }

    /**
     * The registered commands, keyed by name.
     *
     * @return array<string, true>
     */
    public function names(): array
    {
        if ($this->names === null) {
            $this->names = [];

            foreach (array_keys(Artisan::all()) as $name) {
                $this->names[$name] = true;
            }
        }

        return $this->names;
    }
}
