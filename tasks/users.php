<?php
// Utilisateurs de tasks.saborvoyage.com : seulement des empreintes bcrypt, jamais le code en clair.
// Pour changer un code : php -r 'echo password_hash("NOUVEAU", PASSWORD_BCRYPT);'
return [
  'mohamed' => ['name' => 'Mohamed', 'hash' => '$2y$12$jGDkWYLQKkFsH1T6Bbivb.4P3iVHhi2hKkgmQOy4acBAmZwB4tb6m'],
  'badr'    => ['name' => 'Badr',    'hash' => '$2y$12$/I0h90HbUdIYX5PKnaL3behdNF.bHHlOXx35M/0qn/tMOCmVQqxt6'],
];
// Pour ajouter une personne : copier une ligne ci-dessus avec un identifiant en minuscules, le nom affiché et l'empreinte bcrypt du code.
// « Claude » n'est pas un utilisateur : ce nom signe seulement les tâches ajoutées par Claude (tâches de départ).
