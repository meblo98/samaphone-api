# Tests et qualité

Le socle comprend Pest 4, PHPUnit 12, Laravel Pint et Larastan. Les tests de fonctionnalités utilisent une base séparée configurée dans `phpunit.xml`; n’y placer aucune donnée réelle.

Couverture attendue : auth, rôles/policies, isolation à deux tenants, unicité et checksum IMEI, achats/ventes/échanges, paiements partiels, créances, marges, stock insuffisant, concurrence/double vente, idempotence, compensation, rollback et audit.

Commandes prévues : `vendor/bin/pest`, `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` et `composer audit`. Les résultats exécutés sont consignés dans `PROGRESS.md` ; une commande non lancée n’est pas un succès.
