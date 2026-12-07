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

## Séance 4 — cache du catalogue (Redis)

Même scénario, mêmes conditions, cache vidé avant l'échauffement. Résultat : `perf/seance-4-cache.json`.

| Métrique | Référence (S3) | Avec cache (S4) |
| --- | --- | --- |
| p50 | 629 ms | 571 ms |
| p90 | 837 ms | 661 ms |
| p95 | 1,06 s | **692 ms** (−35 %) |
| Débit | 17,2 req/s | 19,1 req/s |
| Échecs | 0 % | 0 % |

**Pourquoi le gain reste limité.** Une requête isolée prend 136 ms sans cache et 120 ms avec : la base ne pèse que ~15 ms. Le reste est un coût fixe par requête — la route `/up`, qui ne fait rien, prend déjà 121 ms — dû au démarrage du framework **sans OPcache**, sur des fichiers montés depuis macOS. Sous charge, ce coût CPU domine ; le cache soulage la base mais pas PHP. Le levier principal est la configuration de mesure (OPcache, `config:cache`…), traitée en séance 7.

**Incident pendant la mesure.** Premier essai : 95 % d'erreurs 500 (`__PHP_Incomplete_Class`). Laravel 13 refuse par défaut de désérialiser des objets venant du cache (`cache.serializable_classes = false`) ; le paginateur Eloquent mis en cache revenait illisible. Les tests ne l'avaient pas vu car le store `array` ne sérialisait pas. Corrections : on met en cache la représentation JSON (tableaux), et les tests utilisent un store `array` qui sérialise (`CACHE_ARRAY_SERIALIZE=true`), donc détectent ce type d'erreur.

## Séance 6 — index du catalogue

Index `(status, category, starts_at)` sur `events`. Même script, cache vidé, Telescope désactivé, 3 passages : p95 764 / 793 / 804 ms (**médiane 793 ms**), 18,1 req/s. Fichier : `perf/seance-6-index.json`.

**Aucun gain** : ce scénario filtre par ville (MySQL passe par `venue_id`, 1,4 ms) et sert l'essentiel depuis le cache. La dégradation par rapport à la séance 4 vient du coût fixe par requête (`/up` : 121 → 135 ms, paquets Horizon et Telescope ajoutés). Détail : `docs/perf/journal.md`.

## Historique

| Séance | Changement | p95 | Débit |
| --- | --- | --- | --- |
| 3 | Référence | 1,06 s | 17,2 req/s |
| 4 | Cache Redis du catalogue | 692 ms | 19,1 req/s |
| 6 | Index catalogue (scénario non concerné) ; coût fixe accru | 793 ms | 18,1 req/s |
