# Laravel Deploy Actions

A small, bearer-token authenticated HTTP API that lets a deployment panel run
post-deploy maintenance commands on a live Laravel application.

It exists for hosts where the deployment tool cannot open a shell: the target
is reachable over HTTPS, but `php artisan` can only be run by hand in the
host's terminal. Install the package, give it a token, and the panel can run
`storage:link`, `cache:clear`, `migrate --force` and the rest over HTTP.

## Requirements

- PHP 8.2+
- Laravel 11, 12 or 13

## Installation

```bash
composer require aisuvro/laravel-deploy-actions
```

The service provider is registered automatically.

Generate a token and write it into your `.env`:

```bash
php artisan deploy-actions:token --write
php artisan config:clear
```

That writes:

```ini
DEPLOY_ACTIONS_TOKEN=<a 64 character token>
```

Until the token is there the API does not exist: the routes are only
registered when a token is configured, so a request answers 404.

## The API

All endpoints answer with JSON. All of them need the token:

```
GET  /deploy-actions
POST /deploy-actions/{action}
GET  /deploy-actions/queue/jobs
POST /deploy-actions/queue/failed/retry
POST /deploy-actions/queue/failed/forget
POST /deploy-actions/queue/failed/flush
```

```bash
curl -H "Authorization: Bearer $DEPLOY_ACTIONS_TOKEN" https://example.com/deploy-actions
```

```json
{
  "ok": true,
  "package": "aisuvro/laravel-deploy-actions",
  "laravel": "13.43.0",
  "actions": [
    {
      "name": "storage:link",
      "label": "Recreate the storage link",
      "description": "Removes the existing public/storage link and links it to storage/app/public again.",
      "command": "storage:link",
      "available": true
    }
  ]
}
```

An action that the application cannot carry out — `tenants:migrate` in an
application without tenants — comes back with `"available": false` and no
command, so the panel never offers it.

Running one:

```bash
curl -X POST -H "Authorization: Bearer $DEPLOY_ACTIONS_TOKEN" \
     -H 'Content-Type: application/json' -d '{}' \
     https://example.com/deploy-actions/cache:clear
```

```json
{
  "ok": true,
  "action": "cache:clear",
  "command": "cache:clear",
  "exit_code": 0,
  "output": "Cache cleared successfully.",
  "duration_ms": 42,
  "notes": []
}
```

### The built-in actions

| Action | What it does |
|---|---|
| `storage:link` | Removes the existing `public/storage` link and links it to `storage/app/public` again |
| `cache:clear` | Empties the application cache |
| `config:clear` | Removes the cached configuration |
| `view:clear` | Removes the compiled Blade templates |
| `route:clear` | Removes the compiled route file |
| `optimize:clear` | Removes every cache Laravel writes |
| `migrate` | Runs the pending migrations, without asking for confirmation |
| `tenants:migrate` | Runs the pending migrations of every tenant |
| `queue:restart` | Signals running queue workers to restart after their current job |

