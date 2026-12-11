# Development runtime. Pin image contents so all three developers use the same base.
FROM composer:2.11.3@sha256:faffbcaa22e8687143d4d26d474105f78a9ab13cd2835e3292b52d2768d75e50 AS composer

FROM php:8.2.36-cli-bookworm@sha256:97edc14a3ba82f8c310f0f7cc48f877e519f628c3e743cc65ef7c833e882312d

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql pcntl zip \
    && rm -rf /var/lib/apt/lists/*

# curl, mbstring, sodium and the XML extensions are provided by the PHP base image.
RUN php -r 'foreach (["mysqli", "pdo_mysql", "curl", "mbstring", "sodium", "dom", "xml", "xmlwriter", "pcntl", "zip"] as $extension) { if (!extension_loaded($extension)) { throw new RuntimeException("Missing PHP extension: ".$extension); } }' \
    && printf 'date.timezone=Asia/Tokyo\nmemory_limit=512M\n' > /usr/local/etc/php/conf.d/development.ini

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload", "--tries=1"]
