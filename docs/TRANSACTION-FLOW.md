# Flux transactionnel commun

Les types visés sont `PURCHASE`, `RETAIL_SALE`, `WHOLESALE_SALE`, `EXCHANGE`, `RETURN`, `ADJUSTMENT` et `STOCK_TRANSFER`. Une transaction passe par `DRAFT`, `CONFIRMED` ou `CANCELLED`. Le paiement garde son propre état.

La confirmation vérifie l’acteur, le tenant, la boutique, l’idempotency key, la disponibilité des appareils et les montants. Elle verrouille les appareils concernés, écrit articles, mouvements, paiements/créance et audit dans `DB::transaction`. Toute erreur annule l’ensemble. Une transaction confirmée est compensée par un nouvel événement audité, jamais réécrite en silence.

Les règles d’annulation et de remboursement doivent être définies selon le type de transaction et testées avant activation.
