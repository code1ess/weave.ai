# syntax=docker/dockerfile:1.7

FROM node:24.22.3-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund
RUN sha256sum package.json package-lock.json > /opt/weaveai-frontend-manifests.sha256
ARG FRONTEND_FINGERPRINT
RUN test -n "$FRONTEND_FINGERPRINT" && printf '%s\n' "$FRONTEND_FINGERPRINT" > /opt/weaveai-frontend-fingerprint
LABEL io.weaveai.frontend-fingerprint="${FRONTEND_FINGERPRINT}"

FROM dunglas/frankenphp:1.13.6-php8.4-trixie@sha256:6e6dbe19b69922a79d0f6208619067417fc0920557419eba0de4039c056cf2c0 AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl unzip \
    && rm -rf /var/lib/apt/lists/*
# Pin the extension installer independently of the upstream image.
RUN curl -fsSL https://github.com/mlocati/docker-php-extension-installer/releases/download/2.11.12/install-php-extensions \
      -o /usr/local/bin/install-php-extensions \
    && echo '7c133ae4b9490d912287188c62ea570729cfa74f0ea357e4be672ce696b4aa29  /usr/local/bin/install-php-extensions' | sha256sum -c - \
    && chmod +x /usr/local/bin/install-php-extensions \
    && install-php-extensions pdo_mysql mbstring intl zip gd exif pcntl bcmath opcache redis-6.2.0 @composer-2.10.3
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' 'memory_limit=512M' 'upload_max_filesize=10M' 'post_max_size=12M' \
      'expose_php=Off' 'variables_order=EGPCS' 'opcache.enable=1' 'opcache.validate_timestamps=0' \
      > "$PHP_INI_DIR/conf.d/weaveai.ini"
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-dev --prefer-dist \
      --no-interaction --no-progress --no-scripts --no-autoloader \
    && composer check-platform-reqs --no-dev
RUN sha256sum composer.json composer.lock > /opt/weaveai-base-manifests.sha256
ARG BASE_FINGERPRINT
RUN test -n "$BASE_FINGERPRINT" && printf '%s\n' "$BASE_FINGERPRINT" > /opt/weaveai-base-fingerprint
LABEL io.weaveai.base-fingerprint="${BASE_FINGERPRINT}"
