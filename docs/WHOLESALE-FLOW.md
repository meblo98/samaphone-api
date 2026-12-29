# Vente en gros

Une vente en gros regroupe plusieurs appareils physiques et leurs IMEI dans une transaction adressée à un revendeur. Chaque ligne lie le modèle et le prix négocié aux appareils sélectionnés. La quantité facturée est le nombre d’appareils, jamais une quantité indépendante.

La confirmation verrouille tous les appareils dans une transaction SQL. Si l’un est indisponible, rien n’est sorti du stock. Plusieurs paiements peuvent régler la somme ; le solde devient une créance selon les règles d’échéance. Une remise autorisée et les marges sont calculées en entiers par appareil et transaction.

Le panier, la facture globale et ses annexes IMEI restent à implémenter et tester.
