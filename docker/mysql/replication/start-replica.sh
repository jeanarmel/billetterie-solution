#!/bin/sh
# Branche le réplica sur la source et démarre la réplication.
# Usage : sh docker/mysql/replication/start-replica.sh
set -e
ROOT_PASSWORD="${DB_ROOT_PASSWORD:-root}"
COMPOSE="docker compose -f docker-compose.yml -f docker-compose.replication.yml"

# 1. Sur la source : utilisateur dédié à la réplication
$COMPOSE exec -T mysql mysql -uroot -p"$ROOT_PASSWORD" -e "
  CREATE USER IF NOT EXISTS 'repl'@'%' IDENTIFIED BY 'repl-secret';
  GRANT REPLICATION SLAVE ON *.* TO 'repl'@'%';"

# 2. Sur le réplica : connexion à la source (positionnement automatique par GTID),
#    puis lecture seule (activée ici car l'initialisation du conteneur a besoin d'écrire)
$COMPOSE exec -T mysql-replica mysql -uroot -p"$ROOT_PASSWORD" -e "
  STOP REPLICA;
  CHANGE REPLICATION SOURCE TO
    SOURCE_HOST='mysql',
    SOURCE_USER='repl',
    SOURCE_PASSWORD='repl-secret',
    SOURCE_AUTO_POSITION=1,
    GET_SOURCE_PUBLIC_KEY=1;
  START REPLICA;
  SET PERSIST super_read_only = ON;"

sleep 2
$COMPOSE exec -T mysql-replica mysql -uroot -p"$ROOT_PASSWORD" -e "SHOW REPLICA STATUS\G" \
  | grep -E "Replica_IO_Running:|Replica_SQL_Running:|Seconds_Behind_Source:|Last_.*Error:"
