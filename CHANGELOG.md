# Changelog

## v1 et v2 — séance 5

### Ajouté

- `POST /api/v1/events/{event}/cancel` : annule un événement et rembourse les commandes payées par lot (réponse **202**).
- `GET /api/v1/events/{event}/cancellation` : avancement des remboursements (total, traités, échecs, pourcentage).

## v1 et v2 — séance 4

### Ajouté

- `POST /api/v1/orders` : achat de billets, en-tête `Idempotency-Key` obligatoire ; 409 si places insuffisantes.

## v2 — séance 3

### Ajouté

- `GET /api/v2/events` et `GET /api/v2/events/{event}`.

### Changement cassant (v1 → v2)

Les montants deviennent des objets en **plus petite unité de la devise** (ISO 4217), au lieu de chaînes décimales :

| v1 | v2 |
| --- | --- |
| `"price_from": "15000.00"` | `"price_from": { "amount": 15000, "currency": "XOF" }` |
| `"price": "15000.00", "currency": "XOF"` | `"price": { "amount": 15000, "currency": "XOF" }` |

Le XOF n'a pas de sous-unité : `amount` est en francs. Pour l'euro, il serait en centimes (`19.99` → `1999`).

### Déprécié

- **v1** : dépréciée le 1er février 2027, supprimée le **30 avril 2027**. Chaque réponse v1 porte les en-têtes `Deprecation`, `Sunset` et `Link: <…/api/v2/…>; rel="successor-version"`.

## v1 — séances 1 et 2

- Catalogue paginé, filtrable (ville, catégorie, dates, budget, disponibilité), triable, recherche plein texte.
- Détail d'un événement avec les places restantes.
- Erreurs au format Problem Details (RFC 9457).
- Jetons Sanctum, gestion des événements par les organisateurs, limitation de débit.
