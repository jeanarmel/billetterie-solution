# Rapport de performance TicketHub : avant et après

Équipe corrigé · Back-end avancé, B3 DEV · 7 décembre 2026

**Réponse à la direction.** Oui, l'API tient l'ouverture des ventes. À 200 requêtes par seconde, trois passages :

- p95 des achats de **28 ms**, pour un seuil de 800 ms ;
- aucune erreur, aucune requête abandonnée ;
- **exactement 500 billets vendus pour 500 places**.

La limite de l'environnement de test se situe vers 450 requêtes/s. À 600 requêtes/s, les seuils de temps de réponse sont encore respectés après optimisation.

## 1. Conditions de mesure

| Élément | Valeur |
| --- | --- |
| Machine | MacBook, Docker Desktop, 11 cœurs alloués aux conteneurs ; k6 tourne **sur la même machine**, dans Docker |
| Données | jeu `full` : 20 000 événements, 240 499 commandes, 513 883 billets |
| Configuration | `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, OPcache activé, `php artisan optimize` (script `perf/mesure.sh on`) |
| Limite de débit | `API_RATE_LIMIT=100000` pendant les tests, contre 60/min en usage normal : k6 envoie toutes ses requêtes depuis une seule IP |
| Protocole | 1 passage d'échauffement, puis **3 passages** par configuration, **médiane** retenue. Avant chaque passage d'achat, `OpeningSaleSeeder` recrée le concert de 500 places |
| Scénarios | `k6/baseline.js` (référence S3, 20 utilisateurs virtuels), `k6/catalogue.js` (50 utilisateurs virtuels, liste + détail + recherche), `k6/opening.js` (débit imposé, 80 % détail / 20 % achat) |

## 2. Point de départ

Mesure de référence de la séance 3, en développement, sans aucune optimisation : **p95 1,06 s**, p50 629 ms, 17,2 req/s.

Chaque requête coûtait alors environ 120 ms avant même de toucher la base. La route `/up`, qui ne fait rien, prenait 121 ms : démarrage de Laravel sans OPcache, sur des fichiers montés depuis macOS.

## 3. Optimisations

### 3.1 Requêtes : le N+1 du tableau de bord organisateur (S6)

- **Symptôme.** Le tableau de bord ralentit avec le nombre d'événements de l'organisateur.
- **Diagnostic.** `preventLazyLoading` journalise 57 chargements paresseux de `venue` et 57 de `ticketCategories` par appel : **366 requêtes SQL** pour 57 événements.
- **Correction.** `with()`, `withCount()`, `withSum()`.
- **Mesure.** **4 requêtes**, quel que soit le nombre d'événements. 88 → 7 ms côté application. JSON identique avant et après pour 3 organisateurs. Un test de non-régression échoue au-delà de 6 requêtes.

### 3.2 Requêtes et index : le rapport des ventes (S6)

- **Symptôme.** 857 ms et +82 Mo pour 30 jours ; **erreur 500** pour 6 mois (256 Mo de mémoire épuisés).
- **Diagnostic.** 221 310 modèles Eloquent chargés pour faire une somme en PHP. `EXPLAIN ANALYZE` montre un `Table scan` de 240 499 lignes.
- **Correction 1.** Agrégation par MySQL (`selectRaw` / `groupByRaw`) : 6 mois en 64 ms.
- **Correction 2.** Index couvrant `(status, paid_at, total)`. Sur 30 jours, la requête SQL passe de **72 à 21 ms** (`Covering index range scan`).
- **Ce qui a échoué.** L'index `(status, paid_at)` n'est **jamais choisi** (`key = NULL`) : MySQL devrait relire chaque ligne pour `total`. Sur 6 mois, l'index couvrant n'apporte rien (96 → 106 ms), car la période couvre presque toute la table.

### 3.3 Index plein texte : la recherche de billets (S6)

- **Diagnostic.** `LIKE '%Gautier%'` ne peut utiliser aucun index B-tree, et le tri sur `created_at` oblige à trier tous les résultats trouvés.
- **Correction.** Index `FULLTEXT(holder_name)` et tri par clé primaire. La recherche par préfixe a été écartée : les noms sont stockés « Prénom Nom », donc elle ne trouve jamais un nom de famille.
- **Mesure.** « Gautier » : 133 → **8 ms**. Aucun résultat : 118 → 1 ms.
- **Limite.** Un terme court et très fréquent (« Mar », 58 830 billets) ne gagne presque rien : 134 → 101 ms.

### 3.4 Cache : le catalogue dans Redis (S4)

- **Correction.** Liste en `flexible` (5 à 10 min), détail en cache 30 s, invalidation par tag à chaque modification.
- **Mesure (développement).** p95 de 1,06 s à 692 ms.
- **Incident.** Laravel 13 refuse de relire des objets venant du cache (`__PHP_Incomplete_Class`, 95 % d'erreurs 500 sous charge). Les tests ne l'avaient pas vu, car le store `array` ne sérialisait pas. On met désormais en cache la réponse JSON, et les tests utilisent un store qui sérialise.

### 3.5 Configuration du serveur (S7)

**Conditions de mesure.** Sur le script de référence inchangé, le p95 passe de 793 ms (développement, séance 6) à **39 ms**. `/up` passe de 135 à 4,4 ms. C'est de loin le plus gros gain du module : le goulot était le démarrage de PHP, pas la base.

**Itérations sur opening.js à 600 requêtes/s** (trois fois l'objectif, pour travailler au-delà de la limite) :

| # | Hypothèse | Modification | Détail p95 | Achat p95 | Débit | Conclusion |
| --- | --- | --- | --- | --- | --- | --- |
| 0 | — | départ | 493 ms | 530 ms | 441/s | seuil de 300 ms dépassé |
| 1 | Les workers Horizon qui génèrent les PDF volent le CPU de PHP-FPM | Horizon : 10 → 3 workers en production | 222 ms | 235 ms | 447/s | gain |
| 2 | Des requêtes attendent un processus PHP-FPM libre | `PHP_FPM_PM_MAX_CHILDREN` : 20 → 40 | **96 ms** | **111 ms** | 446/s | gain |
| 3 | Plus de processus, plus de débit | 40 → 80 | 296 ms | 233 ms | 444/s | **négatif** |
| 4 | Les achats refusés (complet) attendent le verrou pour rien | court-circuit 409 par une lecture sans verrou | 162 ms | 176 ms | 446/s | **sans effet** |

Le débit moyen est calculé sur toute la durée du test, montée en charge et connexions comprises : il plafonne vers 445 req/s quelle que soit la configuration.

## 4. Synthèse

| Scénario | Référence | Après configuration | État final |
| --- | --- | --- | --- |
| `baseline.js`, p95 | 1,06 s (S3, développement) | 39 ms | 38,5 ms |
| `catalogue.js`, p95 (seuil 300 ms) | — | 19,3 ms ✅ | 22,8 ms ✅ |
| `opening.js` à 200 req/s, achat p95 (seuil 800 ms) | — | 52,6 ms ✅ | **27,6 ms** ✅ |
| `opening.js` à 200 req/s, détail p95 (seuil 300 ms) | — | 35 à 55 ms ✅ | **12,7 ms** ✅ |
| `opening.js` à 600 req/s, détail p95 | — | 493 ms ❌ | 96 ms ✅ |
| Billets vendus pour 500 places | — | 500 | **500**, sur 24 passages sans exception |

Requête SQL de vérification après chaque passage : `select count(*) from tickets where ticket_category_id = <CATEGORY_ID>;` (résultat : 500).

## 5. Ce qui n'a pas marché

- **80 processus PHP-FPM (itération 3).** Le p95 du détail triple (96 → 296 ms). Pour 11 cœurs, 80 processus actifs se disputent le CPU : le système passe son temps à basculer de l'un à l'autre. Plus de processus n'aide que si les requêtes attendent des entrées-sorties, pas quand le CPU est saturé.
- **Court-circuit des achats complets (itération 4).** L'idée était juste (le stock ne fait que baisser, donc une lecture sans verrou suffit pour refuser), mais le gain est nul. La transaction verrouillée d'un refus ne dure que quelques millisecondes ; le temps se perd dans le CPU de PHP. Le code a été **retiré** : une correction sans gain mesuré n'est que de la complexité.
- **Index (status, paid_at).** Ignoré par MySQL (voir 3.2).
- **Index du catalogue sur le script de référence (S6).** Aucun gain : ce scénario filtre par ville, MySQL passe par l'index de `venue_id`, et le cache absorbe la plupart des lectures.

## 6. Limites et recommandations

**Ce que ces mesures ne prouvent pas :**

- **Même machine.** k6, l'API, MySQL et les workers partagent les 11 cœurs. Le générateur de charge vole du CPU à l'API, et aucune latence réseau n'est simulée. Le chiffre de 450 req/s est une borne basse sur ce poste, pas une capacité de production.
- **Variabilité.** Dans une même configuration, le p95 à 600 req/s a varié de 393 à 927 ms. Trois passages suffisent loin de la limite, pas près d'elle : il en faudrait au moins 5 pour classer finement les itérations 1, 2 et 4.
- **Itération 1 incomplète.** Limiter Horizon améliore la médiane, mais `docker stats` montre encore 325 % de CPU pour les workers. Le mécanisme n'est pas démontré. Une mesure du CPU sur toute la durée du test serait nécessaire.
- **Un seul profil d'achat** (une catégorie, 1 ou 2 billets, 50 comptes clients) et un seul événement chaud. La lecture est très favorable au cache.

**Recommandations :**

1. **En production, OPcache, optimize et APP_DEBUG=false sont obligatoires** : c'est un gain d'un facteur 20 sur le script de référence.
2. **Séparer les workers de PDF** sur une autre machine, ou les limiter pendant les ouvertures de ventes : les billets peuvent arriver une minute plus tard, la page d'achat non.
3. **Dimensionner PHP-FPM sur le nombre de cœurs** (environ 3 à 4 processus par cœur ici), et le vérifier par la mesure.
4. **Rejouer opening.js depuis une machine séparée**, avec 5 passages, avant l'ouverture réelle.
5. **Piste suivante : Laravel Octane.** Le démarrage du framework reste le premier poste de coût par requête. L'application déjà démarrée resterait en mémoire, avec un gain attendu sur le p95 du détail. Prérequis : vérifier que le code ne garde aucun état entre deux requêtes.
