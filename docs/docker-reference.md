# Docker command reference

Run commands from the repository root.

## Services

```bash
# Build and start
docker compose up -d --build --wait

# Status
docker compose ps

# Follow all logs
docker compose logs -f

# Follow one service
docker compose logs -f laravel

# Restart
docker compose restart

# Stop without deleting volumes
docker compose down
```

### Start by mode (recommended)

```bash
# Development
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --wait

# Production
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --wait
```

Avoid bare `docker compose up` in this repository.

## Laravel

```bash
# Run migrations
docker compose exec laravel php artisan migrate

# Check application details
docker compose exec laravel php artisan about

# Run tests (available when started in Development mode)
docker compose exec laravel php artisan test

# Open an interactive shell
docker compose exec laravel bash

# Build frontend assets
docker compose exec laravel npm run build

# Start Vite dev server for Vue hot reload (Development mode)
docker compose exec laravel npm run dev
```

## Database

```bash
# Open MySQL as the application user
docker compose exec mysql mysql -u sharefarm -psharefarmpass sharefarm

# Back up the database
docker compose exec mysql mysqldump -u sharefarm -psharefarmpass sharefarm > backup.sql

# Restore the database
docker compose exec -T mysql mysql -u sharefarm -psharefarmpass sharefarm < backup.sql
```

## Tickers and stock data

```bash
# Refresh ASX, NZX, NASDAQ, and NYSE ticker lists
docker compose --profile python run --rm python-stock python refresh_tickers.py

# Initialize the stock-data table
docker compose --profile python run --rm python-stock python main.py setup

# Process an exchange
docker compose --profile python run --rm python-stock python main.py process exchange asx

# Process one ticker
docker compose --profile python run --rm python-stock python main.py process ticker CSL.AX --period 1y

# Show database summary
docker compose --profile python run --rm python-stock python main.py summary
```

## Rebuild

```bash
# Rebuild after Dockerfile or dependency changes
docker compose build --no-cache
docker compose up -d -V --wait
```

## Full local reset

```bash
docker compose down -v
quickstart.bat
```

On Linux or macOS, use `bash quickstart.sh`.
