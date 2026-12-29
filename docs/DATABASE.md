# Modèle de données

Le modèle cible sépare le catalogue (`brands`, `product_models`, `product_variants`) des appareils physiques (`devices`, `device_identifiers`). Chaque téléphone suivi dispose d’un IMEI et d’un historique de mouvements.

Les entités métier prévues sont `tenants`, `shops`, `tenant_user`, `shop_user`, `customers`, `suppliers`, `transactions`, `transaction_items`, `inventory_movements`, `payments`, `receivables`, `receipts`, `audit_logs` et `idempotency_keys`.

Le schéma actuel comprend `users`, `tenants`, `shops`, les deux tables de membership, les tables Spatie Permission, `customers`, `suppliers`, `brands`, `product_models` et `product_variants`. Les fiches client et fournisseur appartiennent au tenant, pas à une boutique seule, avec coordonnées facultatives et état actif. Le catalogue est tenant-scopé : une marque possède des modèles et chaque modèle des variantes avec stockage, couleur et SKU facultatifs. Leurs UUID publics sont exposés par l’API; les IDs internes et `tenant_id` ne viennent jamais du navigateur.

Toutes les références de tenant, boutique et ressources métier auront des clés étrangères explicites. L’IMEI est normalisé en chiffres et unique dans le tenant ; XOF utilise `BIGINT`/entier. Les migrations métier au-delà du catalogue restent à faire.
