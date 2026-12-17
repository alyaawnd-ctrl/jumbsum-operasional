FROM php:8.4-cli

# Install sistem, ekstensi PHP untuk Laravel + MySQL, dan Node.js untuk build CSS/JS
RUN apt-get update && apt-get install -y \
    git curl libpng-dev libonig-dev libxml2-dev zip unzip nodejs npm \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www
COPY . .

# Install dependency Laravel
RUN composer install --no-interaction --optimize-autoloader --no-dev

# Build aset CSS/JS (Vite / Tailwind) agar UI tampil normal
RUN if [ -f package.json ]; then npm install && npm run build; fi

# Beri izin folder storage & cache
RUN chmod -R 775 storage bootstrap/cache

# Buat file SQLite & jalankan migrasi + seeder otomatis
RUN touch database/database.sqlite \
    && php artisan migrate --force --seed || true
    
# Buat file SQLite & jalankan migrasi + seeder otomatis
RUN touch database/database.sqlite \
    && php artisan migrate --force --seed || true
    
# Jalankan Laravel
CMD php artisan serve --host=0.0.0.0 --port=${PORT:-8080}
