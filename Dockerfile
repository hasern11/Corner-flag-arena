FROM php:8.2-apache

# Install system dependencies & PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql gd \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache mod_rewrite and allow .htaccess overrides
RUN a2enmod rewrite \
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Copy application source
COPY . /var/www/html/

# Keep a seed copy of uploads (.htaccess + official portraits) for mounted volumes
RUN cp -a /var/www/html/uploads /usr/local/share/cfa-uploads-seed

# Copy and prepare entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

# Ensure writable directories for uploads and logs
RUN mkdir -p /var/www/html/uploads/officials /var/www/html/uploads/profiles /var/www/html/logs \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/logs \
    && chmod -R 775 /var/www/html/uploads /var/www/html/logs

# Hide PHP version header, disable display_errors in production, and tune upload limits
RUN echo "expose_php = Off\ndisplay_errors = Off\nlog_errors = On\nupload_max_filesize = 8M\npost_max_size = 10M" > /usr/local/etc/php/conf.d/corner-flag-arena.ini

EXPOSE 8080

CMD ["/usr/local/bin/docker-entrypoint.sh"]
