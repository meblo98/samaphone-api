# Progression API

## Phase 0 — initialisation (en cours)

- Réalisé : Laravel 13.49 généré par `composer create-project`; Sanctum installé via `php artisan install:api`; Spatie Permission 8.6, Larastan 3.16, Pest 4.7, Pint et Laravel Boost installés.
- Réalisé : fuseau par défaut `Africa/Dakar`, locale française, domaines Sanctum et origines CORS explicites, route `GET /api/v1/health`, Compose MySQL/API/Web et workflow CI initial.
- Réalisé : dépôt Git indépendant, branches `main`, `develop`, `feature/project-configuration`; `.env` ignoré par Git.
- Vérification réelle : `vendor/bin/pest --compact` et `php artisan test --compact` passent (3 tests, 4 assertions); Pint passe; Larastan passe avec `--debug` (0 erreur, le worker parallèle ne peut pas ouvrir de socket dans le bac à sable); `composer audit` ne relève aucun avis; `docker compose config --quiet` passe.
- Limite vérifiée : le daemon Docker répond `permission denied` sur `/var/run/docker.sock`, donc aucune image/service n’a été lancée. Le frontend n’a pas encore de lockfile à cause du registre npm inaccessible.
- À faire : implémentation multi-tenant et auth, migrations métier, schéma OpenAPI, installation frontend et démarrage Docker réel.

## Phases 1 à 5

En attente. Aucune isolation tenant ni fonctionnalité commerciale ne doit être considérée implémentée à ce stade.
