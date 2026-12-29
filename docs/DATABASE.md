# Modèle de données

Le modèle cible sépare le catalogue (`brands`, `product_models`, `product_variants`) des appareils physiques (`devices`, `device_identifiers`). Chaque téléphone suivi dispose d’un IMEI et d’un historique de mouvements.

Les entités métier prévues sont `tenants`, `shops`, `tenant_user`, `shop_user`, `customers`, `suppliers`, `transactions`, `transaction_items`, `inventory_movements`, `payments`, `receivables`, `receipts`, `audit_logs` et `idempotency_keys`.

Toutes les références de tenant, boutique et ressources métier auront des clés étrangères explicites. L’IMEI est normalisé en chiffres et unique dans le tenant ; XOF utilise `BIGINT`/entier. Les migrations et contraintes réelles doivent accompagner chaque fonctionnalité ; cette page décrit le modèle cible, pas un schéma déjà implémenté.
