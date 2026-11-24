<?php

namespace Aisuvro\LaravelDeployActions\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Makes the bearer token the deploy panel calls with.
 */
class GenerateTokenCommand extends Command
{
    protected $signature = 'deploy-actions:token
                            {--show : Print the token this application is configured with}
                            {--write : Write the new token into the .env file}';

    protected $description = 'Generate the bearer token for the deploy actions API';

    public function handle(): int
    {
        if ($this->option('show')) {
            $token = trim((string) config('deploy-actions.token'));

            if ($token === '') {
                $this->components->error('No token is configured (DEPLOY_ACTIONS_TOKEN).');

                return self::FAILURE;
            }

            $this->line($token);

            return self::SUCCESS;
        }

        $token = Str::random(64);

        $this->components->info('A new token has been generated.');
        $this->line('');
        $this->line('  DEPLOY_ACTIONS_TOKEN='.$token);
        $this->line('');

        if (! $this->option('write')) {
            $this->line('Add that line to the .env file of the application, then run:');
            $this->line('  php artisan config:clear');

            return self::SUCCESS;
        }

        if (! $this->writeToEnv($token)) {
            $this->components->error('The .env file could not be written.');

            return self::FAILURE;
        }

        $this->line('The token was written to the .env file.');
        $this->line('Run "php artisan config:clear" so the application picks it up.');

        return self::SUCCESS;
    }

    /**
     * Put the token into the .env file, replacing the line that is already
     * there.
     */
    private function writeToEnv(string $token): bool
    {
        $path = base_path('.env');

        if (! file_exists($path)) {
            $this->components->error('There is no .env file at '.$path.'.');

            return false;
        }

        $body = (string) file_get_contents($path);

        $line = 'DEPLOY_ACTIONS_TOKEN='.$token;

        if (preg_match('/^\s*DEPLOY_ACTIONS_TOKEN\s*=.*$/m', $body) === 1) {
            $body = preg_replace('/^\s*DEPLOY_ACTIONS_TOKEN\s*=.*$/m', $line, $body);
        } else {
            $body = rtrim($body, "\n")."\n".$line."\n";
        }

        return file_put_contents($path, $body) !== false;
    }
}
