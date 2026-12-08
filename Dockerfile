# DarkCert — Apache + PHP 8.4 + OpenSSL 3.5 (ML-DSA / ML-KEM) + Java keytool
#
#   docker compose up -d                      (recommended, see docker-compose.yml)
#   docker compose exec darkcert cat storage/keys/admin-inicial.txt
#
# The base image is tracked by Dependabot and the image is rebuilt every week by
# .github/workflows/docker.yml, so OS and PHP security fixes arrive without code changes.
FROM php:8.6-apache-trixie

# apt-get upgrade: pick up Debian security fixes published after the base image was built
RUN apt-get update \
 && apt-get upgrade -y \
 && apt-get install -y --no-install-recommends openssl default-jre-headless libzip-dev unzip curl \
 && docker-php-ext-install zip \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/darkcert/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && printf 'ServerTokens Prod\nServerSignature Off\nTraceEnable Off\n' > /etc/apache2/conf-available/zz-darkcert.conf \
 && a2enconf zz-darkcert \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php=Off\nupload_max_filesize=2M\npost_max_size=8M\nsession.use_strict_mode=1\n' \
      > "$PHP_INI_DIR/conf.d/darkcert.ini"

WORKDIR /var/www/darkcert
COPY --chown=root:root . .
# Code is root-owned and read-only for Apache; only storage/ is writable
RUN mkdir -p storage/logs storage/tmp storage/keys \
 && chown -R www-data:www-data storage \
 && chmod -R 700 storage \
 && php bin/check.php

# Data (DB, logs) and the master key in separate volumes: back them up separately
VOLUME ["/var/www/darkcert/storage", "/var/www/darkcert/storage/keys"]
EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1/login") === false ? 1 : 0);'
