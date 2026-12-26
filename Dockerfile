# Une seule image pour le web, le traitement des tâches et le planificateur.
FROM dunglas/frankenphp:1-php8.4 AS base
RUN install-php-extensions pdo_pgsql pgsql gd zip intl bcmath pcntl opcache
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/app/php.ini "$PHP_INI_DIR/conf.d/zz-techcare.ini"
WORKDIR /app

FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22 /usr/local /usr/local/node
ENV PATH="/usr/local/node/bin:$PATH"
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
# La construction de l'interface appelle artisan : une clé jetable suffit.
RUN composer dump-autoload --optimize --no-dev \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= npm run build \
    && rm -rf node_modules

FROM base AS app
COPY --from=build /app /app
RUN chown -R www-data:www-data storage bootstrap/cache /data /config \
    && chmod +x docker/app/entrypoint.sh
USER www-data
EXPOSE 8080
ENV SERVER_NAME=":8080"
ENTRYPOINT ["/app/docker/app/entrypoint.sh"]
CMD ["frankenphp", "php-server", "--listen", ":8080", "--root", "/app/public"]
