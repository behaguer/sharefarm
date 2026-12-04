# Multi-stage build for ShareFarm Laravel Application
FROM php:8.3-fpm AS php-base

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    sqlite3 \
    libsqlite3-dev \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo pdo_sqlite pdo_mysql mbstring exif pcntl bcmath gd

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /app

# Copy application files
COPY app/ .

# Install PHP dependencies. Development images include Pest and other test tools.
ARG INSTALL_DEV=1
RUN if [ "$INSTALL_DEV" = "1" ]; then \
        composer install --no-interaction --prefer-dist; \
    else \
        composer install --no-interaction --no-dev --prefer-dist; \
    fi

# Install Node dependencies
RUN curl -fsSL https://deb.nodesource.com/setup_lts.x | bash - && \
    apt-get install -y nodejs && \
    npm install

# Build frontend assets
RUN npm run build

# Ensure production image never points to a running Vite dev server
RUN rm -f public/hot

# Set permissions
RUN chown -R www-data:www-data /app/storage /app/bootstrap/cache

# Expose port
EXPOSE 9000

# Health check
HEALTHCHECK --interval=30s --timeout=10s --start-period=5s --retries=3 \
    CMD php -r "exit(file_exists('/app/bootstrap/cache/services.php') ? 0 : 1);"

ENTRYPOINT ["sh", "-c", "rm -f public/hot bootstrap/cache/packages.php bootstrap/cache/services.php && php artisan package:discover --ansi && php artisan migrate --force && exec php-fpm"]
