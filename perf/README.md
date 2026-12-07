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

## Séance 7 — conditions de mesure, charge et itérations

### Passer en conditions de mesure (BIL-701)

```bash
sh perf/mesure.sh on    # APP_ENV=production, APP_DEBUG=false, LOG_LEVEL=warning,
                        # API_RATE_LIMIT=100000, PHP_OPCACHE_ENABLE=1, php artisan optimize
# … tests de charge …
sh perf/mesure.sh off   # retour au développement (caches vidés, limite remise à 60)
```

- En mode mesure, OPcache ne relit pas les fichiers modifiés : après un changement de code, relancez `sh perf/mesure.sh on`.
- **Ne lancez pas les tests en mode mesure** : la configuration en cache viserait la base de développement. Repassez d'abord en `off`.
- Conditions de toutes les mesures ci-dessous : MacBook (Docker Desktop, 11 cœurs alloués), jeu `full`, k6 dans Docker **sur la même machine**, 3 passages par configuration, médiane retenue. Pour les scénarios qui achètent, `OpeningSaleSeeder` est relancé avant chaque passage.

**Gain de la seule configuration**, sur le script de référence inchangé :

| | p50 | p95 | Débit | `/up` |
| --- | --- | --- | --- | --- |
| Développement (S6, Telescope coupé) | 619 ms | 793 ms | 18,1 req/s | 135 ms |
| Conditions de mesure (S7) | 14,6 ms | **39 ms** | 38,5 req/s | **4,4 ms** |

Le débit plafonne à 38,5 req/s parce que le script attend 1 s entre deux itérations : l'API ne sature plus.

### Scénarios

| Scénario | Seuils | Résultat (médiane de 3) |
| --- | --- | --- |
| `k6/catalogue.js` (50 VU, liste + détail + recherche) | p95 < 300 ms, échecs < 1 %, checks > 99 % | p50 8,9 ms · p95 19,3 ms · 20,6 req/s · 0 % ✅ |
| `k6/opening.js` (200 req/s, 80 % détail / 20 % achat) | achat p95 < 800 ms, détail p95 < 300 ms, 0 erreur 5xx | achat p95 52,6 ms · 151 req/s · 0 dropped · **500 billets / 500** ✅ |

### Recherche de la limite, puis itérations (BIL-704)

À 200 req/s tout passe : on cherche la limite (`-e RATE=…`, un passage chacun).

| Débit imposé | Servi | Détail p95 | Dropped | Billets |
| --- | --- | --- | --- | --- |
| 400 req/s | 299/s | 101 ms | 61 | 500 |
| 600 req/s | 436/s | 681 ms ❌ | 1 237 | 500 |
| 800 req/s | 501/s | 887 ms ❌ | 9 693 | 500 |

Itérations sur `opening.js` à 600 req/s (3 passages chacune) :

| # | Hypothèse | Modification | Détail p95 | Achat p95 | Dropped | Conclusion |
| --- | --- | --- | --- | --- | --- | --- |
| 0 | — | point de départ | 493 ms | 530 ms | 711 | seuil détail dépassé |
| 1 | Les workers Horizon (PDF) volent le CPU de PHP-FPM : `docker stats` montre queue 352 % contre app 375 % | `maxProcesses` production 10 → 3 (`HORIZON_MAX_PROCESSES`) | 222 ms | 235 ms | 182 | gain, gardé ; mécanisme incertain (CPU d'Horizon encore à 325 %) |
| 2 | Des requêtes attendent un processus PHP-FPM libre | `PHP_FPM_PM_MAX_CHILDREN` 20 → 40 | **96 ms** | **111 ms** | 173 | gain, gardé |
| 3 | Encore plus de processus aideront | 40 → 80 | 296 ms | 233 ms | 237 | **négatif** : 80 processus pour 11 cœurs → changements de contexte ; retour à 40 |
| 4 | Les achats « complet » attendent le verrou pour rien | court-circuit 409 par une lecture sans verrou | 162 ms | 176 ms | 210 | **sans effet** (dans le bruit) : le verrou n'est pas le goulot, le CPU l'est ; code retiré |

**État final**, avec la configuration des itérations 1 et 2 : `opening.js` à 200 req/s → achat p95 **27,6 ms** (contre 52,6), détail p95 **12,7 ms**, 0 dropped, 500 billets ; à 600 req/s, le seuil détail est respecté (96 ms). Fichiers bruts : `perf/runs/`.

## Historique

| Séance | Changement | p95 | Débit |
| --- | --- | --- | --- |
| 3 | Référence | 1,06 s | 17,2 req/s |
| 4 | Cache Redis du catalogue | 692 ms | 19,1 req/s |
| 6 | Index catalogue (scénario non concerné) ; coût fixe accru | 793 ms | 18,1 req/s |
| 7 | Conditions de mesure (OPcache, optimize, production) | 39 ms | 38,5 req/s (plafond du script) |
