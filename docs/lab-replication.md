# Lab de réplication MySQL — compte rendu (BIL-503 à BIL-506)

Réalisé le 7 décembre 2026 sur l'environnement Docker du projet, jeu de données `small`.

## 1. Architecture

```
            écritures (DB_HOST=mysql)
  app / queue ─────────────────────────▶ mysql (source, server_id 1)
       │                                      │ binlog ROW + GTID
       │      lectures (DB_READ_HOST)         ▼
       └─────────────────────────────▶ mysql-replica (server_id 2, super_read_only)
```

- Réplication **asynchrone** par GTID (`SOURCE_AUTO_POSITION=1`) : le réplica sait quelles transactions il a déjà appliquées et reprend au bon endroit.
- Laravel sépare lectures et écritures (`config/database.php`) : `read.host` = `DB_READ_HOST` (par défaut `DB_HOST`), `write.host` = `DB_HOST`, `sticky` = `true`. Sans `DB_READ_HOST`, tout va à la source : le reste de l'équipe, la CI et les tests ne voient aucune différence.
- `docker-compose.replication.yml` définit `DB_READ_HOST` pour `app` **et** pour `queue` : les jobs lisent aussi sur le réplica, et c'est là que le retard fait le plus de dégâts.

## 2. Mise en place (BIL-503, BIL-504)

```bash
export COMPOSE_FILE=docker-compose.yml:docker-compose.replication.yml
docker compose down -v && docker compose up -d
sh docker/mysql/replication/start-replica.sh
docker compose exec app php artisan migrate:fresh --seed
```

| Vérification | Résultat |
| --- | --- |
| `SHOW REPLICA STATUS\G` | `Replica_IO_Running: Yes`, `Replica_SQL_Running: Yes`, `Seconds_Behind_Source: 0` |
| Billets / commandes, source | 5 114 / 2 424 |
| Billets / commandes, réplica | 5 114 / 2 424 |
| Écriture directe sur le réplica | `ERROR 1290 (HY000): The MySQL server is running with the --read-only option so it cannot execute this statement` |
| `DB::selectOne('select @@server_id as id')` | **2** (réplica) |
| `DB::connection()->selectFromWriteConnection('select @@server_id as id')` | **1** (source) |
| Suite de tests | inchangée, verte (`DB_READ_HOST` absent en test) |

## 3. Effets d'un retard de 10 secondes (BIL-505)

`STOP REPLICA; CHANGE REPLICATION SOURCE TO SOURCE_DELAY=10; START REPLICA;`

### Scénario 0 — se connecter puis appeler l'API (découvert pendant le lab)

| Instant | Action | Statut |
| --- | --- | --- |
| T+0 s | `POST /auth/tokens` (le jeton est écrit sur la source) | 201 |
| T+0 s | appel avec ce jeton | **401** |
| T+5 s | même appel | **401** |
| T+11 s | même appel | 422 (authentifié ; corps volontairement vide) |

**Cause.** Sanctum cherche le jeton avec une lecture, donc sur le réplica, où il n'existe pas encore. `sticky` ne sert à rien : c'est une autre requête HTTP.
**Parade implémentée.** `App\Models\PersonalAccessToken` (enregistré par `Sanctum::usePersonalAccessTokenModel`) cherche le jeton sur la source (`onWriteConnection()`). Rejoué avec 10 s de retard : **422 dès T+0 s**. L'authentification ne doit tolérer aucun retard, et cette lecture par clé primaire coûte peu à la source.

### Scénario A — créer, publier, relire (requêtes successives)

| Instant | Action | Statut | Explication |
| --- | --- | --- | --- |
| T+0 s | `POST /events` | 201 | Écriture puis relecture **dans la même requête** : `sticky` renvoie la relecture vers la source |
| T+0 s | `POST /events/{id}/publish` | **404** | Nouvelle requête : la liaison de route cherche l'événement sur le réplica, qui ne l'a pas encore |
| T+11 s | `POST /events/{id}/publish` | 200 | Le réplica a reçu l'événement |
| T+11 s | `GET /events/{id}` (public) | **404** | Le réplica voit encore l'événement en brouillon |
| T+22 s | `GET /events/{id}` | 200 | |

**Parades proposées (non implémentées).**
- Back-office organisateur : peu de trafic et des lectures qui suivent des écritures. On peut forcer toutes ses lectures sur la source, avec un middleware qui appelle `DB::connection()->useWriteConnectionWhenReading()` sur les routes authentifiées d'écriture.
- Catalogue public : quelques secondes de retard sont acceptables. Il suffit de le documenter (« publication visible sous quelques secondes »).

**Risque identifié (raisonnement, non mesuré).** La publication vide le cache du catalogue. Si une lecture publique arrive pendant le retard, elle remet en cache la version du réplica, encore sans l'événement, pour 5 minutes (TTL de la liste). Le retard de réplication se trouve alors amplifié par le cache. Parades possibles : différer le vidage (job `afterCommit` avec `delay` supérieur au retard habituel) ou faire lire le remplissage du cache sur la source.

### Scénario B — écrire puis relire dans une seule requête (Tinker)

| `sticky` | Insertion d'une salle, puis `find($id)` immédiat |
| --- | --- |
| `true` | trouvée : après une écriture, la connexion lit sur la source jusqu'à la fin de la requête |
| `false` | **introuvable** : la relecture part sur le réplica |

