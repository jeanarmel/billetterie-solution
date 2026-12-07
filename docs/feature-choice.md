# Fonctionnalité au choix — Liste d'attente

Exemple de corrigé : chaque équipe choisit la sienne.

- **Besoin** : quand une catégorie est complète, un client s'inscrit sur liste d'attente ; si une place se libère (commande annulée ou remboursée), le premier inscrit est prévenu et dispose de 30 minutes pour acheter.
- **Endpoints** : `POST /api/v2/ticket-categories/{category}/waitlist` (s'inscrire), `DELETE …/waitlist` (se désinscrire), `GET /api/v2/me/waitlists` (mes inscriptions).
- **Règles** : inscription possible seulement si la catégorie est complète ; une seule inscription par client et par catégorie ; l'offre expire après 30 minutes et passe au suivant (job planifié).
- **Erreurs** : 409 si la catégorie n'est pas complète ; 409 si déjà inscrit ; 403 pour un organisateur ; 404 catégorie inconnue.
- **Lien avec le module** : job et notification (séance 4), verrou pour attribuer une place libérée à un seul client, test de concurrence.