`tenants:migrate` is only offered when the application has it — that is the
case when [stancl/tenancy](https://github.com/tenancyphp/tenancy) is installed.
The singular `tenant:migrate` is accepted as well.

## The storage link

Laravel's `storage:link` refuses to run when `public/storage` is a real
directory (*"The [public/storage] link already exists"*), and its `--force`
flag only recreates symlinks. A deployment that wipes and re-extracts the
public folder therefore leaves a stale directory behind, and the link has to
go before it can be made again.

The action removes it first:

- a symlink is unlinked;
- a real directory is moved out of the webroot to
  `storage/app/deploy-actions-backups/<name>-<timestamp>` and the path is
  returned in `notes`.

Set `DEPLOY_ACTIONS_STORAGE_LINK_STRATEGY=delete` to remove the directory
instead of keeping it.

## Configuration

Publish the configuration file if you want to change anything:

```bash
php artisan vendor:publish --tag=deploy-actions-config
```

| Key | Default | Meaning |
|---|---|---|
| `enabled` | `true` | When false the routes are never registered and every request answers 404 |
| `prefix` | `deploy-actions` | The URL prefix |
| `token` | `DEPLOY_ACTIONS_TOKEN` | The bearer token; without one the routes are never registered and every request answers 404 |
| `tokens` | `DEPLOY_ACTIONS_TOKENS` | Extra tokens, comma separated, for a rotation |
| `rate_limit.max_attempts` | `30` | Requests per token per window |
| `rate_limit.decay_seconds` | `60` | The length of the window |
| `allow_config_clear` | `true` | Whether the config cache may be cleared |
| `storage_link.strategy` | `backup` | `backup` keeps the removed directory, `delete` removes it |
| `actions` | `[]` | Extra actions, see below |
| `max_output_bytes` | `65536` | How much command output is returned |
| `queue.default_limit` | `50` | Default number of jobs returned per section |
| `queue.max_limit` | `200` | Maximum `limit` accepted by `GET /queue/jobs` |
| `queue.max_exception_bytes` | `4096` | How much failed job exception text is returned per row |

### Inspecting database queues

When the target uses Laravel's `database` queue driver (or has `jobs`, `failed_jobs`, and `job_batches` tables):

```bash
curl -H "Authorization: Bearer $DEPLOY_ACTIONS_TOKEN" \
     "https://example.com/deploy-actions/queue/jobs?queue=default&limit=50"
```

Failed jobs can be retried, forgotten, or flushed:

```bash
curl -X POST -H "Authorization: Bearer $DEPLOY_ACTIONS_TOKEN" \
     -H 'Content-Type: application/json' -d '{"id":"<uuid>"}' \
     https://example.com/deploy-actions/queue/failed/retry

curl -X POST -H "Authorization: Bearer $DEPLOY_ACTIONS_TOKEN" \
     -H 'Content-Type: application/json' -d '{"all":true}' \
     https://example.com/deploy-actions/queue/failed/retry

curl -X POST -H "Authorization: Bearer $DEPLOY_ACTIONS_TOKEN" \
     -H 'Content-Type: application/json' -d '{"id":"<uuid>"}' \
     https://example.com/deploy-actions/queue/failed/forget

curl -X POST -H "Authorization: Bearer $DEPLOY_ACTIONS_TOKEN" \
     -H 'Content-Type: application/json' -d '{}' \
     https://example.com/deploy-actions/queue/failed/flush
```

### Clearing the config cache

`config:clear` and `optimize:clear` delete `bootstrap/cache/config.php`, so
the **next** request boots from the `.env` file. On a host without shell
access a broken `.env` means every request fails and there is nobody around
to fix it — so the action refuses to run unless the `.env` file is there and
the application key is set.

Set `DEPLOY_ACTIONS_ALLOW_CONFIG_CLEAR=false` to switch the action off
entirely.

## Your own actions

An action is a class that implements the `DeployAction` contract:

```php
use Aisuvro\LaravelDeployActions\Contracts\DeployAction;
use Aisuvro\LaravelDeployActions\Support\ActionResult;

class WarmCache implements DeployAction
{
    public function name(): string
    {
        return 'warm-cache';
    }

    public function label(): string
    {
        return 'Warm the cache';
    }

    public function description(): string
    {
        return 'Fills the cache with the products.';
    }

    public function commands(): array
    {
        return [];
    }

    public function resolvedCommand(): ?string
    {
        return null;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function run(): ActionResult
    {
        return new ActionResult($this->name(), null, 0, 'the cache is warm', 12.0);
    }
}
```

Register it in the configuration:

```php
// config/deploy-actions.php
'actions' => [
    \App\DeployActions\WarmCache::class,
],
```

An action that is built on an Artisan command can extend `ArtisanAction`
instead, which takes care of the command lookup and the output.

## Security

- The routes are only registered when a token is configured, so an
  application that installs the package without one does not publish the URL
  at all — a request answers 404, not 401. (The 503 answer is the safety net
  for an application whose routes are cached and whose token was taken away
  afterwards.)
- The token is compared in constant time, and every configured token is
  compared before the answer is known.
- With the wrong token the answer is 401. A token in the query string is
  never accepted — it ends up in the access log.
- The rate limiter runs *before* the token is checked, so requests with a
  wrong token count towards the limit too. It counts per token, and falls
  back to the address when there is no token at all.
- The routes carry no session and no CSRF token.

Some Apache setups do not pass the `Authorization` header on to PHP-FPM. The
package also accepts `X-Deploy-Token: <token>` for that reason. If the header
is lost on the way, this usually fixes it:

```apache
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

### Rotating the token

A new token only reaches the application when its `.env` file is updated, and
an application that caches its configuration keeps the **old** token until
`config:clear` runs — which itself needs a token that works. Keep the old
token around until the new one has been deployed:

```ini
DEPLOY_ACTIONS_TOKEN=<the new token>
DEPLOY_ACTIONS_TOKENS=<the token it replaces>
```

Both are accepted, so the deploy panel can talk to the application in the
meantime.

## Commands

```bash
php artisan deploy-actions:token          # generate a token and print it
php artisan deploy-actions:token --write  # generate a token and write it into .env
php artisan deploy-actions:token --show   # print the configured token
php artisan deploy-actions:list           # the action table with what is available
```

## License

MIT. See [LICENSE.md](LICENSE.md).
