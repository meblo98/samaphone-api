# ADR 0001 — stack initiale et isolation des tenants

- Statut : acceptée pour le MVP.
- Date : 2026-12-29.

## Décision

Utiliser Laravel 13/PHP 8.5, une base partagée MySQL, Sanctum stateful pour la SPA, et isoler les données par tenant et boutique côté serveur avec memberships, policies et requêtes bornées. Stocker le XOF en entiers.

## Motifs

Cette base correspond à la stack demandée et permet des transactions SQL atomiques, des verrous d’appareils et un déploiement applicatif commun.

## Conséquences

Chaque API doit dériver le périmètre d’accès du compte authentifié. Les tests inter-tenant sont bloquants. Le coût de la base partagée est une attention accrue aux policies, aux index et aux audits.
