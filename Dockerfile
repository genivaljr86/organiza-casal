# --- ESTÁGIO 1: Compila o Frontend (Vite/Tailwind/JS) ---
FROM node:22-alpine AS frontend
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY resources ./resources
COPY public ./public
COPY vite.config.* ./
RUN npm run build

# --- ESTÁGIO 2: Instala dependências PHP de Produção ---
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

# --- ESTÁGIO 3: Imagem Final de Produção (Nginx + PHP-FPM 8.4) ---
FROM serversideup/php:8.4-fpm-nginx

USER root
RUN install-php-extensions pdo_pgsql pgsql gd intl bcmath zip opcache

WORKDIR /var/www/html

# Copia o código da aplicação e os artefatos já compilados
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=frontend --chown=www-data:www-data /app/public/build ./public/build

# Garante diretórios de cache e storage limpos com dono correto
RUN mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

USER www-data