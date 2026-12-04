#!/bin/bash
# Makefile-like commands for ShareFarm Docker operations
# Usage: Run as 'bash docker-commands.sh <command>'

set -e

COMPOSE="docker-compose"
DOCKER_EXEC_LARAVEL="$COMPOSE exec -T laravel"
DOCKER_EXEC_MYSQL="$COMPOSE exec -T mysql"
DOCKER_EXEC_PYTHON="$COMPOSE exec -T python-stock"

# Colors for output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
RED='\033[0;31m'
NC='\033[0m' # No Color

print_help() {
    echo -e "${BLUE}ShareFarm Docker Commands${NC}"
    echo ""
    echo "Usage: bash docker-commands.sh <command> [args]"
    echo ""
    echo "Available commands:"
    echo "  up                    Start all services"
    echo "  down                  Stop all services"
    echo "  build                 Build Docker images"
    echo "  logs [service]        View logs (optional service filter)"
    echo "  ps                    List running containers"
    echo ""
    echo "Laravel Commands:"
    echo "  artisan <cmd>        Run Laravel artisan command"
    echo "  migrate              Run database migrations"
    echo "  migrate-rollback     Rollback last migration"
    echo "  migrate-fresh        Reset and re-run migrations"
    echo "  tinker               Enter Laravel tinker shell"
    echo "  test                 Run test suite"
    echo "  npm <cmd>            Run npm command"
    echo ""
    echo "Database Commands:"
    echo "  mysql                Connect to MySQL CLI"
    echo "  db-dump <file>       Dump database to file"
    echo "  db-restore <file>    Restore database from file"
    echo ""
    echo "Python Commands:"
    echo "  python <cmd>         Run Python command"
    echo "  python-setup         Setup Python stock database"
    echo "  stock-asx            Process ASX ticker data"
    echo "  stock-nzx            Process NZX ticker data"
    echo ""
    echo "Development:"
    echo "  shell-laravel        Open bash in Laravel container"
    echo "  shell-mysql          Open bash in MySQL container"
    echo "  build-assets         Rebuild frontend assets"
    echo ""
}

case "$1" in
    up)
        echo -e "${GREEN}Starting ShareFarm services...${NC}"
        $COMPOSE up -d
        echo -e "${GREEN}✓ Services started!${NC}"
        echo "Access at: http://localhost"
        ;;
    down)
        echo -e "${GREEN}Stopping ShareFarm services...${NC}"
        $COMPOSE down
        echo -e "${GREEN}✓ Services stopped!${NC}"
        ;;
    build)
        echo -e "${GREEN}Building Docker images...${NC}"
        $COMPOSE build
        echo -e "${GREEN}✓ Build complete!${NC}"
        ;;
    logs)
        $COMPOSE logs -f ${2:-}
        ;;
    ps)
        $COMPOSE ps
        ;;
    artisan)
        shift
        $DOCKER_EXEC_LARAVEL php artisan "$@"
        ;;
    migrate)
        echo -e "${GREEN}Running migrations...${NC}"
        $DOCKER_EXEC_LARAVEL php artisan migrate
        ;;
    migrate-rollback)
        echo -e "${BLUE}Rolling back migrations...${NC}"
        $DOCKER_EXEC_LARAVEL php artisan migrate:rollback
        ;;
    migrate-fresh)
        echo -e "${BLUE}Refreshing database...${NC}"
        $DOCKER_EXEC_LARAVEL php artisan migrate:fresh
        ;;
    tinker)
        $DOCKER_EXEC_LARAVEL php artisan tinker
        ;;
    test)
        echo -e "${GREEN}Running tests...${NC}"
        $DOCKER_EXEC_LARAVEL php artisan test
        ;;
    npm)
        shift
        $DOCKER_EXEC_LARAVEL npm "$@"
        ;;
    mysql)
        $DOCKER_EXEC_MYSQL mysql -u sharefarm -psharefarmpass sharefarm
        ;;
    db-dump)
        if [ -z "$2" ]; then
            echo -e "${RED}Error: Filename required${NC}"
            echo "Usage: bash docker-commands.sh db-dump <filename>"
            exit 1
        fi
        echo -e "${GREEN}Dumping database to $2...${NC}"
        $DOCKER_EXEC_MYSQL mysqldump -u sharefarm -psharefarmpass sharefarm > "$2"
        echo -e "${GREEN}✓ Database dumped!${NC}"
        ;;
    db-restore)
        if [ -z "$2" ]; then
            echo -e "${RED}Error: Filename required${NC}"
            echo "Usage: bash docker-commands.sh db-restore <filename>"
            exit 1
        fi
        echo -e "${BLUE}Restoring database from $2...${NC}"
        $DOCKER_EXEC_MYSQL mysql -u sharefarm -psharefarmpass sharefarm < "$2"
        echo -e "${GREEN}✓ Database restored!${NC}"
        ;;
    python)
        shift
        $DOCKER_EXEC_PYTHON python "$@"
        ;;
    python-setup)
        echo -e "${GREEN}Setting up Python stock database...${NC}"
        $DOCKER_EXEC_PYTHON python main.py setup
        ;;
    stock-asx)
        echo -e "${GREEN}Processing ASX ticker data...${NC}"
        $DOCKER_EXEC_PYTHON python main.py process exchange asx
        ;;
    stock-nzx)
        echo -e "${GREEN}Processing NZX ticker data...${NC}"
        $DOCKER_EXEC_PYTHON python main.py process exchange nzx
        ;;
    shell-laravel)
        echo -e "${BLUE}Entering Laravel container shell...${NC}"
        $DOCKER_EXEC_LARAVEL bash
        ;;
    shell-mysql)
        echo -e "${BLUE}Entering MySQL container shell...${NC}"
        $COMPOSE exec -T mysql bash
        ;;
    build-assets)
        echo -e "${GREEN}Building frontend assets...${NC}"
        $DOCKER_EXEC_LARAVEL npm run build
        echo -e "${GREEN}✓ Assets built!${NC}"
        ;;
    *)
        print_help
        exit 1
        ;;
esac
