# Verification and troubleshooting

## Verify the installation

```bash
docker compose ps
```

MySQL and Laravel should report `healthy`. Nginx should be running and publish
port 80.

Test the HTTP endpoints:

```bash
curl http://localhost/health
curl -I http://localhost
```

The health endpoint returns `healthy`; the application returns an HTTP response.

## Check migrations

```bash
docker compose exec laravel php artisan migrate:status
```

All project migrations should have a `Ran` status.

## Check ticker files

```bash
docker compose exec laravel ls -l /ShareData/tickers
```

The directory should contain ASX, NZX, NASDAQ, NYSE, and crypto ticker files.
Refresh the exchange lists with:

```bash
docker compose --profile python run --rm python-stock python refresh_tickers.py
```

## Common failures

### A container exits during startup

Inspect the service logs:

```bash
docker compose ps -a
docker compose logs --tail=100
```

The quick-start scripts stop and show logs when build or startup fails.

### Port 80 or 3306 is already in use

Stop the process using the port or change the host port in
`docker-compose.yml`, then recreate the services.

### The site returns 502 Bad Gateway

Confirm Laravel is healthy:

```bash
docker compose ps laravel
docker compose logs --tail=100 laravel
```

Restart it if needed:

```bash
docker compose restart laravel
```

### Database changes are not applied

```bash
docker compose exec laravel php artisan migrate --force
```

### Rebuild dependencies

```bash
docker compose build --no-cache
docker compose up -d --wait
```

### Reset local state

This deletes local MySQL data and cached Laravel files:

```bash
docker compose down -v
quickstart.bat
```

On Linux or macOS, run `bash quickstart.sh`.
