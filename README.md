# TicketHub — API de billetterie (dépôt de départ)

Projet fil rouge du module **Back-end avancé : Laravel, API et données** (IFRAN · B3 DEV).

Vous construisez, en équipe, l'API back-end d'une plateforme de billetterie d'événements : concerts, matchs, conférences. Ce dépôt fournit le socle : Laravel, l'environnement Docker, le modèle de données et un jeu de données volumineux. **Aucun endpoint n'est encore écrit** : c'est votre travail, séance après séance.

## Démarrage

Prérequis : Docker Desktop (ou Docker Engine + Compose v2) et Git. Rien d'autre à installer : PHP, Composer, MySQL et Redis tournent dans les conteneurs.

```bash
git clone <url-du-depot> billetterie && cd billetterie
cp .env.example .env
docker compose up -d                                   # app, queue, mysql, redis, mailpit
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed     # jeu « small », moins d'une seconde
```

Vérifications :

- `docker compose ps` : les 5 services sont démarrés (`app`, `mysql` et `redis` en `healthy`) ;
- http://localhost:8000/up répond 200 ;
- `docker compose exec app composer check` passe (Pint, Larastan, Pest).

Comptes de démonstration et jetons : `POST /api/v1/auth/tokens` avec `email`, `password` et `device_name` (voir les comptes plus bas).

Documentation de l'API (OpenAPI, générée par Scramble) : http://localhost:8000/docs/api — spécification brute : `/docs/api.json`.

