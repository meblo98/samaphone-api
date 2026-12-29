# Exigences métier

SamaPhone Pro aide les commerçants sénégalais à suivre les boutiques, appareils, IMEI, achats, ventes au détail et en gros, échanges, paiements, créances et reçus. L’interface initiale est en français ; les montants sont en XOF entiers et les dates métier suivent `Africa/Dakar`.

Le MVP est multi-tenant : une entreprise possède une ou plusieurs boutiques. Les clients et fournisseurs sont partagés au sein d’une entreprise, tandis que le stock, les employés autorisés et les opérations sont rattachés à une boutique.

Le suivi IMEI identifie chaque téléphone physique. Une transaction confirmée est atomique et immuable ; une correction est une opération compensatoire auditée. Le statut de paiement reste indépendant du statut commercial.

Voir [`ROADMAP.md`](ROADMAP.md) pour le découpage en phases. Les intégrations opérateurs, la consultation d’une liste de téléphones volés et la mise en production ne font pas partie du périmètre actuel.
