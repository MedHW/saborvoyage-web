# admin.saborvoyage.com (PHP + MySQL)

- `index.php` router; `install.php` instalador de una sola vez; `src/` codigo; `assets/` panel.
- `config.local.php` (claves de la base) lo crea el instalador EN EL SERVIDOR; esta en .gitignore. La contrasena de los usuarios solo existe como hash en la base de datos.
- API publica: `/api/catalogue` (solo lectura, sin URLs privadas de iCal). API privada: `/api/doc/{kind}/{id}`, `/api/upload`.
- Fotos subidas: `uploads/` (fuera de git, sobrevive a los despliegues).
- Prueba local: `php -S 127.0.0.1:8099` con un router que mande todo a index.php; en el instalador, servidor `sqlite`.

## Réservations et paiement en ligne

Flux : le visiteur confirme sur saborvoyage.com → `POST /api/booking` (le serveur **recalcule le prix**, enregistre la réservation `pending`, ouvre le paiement) → page de paiement Payzone → retour sur `/paiement/<réf>/<clé>` (la page demande l'état au serveur). L'état ne change **que** quand le serveur a vérifié le paiement auprès de la passerelle (notification `POST /pay/notify/payzone` ou retour du navigateur, dans les deux cas suivis d'une requête d'état serveur-à-serveur, avec contrôle du montant et de la devise). Une notification répétée ne fait rien de plus (un seul e-mail, un seul blocage de dates).

États : `pending` (en attente, devient « expirée » après 2 h) → `paid` (acompte ou total payé ; le solde se marque « encaissé sur place » dans l'admin) · `failed` · `cancelled` · `refunded`. Admin : **Réservations** (liste, filtres, export CSV, détail, historique, note). Propriétaire et gestionnaire modifient ; « Lecture seule » consulte.

Après paiement : bon par e-mail (PHP `mail()`, expéditeur `mail_from`), e-mail à la société (réglable dans Bureaucratie > Destinataires, par défaut saborvoyage@gmail.com ; `notify_email` n'est plus utilisé), dates bloquées dans le calendrier du logement (flux iCal public `https://admin.saborvoyage.com/ical/<résidence>-<appart>.ics`, à donner à Airbnb/Booking), lien WhatsApp du bon dans le détail.

### Réglage dans `config.local.php` (le serveur, jamais Git)

```php
'payments' => [
  'gateway'  => 'none',     // 'none' = fermé | 'sandbox' = simulé (TEST, aucun argent) | 'payzone'
  // La monnaie est toujours le dirham (MAD) : prix, paiement Payzone et factures. Plus de réglage « currency ».
  'eur_mad'  => 10.8,       // sert uniquement à convertir une seule fois d'anciens prix saisis en euros
  'deposit_pct' => 30,
  'payzone'  => [
    // valeurs du fichier « launch credentials » de Payzone (compte de test d'abord)
    'paywall_url'      => '…',   // URL du paywall
    'merchant_account' => '…',   // nom du compte marchand
    'paywall_secret'   => '…',   // clé secrète de signature du paiement
    'notification_key' => '…',   // clé de vérification des notifications
    // facultatif (section « API » du PDF : relecture de l'état, remboursement) ; sans eux, la notification signée suffit
    // 'api_base' => '…', 'caller_name' => '…', 'caller_password' => '…',
  ],
],
'notify_email' => 'saborvoyage@gmail.com', 'mail_from' => 'noreply@saborvoyage.com',
```

Pour tester sans Payzone : `'gateway' => 'sandbox'`. Une fausse page de paiement « TEST » s'ouvre, les e-mails sont marqués [TEST], et ces réservations sont cachées des totaux. **Ne jamais laisser `sandbox` en production publique.**

### Payzone PayWall (document « Payzone PayWall – step by step tutorial »)

Le serveur signe le paiement (SHA-256 de `paywall_secret` + JSON) et `/pay/go/<réf>` envoie le POST au paywall ; la clé ne quitte jamais le serveur. Notification : `POST /pay/notify/payzone` (réponse HTTP 200), signature HMAC-SHA256 vérifiée (`X-Callback-Signature`). Seul `CHARGED` avec une transaction `APPROVED` et `resultCode` 0 confirme ; si `api_base`/`caller_*` sont renseignés, l'état est en plus relu via `GET /api/v3/charges/{chargeId}`. le montant (MAD) et la devise sont contrôlés. Carte de test : 4111 1111 1111 1111, date future, CVV 000. À vérifier au premier essai : format de `price` (« 120.00 »), nom du `skin`.

### Seguridad de las reservas (revisión del PR 10)

- **Reintentos de pago**: cada intento abierto en Payzone se guarda (`pay_tokens`) y *todos* se consultan al confirmar. Si el cliente paga el primero después de abrir un segundo, la reserva se confirma igual; si paga los dos, se marca « PAIEMENT EN DOUBLE » y se avisa al gestor para reembolsar uno. Un nuevo intento se bloquea `retry_wait_minutes` (15) si el anterior sigue sin resultado.
- **Precio del transfer**: las coordenadas salen del servidor (lista de `loc.js`, lugares añadidos en el admin, Google Places cacheado o consulta a OpenStreetMap). Las direcciones « libres » usan el centro de su zona, se marcan para confirmar con el cliente y se señalan « À VÉRIFIER » si el texto cita otra ciudad. El detalle y el correo al gestor muestran km, nombres y enlace al mapa.
- **Retenciones**: una reserva de alojamiento sin pagar retiene las fechas `hold_minutes` (15); un nuevo intento de la misma persona sustituye al anterior; máximo `ip_pending_acc` (2) pendientes y `ip_hourly` (10) reservas por hora y por IP; el formulario exige un tiempo mínimo (`min_form_ms`).
- **Antelación mínima del transfer**: en Admin > Transferts > Distance et longs trajets (6 h por defecto, 0 = ninguna).
- **CSV** solo para propietario y gestor. **iCal** de salida con clave secreta (`?t=`) y un enlace por plataforma (`&for=airbnb|booking|autre`) que excluye lo que esa plataforma ya conoce.

### Synchronisation iCal (Airbnb, Booking, autres)

- Import : par appartement, liens dans Admin > Calendriers. Lecture toutes les 15 min par le **cron** (commande affichée en bas de la page Calendriers : `wget -q -O /dev/null "https://admin.saborvoyage.com/ical/sync?t=…"`, à créer dans Hostinger > Avancé > Tâches Cron) et, en secours, à chaque visite du panneau/catalogue (max. toutes les 5 min). Avant d'accepter une réservation web, le serveur relit les liens de l'appartement s'ils datent de plus de 3 min.
- Rappel de la veille : cron **toutes les heures** sur `https://admin.saborvoyage.com/cron/rappels?t=…` (commande affichée dans Admin > Calendriers). À partir de 17 h (heure du Maroc) chaque client dont le service a lieu le lendemain reçoit un court e-mail, une seule fois (clé `rm:…` dans `meta`). Options : `&dry=1` liste sans envoyer, `&force=1` ignore l'heure. WhatsApp : boutons « Confirmation / Rappel par WhatsApp » (lien wa.me, texte dans la langue du client) sur la fiche réservation, sans compte Meta.
- Une lecture réussie remplace uniquement les dates de CETTE plateforme ; une lecture en échec garde les anciennes dates et affiche l'erreur (e-mail au gestionnaire après 6 h d'échec, et en cas de dates occupées par deux origines).
- Export : `/ical/<résidence>-<appart>.ics?t=<clé>&for=airbnb|booking|autre` (dates entières, UID stable, sans les dates de la plateforme destinataire).
- Calendrier public (`/api/catalogue`) : uniquement les dates, jamais l'origine ni les notes.

## Bureaucratie (factures, e-mails, codes)

Menu **Bureaucratie** dans l'admin : Factures · Données fiscales · Codes de réservation · Modèles d'e-mail · Destinataires.

- **Facture PDF** : émise automatiquement dès qu'un paiement est vérifié (acompte ou total), puis une facture de **solde** quand l'admin marque « solde encaissé sur place ». Envoyée au client en pièce jointe (avec le bon de réservation), copiée à l'équipe, et téléchargeable depuis la page de confirmation du site. Générée sans bibliothèque (`src/pdf.php`), toujours à partir de l'instantané figé dans la base.
- **Règles** : numérotation séquentielle **sans trou**, par série et par année (`FA-2026-000001`, avoirs `AV-…`), prise dans la même transaction que l'insertion ; une facture émise ne se modifie ni ne se supprime jamais (empreinte SHA-256 vérifiée) ; correction = **avoir** (total ou partiel, depuis la fiche de la facture) puis nouvelle facture. Un remboursement marqué dans Réservations émet les avoirs tout seul. Documents de paiements de test : série `TEST-…`, séparée, masquée par défaut.
- **Données fiscales** (propriétaire) : raison sociale, ICE (15 chiffres), IF, RC, patente, CNSS, licence, adresse, TVA par activité (prix du site = TTC, la facture en déduit le HT), taxe de séjour par personne et nuit (incluse, hors base de TVA), mention de TVA, conditions. **Les taux de TVA sont à valider avec le comptable** ; tant que ce n'est pas coché, un rappel s'affiche.
- **Code de réservation** (« plaque ») : `SV-<type><ville>-<service>-<AAMMJJ>-<n°>`, ex. `SV-LMR-MAJ1-261223-001`. Tables de correspondance (type, ville, service, année, mois) éditables ; le code est **figé** à la réservation. Recherche par code dans Réservations et Factures ; « Décoder » dans la page Codes. La référence `SV-L…` des liens ne change pas.
- **Destinataires** : adresses e-mail des membres de l'équipe, puis pour chaque logement / excursion / type de transfert qui reçoit : nouvelle réservation, copie des factures, alertes. L'e-mail de la société reçoit toujours tous les avis ; les choix par service s'ajoutent.
- **Modèles d'e-mail** : même cadre (logo, coordonnées, mentions légales) pour tous les e-mails ; textes modifiables en FR/EN/ES ; aperçu et e-mail de test.
- **Envoi** : par défaut `mail()` du serveur (`mail_from`). Pour plus de fiabilité, section optionnelle dans `config.local.php` : `'smtp' => ['host' => 'smtp.hostinger.com', 'port' => 465, 'secure' => 'ssl', 'user' => 'saborvoyage@saborvoyage.com', 'pass' => '…']` (`secure` : `ssl`, `tls` ou vide). Le bouton « Envoyer un e-mail de test » vérifie le tout.

## Avis Booking (onglet « Avis »)

Un document `rev` par appartement (id `résidence--appartement`) : lien Booking, note globale, avis copiés à la main (`show` = coché, l'ordre de la liste = ordre d'affichage). Booking interdit la lecture automatique de ses pages, donc pas de scraping. `/api/catalogue` ne publie que les avis cochés ; le serveur nettoie tout ce qui arrive (`rev_clean`, lien limité à booking.com). Étoiles = note sur 10 ÷ 2.

## Statistiques (/stats)
Mesure anonyme, sans cookies. La web envoie des évènements à `/api/stat` (track.js) ; les paiements « payé » et « refusé » sont notés par le serveur après vérification Payzone. Tables créées toute seules : `st_ev`, `st_bk`, `st_rl`. Conservation 13 mois. Options dans `config.local.php` : `'stats' => ['enabled' => true, 'retention_days' => 395]`. Les appareils de l'équipe s'excluent seuls à la connexion (témoin `sv_team`, voir docs/DATA_DICTIONARY.md) ; à la main : `https://saborvoyage.com/?stats=off`.

## Publicité (/ads)
Direction uniquement (propriétaire et gestionnaire ; contrôle dans `ads_route`, testé par `tests/ads_test.php` et `tests/perms_test.php`). Trois onglets par plateforme (ChatGPT d'abord ; Google, Meta et TikTok utilisent le même code) :
- **Étude** : prévision avec des curseurs (budget, prix du clic, une réservation tous les N clics, valeur, part qui reste). S'enregistre comme plan de la campagne.
- **Réel** : dépense et clics de la plateforme (saisis à la main ou importés de son fichier « Export daily values »), visites et parcours comptés par le site, réservations réelles et payées lues dans `bookings`. Compare ensuite au plan.
- **Campagnes et liens** : chaque campagne a un code ; l'annonce pointe vers `https://saborvoyage.com/…?ad=<code>`.

Chaîne : `track.js` garde `ad` dans l'onglet (sessionStorage, pas de cookie) → `/api/stat` remplit `ad_visit` → `booking_create` note `bookings.ad_code` (code connu seulement). Rien n'est envoyé à la plateforme : ni pixel, ni API de conversions. Une personne qui revient un autre jour n'est pas reliée (résultat = minimum). Pour ouvrir une autre plateforme : une ligne dans `ADS_PLATFORMS`.

## Avis Telegram et calendriers de réservations

- Telegram : un groupe avec « Thèmes » (Total, Trajets, Logements, Excursions, créés par le bot). Le jeton de @BotFather ne se saisit jamais dans l'admin : il va dans le fichier privé `~/sabor-private/config.php` (hors `public_html`, celui de `google_key`) : `'telegram_token' => '…'` (facultatif `'telegram_chat_id'`, `'telegram_lang' => 'fr'|'es'` (anglais par défaut)) ; `config.local.php` (`'telegram' => ['bot_token' => …]`) reste prioritaire. Ensuite, dans Admin → **Avis Telegram** : « Détecter la discussion », « Créer les thèmes », « Envoyer un message de test ». Variante : un chat par destination via `'telegram' => ['chats' => ['tot' => '-100…', 'trf' => …, 'acc' => …, 'exc' => …]]` (`chat` ou `chat:thème`). Chaque paiement confirmé (et remboursement) va dans « Total » et dans son type, avec client, e-mail, téléphone, trajet/séjour, total, payé, reste ; pas de TEST, pas de doublon, jamais d'impact sur le paiement.
- Calendriers : page **Calendriers**. Deux flux iCal `/cal/sejours.ics?t=…` et `/cal/transferts.ics?t=…` (lien secret ; réservations payées réelles seulement ; transferts avec l'heure de prise en charge et une durée estimée d'après les km). « Régénérer les liens » invalide les anciens. Le flux public par appartement (`/ical/<résidence>-<appart>.ics`) n'est pas modifié.

## Calendrier d'équipe · calendar.saborvoyage.com

Dossier `calendar/` (sous-domaine séparé, même base de données que l'admin ; il charge `../admin/src`). Trois calendriers : trajets, excursions, logements, alimentés par les réservations **payées** réelles. Comptes propres au calendrier (table `cal_users`), créés dans **Admin > Équipe > Accès au calendrier** : identifiant, mot de passe, calendriers visibles, niveau « Peut attribuer » ou « Lecture seule ». « Qui s'en occupe » est enregistré dans `cal_assign`. Sous-domaine Hostinger : dossier racine `public_html/calendar`. Facultatif : `'calendar_url'` dans `config.local.php`.

## Application (rediseño 19-dic) · `calendar.saborvoyage.com/app`
Interfaz en barre d'icônes : chauffeur = Jour · Calendrier · Messages · Compte ; direction = Jour · Calendrier · Alertes · Chauffeurs · Compte.
- **Itinéraire** : bouton Google Maps avec la destination déjà remplie (point de prise en charge avant « Commencer », destination après), navigation depuis la position du téléphone.
- **Position** : demandée à l'ouverture ; avant de commencer, l'app envoie la position (30 s) pour les services dans les 90 min ; à moins de 150 m du départ la direction voit « Sur place » et reçoit un avis (une fois).
- **Messagerie** de ida y vuelta : table `app_chat` (un fil par chauffeur) ; le chauffeur répond depuis Messages, la direction reçoit l'avis (push) ; API `/app/api/chat`, `chat/read`.
- **Profil** : à la première connexion le chauffeur renseigne téléphone, WhatsApp (case « même numéro ») et e-mail facultatif (`/app/api/profile`, colonnes `wa`, `prof_done`). La direction crée un chauffeur depuis l'onglet Chauffeurs (`driver/create`).
- **Direction** : filtres ville / chauffeur / type ; calendrier en colonnes par chauffeur (les chevauchements se placent côte à côte) ; ville déduite des coordonnées de départ (`app_city`).

## Application Android (chauffeurs et direction) · `calendar.saborvoyage.com/app`

PWA instalable (Chrome > ⋮ > « Installer l'application »), sans Play Store. Code : `admin/src/app.php` (serveur), `calendar/index.php` (routes `/app`, `/app/api/*`, `/cron/app`), `calendar/assets/app.js|css`, `calendar/sw.js`. Test : `php admin/tests/app_test.php` (CI « db-smoke »).

- **Comptes** : ceux d'Admin > Équipe (table `cal_users`). Rôle **Chauffeur** = ses services ; rôle **Direction (application)** = tout, alertes, appels. Mohamed et Badr sont créés une seule fois au premier accès (`APP_SEED`, uniquement des hachages ; mots de passe provisoires à changer dans Équipe).
- **Services** : réservations payées et réelles (trajets, chauffeur privé, excursions, arrivées en logement) + l'attribution du calendrier (`cal_assign`). États dans `app_svc` : pas commencé → en cours → terminé (bouton, ou position à moins de 250 m de la destination, deux relevés de suite).
- **Avis** : Web Push **sans contenu** (VAPID, clé générée dans `meta.vapid_pem`) ; le service worker lit ensuite `/app/api/inbox?sw=1`. Boîte de réception dans `app_msg` (une seule fois par `dkey`). 1 h avant → chauffeur ; 5 min après l'heure sans « Commencer » → direction (+ chauffeur + Telegram), rappel à 20 min ; sans chauffeur à 2 h → direction. Résumé du matin dès 7 h.
- **Cron** (Hostinger > Avancé > Tâches Cron, toutes les 5 min) : la commande est affichée dans Admin > Équipe (`/cron/app?t=…`). Sans cron, les contrôles se font tout de même chaque fois que quelqu'un a l'application ouverte.
- **Limites** : la position n'est suivie que application ouverte (une PWA ne peut pas la suivre en arrière-plan) ; une excursion sans heure n'a pas d'alerte de retard tant que la direction n'a pas fixé une heure dans l'application.

### Telegram × application
`admin/src/tgdrv.php`. Tema **« Statut des trajets »** del grupo (se crea con « Créer les thèmes » en Admin > Avis Telegram): programa del día a las 7 h y cada cambio (commencé, terminé, retard, sans chauffeur, problème signalé, annulation). **Mensajes privados** del bot a cada chauffeur (y a la dirección que se vincule): solo sus servicios, con botones « Commencer » / « Terminer » y `/today`. Vinculación: Admin > Équipe > ficha de la persona > Telegram (enlace + QR `t.me/<bot>?start=<id>-<código>`; basta pulsar « Démarrer » una vez). Requiere activar el webhook una vez (« Activer les messages privés » en Admin > Avis Telegram → `setWebhook` a `/tg/hook`, firmado con `secret_token`). « Détecter le groupe » retira el webhook y lo vuelve a poner. Test: `php admin/tests/tgdrv_test.php` (falso servidor `tg_stub.php`).

## Admin dentro de la app (20-dic)
- Pestaña «Admin» en la app, solo para dirección (rol admin): abre `admin.*` en un cuadro a pantalla completa (`admin_url` en `/app/api/day`). Conserva su login y su verificación en 2 pasos; no hay acceso saltándose el 2FA.
- El admin admite ser mostrado solo por `calendar.*` (`frame_anc()` en `views.php`, CSP `frame-ancestors`); la app permite `frame-src` solo hacia el admin.
- Menú lateral retráctil: en el admin web, botón «Réduire le menú» (se recuerda en localStorage); dentro de la app es siempre un cajón con botón ☰. Elegir una página lo vuelve a cerrar.
- Barra de día de la app: ‹ fecha › y botón «Aujourd'hui».

## Huella / Face ID y cuentas de dirección (20-dic)
- WebAuthn (passkeys) sin librerías: `admin/src/passkey.php` (CBOR mínimo, ES256, OpenSSL). Se registra en Mon compte → «Empreinte / Face ID» y se usa con el botón de la pantalla de acceso (clave residente, verificación biométrica obligatoria, contador anti-copia, origen y dominio validados). Tablas `adm_passkey`, `adm_trust`.
- Dispositivo de confianza: con «Rester connecté» marcado, el código de 2 pasos se pide una vez cada 30 días por dispositivo (cookie `svtr`, solo su hash en BD); la sesión larga caduca a los 30 días de inactividad (la normal sigue en 8 h). Regenerar la clave 2FA borra los dispositivos de confianza.
- Cuentas: `admin` (Badr; se rellena el nombre si estaba vacío) y `admin2` (Mohamed, owner), creada una vez con hash bcrypt en `PK_ADMIN2_HASH`. Cambiar la clave desde Mon compte en cuanto se pueda.
- Dentro de la app (iframe), el iframe lleva `allow="publickey-credentials-get/create"` hacia admin.*.
- Pruebas: `admin/tests/passkey_test.php` (CI) y comprobación manual con autenticador virtual de Chromium.

## Carte en direct de los chóferes (20-dic)
- El chófer envía su posición (`POST /app/api/loc`, cada 30 s) solo mientras la app está abierta y visible y tiene permiso de ubicación; tabla `app_loc` (una fila por chófer, solo la última posición). La app lo explica en Compte.
- Dirección: Chauffeurs → «Carte en direct» (`GET /app/api/fleet`, refresco cada 5 s): mapa MapLibre (OpenFreeMap, copia local en `calendar/assets/maplibre`) con un marcador por chófer (atenuado si lleva más de 2 min sin señal) y lista con servicio actual, distancia a su destino, Google Maps, llamada y mensaje.

## Rôle « Réception » (réceptionniste)

Équipe > Ajouter > **Réceptionniste** crée deux accès avec le même mot de passe (4 caractères minimum) : `<utilisateur>` pour l'administration (sans 2FA : accès limité, session de 30 jours ; l'empreinte reste possible) et `<utilisateur>.app` pour l'application (rôle Direction sans accès aux chiffres). Dans l'administration, le serveur (`rcp_gate`, support.php) ne lui ouvre que Contenu > Logements, Calendriers iCal, Prix et saisons, photos et son compte. Tarifs, réglages, réservations, factures, promos, stats et équipe répondent 403 ; elle ne peut pas supprimer un logement. Dans l'application elle voit calendrier, alertes, chauffeurs : créer, attribuer, supprimer (désactiver) un chauffeur.

La réception gère aussi les chauffeurs dans l'administration (menu « Chauffeurs » = Équipe limitée aux chauffeurs : créer, modifier, retirer). Fonctions supplémentaires éteintes par défaut, à allumer dans sa fiche (Équipe > Réception) : Réservations et clients, Statistiques, en lecture seule. Les positions en direct se voient dans l'application (onglet Chauffeurs).

Accueil de la réception (`/`) : trois entrées, **Trajets et alertes**, **Chauffeurs**, **Logements**. « Trajets et alertes » (`/trajets`) l'ouvre dans l'application (calendrier, attribution, alertes, position des chauffeurs) sans second mot de passe, via un jeton à usage unique de 60 s vers l'accès `<utilisateur>.app` (`/app/sso`).

## Messagerie individuelle (comme WhatsApp)

Chaque conversation relie un chauffeur à UNE personne de la direction ou de la réception (`app_chat.staff_id`). Seuls ces deux-là la voient, pas même la propriété. Le chauffeur choisit son interlocuteur dans l'onglet Messages. Les anciens fils partagés sont répartis une fois (`chat_priv_1`). Le chauffeur ne peut plus être supprimé depuis l'application : uniquement dans l'admin (Équipe / Chauffeurs).

## Types de service, couleurs, carte de réservation (24 déc.)

Un code par service (`kc`) : ville (bleu), départ aéroport (vert), arrivée aéroport (rouge), chauffeur privé (gris foncé), excursion (violet), check-in (marron clair), check-out (marron foncé). Une réservation saisie à la main (`details.ext`) garde sa couleur avec un cadre jaune. Constantes : `TC_KINDS` (teamcal.php).
Chaque réservation s'ouvre en carte (`cardDetail` dans app.js) avec toutes ses propriétés ; l'argent et l'e-mail ne sont donnés qu'à la direction. Le nombre de personnes (`bk_pax`) figure dans le bon, Telegram, la carte et le résumé interne ; le chauffeur privé le demande désormais (champ `pax`, 1 à 8).
Notes de changement (adresse, jour, heure, personnes, note) : table `bk_log`, `bk_log_add()` / `bk_log_get()` ; l'heure fixée dans l'app y est inscrite toute seule ; la direction qui peut modifier ajoute une note depuis la carte (`POST /app/api/note`). Les modifications approuvées (DGM) doivent appeler `bk_log_add()`.
Un chauffeur voit dans son calendrier ses trajets ET ses excursions (`TC_DRIVER_CALS`) ; les services sans heure vont dans la bande « Sans heure ».

## Supplément « hôtels de luxe » (transferts)
Admin > Contenu > Transferts > « Hôtels de luxe ». Document `tarif/conf`, clé `lux` : `{on, price, list:[{n, lat, lng, r, price?, ref?, on}]}`. Un trajet dont le départ ou l'arrivée tombe dans le rayon `r` (mètres) d'un hôtel de la liste paie le supplément, une fois par trajet (aller-retour : deux fois), en plus de n'importe quel tarif (tranches, km, court trajet, trajet spécial). Deux hôtels de la liste aux deux bouts : un seul supplément, le plus élevé. `ref` = le même hôtel dans le catalogue `loc.js`, dont les coordonnées comptent aussi. Calcul : `lux_fare()` dans `src/booking.php` (serveur, fait foi) et `luxFare()` dans `transfer.js` (affichage). La réservation garde `lux_c` et `lux_n` (visibles dans la fiche de réservation de l'admin, pas par le client). Tests : `php admin/tests/lux_test.php`, `node tests/lux-parity.js`.
