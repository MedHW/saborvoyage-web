# tasks.saborvoyage.com

Liste de tâches partagée (Mohamed + Badr). PHP sans base de données : `data/tasks.json` (hors Git).
- `users.php` : empreintes bcrypt des codes (jamais en clair). 5 erreurs = blocage 15 min.
- Sous-domaine Hostinger : racine du document = `public_html/tasks`.
- `data/` doit être inscriptible par PHP et survit aux déploiements (ignoré par Git).
