#!/bin/sh
set -eu

php docker/validate-environment.php
# Opt-in diagnostic; runuser initializes www-data's supplementary groups.
if [ "${RENDER_CA_DIAGNOSTIC:-false}" = "true" ]; then
    if ! runuser -u www-data -- php -d display_errors=0 -d log_errors=0 docker/check-worker-ca.php 2>/dev/null; then
        echo "Worker CA diagnostic failed; startup stopped." >&2
        exit 1
    fi
fi
if [ "$#" -ne 0 ]; then
    echo "Unsupported container command; leave the Render Docker Command blank." >&2
    exit 1
fi
if [ "${BOOTSTRAP_ADMIN_ENABLED:-false}" = "true" ]; then
    if ! php artisan deployment:bootstrap-admin --confirm; then
        echo "Administrator bootstrap failed; deployment startup stopped. Check cloud configuration privately." >&2
        exit 1
    fi
    echo "Bootstrap completed. Remove BOOTSTRAP_ADMIN_ENABLED and BOOTSTRAP_ADMIN_PASSWORD from Render, then redeploy."
    unset BOOTSTRAP_ADMIN_ENABLED BOOTSTRAP_ADMIN_PASSWORD
fi
php artisan config:cache
if [ "${RUN_APPROVED_CLOUD_EVIDENCE_MIGRATION:-false}" = "true" ]; then
    if ! php artisan migrate --path=database/migrations/2026_11_09_000002_add_encrypted_cloud_evidence.php --force --no-interaction >/dev/null 2>&1; then
        echo "Approved cloud evidence migration failed; startup stopped. Review database configuration privately." >&2
        exit 1
    fi
    echo "Approved cloud evidence migration completed. Remove RUN_APPROVED_CLOUD_EVIDENCE_MIGRATION from Render."
    unset RUN_APPROVED_CLOUD_EVIDENCE_MIGRATION
fi
php artisan view:cache

railway_port="${PORT:-80}"
sed -ri "s/^Listen [0-9]+$/Listen ${railway_port}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${railway_port}>/" /etc/apache2/sites-available/000-default.conf
printf 'ServerName localhost\n' > /etc/apache2/conf-available/server-name.conf
a2enconf server-name >/dev/null

rm -f /etc/apache2/mods-enabled/mpm_event.conf \
    /etc/apache2/mods-enabled/mpm_event.load \
    /etc/apache2/mods-enabled/mpm_worker.conf \
    /etc/apache2/mods-enabled/mpm_worker.load
a2enmod mpm_prefork >/dev/null

exec apache2-foreground
