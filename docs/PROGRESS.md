# Progression API

## Phase 0 — initialisation (en cours)

- Réalisé : Laravel 13.49 généré par `composer create-project`; Sanctum installé via `php artisan install:api`; Spatie Permission 8.6, Larastan 3.16, Pest 4.7, Pint et Laravel Boost installés.
- Réalisé : fuseau par défaut `Africa/Dakar`, locale française, domaines Sanctum et origines CORS explicites, route `GET /api/v1/health`, Compose MySQL/API/Web et workflow CI initial.
- Réalisé : dépôt Git indépendant, branches `main`, `develop`, `feature/project-configuration`; `.env` ignoré par Git.
- Vérification réelle : `vendor/bin/pest --compact` et `php artisan test --compact` passent (3 tests, 4 assertions); Pint passe; Larastan passe avec `--debug` (0 erreur, le worker parallèle ne peut pas ouvrir de socket dans le bac à sable); `composer audit` ne relève aucun avis; `docker compose config --quiet` passe.
- Limite vérifiée : le daemon Docker répond `permission denied` sur `/var/run/docker.sock`, donc aucune image/service n’a été lancée. Le frontend n’a pas encore de lockfile à cause du registre npm inaccessible.
- À faire : autres migrations métier, installation frontend et démarrage Docker réel.

## Phase 1 — fondations de sécurité (en cours)

- Réalisé : tables tenants, shops et memberships; IDs publics UUID; contexte tenant validé par `X-Tenant-ID` et membership; `ResolveShop` limite les boutiques à tenant + membership actif.
- Réalisé : équipes Spatie scindées par `shop_id`; rôles de boutique owner/manager/seller/cashier/inventory-manager et permissions; création de boutique transactionnelle; policies et ressources minimales.
- Vérification : `php artisan test --compact` passe (11 tests, 23 assertions); `vendor/bin/pint --test --format agent` passe; Larastan passe avec `--debug` (0 erreur).
- Tests d’isolation : sélection tenant par membership, absence d’accès inter-tenant, liste filtrée, création autorisée/refusée et rôle manquant dans une autre boutique.
- Réalisé sur `feature/authentication` : inscription atomique du propriétaire, du tenant et de la boutique initiale; connexion/logout Sanctum stateful; ressource `/auth/me`; UUID public utilisateur; normalisation email; mot de passe confirmé, long et avec lettres/chiffres; limites de débit login et inscription.
- Vérification réelle auth : `php artisan test --compact` passe (17 tests, 56 assertions); `vendor/bin/pint --dirty --format agent` passe; `vendor/bin/phpstan analyse --debug --no-progress` passe (0 erreur).
- Intégrée dans `develop` par le commit `ab37e79` (branche conservée `feature/authentication`).
- À faire : tests du rôle super administrateur SaaS, revue complète de la matrice de permissions et opérations d’invitation employés.

## Phase 2 — gestion commerciale (en cours)

- Réalisé sur `feature/customer-management` : fiches client partagées dans le tenant, types particulier/revendeur, recherche, filtres, activation/désactivation et lecture/modification protégées par permission shop.
- Vérification ciblée : `php artisan test --compact tests/Feature/CustomerManagementTest.php` passe (6 tests, 29 assertions). Suite complète : 23 tests, 85 assertions; Pint passe; Larastan passe (0 erreur).
- Tests couvrent le partage entre deux boutiques, l’isolation tenant, l’ignorance d’un `tenant_id` fourni, les droits caissier et les validations.
- Réalisé sur `feature/supplier-management` : fiches fournisseurs partagées dans le tenant, recherche, filtres et modification protégée par permissions shop.
- Vérification ciblée : `php artisan test --compact tests/Feature/SupplierManagementTest.php` passe (6 tests, 26 assertions); Pint passe; Larastan passe (0 erreur).
- Tests couvrent le partage inter-boutique, l’isolation tenant, les champs validés, le rôle inventory-manager et le refus aux caissiers.
- Réalisé sur `feature/product-catalog` : marques, modèles produits, variantes, recherches, UUID publics, SKU unique par tenant et autorisations catalogue par rôle.
- Vérification ciblée : `php artisan test --compact tests/Feature/ProductCatalogTest.php` passe (7 tests, 30 assertions); Pint passe; Larastan passe (0 erreur).
- Réalisé sur `feature/imei-tracking` : appareils liés aux variantes, un ou deux IMEI, unicité par tenant, remplacement historisé et mouvement d’entrée initial atomique.
- Vérification ciblée : `php artisan test --compact tests/Feature/DeviceImeiTest.php` passe (6 tests, 33 assertions); Pint passe; Larastan passe (0 erreur).
- Réalisé sur `feature/inventory-management` : résumé du stock par variante/statut, historique filtrable, transferts atomiques entre boutiques membres du même tenant et ajustements `in_stock` ↔ `inspection` avec motif et snapshots de statut.
- Vérification ciblée inventaire : 5 tests, 29 assertions; achats : 5 tests, 30 assertions; ventes retail : 4 tests, 27 assertions; ventes wholesale : 5 tests, 27 assertions; paiements/créances : 5 tests, 32 assertions. Suite backend complète passe (66 tests, 319 assertions); Pint passe; Larastan passe (0 erreur). `route:list --path=api/v1/shops` confirme 44 routes.
- À faire : remboursements/retours, annulation compensatoire et intégration frontend.

