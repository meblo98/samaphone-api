# Contribuer

## Workflow

1. Partir de `develop` et ouvrir une branche `feature/<nom>`, `fix/<nom>` ou `security/<nom>`.
2. Limiter la branche à une fonctionnalité ou correction cohérente.
3. Ajouter ou adapter les tests Pest et les documents concernés.
4. Exécuter les tests ciblés, Pint, Larastan et l’audit Composer selon le changement.
5. Créer un commit Conventional Commit explicite. Garder la branche pour la revue.

Ne poussez rien vers un dépôt distant tant qu’un dépôt et une autorisation explicites ne sont pas fournis.

## Règles de code

- Valider les entrées dans des Form Requests et exposer les réponses via API Resources.
- Ajouter une policy pour toute ressource appartenant à un tenant ou une boutique.
- Utiliser des transactions SQL pour les opérations de stock et d’argent, avec clés d’idempotence.
- Conserver les montants XOF en entiers et les dates métier en `Africa/Dakar`.
- Ne pas modifier ou supprimer silencieusement une transaction confirmée.
- Mettre à jour `docs/PROGRESS.md` avec l’état réel et les commandes de vérification exécutées.
