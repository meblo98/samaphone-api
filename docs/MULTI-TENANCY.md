# Isolation multi-tenant

Un tenant représente une entreprise ; une boutique est un périmètre de stock et d’opérations. Les clients et fournisseurs sont communs aux boutiques de leur tenant. Les rôles globaux SaaS sont distincts des rôles métier de tenant et de boutique.

Le contexte est établi sur le serveur depuis l’utilisateur authentifié et ses memberships. Chaque lecture et écriture applique ce contexte, une policy et une validation de boutique. Une valeur `tenant_id` envoyée par le navigateur n’accorde aucun accès.

Les tests doivent créer deux tenants et prouver qu’un utilisateur de A ne peut ni lister, lire, modifier ou opérer sur les ressources de B. Tant que ces tests ne passent pas, aucune API métier ne doit être considérée prête.
