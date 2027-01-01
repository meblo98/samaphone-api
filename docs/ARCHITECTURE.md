# Architecture

## Socle

- Laravel 13 / PHP 8.5, REST JSON sous `/api/v1`.
- Sanctum stateful pour l’application SPA ; aucune API opérateur de paiement.
- MySQL en environnement partagé de production ; SQLite est réservé aux premiers tests locaux.
- Vue 3 et TypeScript vivent dans le dépôt frère `samaphone-web`.

## Couches visées

Routes versionnées → middleware d’authentification et contexte tenant → Form Requests / Policies → contrôleurs fins → services métier transactionnels → modèles et API Resources. Les opérations commerciales émettent mouvements de stock, paiements et journaux d’audit dans une même transaction SQL.

## Frontières

Le serveur déduit le tenant et les boutiques autorisées à partir des memberships de l’utilisateur. Les identifiants publics sont opaques quand une ressource est exposée. L’API ne traite pas un `tenant_id` client comme une autorisation.

## Paramètres de boutique et reçus

Les coordonnées, identifiants commerciaux, moyens de paiement, préfixe de facture et valeurs de reçu sont modifiables par un propriétaire ou un manager de la boutique. Les logos acceptent uniquement JPEG, PNG ou WebP jusqu’à 2 Mio, sont stockés sur le disque privé et servis par une route autorisée. Les reçus émis prennent un instantané des paramètres; une modification ultérieure ne réécrit pas un reçu déjà émis.

Voir [ADR 0001](adr/0001-stack-et-isolation.md) pour les décisions initiales. Les composants métier sont encore en construction.
