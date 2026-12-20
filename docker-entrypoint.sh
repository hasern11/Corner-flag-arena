#!/bin/sh
set -e

PORT="${PORT:-8080}"
echo "[entrypoint] Configuring Apache to listen on port ${PORT}..."
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure Apache can write to uploads and logs
chown -R www-data:www-data /var/www/html/uploads /var/www/html/logs 2>/dev/null || true

# Run idempotent DB initialization
php /var/www/html/scripts/init_db.php || true

exec apache2-foreground
