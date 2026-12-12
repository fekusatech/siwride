FROM php:8.4-cli

# Install system dependencies
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    libxml2-dev \
    zip \
    unzip \
    curl \
    gnupg \
    git \
    && curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && rm -rf /var/lib/apt/lists/*

# Configure and install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql gd zip xml

# Allow three partner documents of up to 5 MB in one multipart request.
RUN printf 'upload_max_filesize=5M\npost_max_size=20M\n' > "$PHP_INI_DIR/conf.d/uploads.ini"

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Set permissions for Laravel
RUN chown -R www-data:www-data /var/www/html

# Expose ports for Laravel (8000) and Vite (5173)
EXPOSE 8000 5173

# Default user
USER root

# CMD will be overridden by docker-compose, but we can provide a default
CMD ["composer", "run", "dev"]
