# Isolation multi-tenant

Un tenant représente une entreprise ; une boutique est un périmètre de stock et d’opérations. Les clients et fournisseurs sont communs aux boutiques de leur tenant. Les rôles globaux SaaS sont distincts des rôles métier de tenant et de boutique.

Le contexte de tenant est établi depuis l’utilisateur authentifié et ses memberships après vérification du `X-Tenant-ID` public ; cet en-tête sélectionne un périmètre, mais n’accorde aucun accès à lui seul. Les routes de boutique vérifient ensuite le membership actif de la boutique. Spatie Permission utilise `shop_id` comme clé de team pour isoler les rôles opérationnels entre boutiques.

Les clients, fournisseurs et catalogues sont partagés entre les boutiques d’un tenant. Les achats, ventes, appareils, IMEI et mouvements sont liés au tenant et à une boutique. Leurs routes sont sous `/shops/{shop}/...` pour vérifier l’adhésion et les permissions; les requêtes sont limitées au tenant résolu. Les achats valident que fournisseur et variantes appartiennent au tenant; les ventes valident client et appareil; les deux écrivent leurs événements atomiquement. Une clé d’idempotence est hachée et unique pour utilisateur, tenant et boutique. Un transfert demande un membership actif aux deux boutiques, et les appareils sont verrouillés puis revalidés avant déplacement. Le `tenant_id` envoyé dans un payload n’est jamais une autorisation. Les références d’une autre entreprise sont invisibles et ne peuvent pas être associées.

Les tests couvrent deux tenants, les boutiques d’un autre tenant et un membre sans rôle dans une boutique. Les autres ressources métier et la matrice complète des permissions restent à protéger au moment de leur implémentation.
