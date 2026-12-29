# Modèle de données

Le modèle cible sépare le catalogue (`brands`, `product_models`, `product_variants`) des appareils physiques (`devices`, `device_identifiers`). Chaque téléphone suivi dispose d’un IMEI et d’un historique de mouvements.

Les entités métier prévues sont `tenants`, `shops`, `tenant_user`, `shop_user`, `customers`, `suppliers`, `transactions`, `transaction_items`, `inventory_movements`, `payments`, `receivables`, `receipts`, `audit_logs` et `idempotency_keys`.

Le schéma actuel comprend `users`, `tenants`, `shops`, les deux tables de membership, les tables Spatie Permission, `customers` et `suppliers`. Une fiche client appartient au tenant, jamais à une boutique seule. Elle contient un nom, un type (`individual` ou `reseller`), des coordonnées facultatives, une adresse facultative et un état actif. Une fiche fournisseur appartient aussi au tenant, avec nom, contact, coordonnées, adresse et état. Leurs UUID publics sont exposés par l’API; `tenant_id` vient toujours du contexte serveur.

Toutes les références de tenant, boutique et ressources métier auront des clés étrangères explicites. L’IMEI est normalisé en chiffres et unique dans le tenant ; XOF utilise `BIGINT`/entier. Les migrations et contraintes réelles doivent accompagner chaque fonctionnalité ; les migrations métier au-delà des clients restent à faire.
