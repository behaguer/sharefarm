# Docker setup

## Quick start

Run the setup script from the repository root.

```bat
quickstart.bat
```

Linux and macOS:

```bash
bash quickstart.sh
```

Both scripts prompt for the environment:

- **Development** (default): loads `docker-compose.dev.yml` and installs
  Composer development dependencies, including Pest.
- **Production**: loads `docker-compose.prod.yml` and omits Composer development
  dependencies.

For unattended use, pass `dev` or `production`:

```bash
quickstart.bat dev
quickstart.bat production
```

The script:

1. Checks Docker and Docker Compose.
2. Creates `.env.docker` from `.env.docker.example`.
3. Generates the Laravel `APP_KEY` when needed.
4. Builds and starts MySQL, Laravel, and Nginx.
5. Runs Laravel migrations.
6. Refreshes ASX, NZX, NASDAQ, and NYSE ticker lists on the first successful run.

Open http://localhost after setup completes.

## Starting after `docker compose down`

Use the same mode-specific compose pair each time.

Do not run bare `docker compose up` for this repository.

```bash
# Development
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --wait
docker compose exec laravel npm run dev

# Production
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --wait
docker compose exec laravel npm run build
```

If frontend assets fail with 404 under `/build/assets/`, rebuild:

```bash
docker compose exec laravel sh -c "rm -rf public/build && npm run build"
```

## Vue development with hot reload

When developing Vue components, run Vite inside the Laravel container:

```bash
docker compose exec laravel npm run dev
```

Keep that command running in a separate terminal while you edit files in
`app/resources/js/`.

Use `http://localhost` for the app. Port `5173` is for the Vite dev server and
HMR assets only.

## Environment

Local Docker configuration is stored in `.env.docker`. The default values use
MySQL on port 3306 with:

- Database: `sharefarm`
- Username: `sharefarm`
- Password: `sharefarmpass`

After changing Docker environment values, rebuild or recreate the affected
services:

```bash
docker compose up -d --build --wait
```

## Services

| Service | Purpose | Host access |
| --- | --- | --- |
| `nginx` | Web server and FastCGI proxy | http://localhost |
| `laravel` | PHP-FPM application | Internal port 9000 |
| `mysql` | Application database | `localhost:3306` (Development only) |
| `python-stock` | One-off stock and ticker tooling | Profile only |

The Python image is not kept running. It is used with one-off `docker compose
run` commands so it does not remain idle after setup.

## First-run ticker refresh

The quick-start script records a successful refresh in
`.ticker-refresh-complete`. This file is local-only and ignored by Git. Delete it
to make the next quick start refresh again:

```bash
del .ticker-refresh-complete
```

Or refresh immediately:

```bash
docker compose --profile python run --rm python-stock python refresh_tickers.py
```

The refresh updates the ASX, NZX, NASDAQ, and NYSE files in
`ShareData/tickers/`. Files are replaced only after all remote sources return
valid lists.

## Manual setup

```bash
cp .env.docker.example .env.docker
docker compose build
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --wait
docker compose --profile python run --rm python-stock python refresh_tickers.py
```

## Fetch stock prices

Fetch 90 days of historical prices for every active stock pick and existing
position:

```bash
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec laravel \
  php artisan stocks:fetch-prices --days=90
```

Fetch one ticker directly:

```bash
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec laravel \
  php artisan stocks:fetch-prices --days=90 --ticker=AAPL
```

In production, replace `docker-compose.dev.yml` with
`docker-compose.prod.yml`.

## Data and reset

MySQL data persists in the `mysql_data` Docker volume. Normal restarts preserve
it:

```bash
docker compose down
docker compose up -d --wait
```

To reset all local Docker-managed data:

```bash
docker compose down -v
```

Warning: removing volumes deletes the local database. Back up anything needed
before running this command.
