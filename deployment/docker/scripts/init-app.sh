#!/bin/sh
# Inicialización y actualización de la base en cada despliegue (servicio app-init de docker-compose.yml).
# Si un paso obligatorio falla, el script termina con error y web/scheduler no arrancan (dependen de que
# app-init termine bien). El respaldo previo (paso 2), la limpieza de Redis (paso 6) y la compresión de
# fotos (paso 7) solo avisan.
set -eu
cd /var/www/sciem/backend

echo '[1/8] Verificando las claves del CI...'
php artisan sciem:verificar-claves-ci

echo '[2/8] Respaldo previo a las migraciones...'
estado_base=$(php /usr/local/lib/sciem/db-state.php)
if [ "$estado_base" = 'vacia' ]; then
  echo 'Primera instalación (la base no tiene tablas): se omite el respaldo, no hay nada que respaldar.'
else
  # Un respaldo fallido (p. ej. pg_dump incompatible con el servidor) no debe dejar el sitio caído: se avisa
  # y se sigue con las migraciones. El motivo lo imprime el propio comando justo arriba (sin credenciales).
  if ! php artisan sciem:respaldar; then
    echo 'AVISO: no se pudo hacer el respaldo previo a las migraciones (motivo arriba); el despliegue continúa SIN respaldo. Corrija la causa y ejecute `php artisan sciem:respaldar` en el contenedor web.' >&2
  fi
fi

echo '[3/8] Aplicando migraciones...'
php artisan migrate --force

echo '[4/8] Sembrando catálogos...'
php artisan db:seed --force

echo '[5/8] Alta del administrador inicial...'
php /usr/local/lib/sciem/bootstrap-admin.php --from-env

# Redis conserva sus datos entre despliegues: se borran los snapshots del control de ingreso que dejó la
# versión anterior. Si Redis falla aquí, la migración ya terminó bien: se avisa y se sigue, para que un
# problema de Redis no deje el sitio caído. El control de ingreso reconstruye sus datos al abrirse.
echo '[6/8] Limpiando el control de ingreso en Redis...'
if ! php artisan sciem:limpiar-control-ingreso; then
  echo 'AVISO: no se pudo limpiar Redis; el despliegue continúa. Ejecute `php artisan sciem:limpiar-control-ingreso` en el contenedor web cuando Redis responda.' >&2
fi

# Comprime las fotos ya guardadas; las originales quedan en storage/app/originales. Nunca detiene el
# despliegue: deja de tomar archivos a los 120 s y timeout corta el comando si algo se cuelga.
echo '[7/8] Comprimiendo las fotos guardadas...'
if ! timeout 180 php artisan sciem:comprimir-imagenes --aplicar --limite-segundos=120; then
  echo 'AVISO: no se pudieron comprimir todas las fotos (motivo arriba); las originales siguen intactas y el despliegue continúa.' >&2
fi

echo '[8/8] Estado de las migraciones...'
php artisan migrate:status
