# 001 — Stratégie de pagination

- Statut : acceptée
- Date : séance 1

## Contexte

Le catalogue public et les exports de billets n'ont pas les mêmes besoins. La table `tickets` compte environ 515 000 lignes en jeu `full`.

## Mesures

Table `tickets`, 15 lignes par page, jeu `full`, Mac de développement, OPcache désactivé, médiane de 3 appels via Tinker.

| Stratégie | Page 1 | Page 20 000 (≈ ligne 300 000) |
| --- | --- | --- |
| `paginate()` (offset) | 33 ms | 75 ms |
| `cursorPaginate()` | 1 ms | 1 ms |

À titre de comparaison, la même page 20 000 triée sur une colonne **non indexée** prend 186 ms : la pagination offset coûte d'autant plus que le tri ne s'appuie pas sur un index.

Observations :

- l'offset reste correct sur les premières pages, mais son coût croît avec la profondeur : MySQL lit puis jette les 300 000 lignes précédentes ;
- `paginate()` exécute aussi un `count(*)` sur toute la table à chaque page, d'où les 33 ms dès la page 1 ;
- le curseur reprend après le dernier `id` vu grâce à la clé primaire : temps constant, pas de `count`.

## Décision

- **Catalogue public** (`GET /api/v1/events`) : `paginate()`. Le volume filtré est faible (quelques centaines d'événements à venir), l'application mobile affiche un total et des numéros de page, et personne ne va à la page 20 000.
- **Export de billets** (organisateur, contrôle d'accès) : `cursorPaginate()` ou `lazyById()`. On parcourt tout séquentiellement, le total est inutile et la profondeur est réelle.

## Conséquences

- Le tri du catalogue doit rester déterministe (tri secondaire sur `id`) pour que deux pages ne se chevauchent pas.
- Un curseur interdit de sauter à une page donnée : à ne pas utiliser là où l'utilisateur a besoin de numéros de page.
