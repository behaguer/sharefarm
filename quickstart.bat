@echo off
REM Quick start script for ShareFarm Docker setup on Windows
REM Usage: quickstart.bat

setlocal enabledelayedexpansion

REM Colors (using ANSI escape codes)
cls

echo.
echo ===================================================
echo   ShareFarm Docker Quick Start Setup
echo ===================================================
echo.

REM Check if Docker is installed
docker --version >nul 2>&1
if errorlevel 1 (
    echo [ERROR] Docker is not installed
    echo Please install Docker Desktop from https://www.docker.com/products/docker-desktop
    exit /b 1
)

echo [OK] Docker is installed

REM Check if Docker daemon is running
docker info >nul 2>&1
if errorlevel 1 (
    echo [ERROR] Docker daemon is not running
    echo Please start Docker Desktop
    exit /b 1
)

echo [OK] Docker daemon is running

REM Check if Docker Compose is installed
docker compose version >nul 2>&1
if errorlevel 1 (
    echo [ERROR] Docker Compose is not installed
    echo Please install Docker Compose
    exit /b 1
)

echo [OK] Docker Compose is installed
echo.

REM Create .env.docker if it doesn't exist
if not exist .env.docker (
    echo Creating .env.docker configuration...
    copy .env.docker.example .env.docker
    echo [OK] Created .env.docker
) else (
    echo [OK] .env.docker already exists
)

findstr /C:"APP_KEY=base64:SHOULD_BE_GENERATED" .env.docker >nul
if not errorlevel 1 (
    echo Generating Laravel application key...
    powershell -NoProfile -ExecutionPolicy Bypass -File docker\generate-app-key.ps1
    if errorlevel 1 (
        echo [ERROR] Failed to generate Laravel application key
        exit /b 1
    )
)

echo.
echo Building and starting ShareFarm services...
echo.

REM Build images
echo 1. Building Docker images...
docker compose build
if errorlevel 1 (
    echo [ERROR] Docker image build failed. No services were started.
    exit /b 1
)

echo.
echo 2. Starting services...
docker compose up -d --wait --wait-timeout 120
if errorlevel 1 (
    echo [ERROR] Docker services failed to start.
    docker compose logs --tail=100
    exit /b 1
)

if not exist .ticker-refresh-complete (
    echo.
    echo 3. Refreshing exchange ticker lists...
    docker compose --profile python build python-stock
    if errorlevel 1 (
        echo [ERROR] Failed to build the ticker refresh service.
        exit /b 1
    )
    docker compose --profile python run --rm python-stock python refresh_tickers.py
    if errorlevel 1 (
        echo [ERROR] Ticker refresh failed. The ticker files were left unchanged.
        exit /b 1
    )
    echo Ticker lists refreshed> .ticker-refresh-complete
)

echo.
echo ===================================================
echo   Setup Complete!
echo ===================================================
echo.

echo.
echo Service Status:
docker compose ps

echo.
echo [INFO] Quick Links:
echo   Web Application: http://localhost
echo   MySQL: localhost:3306
echo     Username: sharefarm
echo     Password: sharefarmpass
echo.

echo [INFO] Useful Commands:
echo   View logs:              docker compose logs -f
echo   Run migrations:         docker compose exec laravel php artisan migrate
echo   Refresh ticker lists:   docker compose --profile python run --rm python-stock python refresh_tickers.py
echo   Open shell:             docker compose exec laravel bash
echo   Stop services:          docker compose down
echo.

echo [INFO] Next Steps:
echo   1. Visit http://localhost in your browser
echo   2. Run migrations if needed: docker compose exec laravel php artisan migrate
echo   3. Check docs\docker-setup.md for more information
echo.

echo [INFO] Python Stock Data Service:
echo   To enable the Python stock data service, run:
echo     docker compose --profile python up -d
echo.

echo Happy coding with ShareFarm!
echo.

exit /b 0
