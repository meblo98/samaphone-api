# SamaPhone Pro API

API Laravel 13 destinée au MVP de SamaPhone Pro, un outil de gestion pour vendeurs de téléphones au Sénégal. Le backend expose une API REST versionnée sous `/api/v1`. Les montants sont en XOF entiers et le fuseau métier est `Africa/Dakar`.

## État du projet

Les fondations Laravel, Sanctum, Spatie Permission, Pest, Pint et Larastan sont installées. `develop` contient l’authentification SPA, l’isolation multi-tenant, le catalogue, l’inventaire, les achats, les ventes, les paiements, les échanges, l’audit et les reçus. Des branches locales distinctes poursuivent les retours, remboursements, invitations et paramètres de boutique; elles ne sont pas encore intégrées. Voir [docs/PROGRESS.md](docs/PROGRESS.md).

## Développement local

Pré requis : PHP 8.5+ avec extensions PDO, GD et ZIP, Composer 2+, MySQL 8+ (ou SQLite pour le développement isolé).

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Pour utiliser MySQL, renseigner les variables `DB_*` du fichier `.env`. `SAMAPHONE_FRONTEND_URL` définit la base des liens d’invitation envoyés par e-mail. L’environnement de démonstration n’est pas une configuration de production.

## Vérifications

```bash
vendor/bin/pest
vendor/bin/pint --test
vendor/bin/phpstan analyse
composer audit
```

## Branches

`main` contient l’initialisation, `develop` sert d’intégration et les fonctionnalités sont développées dans des branches `feature/*` dédiées. `origin` pointe vers `https://github.com/meblo98/samaphone-api`; les branches métier locales attendent l’accès GitHub en écriture.

## Documentation

La conception, les flux métier, la sécurité, les tests et la feuille de route sont documentés dans [`docs/`](docs/).
