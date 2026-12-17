FROM php:8.3-cli

# Install sistem & ekstensi PHP yang dibutuhkan Laravel + MySQL
RUN apt-get update && apt-get install -y \
    git curl libpng-dev libonig-dev libxml2-dev zip unzip \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www
COPY . .

# Install dependency Laravel
RUN composer install --no-interaction --optimize-autoloader --no-dev

# Beri izin folder storage & cache
RUN chmod -R 775 storage bootstrap/cache

# Jalankan Laravel (Render otomatis pakai variabel $PORT)
CMD php artisan serve --host=0.0.0.0 --port=${PORT:-8080}
