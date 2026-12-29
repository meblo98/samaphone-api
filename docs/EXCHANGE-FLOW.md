# Échange de téléphones

`solde = total des appareils sortants - total des appareils entrants`. Un solde positif est dû par le client, négatif par la boutique, nul sans complément. La valeur de reprise devient le coût d’acquisition du téléphone entrant, avec coûts documentés séparément.

À la confirmation, le serveur verrouille les appareils sortants, enregistre les appareils repris et leurs IMEI, crée les mouvements, paiements ou décaissements, éventuelle créance, reçu et audit dans une transaction atomique. Un appareil repris entre en inspection ou en stock selon son état. L’échange n’est ni du chiffre d’affaires assimilé à un bénéfice, ni une simple vente.

Tous les cas plusieurs-vers-plusieurs, les remboursements et la conservation de l’historique IMEI restent à couvrir par les tests métier.
