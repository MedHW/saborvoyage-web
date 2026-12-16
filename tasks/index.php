<?php
// tasks.saborvoyage.com a rejoint le calendrier : onglet « Tâches » de calendar.saborvoyage.com (accès par personne, réglé dans Admin > Équipe).
// Les données de tasks/data/tasks.json sont reprises une seule fois par le calendrier. Ce fichier ne fait plus que rediriger.
header('Location: https://calendar.saborvoyage.com/taches', true, 301);
header('Cache-Control: public, max-age=3600');
exit;
