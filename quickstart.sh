#!/bin/bash
# Quick start script for ShareFarm Docker setup
# Usage: bash quickstart.sh

set -e

# Colors
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

echo -e "${BLUE}╔════════════════════════════════════════════╗${NC}"
echo -e "${BLUE}║   ShareFarm Docker Quick Start Setup       ║${NC}"
echo -e "${BLUE}╚════════════════════════════════════════════╝${NC}"
echo ""

# Check if Docker is installed
if ! command -v docker &> /dev/null; then
    echo -e "${RED}✗ Docker is not installed${NC}"
    echo "Please install Docker Desktop from https://www.docker.com/products/docker-desktop"
    exit 1
fi

echo -e "${GREEN}✓ Docker is installed${NC}"

# Check if Docker daemon is running
if ! docker info &> /dev/null; then
    echo -e "${RED}✗ Docker daemon is not running${NC}"
    echo "Please start Docker Desktop"
    exit 1
fi

echo -e "${GREEN}✓ Docker daemon is running${NC}"

# Check if Docker Compose is installed
if ! docker compose version &> /dev/null; then
    echo -e "${RED}✗ Docker Compose is not installed${NC}"
    echo "Please install Docker Compose"
    exit 1
fi

echo -e "${GREEN}✓ Docker Compose is installed${NC}"
echo ""

# Create .env.docker if it doesn't exist
if [ ! -f .env.docker ]; then
    echo -e "${YELLOW}Creating .env.docker configuration...${NC}"
    cp .env.docker.example .env.docker
    echo -e "${GREEN}✓ Created .env.docker${NC}"
else
    echo -e "${GREEN}✓ .env.docker already exists${NC}"
fi

if grep -q '^APP_KEY=base64:SHOULD_BE_GENERATED$' .env.docker; then
    echo -e "${YELLOW}Generating Laravel application key...${NC}"
    app_key="base64:$(openssl rand -base64 32)"
    sed -i "s|^APP_KEY=base64:SHOULD_BE_GENERATED$|APP_KEY=${app_key}|" .env.docker
fi

echo ""
echo -e "${BLUE}Building and starting ShareFarm services...${NC}"
echo ""

# Build images
echo "1. Building Docker images..."
docker compose build --progress plain

echo ""
echo "2. Starting services..."
docker compose up -d --wait --wait-timeout 120

if [ ! -f .ticker-refresh-complete ]; then
    echo ""
    echo "3. Refreshing exchange ticker lists..."
    docker compose --profile python build python-stock
    docker compose --profile python run --rm python-stock python refresh_tickers.py
    echo "Ticker lists refreshed" > .ticker-refresh-complete
fi

echo ""
echo -e "${GREEN}╔════════════════════════════════════════════╗${NC}"
echo -e "${GREEN}║   ✓ Setup Complete!                       ║${NC}"
echo -e "${GREEN}╚════════════════════════════════════════════╝${NC}"
echo ""

# Check if services are healthy
echo ""
echo -e "${BLUE}Service Status:${NC}"
docker compose ps

echo ""
echo -e "${GREEN}Quick Links:${NC}"
echo "  Web Application: ${GREEN}http://localhost${NC}"
echo "  MySQL: localhost:3306"
echo "    Username: sharefarm"
echo "    Password: sharefarmpass"
echo ""

echo -e "${BLUE}Useful Commands:${NC}"
echo "  View logs:              docker compose logs -f"
echo "  Run migrations:         docker compose exec laravel php artisan migrate"
echo "  Refresh ticker lists:   docker compose --profile python run --rm python-stock python refresh_tickers.py"
echo "  Open shell:             docker compose exec laravel bash"
echo "  Stop services:          docker compose down"
echo ""

echo -e "${YELLOW}Next Steps:${NC}"
echo "1. Visit http://localhost in your browser"
echo "2. Run migrations if needed: docker compose exec laravel php artisan migrate"
echo "3. Check docs/docker-setup.md for more information"
echo ""

# Provide information about Python service
echo -e "${YELLOW}Python Stock Data Service:${NC}"
echo "To enable the Python stock data service, run:"
echo "  docker compose --profile python up -d"
echo ""

echo -e "${GREEN}Happy coding with ShareFarm! 🚀${NC}"
