# Déploiement

Aucun déploiement réel n’est configuré. La cible doit fournir PHP compatible avec Laravel 13, MySQL, HTTPS, workers planifiés si utilisés, stockage privé et une origine frontend explicitement autorisée.

Secrets par variables protégées ou gestionnaire de secrets ; `APP_DEBUG=false`; `APP_KEY` unique; migrations exécutées de manière contrôlée ; sauvegardes chiffrées restaurées périodiquement en environnement isolé. Les cookies, CORS, Sanctum et reverse proxy doivent être validés avec les vrais domaines.

Le compose local est distinct de la production. Ne jamais réutiliser ses identifiants ou valeurs d’exemple.
