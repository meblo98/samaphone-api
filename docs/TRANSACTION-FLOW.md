# Flux transactionnel commun

Les types visés sont `purchase`, `retail_sale`, `wholesale_sale`, `exchange`, `return`, `adjustment` et `stock_transfer`. Une transaction passe par `draft`, `confirmed` ou `cancelled`. Le paiement garde son propre état.

Le parcours `purchase` est actif : le serveur vérifie tenant, boutique, fournisseur ou vendeur particulier, variantes et IMEI; il calcule le total XOF, confirme la transaction et crée les appareils, lignes, mouvements de stock et clé d’idempotence dans `DB::transaction`. Une répétition avec le même contenu retourne la transaction existante; le même identifiant avec un contenu différent retourne `409`. Le paiement reste `unpaid` jusqu’à l’implémentation des règlements.

Le parcours `retail_sale` est actif : il verrouille l’appareil en stock de la boutique, confirme une vente d’un seul téléphone, enregistre prix et coût d’acquisition, passe l’appareil en `sold` et crée le mouvement dans la même transaction. Une clé identique reprend la vente; une nouvelle clé ne permet pas de vendre une seconde fois le même appareil. Le paiement reste séparé de l’état de la transaction.

Les ventes et échanges devront vérifier l’acteur, le tenant, la boutique, l’idempotency key, la disponibilité des appareils et les montants. Ils verrouilleront les appareils concernés puis écriront articles, mouvements, paiements/créance et audit dans une transaction DB. Toute erreur annulera l’ensemble. Une transaction confirmée sera compensée par un nouvel événement audité, jamais réécrite en silence.

Les règles d’annulation et de remboursement doivent être définies selon le type de transaction et testées avant activation.
