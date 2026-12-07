# Fiabilité de l'achat — preuves (BIL-406)

Mesures réalisées le 7 décembre 2026 sur l'environnement Docker du projet (jeu `small`, compte `client@tickethub.test`).

## 1. Aucune survente sous forte concurrence

**Protocole.** Une catégorie de 10 places sur un événement publié ; `k6/oversell.js` lance 50 achats simultanés d'un billet (50 utilisateurs virtuels, une itération chacun), chacun avec sa propre `Idempotency-Key`.

```bash
docker run --rm -i --network billetterie-solution_default -e BASE_URL=http://app:8080 \
  -e CATEGORY_ID=<id> -e TOKEN=<jeton client> -v "$PWD":/work -w /work grafana/k6 run k6/oversell.js
docker compose exec mysql mysql -ubilletterie -psecret billetterie \
  -e "select count(*) from tickets where ticket_category_id = <id>"
```

**Résultats.**

| Version du code | Réponses 201 | Réponses 409 | Billets en base | Verdict |
| --- | --- | --- | --- | --- |
| Avec `lockForUpdate()` (code livré) | 10 | 40 | **10** | ✅ aucune survente |
| Témoin : même code **sans** le verrou | 20 | 30 | **20** | ❌ 10 places vendues deux fois |

**Explication.** Sans verrou, plusieurs transactions lisent « il reste 1 place » avant que l'une d'elles n'ait inséré son billet : elles insèrent toutes. `lockForUpdate()` pose un verrou exclusif sur la ligne de la catégorie jusqu'au commit ; les achats de la même catégorie passent donc un par un, et chacun recompte les billets après le précédent.

**Coût.** Les achats d'une même catégorie sont sérialisés : sur ce test, durée médiane 1,9 s par requête (50 achats en file d'attente sur une seule ligne). Les achats de catégories différentes ne se bloquent pas entre eux.

**Piège rencontré.** Relancer le script avec des clés `oversell-${__VU}-${__ITER}` rejoue les clés du run précédent : avec un corps différent (autre catégorie), l'API répond 422. Le script ajoute donc un identifiant d'exécution aux clés (`RUN_ID`).

## 2. Reprise après une panne du serveur d'e-mails

**Protocole.** `docker compose stop mailpit`, puis un achat d'un billet.

**Observé dans les journaux du worker** (`docker compose logs queue`) :

```
08:28:33 App\Jobs\GenerateTickets ... RUNNING
08:28:33 App\Jobs\GenerateTickets ... 168.70ms FAIL    ← 1er essai
08:28:45 App\Jobs\GenerateTickets ... 131.74ms FAIL    ← 2e essai, 10 s plus tard (backoff[0])
08:29:45 App\Jobs\GenerateTickets ...  23.38ms FAIL    ← 3e essai, 60 s plus tard (backoff[1])
```

- L'achat a répondu **201 en 149 ms** : la panne d'e-mail ne touche pas le client.
- Le 3e essai ne dure que 23 ms : les PDF produits au 1er essai sont réutilisés (le job est idempotent).
- Après le 3e échec, le job est dans `failed_jobs` (`php artisan queue:failed`) et `failed()` journalise l'alerte :
  `Envoi des billets impossible {"order_id":2486,"error":"Connection could not be established with host \"mailpit:1025\" …"}`

**Reprise.** `docker compose start mailpit`, puis `php artisan queue:retry all` : le job repasse en 32 ms et l'e-mail arrive dans Mailpit avec le billet en pièce jointe. `queue:failed` est de nouveau vide.

## 3. Idempotence

Couverte par les tests `PurchaseTicketsTest` : même clé et même corps → même commande (en-tête `Idempotent-Replayed: true`), aucun billet ni job supplémentaire ; même clé et corps différent → 422 ; sans clé → 400 ; deux clients peuvent utiliser la même clé. Une course entre deux requêtes portant la même clé est arbitrée par l'index unique `(user_id, idempotency_key)`.

## 4. Supervision avec Horizon (séance 5, BIL-501)

Le service `queue` exécute `php artisan horizon` : un superviseur, files `tickets` puis `default`, 3 essais, `timeout` de 130 s, supérieur aux 120 s du job. Le tableau de bord `/horizon` est ouvert en local ; ailleurs, seule la gate `viewHorizon` (administrateurs) y donne accès.

**Échec puis relance depuis le tableau de bord** (7 décembre 2026) :

1. `GenerateTickets` est lancé sur une commande payée sans billet. Le garde-fou lève une exception : FAIL à 10:28:03, 10:28:15 (+10 s) et 10:29:15 (+60 s).
2. Le job apparaît dans « Failed Jobs » (`/horizon/api/jobs/failed`) avec l'exception `RuntimeException: Commande 2427 sans billet…`.
3. On corrige les données (un billet ajouté), puis on clique « Retry », c'est-à-dire `POST /horizon/api/jobs/retry/{id}` (200). Le job repasse en DONE en 267 ms et l'e-mail part avec son billet.

## 5. Annulation et remboursements par lot (BIL-502)

Annulation réelle d'un événement de 48 commandes payées (jeu `full`) : **202 en 156 ms** avec l'identifiant du lot. Moins de 2 s plus tard, `GET …/cancellation` renvoie `48/48 traités, 0 en échec, 100 %, terminé`. Les commandes passent en `refunded` ; chaque client reçoit un e-mail. `RefundOrder` verrouille la commande et ne fait rien si elle n'est plus `paid` : le relancer ne rembourse pas deux fois.
