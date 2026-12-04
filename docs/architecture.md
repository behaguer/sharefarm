# Architecture

ShareFarm runs as a Laravel web application backed by MySQL, with a Python
service for exchange ticker and stock-price tooling.

## Containers

```text
Browser
   |
   v
Nginx :80
   |
   v
Laravel PHP-FPM :9000
   |
   v
MySQL :3306
```

The optional Python tooling connects directly to the same MySQL service and
writes stock-price data into `stock_prices`.

## Application

- Laravel 12 handles routes, authentication, stock picks, positions, trades, and
  Inertia responses.
- Vue 3 and Inertia render the browser interface.
- Laravel migrations define the application schema and run when the Laravel
  container starts.
- Nginx serves built frontend assets and forwards PHP requests to PHP-FPM.

## ShareData

`ShareData/` contains:

- Exchange ticker files used by the stock picker.
- `refresh_tickers.py`, which updates the official ASX, NZX, NASDAQ, and NYSE
  lists.
- `main.py`, which initializes and processes stock-price data.
- Python database and fetching modules.

The source directory is mounted read/write into the one-off Python container and
read-only into Laravel:

- Laravel reads ticker files from `/ShareData`.
- Python updates files in its `/app/tickers` mount.

## Startup behavior

The Laravel container waits for MySQL to become healthy, runs pending
migrations, and starts PHP-FPM.

The quick-start script also refreshes exchange ticker lists after the first
successful setup. A local `.ticker-refresh-complete` marker prevents the same
network work on every run.

## Persistence

Docker volumes store:

- MySQL data
- Laravel runtime storage
- Laravel bootstrap cache

Application source remains bind-mounted, so code changes are available without
rebuilding in development. Rebuild the image when PHP or Node dependencies
change.
