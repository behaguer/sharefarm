@echo off
REM Docker Commands for ShareFarm on Windows
REM Usage: docker-commands.bat <command> [args]

setlocal enabledelayedexpansion

set COMPOSE=docker-compose
set DOCKER_EXEC_LARAVEL=%COMPOSE% exec -T laravel
set DOCKER_EXEC_MYSQL=%COMPOSE% exec -T mysql
set DOCKER_EXEC_PYTHON=%COMPOSE% exec -T python-stock

if "%1"=="" (
    goto :print_help
)

if "%1"=="up" (
    echo Starting ShareFarm services...
    %COMPOSE% up -d
    echo Services started!
    echo Access at: http://localhost
    exit /b 0
)

if "%1"=="down" (
    echo Stopping ShareFarm services...
    %COMPOSE% down
    echo Services stopped!
    exit /b 0
)

if "%1"=="build" (
    echo Building Docker images...
    %COMPOSE% build
    echo Build complete!
    exit /b 0
)

if "%1"=="logs" (
    if "%2"=="" (
        %COMPOSE% logs -f
    ) else (
        %COMPOSE% logs -f %2
    )
    exit /b 0
)

if "%1"=="ps" (
    %COMPOSE% ps
    exit /b 0
)

if "%1"=="artisan" (
    setlocal disabledelayedexpansion
    set "args=%*"
    set "args=!args:*artisan =!"
    %DOCKER_EXEC_LARAVEL% php artisan !args!
    exit /b 0
)

if "%1"=="migrate" (
    echo Running migrations...
    %DOCKER_EXEC_LARAVEL% php artisan migrate
    exit /b 0
)

if "%1"=="migrate-rollback" (
    echo Rolling back migrations...
    %DOCKER_EXEC_LARAVEL% php artisan migrate:rollback
    exit /b 0
)

if "%1"=="migrate-fresh" (
    echo Refreshing database...
    %DOCKER_EXEC_LARAVEL% php artisan migrate:fresh
    exit /b 0
)

if "%1"=="tinker" (
    %DOCKER_EXEC_LARAVEL% php artisan tinker
    exit /b 0
)

if "%1"=="test" (
    echo Running tests...
    %DOCKER_EXEC_LARAVEL% php artisan test
    exit /b 0
)

if "%1"=="npm" (
    setlocal disabledelayedexpansion
    set "args=%*"
    set "args=!args:*npm =!"
    %DOCKER_EXEC_LARAVEL% npm !args!
    exit /b 0
)

if "%1"=="mysql" (
    %DOCKER_EXEC_MYSQL% mysql -u sharefarm -psharefarmpass sharefarm
    exit /b 0
)

if "%1"=="db-dump" (
    if "%2"=="" (
        echo Error: Filename required
        echo Usage: docker-commands.bat db-dump ^<filename^>
        exit /b 1
    )
    echo Dumping database to %2...
    %DOCKER_EXEC_MYSQL% mysqldump -u sharefarm -psharefarmpass sharefarm > %2
    echo Database dumped!
    exit /b 0
)

if "%1"=="db-restore" (
    if "%2"=="" (
        echo Error: Filename required
        echo Usage: docker-commands.bat db-restore ^<filename^>
        exit /b 1
    )
    echo Restoring database from %2...
    %DOCKER_EXEC_MYSQL% mysql -u sharefarm -psharefarmpass sharefarm < %2
    echo Database restored!
    exit /b 0
)

if "%1"=="python" (
    setlocal disabledelayedexpansion
    set "args=%*"
    set "args=!args:*python =!"
    %DOCKER_EXEC_PYTHON% python !args!
    exit /b 0
)

if "%1"=="python-setup" (
    echo Setting up Python stock database...
    %DOCKER_EXEC_PYTHON% python main.py setup
    exit /b 0
)

if "%1"=="stock-asx" (
    echo Processing ASX ticker data...
    %DOCKER_EXEC_PYTHON% python main.py process exchange asx
    exit /b 0
)

if "%1"=="stock-nzx" (
    echo Processing NZX ticker data...
    %DOCKER_EXEC_PYTHON% python main.py process exchange nzx
    exit /b 0
)

if "%1"=="shell-laravel" (
    echo Entering Laravel container shell...
    %DOCKER_EXEC_LARAVEL% bash
    exit /b 0
)

if "%1"=="shell-mysql" (
    echo Entering MySQL container shell...
    %COMPOSE% exec -T mysql bash
    exit /b 0
)

if "%1"=="build-assets" (
    echo Building frontend assets...
    %DOCKER_EXEC_LARAVEL% npm run build
    echo Assets built!
    exit /b 0
)

:print_help
echo ShareFarm Docker Commands
echo.
echo Usage: docker-commands.bat ^<command^> [args]
echo.
echo Available commands:
echo   up                    Start all services
echo   down                  Stop all services
echo   build                 Build Docker images
echo   logs [service]        View logs (optional service filter)
echo   ps                    List running containers
echo.
echo Laravel Commands:
echo   artisan ^<cmd^>        Run Laravel artisan command
echo   migrate              Run database migrations
echo   migrate-rollback     Rollback last migration
echo   migrate-fresh        Reset and re-run migrations
echo   tinker               Enter Laravel tinker shell
echo   test                 Run test suite
echo   npm ^<cmd^>            Run npm command
echo.
echo Database Commands:
echo   mysql                Connect to MySQL CLI
echo   db-dump ^<file^>       Dump database to file
echo   db-restore ^<file^>    Restore database from file
echo.
echo Python Commands:
echo   python ^<cmd^>         Run Python command
echo   python-setup         Setup Python stock database
echo   stock-asx            Process ASX ticker data
echo   stock-nzx            Process NZX ticker data
echo.
echo Development:
echo   shell-laravel        Open bash in Laravel container
echo   shell-mysql          Open bash in MySQL container
echo   build-assets         Rebuild frontend assets
echo.
exit /b 1
