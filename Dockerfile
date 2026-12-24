FROM php:8.4-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        tesseract-ocr \
        tesseract-ocr-msa \
        tesseract-ocr-eng \
    && rm -rf /var/lib/apt/lists/* \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo "expose_php = Off" > "$PHP_INI_DIR/conf.d/app.ini" \
    && a2enmod headers

COPY docker/site.conf /etc/apache2/sites-available/000-default.conf

# Only /app/public is served
WORKDIR /app
COPY locations.csv ./
COPY src ./src
COPY bin ./bin
COPY public ./public

RUN mkdir cache && chown www-data:www-data cache

EXPOSE 80
