<p align="center">
  <img src="app/resources/img/share-farm-circle-icon-light.svg" alt="ShareFarm logo" width="140" />
</p>

<h1 align="center">ShareFarm</h1>

<p align="center">
  A full-stack stock analysis platform combining a modern Laravel + Vue product experience
  with a Python market-data pipeline, packaged for local development and production-style
  deployment with Docker.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/Vue-3-42B883?logo=vue.js&logoColor=white" alt="Vue 3" />
  <img src="https://img.shields.io/badge/Inertia.js-SPA-9553E9" alt="Inertia.js" />
  <img src="https://img.shields.io/badge/TypeScript-Ready-3178C6?logo=typescript&logoColor=white" alt="TypeScript" />
  <img src="https://img.shields.io/badge/Python-Data%20Pipeline-3776AB?logo=python&logoColor=white" alt="Python pipeline" />
  <img src="https://img.shields.io/badge/MySQL-Database-4479A1?logo=mysql&logoColor=white" alt="MySQL" />
  <img src="https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white" alt="Docker Compose" />
</p>

## Why this project

ShareFarm demonstrates end-to-end software engineering across product, data, and operations:

- **Product app**: Laravel 12 backend with Vue 3 + Inertia.js frontend for an SPA-style user experience.
- **Data system**: Python services for ingesting and processing exchange ticker and stock data.
- **DevOps foundation**: Multi-environment Docker Compose setup for repeatable local development and public-ready deployment workflows.

## Tech stack

### Application layer
- Laravel 12 (PHP), Fortify authentication, queue/jobs support
- Vue 3, Inertia.js, TypeScript, Tailwind CSS

### Data layer
- Python CLI modules for ticker refresh and stock processing
- MySQL-backed persistence for both app and market data workflows

### Platform & tooling
- Docker + Docker Compose (development and production profiles)
- Pest/Laravel test tooling
- Vite build pipeline for frontend assets

## Quick start (Docker)

### Prerequisites
- Docker Desktop
- Ports `80` and `3306` available

From the repository root:

**Windows**
```bat
quickstart.bat
```

**Linux/macOS**
```bash
bash quickstart.sh
```

The script prompts for **Development** or **Production** mode.

For unattended setup:

```bash
quickstart.bat dev
quickstart.bat production
```

Use the same `dev` or `production` argument with `quickstart.sh`.

### What quick start does

- Creates `.env.docker`
- Builds Docker images
- Runs Laravel migrations
- Starts services
- Refreshes ASX, NZX, NASDAQ, and NYSE ticker lists on first successful run

Open:

- Application: http://localhost
- Health check: http://localhost/health
- MySQL: `localhost:3306`

Default development database credentials:

- Database: `sharefarm`
- Username: `sharefarm`
- Password: `sharefarmpass`

## Compose files

- `docker-compose.yml`: shared services
- `docker-compose.dev.yml`: development-only ports, mounts, and debug settings
- `docker-compose.prod.yml`: production-only runtime settings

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

## Important restart note

Do not use bare `docker compose up` in this repository. Always start with the correct mode-specific files:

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

## Frontend hot reload (development)

```bash
# Start containers in development mode
quickstart.bat dev

# In a second terminal, run Vite
docker compose exec laravel npm run dev
```

Use `http://localhost` for the app. Do not browse directly to `http://localhost:5173`; that endpoint is for Laravel asset serving.

## Refresh ticker lists manually

```bash
docker compose --profile python run --rm python-stock python refresh_tickers.py
```

## Repository structure

- `app/`: Laravel application and Vue frontend
- `ShareData/`: Python stock data processing tools
- `docker/`: container/runtime support files (Nginx, setup scripts)
- `docs/`: setup, command reference, architecture, and verification guides

## Documentation

- [Docker setup](docs/docker-setup.md)
- [Docker command reference](docs/docker-reference.md)
- [Verification and troubleshooting](docs/verification.md)
- [Architecture overview](docs/architecture.md)
- [ShareData commands](ShareData/README.md)

## Manual setup (alternative)

```bash
cp .env.docker.example .env.docker
docker compose build
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --wait
```

Do not commit `.env.docker`; it contains local configuration and generated app secrets.
