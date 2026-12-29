# API REST

Toutes les routes métier sont sous `/api/v1` et renvoient du JSON. Les erreurs utilisent les statuts HTTP adaptés et un message exploitable, sans détail sensible. Les listes paginent et valident recherche, tri et filtres autorisés.

Routes disponibles à ce stade : `GET /shops`, `POST /shops`, `GET /shops/{shop}` sous `auth:sanctum`, avec `X-Tenant-ID` égal à une référence publique d’entreprise vérifiée par membership. La création exige le rôle tenant `owner` ou `manager`; l’affichage exige un membership actif et la permission de boutique `shops.view`.

Routes cibles suivantes : authentification (`/auth/*`), clients, fournisseurs, produits, appareils et historique, inventaire et mouvements, achats, ventes retail/wholesale, échanges, transactions, paiements, créances, reçus, tableau de bord et audit.

`POST /shops` reçoit `{ "name": "Boutique", "address": "Dakar", "timezone": "Africa/Dakar" }`; la devise est fixée à XOF côté serveur. Les listes sont paginées, avec `per_page` borné à 100. OpenAPI reste à générer et valider.
