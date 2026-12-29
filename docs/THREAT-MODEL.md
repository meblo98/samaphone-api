# Modèle de menaces initial

## Actifs

Sessions et comptes, appartenances tenant/boutique, IMEI, prix et coûts, créances, paiements déclarés, reçus, journaux d’audit et sauvegardes.

## Menaces principales

- IDOR/BOLA entre boutiques ou tenants, par identifiant deviné ou `tenant_id` forgé.
- Vol de session, CSRF ou brute force de mot de passe.
- Vente concurrente du même appareil, retry réseau dupliquant une vente, confirmation partielle d’un panier de gros.
- Mass assignment, injection, XSS et upload de fichier malveillant.
- Fuite de données par logs, cache hors ligne, exports, reçus ou sauvegardes.
- Abus interne ou correction silencieuse de transaction.

## Mesures

Sanctum stateful, rate limits, Policies, memberships serveur, validation, requêtes Eloquent, permissions minimales, transaction SQL avec verrouillage, idempotence, audit immuable, stockage privé et cache API sensible désactivé. Les tests d’isolation et de concurrence sont des critères de sortie de phase, pas encore des contrôles réputés réussis.
