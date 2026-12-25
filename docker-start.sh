#!/bin/sh
# Runs at every start of the container, before the web server. A failure stops the start, so Render keeps the old version.
set -e
cd /var/www/html
php artisan storage:link --force
php artisan migrate --force
php artisan db:seed --force
php artisan optimize
