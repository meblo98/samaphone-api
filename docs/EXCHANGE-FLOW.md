# Échange de téléphones

`solde = total des appareils sortants - total des appareils entrants`. Un solde positif est dû par le client, négatif par la boutique, nul sans complément. La valeur de reprise devient le coût d’acquisition du téléphone entrant, avec coûts documentés séparément.

`POST /api/v1/shops/{shop}/exchanges` accepte un `customer_id` du tenant, `incoming_items` et `outgoing_items`. Chaque appareil entrant précise `product_variant_id`, `condition`, `acquisition_value` en entier XOF et un ou deux IMEI; chaque appareil sortant précise `device_id` et `selling_price`. Une des deux listes peut être vide, mais pas les deux. L’en-tête `Idempotency-Key` est obligatoire.

À la confirmation, les appareils sortants sont verrouillés et doivent tous être en stock dans la boutique active. Les nouveaux appareils repris entrent en inspection si leur état est `fair` ou `damaged`, sinon en stock. Un appareil déjà connu et vendu est réactivé sur le même enregistrement physique; ses IMEI historiques ne sont ni supprimés ni dupliqués. Les IMEI déjà libérés ne peuvent pas être réattribués.

La transaction conserve séparément `incoming_amount`, `outgoing_amount`, `balance_direction` (`customer_owes`, `shop_owes` ou `even`) et `total_amount`, égal à la valeur absolue du solde. `subtotal_amount` et `discount_amount` valent zéro pour un échange afin de ne pas confondre solde, chiffre d’affaires et marge. Un solde dû par le client crée une créance. Un solde dû par la boutique n’en crée pas; son règlement est un paiement sortant (`direction: out`). Un échange équilibré a `total_amount: 0` et `payment_status: paid`.

Tous les enregistrements sont atomiques : transaction, lignes, appareils entrants, mouvements et éventuelle créance sont validés ensemble. Une répétition avec même clé et même contenu retourne la transaction existante (`200`); une clé réutilisée avec un contenu différent retourne `409`. Les routes `GET /exchanges`, `GET /exchanges/{exchange}` listent et consultent les échanges de la boutique. Reçus et audit restent à implémenter.

Les tests couvrent le solde dû dans chaque sens, l’échange équilibré, l’entrée en inspection, la reprise d’un appareil déjà vendu sans recréer son identité, les retries idempotents, l’isolation client et le rollback si un appareil sortant est indisponible.
