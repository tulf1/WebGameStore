#!/bin/sh
# installs what is missing, starts the node server, then Apache
# Name : NASSER TURKI WAHBU 
set -e
cd /var/www/html/GamingStore

if [ ! -f backend/lib/vendor/autoload.php ]; then
    echo "Installing PHP packages (PHPMailer, dompdf)..."
    composer install --no-interaction --working-dir=backend/lib
fi
if [ ! -d node-server/node_modules/mysql2 ]; then
    echo "Installing node packages..."
    (cd node-server && npm install --omit=dev)
fi

# the node server: IGDB search (3000) and the partner API (3001); PHP starts it again if it stops
# it runs as www-data like PHP, so PHP can restart it when the files change (root's node couldn't be stopped by PHP)
touch node-server/service.log node-server/api-log.jsonl
chown www-data:www-data node-server/service.log node-server/api-log.jsonl 2>/dev/null || true
su -s /bin/sh www-data -c "cd node-server && node server.js >> service.log 2>&1 &"

exec apache2-foreground
