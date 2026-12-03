#!/bin/sh
# Producción: compila las cachés de configuración, rutas, vistas y eventos con el entorno real (.env.production) y
# arranca el proceso pedido (php-fpm o la cola). Las migraciones NO se ejecutan solas: son un paso explícito del
# despliegue (ver LOTE_FUNCIONAL_Y_DESPLIEGUE.md).
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

exec "$@"
