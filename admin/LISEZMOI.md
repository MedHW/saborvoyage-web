# admin.saborvoyage.com (PHP + MySQL)

- `index.php` router; `install.php` instalador de una sola vez; `src/` codigo; `assets/` panel.
- `config.local.php` (claves de la base) lo crea el instalador EN EL SERVIDOR; esta en .gitignore. La contrasena de los usuarios solo existe como hash en la base de datos.
- API publica: `/api/catalogue` (solo lectura, sin URLs privadas de iCal). API privada: `/api/doc/{kind}/{id}`, `/api/upload`.
- Fotos subidas: `uploads/` (fuera de git, sobrevive a los despliegues).
- Prueba local: `php -S 127.0.0.1:8099` con un router que mande todo a index.php; en el instalador, servidor `sqlite`.

## Réservations et paiement en ligne

Flux : le visiteur confirme sur saborvoyage.com → `POST /api/booking` (le serveur **recalcule le prix**, enregistre la réservation `pending`, ouvre le paiement) → page de paiement Payzone → retour sur `/paiement/<réf>/<clé>` (la page demande l'état au serveur). L'état ne change **que** quand le serveur a vérifié le paiement auprès de la passerelle (notification `POST /pay/notify/payzone` ou retour du navigateur, dans les deux cas suivis d'une requête d'état serveur-à-serveur, avec contrôle du montant et de la devise). Une notification répétée ne fait rien de plus (un seul e-mail, un seul blocage de dates).

États : `pending` (en attente, devient « expirée » après 2 h) → `paid` (acompte ou total payé ; le solde se marque « encaissé sur place » dans l'admin) · `failed` · `cancelled` · `refunded`. Admin : **Réservations** (liste, filtres, export CSV, détail, historique, note). Propriétaire et gestionnaire modifient ; « Lecture seule » consulte.

Après paiement : bon par e-mail (PHP `mail()`, expéditeur `mail_from`), e-mail au gestionnaire (`notify_email`), dates bloquées dans le calendrier du logement (flux iCal public `https://admin.saborvoyage.com/ical/<résidence>-<appart>.ics`, à donner à Airbnb/Booking), lien WhatsApp du bon dans le détail.

### Réglage dans `config.local.php` (le serveur, jamais Git)

```php
'payments' => [
  'gateway'  => 'none',     // 'none' = fermé | 'sandbox' = simulé (TEST, aucun argent) | 'payzone'
  'currency' => 'EUR',      // devise débitée : 'EUR' ou 'MAD'
  'eur_mad'  => 10.8,       // taux fixe utilisé si currency = 'MAD'
  'deposit_pct' => 30,
  'payzone'  => [
    'originator' => '000000',            // identifiant marchand à 6 chiffres donné par Payzone
    'password'   => '…',                 // mot de passe API donné par Payzone
    'base_url'   => 'https://paiement.payzone.ma',
    'create_path'  => '…',               // chemin de « création de paiement » (à demander à Payzone)
    'redirect_tpl' => '…{customerToken}…', // URL de la page de paiement, avec {customerToken} / {merchantToken}
    'status_path'  => '/{merchantToken}/status',
    'amount_unit'  => 'minor',           // 'minor' (centimes) ou 'major' (unités) selon Payzone
  ],
],
'notify_email' => 'saborvoyage@gmail.com', 'mail_from' => 'noreply@saborvoyage.com',
```

Pour tester sans Payzone : `'gateway' => 'sandbox'`. Une fausse page de paiement « TEST » s'ouvre, les e-mails sont marqués [TEST], et ces réservations sont cachées des totaux. **Ne jamais laisser `sandbox` en production publique.**

### À faire valider avec la documentation / le bac à sable Payzone

La documentation publique (developers.payzone.ma/PaymentPageAPI) ne donnait pas : l'URL de création, les noms exacts des champs de la requête, l'URL de la page de paiement, ni le chemin du code résultat dans la réponse d'état. Ces points sont marqués « A VALIDAR » dans `src/pay.php` ; tant que `create_path` et `redirect_tpl` sont vides, le pilote Payzone refuse de fonctionner (il ne simule jamais un paiement). URL à enregistrer chez Payzone : notification `https://admin.saborvoyage.com/pay/notify/payzone` ; retour `https://admin.saborvoyage.com/pay/return/<réf>` (envoyé à chaque paiement).

### Seguridad de las reservas (revisión del PR 10)

- **Reintentos de pago**: cada intento abierto en Payzone se guarda (`pay_tokens`) y *todos* se consultan al confirmar. Si el cliente paga el primero después de abrir un segundo, la reserva se confirma igual; si paga los dos, se marca « PAIEMENT EN DOUBLE » y se avisa al gestor para reembolsar uno. Un nuevo intento se bloquea `retry_wait_minutes` (15) si el anterior sigue sin resultado.
- **Precio del transfer**: las coordenadas salen del servidor (lista de `loc.js`, lugares añadidos en el admin, Google Places cacheado o consulta a OpenStreetMap). Las direcciones « libres » usan el centro de su zona, se marcan para confirmar con el cliente y se señalan « À VÉRIFIER » si el texto cita otra ciudad. El detalle y el correo al gestor muestran km, nombres y enlace al mapa.
- **Retenciones**: una reserva de alojamiento sin pagar retiene las fechas `hold_minutes` (15); un nuevo intento de la misma persona sustituye al anterior; máximo `ip_pending_acc` (2) pendientes y `ip_hourly` (10) reservas por hora y por IP; el formulario exige un tiempo mínimo (`min_form_ms`).
- **Antelación mínima del transfer**: en Admin > Transferts > Distance et longs trajets (6 h por defecto, 0 = ninguna).
- **CSV** solo para propietario y gestor. **iCal** de salida con clave secreta (`?t=`) y un enlace por plataforma (`&for=airbnb|booking|autre`) que excluye lo que esa plataforma ya conoce.

### Synchronisation iCal (Airbnb, Booking, autres)

- Import : par appartement, liens dans Admin > Calendriers. Lecture toutes les 15 min par le **cron** (commande affichée en bas de la page Calendriers : `wget -q -O /dev/null "https://admin.saborvoyage.com/ical/sync?t=…"`, à créer dans Hostinger > Avancé > Tâches Cron) et, en secours, à chaque visite du panneau/catalogue (max. toutes les 5 min). Avant d'accepter une réservation web, le serveur relit les liens de l'appartement s'ils datent de plus de 3 min.
- Une lecture réussie remplace uniquement les dates de CETTE plateforme ; une lecture en échec garde les anciennes dates et affiche l'erreur (e-mail au gestionnaire après 6 h d'échec, et en cas de dates occupées par deux origines).
- Export : `/ical/<résidence>-<appart>.ics?t=<clé>&for=airbnb|booking|autre` (dates entières, UID stable, sans les dates de la plateforme destinataire).
- Calendrier public (`/api/catalogue`) : uniquement les dates, jamais l'origine ni les notes.

## Avis Booking (onglet « Avis »)

Un document `rev` par appartement (id `résidence--appartement`) : lien Booking, note globale, avis copiés à la main (`show` = coché, l'ordre de la liste = ordre d'affichage). Booking interdit la lecture automatique de ses pages, donc pas de scraping. `/api/catalogue` ne publie que les avis cochés ; le serveur nettoie tout ce qui arrive (`rev_clean`, lien limité à booking.com). Étoiles = note sur 10 ÷ 2.

## Statistiques (/stats)
Mesure anonyme, sans cookies. La web envoie des évènements à `/api/stat` (track.js) ; les paiements « payé » et « refusé » sont notés par le serveur après vérification Payzone. Tables créées toute seules : `st_ev`, `st_bk`, `st_rl`. Conservation 13 mois. Options dans `config.local.php` : `'stats' => ['enabled' => true, 'retention_days' => 395]`. Pour exclure un appareil : ouvrir `https://saborvoyage.com/?stats=off` une fois.