## Phases 3 à 5

### Phase 3 — moteur de transactions (en cours)

- Réalisé sur `feature/purchase-management` : transactions d’achat confirmées depuis un fournisseur ou un particulier, calcul serveur du total XOF, création atomique des appareils/IMEI/lignes/mouvements et lecture de l’historique.
- Ajout de l’idempotence avec empreinte hachée et portée utilisateur/tenant/boutique; une répétition identique reprend la transaction, une clé réutilisée avec contenu différent retourne `409`.
- Réalisé sur `feature/retail-sales` : vente d’un appareil disponible, verrouillage transactionnel, sortie de stock et marge calculée depuis le coût figé; contrôles client/tenant et permissions vendeur.
- Réalisé sur `feature/wholesale-sales` : panier multi-appareils physiques pour revendeur, prix négociés par appareil, remises par ligne réservées aux rôles autorisés et confirmation atomique de toutes les sorties.
- Réalisé sur `feature/payment-management` : paiements entrants/sortants, plusieurs règlements, idempotence, refus du dépassement du solde, statuts de paiement indépendants et créances avec échéance.
- Vérification ciblée paiements/créances : 5 tests, 32 assertions; suite backend complète passe (66 tests, 319 assertions); Pint et Larastan passent.
- Réalisé sur `feature/phone-exchange` : échanges multi-appareils dans les deux sens, calcul du complément XOF, créance client ou décaissement boutique, état d’entrée en stock/inspection, reprise d’un appareil déjà vendu sur son enregistrement existant, mouvements et idempotence.
- Vérification ciblée échange : 7 tests, 46 assertions couvrant les deux sens du solde, l’équilibre, l’IMEI historisé, le rollback, l’idempotence et l’isolation client.
- Vérification complète après échange : 73 tests, 365 assertions; Pint passe; Larastan passe (0 erreur); `route:list` montre 47 routes shop-scoped; `git diff --check` passe.
- Intégrée dans `develop` par `798a426` (commit de fonctionnalité `7ce6551`); aucun push distant.
- À faire : remboursements/retours, annulation compensatoire et reçus.

### Documentation API

- Réalisé sur `feature/api-documentation` : contrat OpenAPI 3.1 dans `docs/openapi.yaml` couvrant les routes `/api/v1` actuellement exposées, la session SPA Sanctum, le contexte tenant/boutique, les payloads métier, les erreurs et l’idempotence.
- Vérification réelle avant tableau de bord : PyYAML parse le contrat; toutes les références locales et variables de chemin sont résolues; 52 operationIds uniques correspondaient aux routes actives.
- Intégrée dans `develop` par `7025613` (commit de fonctionnalité `42435df`); aucun push distant.

### Tableau de bord

