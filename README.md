# WorkOrder API

A Laravel REST API for a fictional IT service company. This scaffold defines a versioned health endpoint, a MySQL connection and the migration entry point.

Composer advisory checks currently block Laravel 11. The application image build requires a compatible lockfile.

## Local setup

Use Docker with Compose v2, or rootless Podman with a Compose provider and an active Podman API socket. For Podman, substitute `podman compose` in the commands below and set `WORKORDER_CONTAINER_ENGINE=podman` for the test runner.

1. Copy `.env.example` to `.env`. Set `DB_PASSWORD` and `MYSQL_ROOT_PASSWORD` to two independently generated values. Run `openssl rand -hex 24` once for each value.
2. Build the PHP 8.3 image and generate the Laravel application key.

   ```sh
   docker compose build app
   docker compose run --rm --no-deps app php artisan key:generate --show
   ```

   Copy the output into `APP_KEY` in `.env`.
3. Start MySQL, initialize its migration ledger, and start the API.

   ```sh
   docker compose up -d --wait db
   docker compose run --rm --no-deps app php artisan migrate
   docker compose up -d app
   curl --fail http://127.0.0.1:8080/api/v1/health
   ```

   The response is `{"status":"ok"}`. If the port is occupied, set `APP_PORT` in `.env` and use the corresponding URL.

The API binds to loopback. MySQL stays on the Compose network and Laravel uses a dedicated, non-root account. The health endpoint verifies that Laravel can serve HTTP. Compose checks MySQL separately with an authenticated query. The PHP development server and Laravel 11 are for the local portfolio demo.

## Architecture

`public/index.php` is the HTTP entry point and `artisan` is the CLI entry point. Both use `bootstrap/app.php`. Routes in `routes/api.php` share the `/api/v1` prefix. API errors return JSON even when a client omits the Accept header. MySQL configuration lives in `config/database.php`. Laravel owns the migration ledger and runs ordered migrations from `database/migrations`.

The application image installs dependencies from `composer.lock`. MySQL 8.4 uses a named volume, so `docker compose down` stops the local stack and retains its database. Local startup never runs migrations automatically. Run `php artisan migrate:status` inside the app container to inspect migration state before retrying a failed migration.

## Checks

```sh
docker compose config --quiet
bash bin/test-api
bash bin/test-api --filter ApiErrorTest
```

The runner starts a one-off app container with database startup disabled. PHPUnit points to an isolated test database configuration. The suite checks the health response, JSON errors on unknown API routes, and generic responses for server errors with debugging off.
