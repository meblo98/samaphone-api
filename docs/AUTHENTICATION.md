# Authentification

Le navigateur utilise Sanctum en mode SPA stateful. Le flux n’émet pas de jeton persistant : Laravel conserve l’authentification dans une session et le cookie de session reste `HttpOnly`.

## Démarrer une session SPA

Depuis l’origine du frontend, appeler d’abord `GET /sanctum/csrf-cookie` avec les credentials activés. Axios doit envoyer les cookies et recopier `XSRF-TOKEN` dans l’en-tête `X-XSRF-TOKEN` sur les requêtes mutantes. En développement, les origines autorisées sont `http://localhost:5173` et `http://127.0.0.1:5173`; les domaines stateful Sanctum correspondants sont déclarés dans `.env.example`.

En production, configurer une origine HTTPS exacte, un cookie `Secure`, `HttpOnly` et `SameSite` adapté au déploiement. Ne jamais utiliser `SameSite=None` sans HTTPS ni élargir CORS à `*` avec des credentials.

## Routes

### `POST /api/v1/auth/register`

Valide `name`, `email`, `password`, `password_confirmation`, `tenant_name`, `shop_name`, et facultativement `shop_address` et `timezone`. Le mot de passe a au moins 12 caractères avec lettres et chiffres. L’adresse est normalisée en minuscules. Le serveur crée le compte, l’entreprise, l’adhésion owner, la boutique initiale, les rôles de boutique et les permissions dans une transaction, puis ouvre une session.

Réponse `201` :

```json
{
  "data": {
    "id": "uuid-utilisateur",
    "name": "Awa Ndiaye",
    "email": "awa@example.com",
    "tenants": [{ "id": "uuid-entreprise", "name": "Sama Commerce", "role": "owner" }]
  }
}
```

### `POST /api/v1/auth/login`

Reçoit `{ "email": "awa@example.com", "password": "…" }`. Une connexion valide régénère l’identifiant de session et retourne la même ressource utilisateur. Les identifiants invalides reçoivent le même message générique. Le limiteur autorise 5 essais par minute par combinaison adresse/IP et 30 par minute par IP.

### `GET /api/v1/auth/me`

Exige une session Sanctum valide et retourne l’utilisateur et ses adhésions tenant. Sans session, la réponse est `401`.

### `POST /api/v1/auth/logout`

Exige une session valide, la ferme, invalide son identifiant et régénère le jeton CSRF. La réponse est `204`.

L’inscription est limitée à 5 requêtes par minute et par adresse IP. Les erreurs de validation utilisent `422`; les routes privées sans session utilisent `401`.

## Limites MVP

La vérification d’adresse email, la récupération de compte, la révocation des sessions sur d’autres appareils et les contrôles d’abus distribués ne sont pas encore implémentés. Avant production, définir le parcours de vérification, les paramètres de session et les contacts de récupération. Le cookie de session et le contexte tenant ne remplacent pas les permissions shop et policies sur chaque route métier.