- Réalisé sur `feature/dashboard` : route shop-scoped protégée par `dashboard.view`, indicateurs XOF et stock du jour, créances ouvertes, et huit transactions récentes au maximum.
- La valeur des sorties d’échange est comptée comme chiffre d’affaires; le complément financier reste présenté séparément.
- Vérification ciblée dashboard : 4 tests, 19 assertions; suite backend complète : 77 tests, 384 assertions; Pint passe; Larastan passe (0 erreur).
- `route:list` confirme 48 routes shop-scoped; le contrat OpenAPI parse, toutes ses références et paramètres sont valides et ses 53 opérations correspondent aux 53 paires méthode/route API.
- Intégrée dans `develop` par `4a1a56b` (commit de fonctionnalité `d39b85a`); aucun push distant.

### Journal d’audit

- Réalisé sur `feature/transaction-audit` : événements atomiques sur confirmations et paiements, endpoint de lecture paginé et filtrable, portée tenant/boutique, permission dédiée et résumé sans IMEI ni référence externe.
- Vérification ciblée : 3 tests, 15 assertions; suite backend complète : 80 tests, 399 assertions; Pint passe; Larastan passe (0 erreur).
- `route:list` confirme 49 routes shop-scoped; le contrat OpenAPI 3.1 parse, ses références et paramètres sont valides, et ses 54 opérations correspondent exactement aux 54 paires méthode/route API.
- Intégrée dans `develop` par `433f303` (commit de fonctionnalité `480cbcf`); aucun push distant.

### Reçus PDF

- Réalisé sur `feature/pdf-receipts` : reçu privé A4 en français, instantané de transaction immuable, numéro lisible et UUID public; chaque reçu est lié à une transaction confirmée. Les lignes incluent appareils, IMEI actifs, prix, remises et totaux.
- Vérification ciblée : 2 tests, 20 assertions; suite backend complète : 82 tests, 419 assertions; Pint passe; Larastan passe (0 erreur).
- `route:list` confirme 50 routes shop-scoped; le contrat OpenAPI 3.1 parse, ses références et paramètres sont valides, et ses 55 opérations correspondent exactement aux 55 paires méthode/route API.
- Dépendance `barryvdh/laravel-dompdf` 3.1.2 installée; intégrée dans `develop` par `ec03932` (commit de fonctionnalité `88844ed`); aucun push distant.

L’interface frontend est implémentée dans le dépôt compagnon. Le parcours authentifié avec une API active reste à vérifier; remboursements, retours, invitations et paramètres de boutique sont développés sur des branches locales distinctes. Les annulations compensatoires et parcours réels MySQL restent à construire ou valider.

### Validation IMEI côté API

- Réalisé sur `feature/imei-checksum` : règle Luhn serveur appliquée aux appareils, achats, échanges, remplacements d’identifiants et recherches IMEI exactes.
- Les fixtures d’API utilisent désormais des IMEI avec checksum valide; des tests de rejet couvrent l’ingestion, l’achat, l’échange, le remplacement et la recherche. Le contrat OpenAPI décrit aussi le checksum.
- Vérification ciblée : 20 tests, 128 assertions; suite complète : 84 tests, 438 assertions; Pint passe; PHPStan passe avec `--debug` (0 erreur). Le mode parallèle standard ne peut pas ouvrir son socket local dans le bac à sable. OpenAPI 3.1 parse avec 38 chemins.

### Paramètres de boutique — en cours sur `feature/shop-settings`

- Implémentation locale : coordonnées, contacts, NINEA/RCCM, préfixe de facture, garantie par défaut, moyens de paiement et texte du reçu; seuls les propriétaires/managers actifs peuvent modifier ces paramètres.
- Les logos JPEG/PNG/WebP sont limités à 2 Mio et 2048 × 2048, stockés sur le disque privé et servis par une route autorisée. Les reçus futurs copient les paramètres dans leur instantané.
- Vérification locale : Pest ciblé 4 tests et 36 assertions; suite complète 88 tests et 474 assertions; Pint passe; PHPStan `--debug` passe sans erreur; OpenAPI 3.1 parse avec 40 chemins et 60 opérations correspondant aux 60 routes API.
- Le Dockerfile installe GD pour l’inclusion des logos dans DomPDF. GD manque au PHP local et le daemon Docker reste inaccessible; le PDF texte avec logo présent est vérifié, mais l’inclusion visuelle du logo reste à valider dans l’image Docker.
