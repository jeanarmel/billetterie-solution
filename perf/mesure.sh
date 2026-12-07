#!/bin/sh
# Bascule l'API entre conditions de mesure et développement (séance 7, BIL-701).
#   sh perf/mesure.sh on    # avant un test de charge
#   sh perf/mesure.sh off   # retour au développement
# En mode mesure, OPcache ne relit pas les fichiers modifiés : après un changement de code,
# relancez « sh perf/mesure.sh on » (recrée le conteneur et refait les caches).
set -e
cd "$(dirname "$0")/.."

set_env() {   # set_env CLÉ VALEUR : remplace ou ajoute la ligne dans .env
  if grep -q "^$1=" .env; then
    sed -i.bak "s|^$1=.*|$1=$2|" .env && rm -f .env.bak
  else
    echo "$1=$2" >> .env
  fi
}

case "$1" in
  on)
    set_env APP_ENV production          # Telescope non chargé, pas de débogage
    set_env APP_DEBUG false
    set_env LOG_LEVEL warning
    set_env API_RATE_LIMIT 100000       # k6 tire depuis une seule IP : sans cela, que des 429
    set_env PHP_OPCACHE_ENABLE 1
    docker compose up -d --force-recreate app queue
    docker compose exec -T app php artisan optimize     # config, routes, événements, vues
    docker compose exec -T app php artisan cache:clear
    ;;
  off)
    docker compose exec -T app php artisan optimize:clear
    set_env APP_ENV local
    set_env APP_DEBUG true
    set_env LOG_LEVEL debug
    set_env API_RATE_LIMIT 60
    set_env PHP_OPCACHE_ENABLE 0
    docker compose up -d --force-recreate app queue
    ;;
  *)
    echo "usage : sh perf/mesure.sh on|off" >&2
    exit 1
    ;;
esac

grep -E "^(APP_ENV|APP_DEBUG|LOG_LEVEL|API_RATE_LIMIT|PHP_OPCACHE_ENABLE)=" .env
