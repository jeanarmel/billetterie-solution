# Journal de diagnostic — séance 6

Mesures du 7 décembre 2026, jeu `full` : 20 000 événements, 240 499 commandes (dont 221 310 payées), 513 883 billets. Environnement Docker local, `APP_DEBUG=true`, OPcache désactivé.

## Méthode de mesure

- **Temps HTTP** : `curl`, médiane de 5 appels après un appel d'échauffement. Il contient un coût fixe d'environ 120 à 135 ms par requête : la route `/up`, qui ne fait rien, prend déjà ce temps (framework sans OPcache, fichiers montés depuis macOS). Ce coût **masque** les gains de l'application.
- **Temps applicatif, requêtes SQL, mémoire** : une sonde (script PHP exécuté dans le conteneur) traite la requête via le noyau HTTP de Laravel. Elle compte les requêtes avec `DB::listen` et mesure le pic de mémoire. Médiane de 5 passages, cache vidé à chaque fois. En local, Telescope ajoute 1 ou 2 `insert` par requête : ils sont **exclus** des comptes ci-dessous.
- **Plans** : `EXPLAIN` et `EXPLAIN ANALYZE` exécutés directement dans MySQL.

## Synthèse

| Endpoint | Symptôme | Avant | Diagnostic | Correction | Après |
| --- | --- | --- | --- | --- | --- |
| `GET lab/organizers/129/dashboard` (57 événements) | lent, s'aggrave avec le nombre d'événements | 242 ms HTTP · 88 ms appli · **366 requêtes** | N+1 : `venue`, `tickets()->count()`, `orders()->sum()`, `ticketCategories`, `tickets()->count()` par catégorie | `with` + `withCount` + `withSum`, réponse par API Resource | 136 ms HTTP · 7 ms appli · **4 requêtes** (constant) |
| `GET lab/reports/daily-sales` (30 jours) | lent, très gourmand en mémoire | 922 ms HTTP · 857 ms appli · 1 requête · **+82 Mo** | 36 900 modèles Eloquent chargés pour faire une somme en PHP ; `Table scan` de 240 499 lignes | agrégation par MySQL (`selectRaw` / `groupByRaw`) puis index couvrant `(status, paid_at, total)` | 136 ms HTTP · 11 ms appli · +0,1 Mo |
| `GET lab/reports/daily-sales` (6 mois) | **erreur 500** | `Allowed memory size of 268435456 bytes exhausted` | 221 310 modèles dépassent les 256 Mo de PHP | même correction ; période limitée à 1 an (Form Request) | 193 ms HTTP · 64 ms appli · +0,2 Mo |
| `GET lab/tickets/search?holder=Gautier` | lent | 230 ms HTTP · 133 ms appli | `LIKE '%…%'` : parcours complet de la table, puis tri de tous les résultats sur `created_at` | index `FULLTEXT(holder_name)`, tri par clé primaire, API Resource | 140 ms HTTP · **8 ms** appli |
| `GET /api/v1/events` (catégorie + date + prix, tri par date) | — | comptage 10,4 ms (`type: ALL`, 19 671 lignes) | aucun index sur `status`, `category`, `starts_at` | index `(status, category, starts_at)` | comptage 4,2 ms (`range`, 1 386 lignes) |

## 1. Tableau de bord organisateur (BIL-603)

**Cas de test.** L'organisateur qui a le plus d'événements :

```sql
select organizer_id, count(*) n from events group by organizer_id order by n desc limit 1;  -- 129, 57 événements
```

**Diagnostic.** Avec `Model::preventLazyLoading()`, le journal compte **342 avertissements** `venue` et 342 `ticketCategories` sur 6 appels, soit 57 de chaque par appel. On compte 1 + 57 × (venue + count + sum + catégories) + 1 count par catégorie = 366 requêtes. Chacune est rapide (51 ms de SQL au total) : c'est leur **nombre** qui coûte, et il grandit avec l'organisateur.

**Correction.** Une seule modification : la requête.

```php
$user->organizedEvents()
    ->with(['venue:id,name', 'ticketCategories' => fn (HasMany $q) => $q->withCount('tickets')])
    ->withCount('tickets')
    ->withSum(['orders' => fn (Builder $q) => $q->where('status', OrderStatus::Paid)], 'total')
    ->orderByDesc('starts_at')
    ->get();
```

Quatre requêtes : l'utilisateur (liaison de route), les événements avec leurs sous-requêtes de comptage et de somme, les salles, les catégories avec leur comptage.

