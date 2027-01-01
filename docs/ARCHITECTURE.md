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

## Invitations d’employés

Une invitation appartient à un tenant et peut cibler plusieurs boutiques auxquelles l’invitant a accès. Seul le rôle propriétaire peut inviter, et le rôle propriétaire ne peut pas être attribué par invitation. Le jeton aléatoire expire après sept jours, son hash SHA-256 seul est stocké, le renvoi le remplace et la révocation l’invalide. L’acceptation crée ou rattache un compte et active ses adhésions dans une transaction, avec un rôle de boutique précis et des événements d’audit sans jeton ni adresse e-mail.

Voir [ADR 0001](adr/0001-stack-et-isolation.md) pour les décisions initiales. Les composants métier sont encore en construction.
