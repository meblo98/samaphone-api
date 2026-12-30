# Flux transactionnel commun

Les types visés sont `purchase`, `retail_sale`, `wholesale_sale`, `exchange`, `return`, `adjustment` et `stock_transfer`. Une transaction passe par `draft`, `confirmed` ou `cancelled`. Le paiement garde son propre état.

Le parcours `purchase` est actif : le serveur vérifie tenant, boutique, fournisseur ou vendeur particulier, variantes et IMEI; il calcule le total XOF, confirme la transaction et crée les appareils, lignes, mouvements de stock et clé d’idempotence dans `DB::transaction`. Une répétition avec le même contenu retourne la transaction existante; le même identifiant avec un contenu différent retourne `409`. Le paiement reste `unpaid` jusqu’à l’implémentation des règlements.

Le parcours `retail_sale` est actif : il verrouille l’appareil en stock de la boutique, confirme une vente d’un seul téléphone, enregistre prix et coût d’acquisition, passe l’appareil en `sold` et crée le mouvement dans la même transaction. Une clé identique reprend la vente; une nouvelle clé ne permet pas de vendre une seconde fois le même appareil. Le paiement reste séparé de l’état de la transaction.

Le parcours `wholesale_sale` accepte un revendeur actif et plusieurs appareils identifiés individuellement. Chaque ligne garde son prix, sa remise autorisée et le coût d’acquisition. Le serveur calcule sous-total et total XOF, verrouille tout le panier avant mutation et confirme la sortie de tous les appareils ensemble. Les remises sont réservées aux rôles owner et manager.

Les paiements sont des événements indépendants de la transaction. Une vente reçoit des encaissements `in`; un achat fournisseur reçoit des décaissements `out`. La ligne de transaction est verrouillée pendant le calcul du reste à payer. Chaque paiement réduit la créance éventuelle et actualise `payment_status`; un montant supérieur au solde est refusé. La clé d’idempotence empêche les doubles encaissements après un retry réseau.

Le parcours `exchange` est actif : il accepte plusieurs appareils entrants et sortants, calcule les montants XOF côté serveur, verrouille les appareils sortants et confirme toutes les mutations dans une transaction DB. Le solde est `sorties - reprises`; une créance est créée si le client doit payer et le paiement sortant est enregistré si la boutique doit rembourser. Un téléphone vendu repris par échange conserve sa ligne `devices` et ses IMEI historisés. Les appareils repris endommagés ou en état moyen entrent en inspection. Les retries utilisent le service d’idempotence commun.

Toute erreur annule l’ensemble. Une transaction confirmée sera compensée par un nouvel événement audité, jamais réécrite en silence.

Les règles d’annulation et de remboursement doivent être définies selon le type de transaction et testées avant activation.
