FROM php:8.4-cli-bookworm
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev libonig-dev libxml2-dev unzip curl git \
 && docker-php-ext-install pdo_pgsql pcntl zip bcmath sockets \
 && pecl install redis-6.2.0 && docker-php-ext-enable redis \
 && rm -rf /var/lib/apt/lists/*
WORKDIR /srv
ARG LOCAL_UID=1000
RUN useradd -m -u "$LOCAL_UID" studio && mkdir vendor && chown studio:studio vendor /srv
USER studio
