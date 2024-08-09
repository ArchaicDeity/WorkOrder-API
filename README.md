# WorkOrder API

A PHP REST API for dispatching IT service work. Dispatchers manage customers, technicians and work orders. Technicians can access their own assignments and record progress.

This checkout targets Laravel 11. Composer currently blocks its releases on security advisories. The local app image requires a compatible lockfile. Use the separately maintained supported Laravel configuration for a runnable environment.

## Local setup

Use Docker with Compose, or rootless Podman with a Compose provider and an active Podman API socket. Substitute `podman compose` where applicable.

1. Copy `.env.example` to `.env`. Set `DB_PASSWORD` and `MYSQL_ROOT_PASSWORD` independently using `openssl rand -hex 24` for each.
2. Build the app image, start MySQL and migrate.

   ```sh
   docker compose build app
   docker compose run --rm --no-deps app php artisan key:generate --show
   docker compose up -d --wait db
   docker compose run --rm --no-deps app php artisan migrate
   docker compose up -d app
   curl --fail http://127.0.0.1:8080/api/v1/health
   ```

   Set `APP_KEY` in `.env` to the output of the key command before starting the API. Change `APP_PORT` in `.env` if port 8080 is taken.

3. Provision staff with the interactive command. It prompts for the account password.

   ```sh
   docker compose run --rm --no-deps app php artisan staff:create dispatch@example.test dispatcher --name=Dispatcher
   docker compose run --rm --no-deps app php artisan staff:create tech@example.test technician --name=Technician
   ```

The sample server binds to loopback. MySQL is available only on the Compose network. The application connects as a dedicated database user. Use `docker compose down` to stop the stack and preserve its named volume.

## Sample workflow

For a fresh local demo, run the opt-in seed **instead of provisioning the sample accounts above**. Generate two different random values for `WORKORDER_DEMO_DISPATCH_PASSWORD` and `WORKORDER_DEMO_TECH_PASSWORD`, export them in your shell and run:

```sh
docker compose run --rm --no-deps -e WORKORDER_DEMO_DISPATCH_PASSWORD -e WORKORDER_DEMO_TECH_PASSWORD app php artisan db:seed --class=DemoSeeder
```

The seed creates two fictional staff accounts, a technician profile, a customer, and an assigned open order. Re-running it preserves existing passwords and order state. It is available in the local environment.

1. Send `POST /api/v1/auth/login` as `dispatch@example.test`. Use the returned bearer token with subsequent calls.
2. Use `GET /api/v1/work-orders?status=open` to find the demo order. Dispatchers can use `PUT /api/v1/work-orders/{order}/assignment` with a technician ID and the current order version to assign another open order. Send a null technician ID to unassign it.
3. Sign in as `tech@example.test` and fetch the visible order. Send `PATCH /api/v1/work-orders/{order}/status` with `{"status":"in_progress","version":2}` for the freshly seeded order.
4. Use the returned version in a second status request with `"status":"resolved"`. An outdated version returns `409`. Fetch the current order before retrying.

[OpenAPI](openapi.yaml) defines request bodies, permissions, pagination and error responses. Use `Content-Type: application/json` for requests with bodies. The health endpoint checks Laravel’s HTTP process. Compose checks MySQL with an authenticated query.

## Architecture

- `public/index.php` and `artisan` share `bootstrap/app.php`. `routes/api.php` exposes the versioned API. The bootstrap controls JSON error responses and logs SQL state codes for database failures.
- `app/Auth` owns staff issuance, token lifecycle and access checks. Sanctum stores token hashes. Tokens expire after eight hours and logout revokes the current token. Login rate limits use the database cache.
- `app/Customers` and `app/Technicians` maintain directory records. Archival and deactivation preserve existing references. A technician with open or in-progress assignments cannot be deactivated.
- `app/WorkOrders` scopes reads before pagination. The workflow locks the order, checks its supplied version, and saves the change and its audit event in one transaction. Closed orders are terminal. No-op assignments preserve the version and history.
- `database/migrations` owns schema and foreign keys. Composite indexes support the read filters and deactivation checks. Order history records actor and state identifiers without copying descriptions or contact information.

## Verification and recovery

Build the app image before running tests. The runner creates a separate Compose project and MySQL volume for each invocation and removes both on exit.

```sh
docker compose config --quiet
bash bin/test-api
bash bin/test-api --filter AccessControlTest
WORKORDER_CONTAINER_ENGINE=podman bash bin/test-api
```

For persistent data, back up the database before a schema change. Use `php artisan migrate:status` to determine the last successful migration. Verify rollback and forward migration against a disposable database before touching a persistent volume. The tests recreate schema only in the `workorder_test` database.
