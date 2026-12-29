# Authentification

Le MVP utilise Sanctum en mode SPA stateful. Le navigateur obtient d’abord le cookie CSRF, puis se connecte par session. Les cookies de production doivent être `HttpOnly`, `Secure` et `SameSite` adaptés aux domaines réellement utilisés. Aucun jeton d’accès ne doit être conservé durablement côté navigateur.

Les endpoints cibles sont `POST /api/v1/auth/register`, `POST /api/v1/auth/login`, `POST /api/v1/auth/logout` et `GET /api/v1/auth/me`. L’inscription crée une entreprise et son propriétaire dans une opération atomique, après validation et limites de débit.

Les routes d’authentification métier sont en cours d’implémentation. Avant production, définir vérification d’adresse, récupération de compte, durée de session, domaines autorisés et politique de mots de passe.
