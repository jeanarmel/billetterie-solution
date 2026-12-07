# Mesures de performance

## Procédure

```bash
# Jeu complet, limite de débit relevée (k6 tire depuis une seule IP)
echo "API_RATE_LIMIT=100000" >> .env
docker compose exec -e SEED_SCALE=full app php artisan migrate:fresh --seed
curl -s -o /dev/null "http://localhost:8000/api/v1/events?filter[city]=Abidjan&sort=price"   # échauffement

docker run --rm -i --network billetterie-solution_default -e BASE_URL=http://app:8080 \
  -v "$PWD":/work -w /work grafana/k6 run --summary-export=perf/baseline.json k6/baseline.js
```

k6 tourne dans le réseau Docker du projet : il appelle `app:8080` directement, sans passer par le port publié sur la machine.

## Référence — séance 3

| Élément | Valeur |
| --- | --- |
| Date | 7 décembre 2026 |
| Machine | Mac de développement (Docker Desktop), OPcache désactivé, `APP_DEBUG=true` |
| Données | jeu `full` : 20 000 événements, 513 883 billets |
| Scénario | `k6/baseline.js` : 20 VU, 1 min, liste filtrée par ville + tri, puis un détail |
| Requêtes | 1 060, 0 % d'échec |
| p50 | 629 ms |
| p90 | 837 ms |
| p95 | **1,06 s** (seuil 500 ms : **dépassé**) |
| Débit | 17,2 requêtes/s |

Lecture : chaque liste exécute un `count(*)` de pagination, un `whereHas` sur `venues` et un `withMin` sur `ticket_categories` sans index adapté ; le détail calcule les places restantes par sous-requête sur `tickets`. Pistes pour les séances 4 et 6 : cache du catalogue, index `events(status, starts_at)`, index `tickets(ticket_category_id)` déjà présent via la clé étrangère, réduction du travail par requête.

## Historique

| Séance | Changement | p95 | Débit |
| --- | --- | --- | --- |
| 3 | Référence | 1,06 s | 17,2 req/s |
