#!/bin/sh
# Prépare l'API au démarrage du conteneur : attente de la base, clés JWT, schéma, comptes.
set -e
cd /srv/backend

if [ "${LABREC_INIT:-1}" = "1" ]; then
  echo "LAB REC : attente de PostgreSQL…"
  until pg_isready -h "${DB_HOST:-database}" -U "${POSTGRES_USER:-labrec}" -q; do sleep 1; done

  php bin/console lexik:jwt:generate-keypair --skip-if-exists -n
  chown www-data:www-data config/jwt/*.pem 2>/dev/null || true
  php bin/console cache:clear -n
  php bin/console assets:install public -n
  php bin/console doctrine:migrations:migrate -n --allow-no-migration
  php bin/console messenger:setup-transports -n
  php bin/console app:installer ${LABREC_DEMO:+--demo} -n
  if [ -n "${LABREC_DEMO:-}" ]; then php bin/console app:demo:redevances -n; fi
  chown -R www-data:www-data var
fi

exec docker-php-entrypoint "$@"
