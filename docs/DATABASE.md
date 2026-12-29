# Modèle de données

Le modèle cible sépare le catalogue (`brands`, `product_models`, `product_variants`) des appareils physiques (`devices`, `device_identifiers`). Chaque téléphone suivi dispose d’un IMEI et d’un historique de mouvements.

Les entités métier prévues sont `tenants`, `shops`, `tenant_user`, `shop_user`, `customers`, `suppliers`, `transactions`, `transaction_items`, `inventory_movements`, `payments`, `receivables`, `receipts`, `audit_logs` et `idempotency_keys`.

Le schéma actuel comprend `users`, `tenants`, `shops`, memberships, Spatie Permission, `customers`, `suppliers`, `brands`, `product_models`, `product_variants`, `devices`, `device_identifiers` et `inventory_movements`. Les fiches, catalogues et appareils appartiennent au tenant. Un appareil référence une variante, une boutique, un état, un statut, un coût XOF entier et un ou deux IMEI. Les identifiants remplacés restent historisés et ne peuvent pas être réutilisés dans le tenant. Les UUID publics sont exposés par l’API; les IDs internes et `tenant_id` ne viennent jamais du navigateur.

Toutes les références de tenant, boutique et ressources métier ont des clés étrangères explicites. L’entrée initiale d’un appareil crée un mouvement `initial_stock` dans la même transaction. Les mouvements d’inventaire conservent les statuts avant/après, le motif éventuel, l’acteur et les boutiques source/destination; les transferts et passages en inspection sont atomiques. Les achats, ventes, échanges, paiements, reçus et mouvements compensatoires restent à implémenter.
