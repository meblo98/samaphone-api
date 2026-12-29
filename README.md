# SamaPhone Pro API

API Laravel 13 destinée au MVP de SamaPhone Pro, un outil de gestion pour vendeurs de téléphones au Sénégal. Le backend expose une API REST versionnée sous `/api/v1`. Les montants sont en XOF entiers et le fuseau métier est `Africa/Dakar`.

## État du projet

Les fondations Laravel, Sanctum, Spatie Permission, Pest, Pint et Larastan sont installées. L’authentification SPA, l’isolation multi-tenant, les fiches clients/fournisseurs, le catalogue, le suivi IMEI, la gestion d’inventaire, les achats, les ventes retail/wholesale et les paiements/créances sont implémentés. Les échanges et remboursements restent en cours. Voir [docs/PROGRESS.md](docs/PROGRESS.md).

## Développement local

Pré requis : PHP 8.5+, Composer 2+, MySQL 8+ (ou SQLite pour le développement isolé).

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Pour utiliser MySQL, renseigner les variables `DB_*` du fichier `.env`. L’environnement de démonstration n’est pas une configuration de production.

## Vérifications

```bash
vendor/bin/pest
vendor/bin/pint --test
vendor/bin/phpstan analyse
composer audit
```

## Branches

`main` contient l’initialisation, `develop` sert d’intégration et les fonctionnalités sont développées dans des branches `feature/*` dédiées. Aucun dépôt distant n’est configuré.

## Documentation

La conception, les flux métier, la sécurité, les tests et la feuille de route sont documentés dans [`docs/`](docs/).
