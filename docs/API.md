# API REST

Toutes les routes métier sont sous `/api/v1` et renvoient du JSON. Les erreurs utilisent les statuts HTTP adaptés et un message exploitable, sans détail sensible. Les listes paginent et valident recherche, tri et filtres autorisés.

Routes cibles : authentification (`/auth/*`), boutiques, clients, fournisseurs, produits, appareils et historique, inventaire et mouvements, achats, ventes retail/wholesale, échanges, transactions, paiements, créances, reçus, tableau de bord et audit.

Les contrats détaillés (payloads, validations et permissions) sont à ajouter avec chaque endpoint. OpenAPI reste à générer et valider ; aucune route métier n’est déclarée complète dans cette phase.
