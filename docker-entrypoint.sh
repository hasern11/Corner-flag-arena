#!/bin/sh
set -e

PORT="${PORT:-8080}"
echo "[entrypoint] Configuring Apache to listen on port ${PORT}..."
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Seed official portraits and .htaccess files into mounted volume if missing
mkdir -p /var/www/html/uploads/officials /var/www/html/uploads/profiles /var/www/html/logs
if [ -d /usr/local/share/cfa-uploads-seed ]; then
    cp -rn /usr/local/share/cfa-uploads-seed/. /var/www/html/uploads/ 2>/dev/null || true
fi

# Ensure Apache can write to uploads and logs
chown -R www-data:www-data /var/www/html/uploads /var/www/html/logs 2>/dev/null || true
chmod -R 775 /var/www/html/uploads /var/www/html/logs 2>/dev/null || true

# Run idempotent DB initialization
php /var/www/html/scripts/init_db.php || true

# Ensure only mpm_prefork is enabled for mod_php
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
ln -sf /etc/apache2/mods-available/mpm_prefork.load /etc/apache2/mods-enabled/mpm_prefork.load
ln -sf /etc/apache2/mods-available/mpm_prefork.conf /etc/apache2/mods-enabled/mpm_prefork.conf

exec apache2-foreground