**Mêmes données.** Le JSON de 3 organisateurs (57, 44 et 38 événements) est comparé avant et après : **identique** (champ `data` de la Resource contre le tableau d'origine). Piège rencontré : `withSum` renvoie `null` quand il n'y a aucune commande payée, là où `sum()` renvoyait `0`. La Resource écrit donc `orders_sum_total ?? 0`.

**Verrou.** `DashboardPerformanceTest` vérifie au plus 6 requêtes pour 1, 10 et 30 événements, ainsi que l'exactitude des billets vendus, de la recette (commandes annulées exclues) et des places restantes.

## 2. Rapport des ventes (BIL-604)

**Plan avant** (requête du contrôleur d'origine, 30 jours) :

```
-> Filter: ((orders.status = 'paid') and (orders.paid_at between ...))  (actual time=0.0878..81.6 rows=36900)
    -> Table scan on orders  (cost=24245 rows=239485) (actual time=0.0522..49.5 rows=240499)
```

Lecture : toute la table est lue (240 499 lignes) pour en garder 36 900. Mais le vrai coût est en PHP : 857 ms et 82 Mo pour hydrater 36 900 modèles, alors que MySQL ne passe que 96 ms. Sur 6 mois, 221 310 modèles dépassent la limite de 256 Mo, d'où l'erreur 500.

**Correction 1 : agréger en SQL.** `selectRaw('DATE(paid_at) as day, COUNT(*) …, SUM(total) …')`, `groupByRaw('DATE(paid_at)')`, `toBase()` (pas de modèles). Sortie comparée sur 30 jours : identique, 30 jours sur 30. Résultat : 30 jours en 167 ms HTTP, 6 mois en 191 ms au lieu de l'erreur 500.

**Correction 2 : un index.** Deux candidats testés, plans relevés pour 30 jours et pour 6 mois :

| Index | `key` choisie (EXPLAIN) | 30 jours | 6 mois |
| --- | --- | --- | --- |
| aucun | `NULL` (`type: ALL`) | 72 ms | 96 ms |
| `(status, paid_at)` | **`NULL` : ignoré** | 69 ms | 93 ms |
| `(status, paid_at, total)` | `orders_status_paid_at_total_index` (`Using index`) | **21 ms** | 106 ms |

Plan avec l'index couvrant, 30 jours :

```
-> Covering index range scan on orders using orders_status_paid_at_total_index
   over (status = 'paid' AND '2026-11-07 00:00:00' <= paid_at <= '2026-12-07 23:59:59')  (actual time=0.109..7.98 rows=37501)
```

Lecture :

- `(status, paid_at)` n'est **pas choisi**. Il trouverait les lignes, mais MySQL devrait ensuite relire chaque ligne de la table pour `total`. Avec ~77 000 lignes estimées, lire toute la table d'un trait lui paraît moins cher.
- L'index **couvrant** contient tout ce que la requête lit : la table n'est plus touchée (`Using index`). Gain ×3,4 sur 30 jours.
- Sur 6 mois, la période couvre 221 310 des 240 499 commandes : l'index n'évite presque rien et coûte un peu plus qu'un parcours complet. **Pas de gain** : c'est l'itération sans effet à garder.
- On conserve l'index : le cas courant (30 jours par défaut) en profite. Son coût porte sur les écritures, puisque chaque achat met cet index à jour.

**Validation.** `DailySalesRequest` : `from` et `to` au format `Y-m-d`, `to ≥ from`, période ≤ 1 an. Sinon 422 en problem+json. Correction au passage : le jour `to` est maintenant **inclus en entier**, alors que l'ancienne version s'arrêtait à minuit.

**Verrou.** `DailySalesTest` : agrégats exacts (commandes annulées et hors période exclues), une seule requête SQL, jour de fin inclus, trois cas de validation.

## 3. Recherche de billets (BIL-605)

**Pourquoi c'est lent.** Un index B-tree est trié depuis le début de la chaîne. `LIKE '%Gautier%'` peut commencer n'importe où : aucun index B-tree ne s'applique, donc MySQL lit les 513 883 billets. Ensuite, `ORDER BY created_at DESC LIMIT 50` impose de **trier tous** les billets trouvés avant de garder les 50 premiers.

**Mesures en SQL** (`EXPLAIN ANALYZE`) :

| Stratégie | « Gautier » (1 267 billets) | « Marie » / « Mar » (2 551 / 58 830) | « zzz » (0) |
| --- | --- | --- | --- |
| A. `%terme%` + tri `created_at` (d'origine) | 122 ms | 141 ms | 118 ms |
| B. `%terme%` + tri `id` | 8 ms | 3 ms | 141 ms |
| C. préfixe `terme%` + index B-tree | **0 résultat** | 1 ms (`Laure%`) | 0 ms |
| D. `FULLTEXT` + tri `created_at` | 32 ms | 112 ms | 0 ms |
| E. `FULLTEXT` + tri `id` | **3 ms** | 64 ms | **0 ms** |

Lecture :

- **B.** Le tri par clé primaire permet à MySQL de parcourir la table à l'envers et de s'arrêter dès 50 billets trouvés. Excellent pour un nom fréquent, inutile quand rien ne correspond : il lit alors toute la table (141 ms).
- **C.** Rapide, mais faux pour le métier : les noms sont stockés « Prénom Nom », si bien qu'un préfixe ne trouve jamais un nom de famille.
- **E, retenue.** Le FULLTEXT indexe chaque mot, donc aussi le nom de famille. La recherche s'écrit `+gautier*`, c'est-à-dire mot obligatoire cherché par préfixe. Le tri par `id` équivaut à « les plus récents d'abord », puisque l'identifiant suit l'ordre d'insertion. Création de l'index : 5 s.

**Mesure applicative, avant → après** : « Gautier » 133 → **8 ms** ; « zzz » 118 → **1 ms** ; « Mar » 134 → 101 ms.

**Limite.** Un terme court et très fréquent (« Mar », 58 830 billets) reste lent : MySQL doit d'abord rassembler toutes les correspondances du FULLTEXT. Pistes : exiger 4 caractères, ou combiner avec un autre critère (événement, date).

**Autres changements.**

- `SearchTicketsRequest` : `holder` obligatoire, de 3 à 100 caractères. 3 est la taille minimale d'un mot indexé par InnoDB. Les opérateurs booléens saisis par l'utilisateur sont neutralisés.
- `TicketSearchResource` : code, porteur, catégorie, événement. Les modèles bruts, avec `order_id` et la catégorie complète, ne sont plus exposés.
- Tests : suite Integration, car le FULLTEXT d'InnoDB ne voit que les données commitées.

## 4. Catalogue (BIL-606)

**Requête profilée** : `filter[city]=Abidjan&filter[category]=concert&filter[starts_after]=2027-01-01&sort=starts_at`.

```
venues: type=ALL, rows=500, Using where
events: type=ref, key=events_venue_id_foreign, rows=39, Using where
-> Nested loop inner join (actual time=0.0852..1.41 rows=96)
```

MySQL part des 38 salles d'Abidjan, puis suit l'index de clé étrangère `venue_id` : **1,4 ms**. Aucun index ajouté sur `events` ne change ce plan, testé avec `(status, starts_at)` puis `(status, category, starts_at)`.

**Sans filtre de ville**, la table `events` est parcourue en entier :

| Requête de comptage | Sans index | `(status, starts_at)` | `(status, category, starts_at)` |
| --- | --- | --- | --- |
| catégorie + date + prix max, tri date | 10,4 ms · `ALL` 19 671 lignes | 8,2 ms · **non choisi** | **4,2 ms** · `range` 1 386 lignes |
| aucun filtre, tri date | 5,4 ms · `ALL` | 2,6 ms · `range` | 2,5 ms · *skip scan* |

**Index retenu : `(status, category, starts_at)`.** Les égalités viennent d'abord, puis la plage et le tri. Il sert aussi les requêtes sans catégorie, par *skip scan*, car il n'y a que quelques catégories distinctes. Ajouter `(status, starts_at)` en plus n'apporte rien de mesurable.

**k6, script de référence** : la mesure est faite et le résultat est honnête.

| Mesure | p95 | Débit |
| --- | --- | --- |
| Séance 4 (cache) | 692 ms | 19,1 req/s |
| Séance 6, Telescope actif | 759 ms | 18,8 req/s |
| Séance 6, Telescope désactivé, 3 passages | 764 / 793 / 804 ms → **médiane 793 ms** | 18,1 req/s |

**Pas de gain, et même une dégradation**, pour deux raisons mesurées :

1. Le scénario de référence ne touche pas l'index. Il filtre par ville (plan par `venue_id`) et passe par le cache Redis, où la base n'intervient plus.
2. Le coût fixe par requête a augmenté : `/up` passe de 121 ms (séance 4) à 135 ms, sous l'effet des paquets et routes ajoutés depuis (Horizon, Telescope, laboratoire). Sous charge, la machine sature en CPU sur ce coût fixe, et 14 ms de plus par requête suffisent à déplacer le p95.

Conclusion pour la séance 7 : le goulot du scénario de référence est le **démarrage de PHP**, pas la base. Il se traite par la configuration de mesure (OPcache, `php artisan optimize`, `APP_DEBUG=false`, Telescope coupé).

## Outillage (BIL-601)

- **Telescope** : paquet `--dev`, exclu de la découverte automatique (`dont-discover`), enregistré seulement si `APP_ENV=local`. Tableau de bord sur `/telescope`. Avec `APP_ENV=production`, son fournisseur n'est pas chargé.
- **`Model::preventLazyLoading()`** hors production. En **test**, une violation lève une exception et fait échouer la CI. En **local**, elle est journalisée (`Chargement paresseux (N+1 probable)`) au lieu de lever une exception. Sans cela, le tableau de bord d'origine répondait 500 (`Attempted to lazy load [venue]…`) et l'état initial de BIL-602 ne pouvait pas être mesuré.
- **`DB::whenQueryingForLongerThan(500, …)`** : un avertissement dans le journal quand les requêtes d'une même requête HTTP cumulent plus de 500 ms.
