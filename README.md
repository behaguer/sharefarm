# ShareFarm

ShareFarm combines a Laravel 12, Vue 3, and Inertia application with a Python
service for stock ticker and market data.

## Prerequisites

- Docker Desktop
- Ports 80 and 3306 available

## Start the application

Run from the repository root:

```bat
quickstart.bat
```

On Linux or macOS:

```bash
bash quickstart.sh
```

The startup script prompts for Development or Production mode. Development is
the default and includes Pest and Laravel test tooling. For unattended setup:

```bash
quickstart.bat dev
quickstart.bat production
```

Use the same `dev` or `production` argument with `quickstart.sh`.

Compose files:

- `docker-compose.yml`: shared services
- `docker-compose.dev.yml`: development-only ports, mounts, and debug settings
- `docker-compose.prod.yml`: production-only runtime settings

The setup script creates `.env.docker`, builds the images, runs migrations,
starts the services, and refreshes exchange ticker lists on the first successful
run.

Open:

- Application: http://localhost
- Health check: http://localhost/health
- MySQL: `localhost:3306`

Default development database credentials:

- Database: `sharefarm`
- Username: `sharefarm`
- Password: `sharefarmpass`

## Daily commands

```bash
# Service status
docker compose ps

# Logs
docker compose logs -f

# Run migrations
docker compose exec laravel php artisan migrate

# Run Laravel tests (Development mode)
docker compose exec laravel php artisan test

# Stop services
docker compose down
```

## Important: starting after `docker compose down`

Do not use bare `docker compose up` in this repository. The project uses
mode-specific compose files.

Use one of these:

```bash
# Development
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --wait
docker compose exec laravel npm run dev

# Production
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --wait
docker compose exec laravel npm run build
```

If you see hashed asset 404 errors (`/build/assets/*.js`), rebuild assets:

```bash
docker compose exec laravel sh -c "rm -rf public/build && npm run build"
```

## Vue hot-reload workflow (Development)

Use this loop when editing files under `app/resources/js/`:

```bash
# Start containers in Development mode
quickstart.bat dev

# In a second terminal, start Vite and keep it running
docker compose exec laravel npm run dev
```

Open `http://localhost` for the application. Do not browse directly to
`http://localhost:5173`; that is the Vite dev server endpoint used by Laravel
for hot assets.

## Refresh ticker lists

The first quick start refreshes ASX, NZX, NASDAQ, and NYSE ticker lists. To
refresh them manually:

```bash
docker compose --profile python run --rm python-stock python refresh_tickers.py
```

## Project layout

- `app/`: Laravel application and Vue frontend
- `ShareData/`: Python stock data and ticker tooling
- `docker/`: Nginx and container support files
- `docs/`: Setup, command, architecture, and verification guides

## Documentation

- [Docker setup](docs/docker-setup.md)
- [Docker command reference](docs/docker-reference.md)
- [Verification and troubleshooting](docs/verification.md)
- [Architecture overview](docs/architecture.md)
- [ShareData commands](ShareData/README.md)

## Manual setup

If you do not want to use the quick-start script:

```bash
cp .env.docker.example .env.docker
docker compose build
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --wait
```

Do not commit `.env.docker`; it contains local configuration and the generated
Laravel application key.
