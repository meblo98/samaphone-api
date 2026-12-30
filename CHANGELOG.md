# Journal des changements

Les modifications notables sont consignées par phase et par fonctionnalité.

## En cours

- Projet Laravel 13 / PHP 8.5 initialisé avec Sanctum, Spatie Permission, Pest, Pint, Larastan et Laravel Boost.
- Documentation initiale du domaine et de la sécurité ajoutée ; fondations métier non terminées.
- En cours : reçus PDF privés émis avec l’instantané de la transaction confirmée.

## Fondations de sécurité

- Ajout des tenants, boutiques, memberships et vérification d’isolation par policies.
- Ajout de rôles et permissions Spatie scopés par boutique et création de boutique atomique.

## Authentification

- Ajout de l’inscription atomique du propriétaire et de sa première entreprise/boutique.
- Ajout des routes de session SPA Sanctum pour inscription, connexion, déconnexion et profil courant.
- Ajout de l’UUID public utilisateur, de la normalisation email et de limites de débit pour l’authentification.
- Ajout des tests des sessions, erreurs génériques, hachage des mots de passe, memberships et permissions.

## Clients

- Ajout des fiches client partagées entre boutiques d’un même tenant.
- Ajout de la recherche, des filtres et de la modification protégés par permissions de boutique.
- Ajout des tests d’isolation inter-tenant, de partage inter-boutique et de contrôle des permissions.

## Fournisseurs

- Ajout des fiches fournisseur partagées entre boutiques d’un même tenant.
- Ajout de la recherche, des filtres et des permissions distinctes de création et modification.
- Ajout des tests de portée tenant et de matrice de permissions.

## Catalogue

- Ajout des marques, modèles produits et variantes partagés au niveau tenant.
- Ajout des permissions catalogue par rôle, recherche, stockage/couleur et contrôle des SKU.
- Ajout des tests des associations inter-tenant, du rôle vendeur et des doublons.

## Appareils et IMEI

- Ajout de l’enregistrement des appareils physiques, de leurs variantes, états, coûts et IMEI.
- Ajout de l’unicité par tenant, de l’historique des IMEI remplacés et du mouvement initial atomique.
- Ajout des filtres IMEI/statut et des tests d’isolation et de permissions.

## Inventaire

- Ajout du résumé des quantités par variante et statut et de l’historique paginé des mouvements.
- Ajout des transferts atomiques entre boutiques du même tenant avec contrôle des memberships et verrouillage des appareils.
- Ajout des passages `in_stock` ↔ `inspection` avec motif et snapshots de statut dans l’historique.

## Achats

- Ajout des transactions d’achat confirmées, des lignes liées aux appareils et des mouvements de stock associés.
- Ajout des achats auprès d’un fournisseur ou d’un particulier, avec total XOF calculé côté serveur.
- Ajout d’une clé d’idempotence hachée et limitée à l’utilisateur, au tenant et à la boutique.

## Ventes au détail

- Ajout de la vente atomique d’un appareil avec verrouillage, sortie de stock et mouvement lié à la transaction.
- Ajout du calcul de marge brute à partir du prix de vente et du coût d’acquisition figé.
- Factorisation du contrôle d’idempotence partagé avec les achats.

## Ventes en gros

- Ajout des paniers multi-appareils liés à un revendeur, avec prix par appareil et remises autorisées.
- Ajout du verrouillage et de la confirmation atomique de toutes les sorties de stock.
- Ajout du prix de gros indicatif aux variantes du catalogue.

## Paiements et créances

- Ajout des paiements XOF entrants et sortants, avec méthodes déclaratives, références facultatives et idempotence.
- Ajout du contrôle de solde restant sous verrou transactionnel et des paiements partiels.
- Ajout des créances client, échéances facultatives et mises à jour de solde après encaissement.

## Échanges de téléphones

- Ajout des échanges multi-appareils avec calcul du solde client, de la boutique ou nul en XOF.
- Ajout des reprises en stock ou inspection, des sorties atomiques et des mouvements liés à la transaction.
- Ajout de la conservation de l’identité physique et de l’historique IMEI lors de la reprise d’un appareil déjà vendu.
- Ajout des créances client et décaissements boutique selon le sens du solde, avec routes de liste, création et détail.
- Ajout des tests de permissions, d’isolation, d’idempotence et de rollback.

## Documentation API

- Ajout du contrat OpenAPI 3.1 pour les routes API actuellement actives, incluant la session SPA, le tenant sélectionné, les permissions documentées, l’idempotence et les payloads XOF.

## Tableau de bord

- Ajout des indicateurs shop-scoped de ventes, d’appareils en stock et de créances ouvertes.
- Ajout d’un calcul du chiffre d’affaires qui prend la valeur des appareils sortants d’un échange et conserve le complément dans `total_amount`.
- Ajout de la liste des transactions récentes et d’un contrôle dédié `dashboard.view`.

## Journal d’audit

- Ajout des événements de confirmation pour les transactions et paiements.
- Ajout d’une consultation paginée et filtrable protégée par `audit.view`.
- Limitation des résumés d’audit aux montants et au contexte métier, sans IMEI, référence externe ni donnée personnelle.

## Reçus PDF

- Ajout des reçus privés sur transactions confirmées, avec numéro, instantané immuable, appareils/IMEI et montants.
- Ajout du rendu A4 en français et de l’en-tête HTTP empêchant la mise en cache du PDF.
