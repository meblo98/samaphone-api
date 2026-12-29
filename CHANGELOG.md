# Journal des changements

Les modifications notables sont consignées par phase et par fonctionnalité.

## En cours

- Projet Laravel 13 / PHP 8.5 initialisé avec Sanctum, Spatie Permission, Pest, Pint, Larastan et Laravel Boost.
- Documentation initiale du domaine et de la sécurité ajoutée ; fondations métier non terminées.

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