`sticky` règle donc le cas « j'écris puis je relis » **dans une même requête** (ou un même job), jamais entre deux requêtes.

### Scénario C — un client achète, le worker génère les billets

Achat à 10:22:31 (201 en 166 ms). Le job `GenerateTickets` démarre 2 s plus tard sur le worker, qui lit sur le réplica.

**Observé avant correction.** Le job se termine en **DONE** : Horizon ne montre aucun échec. Pourtant le client reçoit « Vos **0** billet(s) » **sans pièce jointe**.

**Pourquoi le job n'échoue pas.** Laravel recharge le modèle `Order` sérialisé dans le job avec `useWritePdo()` (`SerializesAndRestoresModelIdentifiers`) : la commande est donc trouvée sur la source. En revanche, les **relations** chargées ensuite dans `handle()` (`loadMissing('tickets…')`) partent sur le réplica, où les billets n'existent pas encore. On obtient une collection vide, donc aucun PDF et un e-mail faux. C'est pire qu'un échec, car rien ne le signale.

**Parade implémentée** (`app/Jobs/GenerateTickets.php`) :

1. Commande **et** relations sont lues sur la source. La connexion repasse en `useWriteConnectionWhenReading()` le temps du chargement, puis revient à la normale dans un `finally` : le worker traite d'autres jobs, qui doivent continuer à lire sur le réplica.
2. **Garde-fou.** Une commande payée sans billet lève une exception : le job échoue, il est réessayé (backoff 10 s, 60 s, 300 s), et l'erreur devient visible dans Horizon au lieu de partir dans un e-mail.

**Après correction**, même scénario : DONE en 430 ms, e-mail « Vos 2 billet(s) » avec **2 PDF** en pièces jointes. Deux tests couvrent le garde-fou et le retour de la connexion à la normale.

**Quand ne pas lire sur la source ?** Pour les lectures massives qui tolèrent le retard (catalogue, statistiques, exports) : les envoyer à la source annule le bénéfice du réplica et recharge le serveur qui porte les écritures. On réserve la source aux lectures qui **suivent immédiatement une écriture** et dont le résultat engage (authentification, paiement, génération de billets).

## 4. Panne du réplica (BIL-506)

`docker compose stop mysql-replica`

| Point d'entrée | Statut | Remarque |
| --- | --- | --- |
| `GET /api/v1/events/1`, `GET /api/v1/events?…` | **500** | `getaddrinfo for mysql-replica failed` |
| `POST /api/v1/auth/tokens` | **500** | Une écriture… précédée d'une lecture : chercher l'utilisateur par e-mail |
| `DELETE /api/v1/auth/tokens/current` | **500** | La recherche du jeton passait alors par le réplica (mesure faite avant la parade du scénario 0) ; même avec elle, l'utilisateur du jeton est chargé sur le réplica |
| `/horizon`, `/up` | 200 | Horizon s'appuie sur Redis, et `/up` ne touche pas la base : **ils ne détectent pas la panne** |

Presque toute l'API tombe : avec le split lecture/écriture, le réplica devient un point de défaillance aussi critique que la source. Les jobs qui lisent la base échouent puis sont réessayés : les délais de backoff couvrent une courte panne.

**Reprise.** Pendant la panne, des écritures ont lieu sur la source (mise à jour de tous les événements, création de salles).

- **La réplication ne reprend pas seule.** Après `docker compose start mysql-replica`, on lit `Replica_IO_Running: No`, `Replica_SQL_Running: No`. Le réplica est lancé avec `--skip-replica-start=ON` (fichier du lab), qui évite qu'il reparte avant que l'on vérifie son état.
- Après `START REPLICA`, les GTID font le reste : le réplica demande à la source les transactions qui lui manquent. **Rattrapage complet en 2 s** (démarrage de MySQL compris), sans aucune reconfiguration.
- Sur un vrai serveur, on retirerait `--skip-replica-start` pour une reprise automatique, au prix de cette vérification.

**Stratégie de repli proposée.**

1. **Détection.** Un contrôle de santé qui interroge **les deux** connexions et `Seconds_Behind_Source` ; le `/up` actuel ne suffit pas.
2. **Bascule.** Si le réplica est absent ou trop en retard (par exemple plus de 30 s), on envoie les lectures vers la source : on vide `DB_READ_HOST` puis `php artisan config:cache`. Une solution plus robuste passe par un proxy SQL (ProxySQL, MySQL Router) qui retire le réplica tout seul. Attention : Laravel choisit un hôte au hasard dans `read.host` **sans** bascule automatique, donc lister les deux hôtes ne protège pas.
3. **Capacité.** La source doit pouvoir absorber seule toutes les lectures pendant la panne : à vérifier par un test de charge (séance 7).
4. **Retour.** Une fois le réplica rattrapé (`Seconds_Behind_Source: 0`), on renvoie les lectures vers lui.

## 5. Fin du lab

Le retard est remis à 0 (`SOURCE_DELAY=0`, vérifié : `SQL_Delay: 0`, `Seconds_Behind_Source: 0`).

> Le réplica est une copie, pas une sauvegarde : un `DELETE` malheureux sur la source est rejoué fidèlement sur le réplica en quelques millisecondes.
