# Mesures de sécurité

Les fondations doivent appliquer une validation serveur stricte, des Form Requests, des Policies, un contrôle du tenant, un rate limit d’authentification, des cookies de session protégés, CSRF, CORS limité, des uploads privés validés, et un journal sans secrets ni données personnelles superflues.

Les paiements déclarés ne sont pas des appels opérateur. Les confirmations financières requièrent une transaction SQL, un verrou de stock, une clé idempotente et des mouvements audités. Les créations de transactions confirmées et les paiements sont inscrits dans `audit_logs` au sein de la transaction SQL correspondante. Les résumés d’audit omettent les IMEI, les références externes et les données personnelles. La consultation est réservée aux membres avec `audit.view`; aucune mutation d’un événement d’audit n’est exposée. Les transactions confirmées ne sont pas éditées directement.

Exécuter `composer audit`; le frontend exécute `npm audit` une fois ses dépendances installées. Avant production : gestionnaire de secrets, TLS, sauvegarde et restauration testées, alertes, politique de rétention et revue de conformité sénégalaise. Les intégrations Wave/Orange Money et la vérification des IMEI volés sont hors MVP.
