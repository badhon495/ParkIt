# Styles and scripts
FROM node:24-alpine AS assets
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources resources
RUN npm run build

FROM serversideup/php:8.5-fpm-nginx
# Render sends visitors to port 10000 unless told otherwise.
ENV NGINX_HTTP_PORT=10000 PHP_OPCACHE_ENABLE=1 PHP_UPLOAD_MAX_FILE_SIZE=5M PHP_POST_MAX_SIZE=64M \
    APP_NAME=ParkIt APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
EXPOSE 10000
COPY --chmod=755 docker-start.sh /etc/entrypoint.d/60-parkit.sh
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /app/public/build public/build
RUN composer dump-autoload --optimize --no-dev
