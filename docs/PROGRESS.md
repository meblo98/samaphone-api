# Progression API

## Phase 0 — initialisation (en cours)

- Réalisé : Laravel 13.49 généré par `composer create-project`; Sanctum installé via `php artisan install:api`; Spatie Permission 8.6, Larastan 3.16, Pest 4.7, Pint et Laravel Boost installés.
- Réalisé : fuseau par défaut `Africa/Dakar`, locale française, domaines Sanctum et origines CORS explicites, route `GET /api/v1/health`, Compose MySQL/API/Web et workflow CI initial.
- Réalisé : dépôt Git indépendant, branches `main`, `develop`, `feature/project-configuration`; `.env` ignoré par Git.
- Vérification réelle : `vendor/bin/pest --compact` et `php artisan test --compact` passent (3 tests, 4 assertions); Pint passe; Larastan passe avec `--debug` (0 erreur, le worker parallèle ne peut pas ouvrir de socket dans le bac à sable); `composer audit` ne relève aucun avis; `docker compose config --quiet` passe.
- Limite vérifiée : le daemon Docker répond `permission denied` sur `/var/run/docker.sock`, donc aucune image/service n’a été lancée. Le frontend n’a pas encore de lockfile à cause du registre npm inaccessible.
- À faire : implémentation multi-tenant et auth, migrations métier, schéma OpenAPI, installation frontend et démarrage Docker réel.

## Phase 1 — fondations de sécurité (en cours)

- Réalisé : tables tenants, shops et memberships; IDs publics UUID; contexte tenant validé par `X-Tenant-ID` et membership; `ResolveShop` limite les boutiques à tenant + membership actif.
- Réalisé : équipes Spatie scindées par `shop_id`; rôles de boutique owner/manager/seller/cashier/inventory-manager et permissions; création de boutique transactionnelle; policies et ressources minimales.
- Vérification : `php artisan test --compact` passe (11 tests, 23 assertions); `vendor/bin/pint --test --format agent` passe; Larastan passe avec `--debug` (0 erreur).
- Tests d’isolation : sélection tenant par membership, absence d’accès inter-tenant, liste filtrée, création autorisée/refusée et rôle manquant dans une autre boutique.
- À faire : inscription/connexion/logout, rate limit auth, audit logs, tests du rôle super administrateur SaaS, revue complète de la matrice de permissions et opérations d’invitation employés.

## Phases 2 à 5

À commencer après la clôture de la fondation de sécurité. Aucune fonctionnalité commerciale n’est implémentée.
