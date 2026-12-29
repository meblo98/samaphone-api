# Modèle de données

Le modèle cible sépare le catalogue (`brands`, `product_models`, `product_variants`) des appareils physiques (`devices`, `device_identifiers`). Chaque téléphone suivi dispose d’un IMEI et d’un historique de mouvements.

Les entités métier prévues sont `tenants`, `shops`, `tenant_user`, `shop_user`, `customers`, `suppliers`, `transactions`, `transaction_items`, `inventory_movements`, `payments`, `receivables`, `receipts`, `audit_logs` et `idempotency_keys`.

Le schéma actuel comprend `users`, `tenants`, `shops`, memberships, Spatie Permission, `customers`, `suppliers`, `brands`, `product_models`, `product_variants`, `devices`, `device_identifiers`, `transactions`, `transaction_items`, `idempotency_keys` et `inventory_movements`. Les fiches, catalogues, appareils et transactions appartiennent au tenant. Un appareil référence une variante, une boutique, un état, un statut, un coût XOF entier et un ou deux IMEI. Les identifiants remplacés restent historisés et ne peuvent pas être réutilisés dans le tenant. Les UUID publics sont exposés par l’API; les IDs internes et `tenant_id` ne viennent jamais du navigateur.

Toutes les références de tenant, boutique et ressources métier ont des clés étrangères explicites. L’entrée manuelle initiale d’un appareil crée un mouvement `initial_stock`; un achat crée atomiquement une transaction confirmée, ses appareils, leurs lignes et leurs mouvements `purchase`. Les mouvements conservent les statuts avant/après, le motif éventuel, l’acteur, les boutiques source/destination et leur transaction. Les transferts et passages en inspection sont atomiques. Ventes, échanges, paiements, reçus et mouvements compensatoires restent à implémenter.
