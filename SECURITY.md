# Sécurité

## Signaler une vulnérabilité

N’ouvrez pas de ticket public contenant une vulnérabilité exploitable. Le dépôt distant n’étant pas configuré, signalez le problème au mainteneur par un canal privé convenu et joignez une reproduction minimale. N’incluez pas de données clients réelles.

## Principes

- Isolation multi-tenant appliquée côté serveur avec Sanctum, memberships, policies et requêtes limitées au tenant.
- Session SPA stateful avec cookies HttpOnly et protection CSRF ; aucun jeton durable dans `localStorage`.
- Validation serveur, rate limiting, permissions minimales et contrôle des uploads avant exposition publique.
- Transactions financières atomiques, contrôle des appareils verrouillé, idempotence et journal d’audit.
- Pas d’IMEI, téléphone client, cookie ou secret dans les journaux applicatifs.
- Dépendances auditées avec `composer audit` et `npm audit`.

## Avant production

Configurer HTTPS, les domaines stateful et CORS exacts, les secrets hors Git, le stockage privé des uploads, les sauvegardes chiffrées et des alertes. Faire vérifier par un conseil compétent les obligations sénégalaises de protection des données (notamment formalités, base légale, information, droits, conservation et transferts) avant toute collecte réelle.
