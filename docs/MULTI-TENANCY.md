# Isolation multi-tenant

Un tenant représente une entreprise ; une boutique est un périmètre de stock et d’opérations. Les clients et fournisseurs sont communs aux boutiques de leur tenant. Les rôles globaux SaaS sont distincts des rôles métier de tenant et de boutique.

Le contexte de tenant est établi depuis l’utilisateur authentifié et ses memberships après vérification du `X-Tenant-ID` public ; cet en-tête sélectionne un périmètre, mais n’accorde aucun accès à lui seul. Les routes de boutique vérifient ensuite le membership actif de la boutique. Spatie Permission utilise `shop_id` comme clé de team pour isoler les rôles opérationnels entre boutiques.

Les clients, fournisseurs et catalogues sont partagés entre les boutiques d’un tenant. Leurs routes restent sous `/shops/{shop}/...` afin de vérifier l’adhésion à la boutique et les permissions métier; les requêtes et modifications sont toujours limitées au tenant résolu. Le `tenant_id` envoyé dans un payload est ignoré et n’est jamais une source d’autorisation. Les marques, modèles et variantes liés à une autre entreprise sont invisibles et ne peuvent pas être associés.

Les tests couvrent deux tenants, les boutiques d’un autre tenant et un membre sans rôle dans une boutique. Les autres ressources métier et la matrice complète des permissions restent à protéger au moment de leur implémentation.