Cache et files de tâches passent par Redis. Le service `queue` exécute les jobs sous **Horizon** (tableau de bord : http://localhost:8000/horizon ; billets PDF et e-mails visibles sur http://localhost:8025) ; après une modification d'un job, `docker compose exec queue php artisan horizon:terminate` (le service redémarre seul). Après un seed, videz le cache : `docker compose exec app php artisan cache:clear`.

Jeu de données complet pour les mesures : `docker compose exec -e SEED_SCALE=full app php artisan migrate:fresh --seed`.

Sous Linux, renseignez `USER_ID` et `GROUP_ID` dans `.env` (`id -u`, `id -g`) avant le premier `up`, pour que les fichiers créés dans le conteneur vous appartiennent.

**Contribution** : `main` est protégée. Une branche par ticket (`bil-103-liste-evenements`), une pull request relue par un autre membre, `composer check` vert avant fusion.

## Ce que contient le dépôt

| Élément | Détail |
| --- | --- |
| Framework | Laravel 13, PHP 8.4 |
| Environnement | Docker Compose : `app` (PHP-FPM + Nginx), `mysql` (8.4), `redis` (7), `mailpit` |
| Authentification | Laravel Sanctum installé (utilisé à partir de la séance 3) |
| Tests | Pest, sur une base MySQL dédiée `billetterie_testing` |
| Qualité | Laravel Pint (preset `laravel`), Larastan niveau 5 (`phpstan.neon`) |
| Routes | Toutes les routes d'API sont sous `/api/v1`, à déclarer dans `routes/api_v1.php` |

### Adresses utiles

| Service | Adresse |
| --- | --- |
| API | http://localhost:8000 (santé : `/up`) |
| Mailpit (e-mails envoyés) | http://localhost:8025 |
| MySQL depuis votre machine | `127.0.0.1:3307`, base `billetterie`, utilisateur `billetterie`, mot de passe `secret` |
| Redis depuis votre machine | `127.0.0.1:6380` |

Un port est déjà pris sur votre machine ? Changez `APP_PORT`, `FORWARD_DB_PORT`… dans `.env`.

> **Sous Linux** : renseignez `USER_ID` et `GROUP_ID` dans `.env` avec le résultat de `id -u` et `id -g`, puis reconstruisez l'image (`docker compose build app`). Sinon, les fichiers créés par `artisan` appartiendront à un autre utilisateur.

## Modèle de données

```
users ──< events >── venues
  │         │
  │         └──< ticket_categories ──< tickets >── orders >── users
  └──< orders
```

| Table | Contenu | Points d'attention |
| --- | --- | --- |
| `users` | Utilisateurs, avec un `role` : `customer`, `organizer`, `admin` | Enum `App\Enums\UserRole` |
| `venues` | Lieux : nom, ville, capacité | |
| `events` | Événements : `title`, `category`, `status`, `starts_at`, `organizer_id`, `venue_id` | `status` : `draft`, `published`, `cancelled` |
| `ticket_categories` | Catégories de billets d'un événement : `name`, `price`, `currency` (XOF), `quota` | Places restantes = `quota` − nombre de billets émis |
| `orders` | Commandes d'un client pour un événement : `status`, `total`, `paid_at` | `status` : `pending`, `paid`, `cancelled`, `refunded` |
| `tickets` | Billets émis : `code` (UUID encodé dans le QR), `holder_name`, `scanned_at` | |

Les relations Eloquent sont déclarées dans `app/Models` (par exemple `Event::venue()`, `Event::ticketCategories()`, `Event::tickets()`, `TicketCategory::tickets()`).

## Données

### Comptes de démonstration

Mot de passe commun : `password`.

| Rôle | E-mail |
| --- | --- |
| Administrateur | `admin@tickethub.test` |
| Organisateur | `organisateur@tickethub.test` |
| Client | `client@tickethub.test` |

### Volume du jeu de données

La variable `SEED_SCALE` du fichier `.env` choisit le volume généré par `php artisan migrate --seed` :

| Valeur | Volume | Durée indicative |
| --- | --- | --- |
| `small` (par défaut) | ~500 utilisateurs, 200 événements, ~5 000 billets | quelques secondes |
| `full` | ~200 000 utilisateurs, 20 000 événements, ~500 000 billets | 20 s à 2 min selon la machine |

Travaillez au quotidien en `small`. Passez en `full` pour les mesures de performance :

```bash
docker compose exec -e SEED_SCALE=full app php artisan migrate:fresh --seed
```

Le jeu de données est déterministe : deux équipes qui lancent le même seed obtiennent les mêmes données, ce qui rend vos mesures comparables.

### Factories pour les tests

Chaque modèle a sa factory, avec des états prêts à l'emploi :

```php
User::factory()->organizer()->create();
Event::factory()->published()->upcoming()->create();
Event::factory()->draft()->create();
Event::factory()->past()->create();
TicketCategory::factory()->quota(1)->for($event)->create();
Order::factory()->paid()->create();
Ticket::factory()->scanned()->create();
```

## Commandes courantes

Toutes les commandes PHP s'exécutent **dans le conteneur** `app` :

```bash
docker compose exec app php artisan test           # tests Pest
docker compose exec app ./vendor/bin/pint           # formatage du code
docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G   # analyse statique
docker compose exec app php artisan tinker          # console interactive
docker compose exec app php artisan route:list --path=api
```

## Lab de réplication (séance 5)

Le fichier `docker-compose.replication.yml` ajoute un réplica MySQL (`mysql-replica`, port `3308`) branché sur la source par réplication GTID. Le mode d'emploi est dans l'énoncé de la séance 5 ; le script `docker/mysql/replication/start-replica.sh` démarre la réplication.

## Architecture attendue

Chaque endpoint suit le même découpage (voir l'énoncé de la séance 1) :

| Couche | Rôle | Emplacement |
| --- | --- | --- |
| Route | URL versionnée vers un contrôleur | `routes/api_v1.php` |
| Form Request | Validation de l'entrée (422 si invalide) | `app/Http/Requests/Api/V1/` |
| Action | Logique métier, indépendante de HTTP | `app/Actions/` |
| API Resource | Format de la réponse JSON : le contrat | `app/Http/Resources/V1/` |

## Lab de réplication (séance 5)

```bash
export COMPOSE_FILE=docker-compose.yml:docker-compose.replication.yml
docker compose down -v && docker compose up -d
sh docker/mysql/replication/start-replica.sh
docker compose exec app php artisan migrate:fresh --seed
```

Compte rendu et parades : `docs/lab-replication.md`. Pour revenir à l'environnement normal : `unset COMPOSE_FILE && docker compose up -d --remove-orphans`.
