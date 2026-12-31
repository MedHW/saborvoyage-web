/* Panneau Statistiques : dessine les données de /stats/data en SVG/HTML, sans bibliothèque.
   Textes en FR / EN / ES (le choix est mémorisé dans ce navigateur). */
(function(){
const $=s=>document.querySelector(s),root=$('#st');
const LS=(()=>{try{return localStorage}catch(e){return {getItem(){return null},setItem(){}}}})();
let L=(document.cookie.match(/(?:^|; )adm_lang=(fr|en|es)/)||[])[1]||LS.getItem('st_lang');if(!['fr','en','es'].includes(L))L='fr';
const LI={fr:0,en:1,es:2},LOC={fr:'fr-FR',en:'en-GB',es:'es-ES'};
const D={
ex_t:['Exporter','Export','Exportar'],ex_ev:['Événements (CSV)','Events (CSV)','Eventos (CSV)'],ex_se:['Recherches de transfert (CSV)','Transfer searches (CSV)','Búsquedas de traslado (CSV)'],ex_all:['Tout, avec dictionnaire (JSON)','Everything, with data dictionary (JSON)','Todo, con diccionario (JSON)'],ex_n:['Période affichée · données anonymes · schéma v2','Period shown · anonymous data · schema v2','Periodo mostrado · datos anónimos · esquema v2'],
rl_t:['Réel · services payés','Real · paid services','Real · servicios pagados'],rl_p:['Chiffres tirés des réservations vérifiées auprès de Payzone, pas des visites. Les paiements de test sont exclus.','Figures from bookings verified with Payzone, not from visits. Test payments are excluded.','Cifras de reservas verificadas con Payzone, no de visitas. Los pagos de prueba están excluidos.'],
rl_a:['Réservations payées','Paid bookings','Reservas pagadas'],rl_b:['Revenu encaissé (net des remboursements)','Revenue collected (net of refunds)','Ingreso cobrado (neto de reembolsos)'],rl_c:['dont {0} réalisée(s)','{0} fulfilled','{0} realizada(s)'],
rl_pz:['Via Payzone','Via Payzone','Vía Payzone'],rl_ext:['Réservations externes (compte à part)','External bookings (separate account)','Reservas externas (cuenta aparte)'],rl_out:['Hors Payzone (sur place)','Outside Payzone (on the spot)','Fuera de Payzone (en mano)'],rl_k:['Par service','By service','Por servicio'],rl_pr:['Codes promo utilisés : {0} · remises {1}','Promo codes used: {0} · discounts {1}','Códigos promo usados: {0} · descuentos {1}'],rl_last:['Dernières réservations payées','Latest paid bookings','Últimas reservas pagadas'],rl_none:['Aucun paiement réel sur la période.','No real payment in this period.','Ningún pago real en el periodo.'],
cl_t:['Terminées, annulées, remboursées','Completed, cancelled, refunded','Cumplidas, canceladas, reembolsadas'],cl_p:['États finaux des réservations réellement payées. Marquez un service comme réalisé depuis la fiche réservation.','Final states of really paid bookings. Mark a service as fulfilled from the booking page.','Estados finales de reservas realmente pagadas. Marca un servicio como realizado desde la ficha de la reserva.'],
cl_d:['Service réalisé','Service fulfilled','Servicio cumplido'],cl_c:['Annulée, à rembourser','Cancelled, to refund','Cancelada, por reembolsar'],cl_r:['Remboursée','Refunded','Reembolsada'],
sx_t:['Recherches seules · sans paiement','Searches only · no payment','Solo búsquedas · sin pago'],sx_p:['Visites qui ont cherché ou commencé à réserver. Ce n\'est pas de l\'argent encaissé.','Visits that searched or started a booking. This is not money collected.','Visitas que buscaron o empezaron a reservar. No es dinero cobrado.'],
sx_s:['Visites avec recherche','Visits with a search','Visitas con búsqueda'],sx_w:['Sans aucun paiement','With no payment','Sin ningún pago'],sx_cv:['Recherche → paiement réel','Search → real payment','Búsqueda → pago real'],sx_ab:['Paiements commencés mais non finis : {0}','Payments started but not completed: {0}','Pagos empezados sin terminar: {0}'],
rs_pending:['en attente','pending','pendientes'],rs_failed:['refusés','declined','rechazados'],rs_expired:['expirés','expired','caducados'],
tm_t:['Visites de l\'équipe','Team visits','Visitas del equipo'],
tm_p:['Écartez vos propres visites pour ne garder que les vrais clients. Rien n\'est effacé : chacune peut revenir dans les chiffres.','Leave out your own visits and keep only real customers. Nothing is erased: each one can go back into the figures.','Excluye tus propias visitas y quédate solo con los clientes reales. No se borra nada: cada una puede volver a las cifras.'],
tm_x1:['{0} visite écartée','{0} visit left out','{0} visita excluida'],tm_x:['{0} visites écartées','{0} visits left out','{0} visitas excluidas'],tm_from:['compté depuis le {0}','counted since {0}','contado desde el {0}'],
tm_a:['Vos appareils','Your devices','Tus aparatos'],tm_ok:['Ce navigateur ne compte plus','This browser no longer counts','Este navegador ya no cuenta'],
tm_ap:['C\'est automatique pour toute personne de l\'équipe qui se connecte à l\'administration, au calendrier ou à l\'application. Pour un autre appareil, ouvrez-y ce lien une fois.','Automatic for anyone on the team who signs in to the admin, the calendar or the app. For any other device, open this link on it once.','Es automático para quien del equipo entre en el admin, el calendario o la app. En cualquier otro aparato, abre este enlace una vez.'],
tm_cp:['Copier','Copy','Copiar'],tm_cd:['Copié','Copied','Copiado'],
tm_b:['Votre wifi','Your Wi-Fi','Tu wifi'],tm_bp:['Écarte pendant 30 jours les nouvelles visites venues de votre connexion actuelle. À réserver au bureau ou à la maison, jamais en données mobiles ni sur le wifi d\'un logement loué.','Leaves out new visits from your current connection for 30 days. For the office or home only, never on mobile data or a rental\'s Wi-Fi.','Excluye durante 30 días las visitas nuevas desde tu conexión actual. Solo para la oficina o casa, nunca con datos móviles ni en el wifi de un alojamiento.'],
tm_bn:['Écarter ce wifi','Leave out this Wi-Fi','Excluir este wifi'],tm_bm:['ici','here','aquí'],tm_bu:['jusqu\'au {0}','until {0}','hasta el {0}'],tm_br:['Arrêter','Stop','Parar'],tm_bz:['Annuler et remettre les visites ({0})','Undo and put visits back ({0})','Deshacer y devolver visitas ({0})'],
tm_s:['Début des chiffres','Start of figures','Inicio de las cifras'],tm_sp:['Mesure en place depuis le {0}. Choisissez une date plus tardive pour ignorer les jours d\'essai, quand le site n\'était ouvert que par vous.','Measuring since {0}. Pick a later date to skip the trial days, when only you were opening the site.','Se mide desde el {0}. Elige una fecha posterior para ignorar los días de prueba, cuando solo entrabais vosotros.'],tm_ss:['Appliquer','Apply','Aplicar'],tm_sx:['Tout compter','Count everything','Contar todo'],
tm_c:['Visites déjà enregistrées','Visits already recorded','Visitas ya registradas'],tm_ci:['Elles sont anonymes : aucune ne porte de nom. Les probables se reconnaissent à un indice ; vous décidez.','They are anonymous: none carries a name. Likely ones are spotted from a clue; you decide.','Son anónimas: ninguna lleva nombre. Las probables se reconocen por un indicio; tú decides.'],
tm_f1:['Probables','Likely yours','Probables'],tm_f2:['Toutes','All','Todas'],tm_f3:['Écartées','Left out','Excluidas'],
tm_all:['Écarter les {0} probables','Leave out all {0} likely','Excluir las {0} probables'],tm_all1:['Écarter la visite probable','Leave out the likely visit','Excluir la visita probable'],
tm_h_test:['réservation test','test booking','reserva de prueba'],tm_h_busy:['très active','very active','muy activa'],tm_h_admin:['pendant un travail dans l\'admin','while someone was in the admin','mientras se trabajaba en el admin'],tm_net:['wifi de l\'équipe','team Wi-Fi','wifi del equipo'],tm_old:['avant le début','before the start','antes del inicio'],
tm_pv:['page|pages','page|pages','página|páginas'],tm_se:['recherche|recherches','search|searches','búsqueda|búsquedas'],tm_bo:['réservation commencée|réservations commencées','booking started|bookings started','reserva iniciada|reservas iniciadas'],
tm_n0:['Aucune visite probable en attente.','No likely visits waiting.','No queda ninguna visita probable.'],tm_n1:['Aucune visite enregistrée.','No visits recorded.','No hay visitas registradas.'],tm_n2:['Aucune visite écartée une par une.','No visit left out individually.','Ninguna visita excluida una a una.'],
tm_d1:['{0} écartée','{0} left out','{0} excluida'],tm_dn:['{0} écartées','{0} left out','{0} excluidas'],tm_r1:['{0} remise dans les chiffres','{0} put back','{0} devuelta a las cifras'],tm_rn:['{0} remises dans les chiffres','{0} put back','{0} devueltas a las cifras'],tm_sv:['Enregistré','Saved','Guardado'],tm_undo:['Annuler','Undo','Deshacer'],
tm_err:['L\'action n\'a pas abouti. Rechargez la page et réessayez.','That did not go through. Reload the page and try again.','No se ha podido guardar. Recarga la página e inténtalo de nuevo.'],
tm_e1:['Toutes les visites sont écartées','All visits are left out','Todas las visitas están excluidas'],tm_e2:['Rien n\'est perdu : ouvrez « Visites de l\'équipe » ci-dessous pour en remettre.','Nothing is lost: open “Team visits” below to put some back.','No se ha perdido nada: abre «Visitas del equipo» aquí abajo para devolver algunas.'],
dv_m:['mobile','mobile','móvil'],dv_d:['ordinateur','computer','ordenador'],dv_t:['tablette','tablet','tableta'],
title:['Statistiques','Statistics','Estadísticas'],j_ov:['Aperçu','Overview','Resumen'],j_pay:['Cobros','Payments','Cobros'],j_fn:['Parcours','Funnel','Recorrido'],j_it:['Fiches','Listings','Fichas'],j_tr:['Transferts','Transfers','Traslados'],j_au:['Audience','Audience','Audiencia'],
sub:['Du {0} au {1} · mesure anonyme, sans cookies · variations vs période précédente','{0} to {1} · anonymous, cookie-free · changes vs previous period','Del {0} al {1} · medición anónima, sin cookies · variaciones vs periodo anterior'],
p1:['Aujourd\'hui','Today','Hoy'],p7:['7 jours','7 days','7 días'],p30:['30 jours','30 days','30 días'],p90:['90 jours','90 days','90 días'],p365:['12 mois','12 months','12 meses'],
kall:['Tout','All','Todo'],kacc:['Logements','Stays','Alojamientos'],kexc:['Excursions','Excursions','Excursiones'],ktr:['Transferts','Transfers','Traslados'],
showtest:['Inclure les paiements de test','Include test payments','Incluir pagos de prueba'],
loading:['Chargement…','Loading…','Cargando…'],error:['Impossible de charger les statistiques. Rechargez la page.','Could not load the statistics. Reload the page.','No se pudieron cargar las estadísticas. Recarga la página.'],
off:['La mesure est désactivée dans la configuration (stats.enabled = false).','Measurement is turned off in the configuration (stats.enabled = false).','La medición está desactivada en la configuración (stats.enabled = false).'],
em_t:['Pas encore de données','No data yet','Aún no hay datos'],
em_p1:['Dès que des visiteurs consultent le site, tout apparaît ici : fiches vues, temps passé, étapes de réservation, abandons et leurs causes.','As soon as visitors browse the site, everything shows up here: pages viewed, time spent, booking steps, drop-offs and their causes.','En cuanto haya visitas en el sitio, aquí aparece todo: fichas vistas, tiempo, pasos de reserva, abandonos y sus causas.'],
em_p2:['Pour ne pas fausser les chiffres avec vos propres visites, ouvrez une fois {0} sur chaque appareil de l\'équipe.','To keep your own visits out of the figures, open {0} once on each team device.','Para que tus propias visitas no falseen las cifras, abre una vez {0} en cada dispositivo del equipo.'],
low:['Peu de données ({0} visiteurs) : les pourcentages bougent beaucoup avec si peu de monde. Lisez les tendances avec prudence.','Little data ({0} visitors): percentages swing a lot at this size. Read trends with care.','Pocos datos ({0} visitantes): con tan poca gente los porcentajes oscilan mucho. Interpreta las tendencias con prudencia.'],
lead:['À retenir','Key takeaways','Lo esencial'],
vs:['vs période précédente','vs previous period','vs periodo anterior'],
k_vis:['Visiteurs','Visitors','Visitantes'],k_views:['Fiches et pages vues','Pages viewed','Páginas vistas'],k_bo:['Réservations commencées','Bookings started','Reservas iniciadas'],
k_paid:['Réservations payées','Bookings paid','Reservas pagadas'],k_conv:['Conversion','Conversion','Conversión'],k_rev:['Encaissé en ligne','Collected online','Cobrado online'],k_ct:['Contacts directs','Direct contacts','Contactos directos'],
k_conv_h:['visiteurs → paiement','visitors → payment','visitantes → pago'],k_ct_h:['WhatsApp, téléphone, e-mail','WhatsApp, phone, email','WhatsApp, teléfono, correo'],
pts:['pt','pt','pt'],
ch_t:['Visites au fil des jours','Visits over time','Visitas día a día'],ch_p:['Chaque jour : visiteurs, réservations commencées et réservations payées.','Each day: visitors, bookings started and bookings paid.','Cada día: visitantes, reservas iniciadas y reservas pagadas.'],
lg_vis:['Visiteurs','Visitors','Visitantes'],lg_bo:['Réservations commencées','Bookings started','Reservas iniciadas'],lg_paid:['Payées','Paid','Pagadas'],
tip_vis:['visiteurs','visitors','visitantes'],tip_bo:['réservations commencées','bookings started','reservas iniciadas'],tip_paid:['payées','paid','pagadas'],
fn_t:['Du visiteur à la réservation payée','From visitor to paid booking','Del visitante a la reserva pagada'],fn_p:['Chaque barre compte des personnes distinctes. Le chiffre orange en dessous dit où l\'on en perd le plus.','Each bar counts distinct people. The orange line below shows where most are lost.','Cada barra cuenta personas distintas. La línea naranja indica dónde se pierde más gente.'],
f_v:['Ont visité le site','Visited the site','Visitaron el sitio'],f_view:['Ont regardé une fiche ou cherché un transfert','Looked at a listing or searched a transfer','Vieron una ficha o buscaron un traslado'],
f_bo:['Ont commencé une réservation','Started a booking','Empezaron una reserva'],f_contact:['Sont arrivés aux coordonnées','Reached the contact details','Llegaron a los datos de contacto'],
f_go:['Ont lancé le paiement','Started the payment','Iniciaron el pago'],f_paid:['Ont payé','Paid','Pagaron'],
f_loss:['{0} partis ({1} %)','{0} left ({1} %)','{0} se fueron ({1} %)'],f_big:['Plus gros point de fuite : {0} partis ({1} %)','Biggest leak: {0} left ({1} %)','Mayor fuga: {0} se fueron ({1} %)'],
f_of:['{0} % des visiteurs','{0} % of visitors','{0} % de los visitantes'],
wy_t:['Pourquoi ils s\'arrêtent','Why they stop','Por qué se detienen'],wy_p:['Parmi ceux qui ont commencé une réservation sans payer : à quelle étape ils s\'arrêtent, et ce qu\'ils ont rencontré.','Among people who started a booking and did not pay: the step they stopped at and what they ran into.','De quienes empezaron una reserva y no pagaron: en qué paso se detuvieron y qué encontraron.'],
st_t:['Où ils s\'arrêtent','Where they stop','Dónde se detienen'],st_bo:['Dates, trajet ou véhicule choisis, puis plus rien','Dates, route or vehicle chosen, then nothing','Fechas, trayecto o vehículo elegidos y nada más'],st_contact:['Formulaire de coordonnées ouvert, paiement non lancé','Contact form opened, payment not started','Formulario de datos abierto, pago no iniciado'],st_go:['Redirigés vers Payzone, paiement non abouti','Sent to Payzone, payment not completed','Enviados a Payzone, pago no completado'],
st_sum:['<b>{0}</b> visiteurs ont commencé une réservation sans la terminer, soit {1} % de ceux qui l\'ont commencée.','<b>{0}</b> visitors started a booking without finishing it, {1} % of those who started.','<b>{0}</b> visitantes empezaron una reserva sin terminarla, el {1} % de quienes la empezaron.'],
rs_t:['Ce qu\'ils ont rencontré','What they ran into','Qué encontraron'],rs_sess:['{0} visites touchées','{0} visits affected','{0} visitas afectadas'],rs_split:['<b>{0}</b> sont partis · {1} ont réussi malgré tout','<b>{0}</b> left · {1} got through anyway','<b>{0}</b> se fueron · {1} lo lograron igualmente'],
rs_silent:['Partis sans aucune erreur','Left without any error','Se fueron sin ningún error'],rs_silent_h:['Hésitation, comparaison de prix ou simple curiosité : rien dans le parcours ne les a bloqués.','Hesitation, price comparison or plain curiosity: nothing in the flow blocked them.','Dudas, comparación de precios o simple curiosidad: nada en el proceso los bloqueó.'],
rs_none:['Aucune erreur enregistrée sur la période.','No error recorded in this period.','Ningún error registrado en este periodo.'],
e_phone:['Numéro de téléphone refusé','Phone number rejected','Teléfono rechazado'],e_name:['Nom non rempli','Name left blank','Nombre sin rellenar'],e_email:['Adresse e-mail invalide','Invalid email address','Correo no válido'],e_cgv:['Conditions générales non cochées','Terms not ticked','Condiciones sin marcar'],
e_dates_taken:['Dates déjà réservées','Dates already booked','Fechas ya reservadas'],e_lead:['Départ trop proche (délai minimum)','Pick-up too soon (minimum notice)','Salida demasiado próxima (plazo mínimo)'],e_price:['Le prix avait changé','The price had changed','El precio había cambiado'],
e_gateway:['Service de paiement indisponible','Payment service unavailable','Servicio de pago no disponible'],e_closed:['Paiement en ligne pas encore ouvert','Online payment not open yet','Pago online aún no abierto'],e_far:['Trajet trop long ou groupe trop grand','Route too long or group too large','Trayecto demasiado largo o grupo grande'],
e_date:['Date invalide ou passée','Invalid or past date','Fecha no válida o pasada'],e_place:['Lieu de départ ou d\'arrivée incorrect','Wrong pick-up or drop-off place','Lugar de salida o llegada incorrecto'],e_throttle:['Trop de tentatives ou réservations en attente','Too many attempts or pending bookings','Demasiados intentos o reservas pendientes'],
e_pay_refused:['Paiement refusé par la banque ou Payzone','Payment declined by the bank or Payzone','Pago rechazado por el banco o Payzone'],e_other:['Autre erreur','Other error','Otro error'],
h_phone:['Vérifiez que le préfixe se choisit tout seul à la bonne place et que le message explique le nombre de chiffres.','Check the dial code is easy to pick and the message explains how many digits are expected.','Comprueba que el prefijo se elige fácil y que el mensaje explica cuántas cifras se esperan.'],
h_dates_taken:['Proposez automatiquement les prochaines dates libres ou un logement équivalent.','Offer the next free dates or a similar stay automatically.','Ofrece automáticamente las próximas fechas libres o un alojamiento similar.'],
h_lead:['Beaucoup de demandes de dernière minute : un bouton WhatsApp direct sur ce message évite de les perdre.','Many last-minute requests: a direct WhatsApp button on that message keeps them.','Muchas peticiones de última hora: un botón directo de WhatsApp en ese mensaje evita perderlas.'],
h_cgv:['La case est facile à rater : rendez-la plus visible.','The box is easy to miss: make it more visible.','La casilla es fácil de pasar por alto: hazla más visible.'],
h_gateway:['À traiter en priorité : chaque panne est une vente perdue. Vérifiez la configuration Payzone.','Top priority: every outage is a lost sale. Check the Payzone configuration.','Prioridad máxima: cada caída es una venta perdida. Revisa la configuración de Payzone.'],
h_pay_refused:['Souvent la 3-D Secure ou un plafond de carte. Ajoutez sur la page de paiement un conseil de réessai et le lien WhatsApp.','Often 3-D Secure or a card limit. Add a retry tip and the WhatsApp link on the payment page.','A menudo es 3-D Secure o el límite de la tarjeta. Añade un consejo para reintentar y el enlace de WhatsApp.'],
h_far:['Ces demandes passent par WhatsApp : répondez vite, ce sont des paniers élevés.','These requests go to WhatsApp: reply fast, they are big baskets.','Estas peticiones van por WhatsApp: responde rápido, son pedidos grandes.'],
h_price:['Le prix a changé pendant la réservation : rechargez le catalogue plus souvent côté site.','The price changed mid-booking: refresh the catalogue more often on the site.','El precio cambió durante la reserva: actualiza el catálogo con más frecuencia en el sitio.'],
h_place:['Le choix du lieu est mal compris : vérifiez la recherche d\'adresses.','The place picker is confusing: check the address search.','La selección del lugar confunde: revisa la búsqueda de direcciones.'],
it_t:['Quelles fiches attirent, retiennent et convertissent','Which listings attract, hold and convert','Qué fichas atraen, retienen y convierten'],it_p:['Pour chaque logement et excursion : combien l\'ont vu, combien de temps, combien ont voulu réserver. Cliquez sur un titre de colonne pour trier.','For each stay and excursion: how many saw it, for how long, how many wanted to book. Click a column header to sort.','Para cada alojamiento y excursión: cuántos lo vieron, cuánto tiempo y cuántos quisieron reservar. Pulsa una columna para ordenar.'],
c_item:['Fiche','Listing','Ficha'],c_vis:['Visiteurs','Visitors','Visitantes'],c_med:['Temps médian','Median time','Tiempo mediano'],c_ph:['Photos ouvertes','Photos opened','Fotos abiertas'],c_bo:['Réservation commencée','Booking started','Reserva iniciada'],c_paid:['Payées','Paid','Pagadas'],c_conv:['Conversion','Conversion','Conversión'],
fl_none:['Beaucoup de visites, aucune réservation','Many visits, no bookings','Muchas visitas, ninguna reserva'],fl_quick:['Quittée en moins de 10 s','Left within 10 s','Abandonada en menos de 10 s'],fl_star:['Très bon taux','Strong rate','Muy buena tasa'],fl_errs:['Erreurs fréquentes','Frequent errors','Errores frecuentes'],
no_items:['Aucune fiche consultée sur la période.','No listing viewed in this period.','Ninguna ficha vista en este periodo.'],gone:['supprimée','removed','eliminada'],
dw_t:['Temps passé sur les fiches','Time spent on listings','Tiempo en las fichas'],dw_p:['Combien de temps chaque visiteur reste sur une fiche. Moins de 10 secondes : la photo de tête ou le prix ne retient pas.','How long each visitor stays on a listing. Under 10 seconds: the lead photo or the price is not holding them.','Cuánto tiempo se queda cada visitante en una ficha. Menos de 10 segundos: la foto principal o el precio no los retiene.'],
dw_med:['médiane {0}','median {0}','mediana {0}'],dw_n:['{0} lectures mesurées','{0} readings measured','{0} lecturas medidas'],
b_lt10:['< 10 s','< 10 s','< 10 s'],b_10_30:['10–30 s','10–30 s','10–30 s'],b_30_60:['30–60 s','30–60 s','30–60 s'],b_1_3m:['1–3 min','1–3 min','1–3 min'],b_gt3m:['> 3 min','> 3 min','> 3 min'],
un_t:['Appartements les plus demandés','Most requested apartments','Apartamentos más solicitados'],un_l:['{0} réservations commencées · {1} paiements lancés · {2} payées','{0} bookings started · {1} payments started · {2} paid','{0} reservas iniciadas · {1} pagos iniciados · {2} pagadas'],
tr_t:['Transferts','Transfers','Traslados'],tr_p:['Le parcours de recherche, les trajets les plus demandés et les véhicules choisis.','The search journey, the most requested routes and the vehicles chosen.','El recorrido de búsqueda, los trayectos más pedidos y los vehículos elegidos.'],
tf_se:['Ont cherché un trajet','Searched a route','Buscaron un trayecto'],tf_bo:['Ont choisi un véhicule','Picked a vehicle','Eligieron vehículo'],tf_pay:['Coordonnées validées','Details completed','Datos completados'],tf_go:['Ont lancé le paiement','Started the payment','Iniciaron el pago'],tf_paid:['Ont payé','Paid','Pagaron'],
tr_routes:['Trajets les plus cherchés','Most searched routes','Trayectos más buscados'],tr_kinds:['Type de transfert','Transfer type','Tipo de traslado'],tr_air:['Aéroport','Airport','Aeropuerto'],tr_city:['Ville','City','Ciudad'],tr_veh:['Véhicules choisis','Vehicles chosen','Vehículos elegidos'],tr_far:['{0} demandes longs trajets ou groupes (vers WhatsApp)','{0} long-route or group requests (sent to WhatsApp)','{0} peticiones de trayectos largos o grupos (a WhatsApp)'],
tr_none:['Aucune recherche de transfert sur la période.','No transfer search in this period.','Ninguna búsqueda de traslado en este periodo.'],
au_t:['Qui sont les visiteurs','Who the visitors are','Quiénes son los visitantes'],au_p:['Appareil, langue et provenance, avec la part qui réserve. Un écart fort entre deux lignes montre où le parcours accroche.','Device, language and source, with the share that books. A big gap between two rows shows where the journey snags.','Dispositivo, idioma y procedencia, con la parte que reserva. Una gran diferencia entre filas muestra dónde se atasca el recorrido.'],
a_dev:['Appareil','Device','Dispositivo'],a_lg:['Langue','Language','Idioma'],a_src:['Provenance','Source','Procedencia'],
dev_m:['Mobile','Mobile','Móvil'],dev_d:['Ordinateur','Computer','Ordenador'],dev_t:['Tablette','Tablet','Tableta'],'dev_?':['Inconnu','Unknown','Desconocido'],
lg_fr:['Français','French','Francés'],lg_en:['Anglais','English','Inglés'],lg_es:['Espagnol','Spanish','Español'],lg_ar:['Arabe','Arabic','Árabe'],'lg_?':['Inconnue','Unknown','Desconocido'],
src_direct:['Direct ou adresse tapée','Direct or typed address','Directo o dirección escrita'],src_search:['Moteurs de recherche','Search engines','Buscadores'],src_social:['Réseaux sociaux','Social media','Redes sociales'],src_ads:['Publicité','Ads','Publicidad'],src_email:['E-mail','Email','Correo'],src_other:['Autres sites','Other websites','Otros sitios'],src_site:['Interne','Internal','Interno'],'src_?':['Inconnue','Unknown','Desconocida'],
a_row:['{0} visiteurs · {1} réservations commencées (<b>{3} %</b>) · {2} payées','{0} visitors · {1} bookings started (<b>{3} %</b>) · {2} paid','{0} visitantes · {1} reservas iniciadas (<b>{3} %</b>) · {2} pagadas'],
hm_t:['Quand ils viennent','When they visit','Cuándo vienen'],hm_p:['Visiteurs par jour de la semaine et par heure (heure du Maroc). Utile pour choisir quand publier ou répondre sur WhatsApp.','Visitors by weekday and hour (Morocco time). Useful to pick when to post or answer on WhatsApp.','Visitantes por día de la semana y hora (hora de Marruecos). Útil para elegir cuándo publicar o responder en WhatsApp.'],
days:[['Lun','Mar','Mer','Jeu','Ven','Sam','Dim'],['Mon','Tue','Wed','Thu','Fri','Sat','Sun'],['Lun','Mar','Mié','Jue','Vie','Sáb','Dom']],
jr_t:['Parcours sur la portée','Journey on the home page','Recorrido en la portada'],jr_p:['Jusqu\'où descendent les visiteurs de l\'accueil, et ce qu\'ils consultent d\'autre.','How far home-page visitors scroll, and what else they open.','Hasta dónde bajan los visitantes de la portada y qué más consultan.'],
s_transferts:['Ont vu les transferts','Saw transfers','Vieron traslados'],s_logements:['Ont vu les logements','Saw stays','Vieron alojamientos'],s_excursions:['Ont vu les excursions','Saw excursions','Vieron excursiones'],
ct_wa:['Clics WhatsApp','WhatsApp clicks','Clics en WhatsApp'],ct_tel:['Appels','Phone calls','Llamadas'],ct_mail:['E-mails','Emails','Correos'],
pg_home:['Accueil','Home','Inicio'],pg_legal:['Page légale','Legal page','Página legal'],pg_pay:['Retour de paiement','Payment return','Vuelta del pago'],
pg_conditions:['Conditions générales','Terms of sale','Condiciones generales'],pg_annulation:['Annulation et remboursement','Cancellation and refunds','Cancelación y reembolso'],pg_confidentialite:['Confidentialité','Privacy','Privacidad'],'pg_mentions-legales':['Mentions légales','Legal notice','Aviso legal'],
rec_title:['Nos conseils','Our advice','Nuestros consejos'],
r_leak:['Le plus gros point de fuite est <b>{0}</b> : {1} % des personnes s\'arrêtent là. C\'est là qu\'un effort améliore le plus le résultat.','The biggest leak is <b>{0}</b>: {1} % of people stop there. That is where effort pays off most.','La mayor fuga está en <b>{0}</b>: el {1} % de las personas se detiene ahí. Es donde un esfuerzo mejora más el resultado.'],
r_err:['Erreur la plus coûteuse : <b>{0}</b>, {1} visiteurs partis après l\'avoir rencontrée. {2}','Costliest error: <b>{0}</b>, {1} visitors left after hitting it. {2}','Error más costoso: <b>{0}</b>, {1} visitantes se fueron tras encontrarlo. {2}'],
r_quick:['{0} : plus d\'un visiteur sur deux repart en moins de 10 s. Changez la photo de tête et montrez le prix et l\'atout principal tout de suite.','{0}: more than half of visitors leave within 10 s. Change the lead photo and show the price and main strength right away.','{0}: más de la mitad se va en menos de 10 s. Cambia la foto principal y muestra enseguida el precio y el punto fuerte.'],
r_nobook:['{0} : bien vue ({1} visiteurs) mais personne ne commence à réserver. Vérifiez prix, disponibilités et bouton « Réserver ».','{0}: well seen ({1} visitors) but nobody starts booking. Check price, availability and the "Book" button.','{0}: muy vista ({1} visitantes) pero nadie empieza a reservar. Revisa precio, disponibilidad y el botón «Reservar».'],
r_star:['{0} est votre meilleure fiche ({1} % de conversion). Mettez-la en avant sur l\'accueil.','{0} is your best listing ({1} % conversion). Feature it on the home page.','{0} es tu mejor ficha ({1} % de conversión). Destácala en la portada.'],
r_mobile:['Sur mobile, {0} % réservent contre {1} % sur ordinateur. Testez le parcours sur téléphone : c\'est là que vous perdez des ventes.','On mobile {0} % book versus {1} % on desktop. Test the journey on a phone: that is where sales are lost.','En móvil reserva el {0} % frente al {1} % en ordenador. Prueba el recorrido en el teléfono: ahí se pierden ventas.'],
r_payfail:['{0} paiements refusés sur la période. Ajoutez un conseil de réessai (autre carte, 3-D Secure) sur la page de paiement.','{0} payments declined in this period. Add a retry tip (another card, 3-D Secure) on the payment page.','{0} pagos rechazados en el periodo. Añade un consejo para reintentar (otra tarjeta, 3-D Secure) en la página de pago.'],
r_contact:['{0} personnes ont préféré écrire ou appeler : répondez vite sur WhatsApp, une réponse sous 5 minutes change l\'issue.','{0} people chose to write or call instead: reply fast on WhatsApp, an answer within 5 minutes changes the outcome.','{0} personas prefirieron escribir o llamar: responde rápido en WhatsApp, una respuesta en menos de 5 minutos cambia el resultado.'],
r_good:['Conversion en hausse : {0} % contre {1} % avant. Ce qui a changé récemment fonctionne, gardez-le.','Conversion is up: {0} % versus {1} % before. Whatever changed recently is working, keep it.','La conversión sube: {0} % frente a {1} % antes. Lo que cambió recientemente funciona, mantenlo.'],
r_drop:['Les visiteurs baissent de {0} % : regardez d\'où ils viennent (section Provenance) et ce qui a changé côté réseaux ou référencement.','Visitors are down {0} %: check where they come from (Source section) and what changed in social or search.','Los visitantes bajan un {0} %: mira de dónde vienen (sección Procedencia) y qué cambió en redes o posicionamiento.'],
r_wait:['Rien d\'alarmant pour l\'instant. Les conseils s\'affineront avec plus de visites.','Nothing alarming for now. The advice will sharpen with more visits.','Nada alarmante por ahora. Los consejos serán más precisos con más visitas.'],
r_test:['Les paiements de test sont inclus dans ces chiffres.','Test payments are included in these figures.','Los pagos de prueba están incluidos en estas cifras.'],
foot:['<b>Comment c\'est mesuré.</b> Le site envoie des évènements anonymes (page, temps visible, étape, code d\'erreur). Aucun nom, e-mail, téléphone ni adresse saisie ; l\'IP n\'est pas conservée ; aucun cookie. Les paiements « payé » et « refusé » viennent de la vérification serveur avec Payzone, jamais du navigateur. Données gardées 13 mois. Les robots connus et les navigateurs automatisés sont écartés, et rien n\'est envoyé tant que la personne n\'a pas bougé.<br><b>Exclure vos appareils.</b> Ouvrez {0} une fois sur chaque téléphone ou ordinateur de l\'équipe ; la mesure s\'arrête sur cet appareil.','<b>How it is measured.</b> The site sends anonymous events (page, visible time, step, error code). No name, email, phone or typed address; IP is not kept; no cookie. "Paid" and "declined" come from the server-side check with Payzone, never from the browser. Data kept 13 months. Known bots and automated browsers are dropped, and nothing is sent until the person moves.<br><b>Exclude your devices.</b> Open {0} once on each team phone or computer; measurement stops on that device.','<b>Cómo se mide.</b> El sitio envía eventos anónimos (página, tiempo visible, paso, código de error). Sin nombre, correo, teléfono ni dirección escrita; no se guarda la IP; sin cookies. «Pagado» y «rechazado» vienen de la verificación del servidor con Payzone, nunca del navegador. Datos guardados 13 meses. Se descartan robots conocidos y navegadores automatizados, y no se envía nada hasta que la persona se mueve.<br><b>Excluir tus dispositivos.</b> Abre {0} una vez en cada móvil u ordenador del equipo; la medición se detiene en ese dispositivo.']
};
const t=(k,...a)=>{const v=D[k];if(!v)return k;let s=Array.isArray(v[0])?v[LI[L]]:v[LI[L]];return s.replace(/\{(\d)\}/g,(m,i)=>a[+i]!=null?a[+i]:'')};
const nf=()=>new Intl.NumberFormat(LOC[L]);
const N=n=>nf().format(Math.round(n||0));
const EUR=n=>new Intl.NumberFormat(LOC[L],{style:'currency',currency:'MAD',maximumFractionDigits:0}).format(n||0);
const P=n=>n==null?'—':new Intl.NumberFormat(LOC[L],{maximumFractionDigits:1}).format(n)+' %';
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const dur=s=>s==null?'—':s<60?s+' s':Math.floor(s/60)+' min'+(s%60?' '+String(s%60).padStart(2,'0')+' s':'');
const fd=(d,o)=>new Date(d+'T12:00:00').toLocaleDateString(LOC[L],o||{day:'numeric',month:'short'});

let Q={days:30,k:'',test:0},DATA=null,sort={c:'vis',dir:-1};
const TRKEY={ids:0};

function delta(cur,prev,pts){
  if(prev==null||cur==null||(!pts&&!prev))return '';
  if(pts){const d=Math.round((cur-prev)*10)/10;if(!d)return `<span class="d">=</span>`;return `<span class="d ${d>0?'up':'dn'}">${d>0?'▲':'▼'} ${d>0?'+':''}${d.toLocaleString(LOC[L])} ${t('pts')}</span>`}
  const d=Math.round(100*(cur-prev)/prev);if(!d)return `<span class="d">=</span>`;
  return `<span class="d ${d>0?'up':'dn'}">${d>0?'▲':'▼'} ${d>0?'+':''}${d} %</span>`;
}
function spark(vals,color){
  const W=140,H=30,m=Math.max(1,...vals);if(vals.length<2)return '';
  const pts=vals.map((v,i)=>[i*(W/(vals.length-1)),H-2-(H-6)*v/m]);
  const line=pts.map((p,i)=>(i?'L':'M')+p[0].toFixed(1)+' '+p[1].toFixed(1)).join('');
  return `<svg viewBox="0 0 ${W} ${H}" width="100%" height="${H}" preserveAspectRatio="none" aria-hidden="true"><path d="${line}" fill="none" stroke="${color}" stroke-width="1.25" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>`;
}

/* ---------- datos -> consejos ---------- */
function advice(d){
  const out=[],f=d.funnel,names=['f_view','f_bo','f_contact','f_go','f_paid'];
  // mayor fuga entre pasos consecutivos
  let worst=null;const lv=['v','view','bo','contact','go','paid'];
  const lbl={view:'adv_view',bo:'adv_bo',contact:'adv_contact',go:'adv_go',paid:'adv_paid'};
  const LB={view:['la fiche (visiteur → fiche)','the listing step','la ficha'],bo:null};
  for(let i=3;i<lv.length;i++){const a=f[lv[i-1]],b=f[lv[i]];if(a>=10){const loss=a-b,pc=Math.round(100*loss/a);if(!worst||loss>worst.loss)worst={i,loss,pc,a}}}
  const step=['','f_view','f_bo','f_contact','f_go','f_paid'];
  if(worst&&worst.pc>=25){
    const from=['','accueil → fiche','fiche → réservation','réservation → coordonnées','coordonnées → paiement','paiement → payé'];
    const txt={fr:['','la visite → la fiche','la fiche → le début de réservation','le début de réservation → les coordonnées','les coordonnées → le paiement','le paiement → la confirmation'],en:['','visit → listing','listing → starting a booking','starting a booking → contact details','contact details → payment','payment → confirmation'],es:['','visita → ficha','ficha → inicio de reserva','inicio de reserva → datos de contacto','datos de contacto → pago','pago → confirmación']};
    out.push({tone:'warn',h:t('r_leak',txt[L][worst.i],worst.pc)});
  }
  const re=d.reasons.filter(r=>r.left>0&&r.code!=='other')[0];
  if(re&&re.left>=2)out.push({tone:'warn',h:t('r_err',t('e_'+re.code),re.left,D['h_'+re.code]?t('h_'+re.code):'')});
  const it=d.items.filter(x=>x.k!=='tr'&&!x.gone);
  const quick=it.filter(x=>x.nd>=8&&x.short>=50).sort((a,b)=>b.short-a.short)[0];
  if(quick)out.push({tone:'warn',h:t('r_quick',esc(quick.name))});
  const nob=it.filter(x=>x.vis>=15&&x.bo===0).sort((a,b)=>b.vis-a.vis)[0];
  if(nob)out.push({tone:'warn',h:t('r_nobook',esc(nob.name),nob.vis)});
  const best=it.filter(x=>x.vis>=15&&x.paid>=2).sort((a,b)=>b.conv-a.conv)[0];
  if(best)out.push({tone:'good',h:t('r_star',esc(best.name),Math.round(best.conv))});
  const dv=Object.fromEntries(d.aud.dev.map(x=>[x.id,x]));
  if(dv.m&&dv.d&&dv.m.v>=30&&dv.d.v>=30){const cm=100*dv.m.bo/dv.m.v,cd=100*dv.d.bo/dv.d.v;if(cd>0&&cm<cd*.6)out.push({tone:'warn',h:t('r_mobile',cm.toFixed(1).replace('.',L==='en'?'.':','),cd.toFixed(1).replace('.',L==='en'?'.':','))})}
  const pf=d.reasons.find(r=>r.code==='pay_refused');if(pf&&pf.sessions>=2)out.push({tone:'warn',h:t('r_payfail',pf.sessions)});
  const ct=(d.ct.wa||0)+(d.ct.tel||0);if(ct>=5)out.push({tone:'info',h:t('r_contact',ct)});
  const [c,p]=d.kpi.conv;if(c!=null&&p!=null&&d.funnel.v>=50&&c-p>=1)out.push({tone:'good',h:t('r_good',c.toFixed(1),p.toFixed(1))});
  const [v,pv]=d.kpi.visitors;if(pv>=30&&v<pv*.8)out.push({tone:'warn',h:t('r_drop',Math.round(100*(pv-v)/pv))});
  if(d.test&&d.anyTest)out.push({tone:'info',h:t('r_test')});
  if(!out.length)out.push({tone:'info',h:t('r_wait')});
  return out.slice(0,5);
}

/* ---------- bloques ---------- */
function kpis(d){
  const k=d.kpi,dl=d.daily;
  const T=(label,val,cur,prev,sub,col,spk,cls,pts)=>`<div class="st-k ${cls||''}"><small>${label}</small><strong>${val}</strong>${delta(cur,prev,pts)}${sub?`<span class="st-note">${sub}</span>`:''}${spk?spark(spk,col):''}</div>`;
  const ctn=(d.ct.wa||0)+(d.ct.tel||0)+(d.ct.mail||0);
  return `<div class="st-kpis">`+
   T(t('k_vis'),N(k.visitors[0]),k.visitors[0],k.visitors[1],'', '#1C1B18',dl.map(x=>x.v))+
   T(t('k_bo'),N(k.bo[0]),k.bo[0],k.bo[1],'', '#1C1B18',dl.map(x=>x.bo))+
   T(t('k_paid'),N(k.paid[0]),k.paid[0],k.paid[1],'', '#A8512D',dl.map(x=>x.paid))+
   T(t('k_conv'),P(k.conv[0]),k.conv[0],k.conv[1],t('k_conv_h'),'#A8512D',null,'hero',true)+
   T(t('k_rev'),EUR(k.rev[0]),k.rev[0],k.rev[1],'', '#A8512D',dl.map(x=>x.rev))+
   T(t('k_ct'),N(ctn),ctn,k.contacts[1],t('k_ct_h'),'#1C1B18',null)+`</div>`;
}
function dailyChart(d){
  const dl=d.daily;if(!dl.length)return '';
  return `<section class="st-sec"><header><div><h2>${t('ch_t')}</h2><p>${t('ch_p')}</p></div></header><div class="st-card"><div class="st-leg"><span><i class="l1"></i>${t('lg_vis')}</span><span><i class="l2"></i>${t('lg_bo')}</span><span><i class="l3"></i>${t('lg_paid')}</span></div><div class="st-chart" id="dchart"></div></div></section>`;
}
function drawDaily(d){
  const box=$('#dchart');if(!box)return;const dl=d.daily,W=Math.max(300,box.clientWidth),H=W<520?210:260,m={l:34,r:8,t:10,b:26};
  const iw=W-m.l-m.r,ih=H-m.t-m.b,n=dl.length,max=Math.max(4,...dl.map(x=>x.v)),nice=(()=>{const p=Math.pow(10,Math.floor(Math.log10(max))),r=max/p;return (r<=1?1:r<=2?2:r<=5?5:10)*p})();
  const bw=iw/n,y=v=>m.t+ih-ih*v/nice,x=i=>m.l+bw*i+bw/2;
  let s=`<svg viewBox="0 0 ${W} ${H}" width="${W}" height="${H}" role="img" aria-label="${esc(t('ch_t'))}">`;
  for(let g=0;g<=3;g++){const v=nice*g/3;s+=`<line x1="${m.l}" x2="${W-m.r}" y1="${y(v)}" y2="${y(v)}" stroke="#E6E1D5" stroke-width="1"/><text x="${m.l-8}" y="${y(v)+4}" text-anchor="end" font-size="11" fill="#6A665C">${N(Math.round(v))}</text>`}
  const path=key=>dl.map((r,i)=>(i?'L':'M')+x(i).toFixed(1)+' '+y(r[key]).toFixed(1)).join('');
  if(dl.some(r=>r.bo))s+=`<path d="${path('bo')}" fill="none" stroke="#8F8A7C" stroke-width="1.25" stroke-dasharray="4 3" stroke-linejoin="round"/>`;
  s+=`<path d="${path('v')}" fill="none" stroke="#1C1B18" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/>`;
  dl.forEach((r,i)=>{if(r.paid)s+=`<circle cx="${x(i)}" cy="${y(Math.min(nice,r.paid))}" r="3.5" fill="#A8512D"/>`});
  s+=`<line id="dguide" y1="${m.t}" y2="${m.t+ih}" stroke="#1C1B18" stroke-width="1" opacity="0"/>`;
  const every=Math.ceil(n/(W<520?5:9));dl.forEach((r,i)=>{if(i%every===0&&(n-1-i>=every*.6||i===n-1)||(i===n-1&&(n-1)%every===0))s+=`<text x="${x(i)}" y="${H-6}" text-anchor="middle" font-size="11" fill="#6A665C">${fd(r.d)}</text>`});
  s+=`<rect id="dhit" x="${m.l}" y="${m.t}" width="${iw}" height="${ih}" fill="transparent"/></svg><div class="st-tip" id="dtip" hidden></div>`;
  box.innerHTML=s;
  const tip=$('#dtip'),hit=$('#dhit');
  const show=e=>{const r=hit.getBoundingClientRect(),px=(e.touches?e.touches[0].clientX:e.clientX)-r.left,i=Math.max(0,Math.min(n-1,Math.floor(px/(r.width/n)))),q=dl[i];
    const gd=$('#dguide');gd.setAttribute('x1',x(i));gd.setAttribute('x2',x(i));gd.setAttribute('opacity','.25');tip.hidden=false;tip.innerHTML=`<b>${fd(q.d,{weekday:'short',day:'numeric',month:'long'})}</b>${N(q.v)} ${t('tip_vis')}<br>${N(q.bo)} ${t('tip_bo')}<br>${N(q.paid)} ${t('tip_paid')}${q.rev?' · '+EUR(q.rev):''}`;
    const bx=box.getBoundingClientRect();tip.style.left=Math.max(70,Math.min(bx.width-70,x(i)))+'px';tip.style.top=Math.max(40,y(q.v)-6)+'px'};
  hit.addEventListener('pointermove',show);hit.addEventListener('pointerdown',show);hit.addEventListener('pointerleave',()=>{tip.hidden=true;const gd=$('#dguide');if(gd)gd.setAttribute('opacity','0')});
}
function funnel(d){
  const f=d.funnel,fp=d.funnelPrev,keys=['v','view','bo','contact','go','paid'],base=Math.max(1,f.v);
  let worst=-1,wl=0;for(let i=3;i<6;i++){const a=f[keys[i-1]],l=a-f[keys[i]];if(a>=10&&l>wl&&l/a>=.25){wl=l;worst=i}}
  let h='';
  keys.forEach((k,i)=>{
    const v=f[k],w=Math.max(v?2:0,100*v/base),inside=w>18;
    h+=`<div class="fn-r"><div class="fn-l">${t('f_'+k)}${i?`<small>${t('f_of',(100*v/base).toFixed(v/base<.1?1:0).replace('.',L==='en'?'.':','))}</small>`:''}</div><div class="fn-b" role="img" aria-label="${esc(t('f_'+k))}: ${v}"><span style="width:${w}%"></span><b class="${inside?'':'out'}" style="${inside?'':`left:calc(${w}% + 10px)`}">${N(v)}</b></div>`;
    if(i>0){const a=f[keys[i-1]],l=a-v;if(l>0&&a>0)h+=`<div class="fn-loss ${i===worst?'big':''}">${i===worst?t('f_big',N(l),Math.round(100*l/a)):t('f_loss',N(l),Math.round(100*l/a))}</div>`}
    h+='</div>';
  });
  return `<section class="st-sec"><header><div><h2>${t('fn_t')}</h2><p>${t('fn_p')}</p></div></header><div class="st-card"><div class="fn">${h}</div></div></section>`;
}
function bars(rows,opt){
  opt=opt||{};const mx=Math.max(1,...rows.map(r=>r.n));
  return `<div class="hb">`+rows.map(r=>`<div class="hb-r ${opt.oc?'oc':''} ${opt.rt?'rt':''}"><span class="l" title="${esc(r.tip||r.label)}">${r.raw?r.label:esc(r.label)}</span><span class="n">${N(r.n)}</span><span class="t"><i style="width:${Math.max(2,100*r.n/mx)}%"></i></span>${r.sub?`<span class="s">${r.sub}</span>`:''}</div>`).join('')+`</div>`;
}
/* trayecto específico: lugares elegidos arriba, ciudades (zona) como dato secundario; los datos antiguos se muestran tal cual */
function routeRow(r){
  const same=(n,c)=>!c||n.toLowerCase().includes(c.toLowerCase());
  const city=(r.fromCity||r.toCity)&&!(same(r.from,r.fromCity)&&same(r.to,r.toCity))?esc(r.fromCity&&r.fromCity===r.toCity?r.fromCity:(r.fromCity||'?')+' → '+(r.toCity||'?')):'';
  return {label:esc(r.from||'?')+' <em>→</em> '+esc(r.to||'?'),raw:1,tip:(r.from||'?')+' → '+(r.to||'?')+(r.fromCity||r.toCity?' ('+(r.fromCity||'?')+' → '+(r.toCity||'?')+')':''),n:r.n,sub:city};
}
function why(d){
  const s=d.stop,tot=s.total;
  const stl=tot?`<p class="st-note" style="margin-top:14px">${t('st_sum',N(tot),d.funnel.bo?Math.round(100*tot/d.funnel.bo):0)}</p>`:'';
  const st=tot?bars([{label:t('st_bo'),n:s.bo},{label:t('st_contact'),n:s.contact},{label:t('st_go'),n:s.go}],{oc:1}):`<p class="st-note">${t('rs_none')}</p>`;
  const rs=d.reasons.filter(r=>r.sessions>0).slice(0,8);
  let rh=rs.length?bars(rs.map(r=>({label:t('e_'+r.code),n:r.sessions,sub:t('rs_split',N(r.left),N(r.paid))+(D['h_'+r.code]&&r.left>0?`<span class="tip">${t('h_'+r.code)}</span>`:'')}))):`<p class="st-note">${t('rs_none')}</p>`;
  if(s.silent>0)rh+=`<div class="hb" style="margin-top:14px"><div class="hb-r"><span class="l">${t('rs_silent')}</span><span class="n">${N(s.silent)}</span><span class="s">${t('rs_silent_h')}</span></div></div>`;
  return `<section class="st-sec"><header><div><h2>${t('wy_t')}</h2><p>${t('wy_p')}</p></div></header><div class="st-grid st-g2"><div class="st-card"><h3>${t('st_t')}</h3>${st}${stl}</div><div class="st-card"><h3>${t('rs_t')}</h3>${rh}</div></div></section>`;
}
function flags(x){
  const o=[];if(x.vis>=15&&x.bo===0)o.push(`<span class="pill w">${t('fl_none')}</span>`);
  if(x.nd>=8&&x.short>=50)o.push(`<span class="pill r">${t('fl_quick')}</span>`);
  if(x.vis>=15&&x.conv>=5)o.push(`<span class="pill">${t('fl_star')}</span>`);
  if(x.err>=3&&x.err>=.3*x.bo)o.push(`<span class="pill w">${t('fl_errs')}</span>`);return o.join('');
}
const COLS={name:x=>x.name.toLowerCase(),vis:x=>x.vis,med:x=>x.med==null?-1:x.med,ph:x=>x.vis?x.photos/x.vis:0,bo:x=>x.bo,paid:x=>x.paid,conv:x=>x.conv==null?-1:x.conv};
function items(d){
  const rows=d.items.filter(x=>x.k!=='tr');
  rows.sort((a,b)=>{const A=COLS[sort.c](a),B=COLS[sort.c](b);return (A>B?1:A<B?-1:0)*sort.dir});
  const mx=Math.max(1,...rows.map(x=>x.vis));
  const th=(c,l)=>`<th class="${sort.c===c?'on':''}"><button data-sort="${c}" aria-label="${esc(l)}">${l}${sort.c===c?(sort.dir>0?' ↑':' ↓'):''}</button></th>`;
  const body=rows.map(x=>`<tr class="${x.gone?'gone':''}"><td><b>${esc(x.name)}</b><small>${t(x.k==='acc'?'kacc':'kexc')}${x.gone?' · '+t('gone'):''}</small><span class="bar"><i style="width:${100*x.vis/mx}%"></i></span></td>
    <td data-l="${esc(t('c_vis'))}">${N(x.vis)}</td><td data-l="${esc(t('c_med'))}">${x.med==null?'<span class="z">—</span>':dur(x.med)}</td>
    <td data-l="${esc(t('c_ph'))}">${x.vis?P(100*x.photos/x.vis):'—'}</td><td data-l="${esc(t('c_bo'))}">${x.bo?`${N(x.bo)} <small class="st-note">(${P(x.bor)})</small>`:'<span class="z">0</span>'}</td>
    <td data-l="${esc(t('c_paid'))}">${x.paid?N(x.paid):'<span class="z">0</span>'}</td><td data-l="${esc(t('c_conv'))}"><b>${x.conv==null?'—':P(x.conv)}</b></td><td><div class="st-fl">${flags(x)}</div></td></tr>`).join('');
  const un=d.units.length?`<div class="st-card" style="margin-top:14px"><h3>${t('un_t')}</h3>${bars(d.units.map(u=>({label:u.name,n:u.bo,sub:t('un_l',u.bo,u.go,u.paid)})))}</div>`:'';
  const dw=d.dwell,mxb=Math.max(1,...dw.b.map(b=>b.n));
  const dwc=`<div class="st-card" style="margin-top:14px"><h3>${t('dw_t')}</h3><p class="st-note">${t('dw_p')}</p>${dw.n?`<div class="vb">${dw.b.map(b=>`<div><b>${b.n?N(b.n):''}</b><i style="height:${Math.max(2,100*b.n/mxb*0.78)}%"></i><span>${t('b_'+b.id)}</span></div>`).join('')}</div><p class="st-note" style="margin-top:8px">${t('dw_med',dur(dw.med))} · ${t('dw_n',N(dw.n))}</p>`:`<p class="st-note">${t('no_items')}</p>`}</div>`;
  return `<section class="st-sec"><header><div><h2>${t('it_t')}</h2><p>${t('it_p')}</p></div></header><div class="st-card">${rows.length?`<div class="tw2"><table class="st-t"><thead><tr>${th('name',t('c_item'))}${th('vis',t('c_vis'))}${th('med',t('c_med'))}${th('ph',t('c_ph'))}${th('bo',t('c_bo'))}${th('paid',t('c_paid'))}${th('conv',t('c_conv'))}<th></th></tr></thead><tbody>${body}</tbody></table></div>`:`<p class="st-note">${t('no_items')}</p>`}</div>${un}${dwc}</section>`;
}
function transfers(d){
  const T=d.tr,f=T.funnel;if(!f.se&&!T.routes.length)return `<section class="st-sec"><header><div><h2>${t('tr_t')}</h2><p>${t('tr_p')}</p></div></header><div class="st-card"><p class="st-note">${t('tr_none')}</p></div></section>`;
  const keys=['se','bo','pay','go','paid'],base=Math.max(1,f.se);
  const fn=`<div class="fn">${keys.map((k,i)=>{const v=f[k],w=Math.max(v?2:0,100*v/base),inside=w>18;return `<div class="fn-r"><div class="fn-l">${t('tf_'+k)}</div><div class="fn-b"><span style="width:${w}%"></span><b class="${inside?'':'out'}" style="${inside?'':`left:calc(${w}% + 10px)`}">${N(v)}</b></div></div>`}).join('')}</div>`;
  const kinds=bars([{label:t('tr_air'),n:T.kinds.air},{label:t('tr_city'),n:T.kinds.city}]);
  return `<section class="st-sec"><header><div><h2>${t('tr_t')}</h2><p>${t('tr_p')}</p></div></header><div class="st-grid st-g2"><div class="st-card">${fn}${T.far?`<p class="st-note" style="margin-top:12px">${t('tr_far',N(T.far))}</p>`:''}</div>
   <div class="st-card"><h3>${t('tr_routes')}</h3>${T.routes.length?bars(T.routes.map(routeRow),{rt:1}):`<p class="st-note">${t('tr_none')}</p>`}</div>
   <div class="st-card"><h3>${t('tr_kinds')}</h3>${kinds}</div><div class="st-card"><h3>${t('tr_veh')}</h3>${T.veh.length?bars(T.veh.map(r=>({label:r.name,n:r.n}))):`<p class="st-note">—</p>`}</div></div></section>`;
}
function audience(d){
  const blk=(key,title)=>{
    const rows=d.aud[key].map(r=>({label:t(key+'_'+r.id)||r.id,n:r.v,sub:t('a_row',N(r.v),N(r.bo),N(r.paid),r.v?(100*r.bo/r.v).toFixed(1).replace('.',L==='en'?'.':','):'0')}));
    return `<div class="st-card"><h3>${title}</h3>${rows.length?bars(rows):'<p class="st-note">—</p>'}</div>`;
  };
  return `<section class="st-sec"><header><div><h2>${t('au_t')}</h2><p>${t('au_p')}</p></div></header><div class="st-grid st-g3">${blk('dev',t('a_dev'))}${blk('lg',t('a_lg'))}${blk('src',t('a_src'))}</div></section>`;
}
function heat(d){
  const H=d.heat,mx=Math.max(1,...H.flat());let g=`<div class="hm"><span></span>`+Array.from({length:24},(_,h)=>`<span class="h">${h%3===0?h:''}</span>`).join('');
  H.forEach((row,di)=>{g+=`<span class="dn">${D.days[LI[L]][di]}</span>`+row.map((v,h)=>`<span class="c" title="${D.days[LI[L]][di]} ${h}h : ${v}" style="${v?`background:rgba(168,81,45,${(.12+.88*Math.sqrt(v/mx)).toFixed(2)})`:''}"></span>`).join('')});
  return `<section class="st-sec"><header><div><h2>${t('hm_t')}</h2><p>${t('hm_p')}</p></div></header><div class="st-card">${g}</div></section>`;
}
function journey(d){
  const hv=d.pages.find(p=>p.k==='home'),homeV=hv?hv.s:0;
  const sec=['transferts','logements','excursions'].map(s=>({label:t('s_'+s),n:d.sec[s]||0,sub:homeV?P(100*(d.sec[s]||0)/homeV):''}));
  const ct=['wa','tel','mail'].map(s=>({label:t('ct_'+s),n:d.ct[s]||0}));
  const pg=d.pages.filter(p=>p.k!=='home').map(p=>({label:p.k==='legal'?t('pg_'+p.i):t('pg_'+p.k),n:p.s}));
  return `<section class="st-sec"><header><div><h2>${t('jr_t')}</h2><p>${t('jr_p')}</p></div></header><div class="st-grid st-g3"><div class="st-card">${bars(sec)}</div><div class="st-card">${bars(ct)}</div><div class="st-card">${pg.length?bars(pg):'<p class="st-note">—</p>'}</div></div></section>`;
}

function exportMenu(){
  const B=window.STBOOT||{};if(!['owner','manager'].includes(B.role))return '';
  const u=(tb,f)=>`/stats/export?table=${tb}&format=${f}&days=${Q.days}`;
  return `<details class="st-exp"><summary>${t('ex_t')}</summary><div><a href="${u('events','csv')}">${t('ex_ev')}</a><a href="${u('transfer_searches','csv')}">${t('ex_se')}</a><a href="${u('all','json')}">${t('ex_all')}</a><small>${t('ex_n')}</small></div></details>`;
}
function controls(){
  const per=[1,7,30,90,365].map(n=>`<button data-days="${n}" class="${Q.days===n?'on':''}">${t('p'+n)}</button>`).join('');
  const kk=[['','kall'],['acc','kacc'],['exc','kexc'],['tr','ktr']].map(([k,l])=>`<button data-k="${k}" class="${Q.k===k?'on':''}">${t(l)}</button>`).join('');
  return `<div class="st-bar"><div class="st-chips" role="group" aria-label="period">${per}</div><div class="st-chips" role="group" aria-label="type">${kk}</div><span class="sp"></span>${exportMenu()}${DATA&&DATA.anyTest?`<label class="st-chk"><input type="checkbox" id="stest" ${Q.test?'checked':''}> ${t('showtest')}</label>`:''}<div class="st-lang" role="group" aria-label="language">${['fr','en','es'].map(l=>`<button data-lang="${l}" class="${L===l?'on':''}">${l.toUpperCase()}</button>`).join('')}</div></div>`;
}
function head(d){
  const [a,b]=d?d.range:['',''];
  return `<div class="st-hd"><div><h1>${t('title')}</h1><p class="st-sub">${d?t('sub',fd(a,{day:'numeric',month:'long'}),fd(b,{day:'numeric',month:'long',year:'numeric'})):''}${d&&d.excl?' · '+(tmOk()?`<button type="button" class="tm-lk" data-team>${tmN(d.excl)}</button>`:tmN(d.excl)):''}</p></div></div>`;
}
const KL={acc:['Logement','Stay','Alojamiento'],exc:['Excursion','Excursion','Excursión'],transfer:['Transfert','Transfer','Traslado']};
const mad=n=>N(Math.round(n*100)/100)+' MAD';
function realBlocks(d){
  const R=d.real;if(!R)return '';const P=R.paid,C=R.closed,S=R.searches;
  const kinds=Object.entries(P.kinds).map(([k,v])=>`<span class="rl-k"><b>${esc((KL[k]||[k,k,k])[LI[L]])}</b> ${v.n} · ${mad(v.amount)}</span>`).join('');
  const rows=P.last.map(r=>`<li><span class="rl-l"><b>${esc((KL[r.kind]||[r.kind,r.kind,r.kind])[LI[L]])}</b> ${esc(r.label||r.ref)}</span><span class="rl-a">${mad(r.amount)}${r.promo?` <em>${esc(r.promo)} −${N(r.disc)}</em>`:''}</span><small>${esc(r.paid_on)} · ${esc(r.ref)}${r.done?' · ✓ '+t('cl_d'):''}${r.status==='refunded'?' · '+t('cl_r'):r.status==='cancelled'?' · '+t('cl_c'):''}${r.test?' · TEST':''}</small></li>`).join('');
  const ab=Object.entries(S.abandoned).map(([k,v])=>v+' '+t('rs_'+k)).join(', ');
  return `<section class="st-sec rl"><header><div><h2>${t('rl_t')}</h2><p>${t('rl_p')}</p></div></header>
  <div class="rl-g"><div class="st-card rl-main"><div class="rl-big"><div><small>${t('rl_a')}</small><b>${N(P.n)}</b>${P.done?`<i>${t('rl_c',P.done)}</i>`:''}</div><div><small>${t('rl_b')}</small><b>${mad(P.amount)}</b></div></div>
  ${R.split?`<div class="rl-st"><div><small>${t('rl_pz')}</small><b>${mad(R.split.payzone)}</b></div><div><small>${t('rl_out')}</small><b>${mad(R.split.outside)}</b></div><div><small>${t('rl_ext')}</small><b>${mad(R.split.ext)}</b></div></div>`:''}
  ${kinds?`<div class="rl-ks"><h3>${t('rl_k')}</h3>${kinds}</div>`:''}${P.promo_n?`<p class="st-note">${t('rl_pr',P.promo_n,mad(P.promo_amount))}</p>`:''}
  ${rows?`<h3>${t('rl_last')}</h3><ul class="rl-ls">${rows}</ul>`:`<p class="st-note">${t('rl_none')}</p>`}</div>
  <div class="st-card"><h3>${t('cl_t')}</h3><p class="st-note">${t('cl_p')}</p><div class="rl-st"><div><b>${N(C.done_n)}</b><span>${t('cl_d')}</span><small>${mad(C.done_amount)}</small></div><div><b>${N(C.cancelled_n)}</b><span>${t('cl_c')}</span><small>${mad(C.to_refund)}</small></div><div><b>${N(C.refunded_n)}</b><span>${t('cl_r')}</span><small>${mad(C.refunded_amount)}</small></div></div></div>
  <div class="st-card rl-sx"><h3>${t('sx_t')}</h3><p class="st-note">${t('sx_p')}</p><div class="rl-st"><div><b>${N(S.sessions)}</b><span>${t('sx_s')}</span></div><div><b>${N(S.without_payment)}</b><span>${t('sx_w')}</span></div><div><b>${S.conversion}%</b><span>${t('sx_cv')}</span></div></div>${ab?`<p class="st-note">${t('sx_ab',ab)}</p>`:''}</div></div></section>`;
}

/* ---- Visites de l'équipe (propriétaire et gestionnaire ; le serveur revérifie le rôle à chaque appel) ----
   Le panneau est UN élément conservé d'un rendu à l'autre : cocher une visite ne le ferme pas, ne perd pas la position et ne clignote pas. */
const TM={el:null,T:null,open:false,view:'hint',busy:Promise.resolve(),lt:0,tt:0};
const tmOk=()=>['owner','manager'].includes((window.STBOOT||{}).role);
const ICO={eye:'<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c5.5 0 9 7 9 7a16 16 0 0 1-3 3.7M6.6 6.6A15.7 15.7 0 0 0 3 12s3.5 7 9 7a9 9 0 0 0 4.5-1.2M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',chev:'<path d="M6 9l6 6 6-6"/>',ok:'<path d="M5 12.5l4.5 4.5L19 7.5"/>'};
const ico=n=>`<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICO[n]}</svg>`;
const plu=(k,n)=>{const [a,b]=t(k).split('|');return N(n)+' '+(n===1||(n===0&&L==='fr')?a:b)};
const tmN=n=>t(n===1||(n===0&&L==='fr')?'tm_x1':'tm_x',N(n));
const tmMoves=()=>!matchMedia('(prefers-reduced-motion: reduce)').matches;
function tmEl(){
  if(TM.el)return TM.el;
  const e=TM.el=document.createElement('section');e.className='tm';e.id='st-team';
  e.innerHTML=`<button type="button" class="tm-hd" aria-expanded="false" aria-controls="tm-bd"><span class="tm-ic">${ico('eye')}</span><span class="tm-tt"><b>${t('tm_t')}</b><small id="tm-sum"></small></span><span class="tm-ch">${ico('chev')}</span></button>
  <div class="tm-bd" id="tm-bd" inert><div class="tm-in"><p class="tm-lead">${t('tm_p')}</p><div id="tm-c"><p class="tm-note">${t('loading')}</p></div></div></div><div class="tm-toast" role="status" aria-live="polite"></div>`;
  e.querySelector('.tm-hd').onclick=()=>tmOpen(!TM.open);
  return e;
}
function tmOpen(on){
  TM.open=on;const e=tmEl();e.classList.toggle('open',on);e.querySelector('.tm-hd').setAttribute('aria-expanded',on);e.querySelector('.tm-bd').inert=!on;
  if(on&&!TM.T)tmSend().catch(()=>{const c=e.querySelector('#tm-c');c.innerHTML=`<p class="tm-note">${t('tm_err')}</p>`});
}
/* une action à la fois, dans l'ordre : deux clics rapides ne se croisent jamais */
function tmSend(op,x){
  const run=()=>{const o={credentials:'same-origin',headers:{Accept:'application/json'}};
    if(op){o.method='POST';o.body=new URLSearchParams(Object.assign({op,csrf:(window.STBOOT||{}).csrf||''},x||{}))}
    return fetch('/stats/team',o).then(r=>{if(!r.ok||r.redirected)throw 0;return r.json()}).then(T=>{TM.T=T;tmDraw()})};
  const p=TM.busy.then(run);TM.busy=p.catch(()=>{});return p;
}
function tmDo(op,x,msg,undo){
  return tmSend(op,x).then(()=>{tmToast(msg||t('tm_sv'),undo);clearTimeout(TM.lt);TM.lt=setTimeout(load,350)})
    .catch(()=>{tmToast(t('tm_err'));return tmSend().catch(()=>{})});
}
function tmToast(m,undo){
  const b=TM.el.querySelector('.tm-toast');clearTimeout(TM.tt);
  b.innerHTML=`<span>${esc(m)}</span>${undo?`<button type="button">${t('tm_undo')}</button>`:''}`;
  if(undo)b.querySelector('button').onclick=()=>{b.classList.remove('on');undo()};
  requestAnimationFrame(()=>b.classList.add('on'));TM.tt=setTimeout(()=>b.classList.remove('on'),undo?8000:3500);
}
function tmMark(sids,on){
  const x={sids:sids.join(',')},n=sids.length,say=o=>t((o?'tm_d':'tm_r')+(n===1?'1':'n'),N(n));
  return tmDo(on?'mark':'unmark',x,say(on),()=>tmDo(on?'unmark':'mark',x,say(!on)));
}
function tmWhen(v){
  const [d1,h1]=v.a.split(' '),[d2,h2]=v.b.split(' '),H=h=>L==='en'?h+':00':(+h)+' h';
  return d1===d2?fd(d1)+' · '+H(h1)+(h1===h2?'':' – '+H(h2)):fd(d1)+' '+H(h1)+' – '+fd(d2)+' '+H(h2);
}
function tmRow(v){
  const dv={m:t('dv_m'),d:t('dv_d'),t:t('dv_t')}[v.dev],why=v.net?t('tm_net'):v.hint?t('tm_h_'+v.hint):'';
  const what=[plu('tm_pv',v.pv)];if(v.se)what.push(plu('tm_se',v.se));if(v.bo)what.push(plu('tm_bo',v.bo));
  return `<li class="${v.ex?'ex':''}"><label><input type="checkbox" data-sid="${esc(v.sid)}" ${v.ex?'checked':''}><span class="tm-w"><b>${esc(tmWhen(v))}</b><small>${[dv,v.lg&&v.lg.toUpperCase(),...what].filter(Boolean).map(esc).join(' · ')}</small></span>${why||v.old?`<em>${esc(why||t('tm_old'))}</em>`:''}</label></li>`;
}
function tmSum(){const e=TM.el&&TM.el.querySelector('#tm-sum');if(!e||!DATA)return;
  const n=DATA.excl||0,a=[tmN(n)];if(DATA.since)a.push(t('tm_from',fd(DATA.since)));e.textContent=a.join(' · ')}
function tmDraw(){
  const T=TM.T,c=TM.el.querySelector('#tm-c'),old=c.querySelector('.tm-ls'),top=old?old.scrollTop:0;
  const link=((window.STBOOT||{}).site||'https://saborvoyage.com')+'/?stats=off',here=/(?:^|;\s*)sv_team=\d/.test(document.cookie);
  const V={hint:T.list.filter(v=>v.hint&&!v.ex&&!v.old),all:T.list,ex:T.list.filter(v=>v.ex)}[TM.view];
  const mine=T.ips.some(i=>i.mine);
  const chip=(k,l,n)=>`<button type="button" data-view="${k}" aria-pressed="${TM.view===k}" class="${TM.view===k?'on':''}">${t(l)} <i>${N(n)}</i></button>`;
  c.innerHTML=`<div class="tm-g">
  <div><h3>${t('tm_a')}</h3>${here?`<p class="tm-ok">${ico('ok')}${t('tm_ok')}</p>`:''}<p class="tm-note">${t('tm_ap')}</p><div class="tm-f"><input class="tm-url" readonly value="${esc(link)}" aria-label="${t('tm_a')}"><button type="button" class="sv-btn ghost" data-copy>${t('tm_cp')}</button></div></div>
  <div><h3>${t('tm_b')}</h3><p class="tm-note">${t('tm_bp')}</p>${T.ips.map(i=>`<div class="tm-ip"><span><b>${esc(i.label)}</b>${i.mine?' · '+t('tm_bm'):''}<small>${t('tm_bu',fd(i.until))}</small></span><span class="tm-ia"><button type="button" class="tm-lk" data-ip="ip_del" data-h="${esc(i.h)}">${t('tm_br')}</button>${i.n?`<button type="button" class="tm-lk" data-ip="ip_undo" data-h="${esc(i.h)}">${t('tm_bz',N(i.n))}</button>`:''}</span></div>`).join('')}${mine?'':`<div class="tm-f"><button type="button" class="sv-btn ghost" data-net>${t('tm_bn')}</button></div>`}</div>
  <div><h3>${t('tm_s')}</h3><p class="tm-note">${T.first?t('tm_sp',fd(T.first,{day:'numeric',month:'long'})):t('tm_n1')}</p><div class="tm-f"><input type="date" aria-label="${t('tm_s')}" value="${esc(T.since)}" min="${esc(T.first)}" max="${esc(T.today)}"><button type="button" class="sv-btn ghost" data-since>${t('tm_ss')}</button>${T.since?`<button type="button" class="tm-lk" data-nosince>${t('tm_sx')}</button>`:''}</div></div>
  </div>
  <div class="tm-v"><h3>${t('tm_c')}</h3><p class="tm-note">${t('tm_ci')}</p>
  <div class="tm-vb"><div class="tm-chips" role="group" aria-label="${t('tm_c')}">${chip('hint','tm_f1',T.tot.hint)}${chip('all','tm_f2',T.tot.all)}${chip('ex','tm_f3',T.tot.ex)}</div>${TM.view==='hint'&&V.length?`<button type="button" class="sv-btn" data-all>${V.length===1?t('tm_all1'):t('tm_all',N(V.length))}</button>`:''}</div>
  ${V.length?`<ul class="tm-ls" tabindex="0" aria-label="${t('tm_c')}">${V.map(tmRow).join('')}</ul>`:`<p class="tm-nil">${t(TM.view==='hint'?'tm_n0':TM.view==='ex'?'tm_n2':'tm_n1')}</p>`}</div>`;
  const ls=c.querySelector('.tm-ls');if(ls)ls.scrollTop=top;
  const on=(q,f)=>c.querySelectorAll(q).forEach(b=>b.onclick=()=>f(b));
  on('[data-view]',b=>{TM.view=b.dataset.view;tmDraw();const l=c.querySelector('.tm-ls');if(l){l.scrollTop=0;l.classList.add('in')}const n=c.querySelector(`[data-view="${TM.view}"]`);if(n)n.focus({preventScroll:true})});
  on('[data-copy]',b=>{const i=c.querySelector('.tm-url'),ok=()=>{b.textContent=t('tm_cd');setTimeout(()=>{b.textContent=t('tm_cp')},1600)};i.select();
    (navigator.clipboard?navigator.clipboard.writeText(link):Promise.reject()).then(ok).catch(()=>{try{if(document.execCommand('copy'))ok()}catch(e){}})});
  on('[data-net]',b=>{b.disabled=true;tmDo('ip_add')});
  on('[data-ip]',b=>{b.disabled=true;tmDo(b.dataset.ip,{h:b.dataset.h})});
  on('[data-since]',b=>{const i=c.querySelector('input[type=date]');if(!i.reportValidity()||!i.value)return;b.disabled=true;const was=T.since;tmDo('since',{d:i.value},'',()=>tmDo('since',{d:was}))});
  on('[data-nosince]',b=>{b.disabled=true;const was=T.since;tmDo('since',{d:''},'',()=>tmDo('since',{d:was}))});
  on('[data-all]',b=>{b.disabled=true;tmOut([...c.querySelectorAll('.tm-ls li')]).then(()=>tmMark(V.map(v=>v.sid),true))});
  c.querySelectorAll('[data-sid]').forEach(i=>i.onchange=()=>{const li=i.closest('li');li.classList.toggle('ex',i.checked);
    (TM.view==='all'?Promise.resolve():tmOut([li])).then(()=>tmMark([i.dataset.sid],i.checked))});
}
/* la ligne se replie en douceur avant de quitter la liste */
function tmOut(li){
  if(!tmMoves()||!li.length||!li[0].animate)return Promise.resolve();
  return Promise.all(li.slice(0,20).map((e,n)=>{e.style.overflow='hidden';return e.animate([{height:e.offsetHeight+'px',opacity:1},{height:'0px',opacity:0}],{duration:240,delay:n*14,easing:'cubic-bezier(.4,0,.2,1)',fill:'forwards'}).finished})).catch(()=>{});
}
/* replace le panneau après chaque rendu, sans que la page bouge sous les yeux */
function tmPlace(y){
  const s=$('#tm-slot');if(!s)return;const e=tmEl(),l=TM.el.querySelector('.tm-ls'),top=TM.top||0;s.replaceWith(e);if(l)l.scrollTop=top;tmSum();
  if(TM.open&&y!=null)scrollBy({top:e.getBoundingClientRect().top-y,behavior:'instant'});
}
function tmKeep(){if(!TM.el||!TM.el.isConnected)return null;const l=TM.el.querySelector('.tm-ls');TM.top=l?l.scrollTop:0;return TM.el.getBoundingClientRect().top}
function render(){
  const B=window.STBOOT||{};
  let h=head(DATA)+controls();
  if(!DATA){root.innerHTML=h+`<div class="st-loading">${t('loading')}</div>`;return bind()}
  const d=DATA,site=esc((B.site||'https://saborvoyage.com')+'/?stats=off');
  const slot=tmOk()?'<div id="tm-slot"></div>':'',put=()=>{const y=tmKeep();root.innerHTML=h;tmPlace(y)};
  if(B.on===false)h+=`<div class="st-ban">${t('off')}</div>`;
  if(!d.first&&(d.excl||d.since)){h+=`<div class="st-empty"><h2>${t('tm_e1')}</h2>${slot?`<p>${t('tm_e2')}</p>`:''}</div>`+slot;put();return bind()}
  if(!d.first){h+=`<div class="st-empty"><h2>${t('em_t')}</h2><p>${t('em_p1')}</p><p>${t('em_p2','<code>'+site+'</code>')}</p></div>`+slot;put();return bind()}
  if(d.funnel.v<30)h+=`<div class="st-ban">${t('low',d.funnel.v)}</div>`;
  const adv=advice(d);
  const A=(id,x)=>x?`<div class="st-anchor" id="s-${id}">${x}</div>`:'';
  const jump=[['ov','j_ov'],['pay','j_pay'],['fn','j_fn'],['it','j_it'],['tr','j_tr'],['au','j_au']].map(([i,l])=>`<a href="#s-${i}">${t(l)}</a>`).join('');
  h+=A('ov',kpis(d)+`<div class="st-lead"><h2>${t('lead')}</h2><ul>${adv.map(a=>`<li class="${a.tone}"><i>${a.tone==='warn'?'!':a.tone==='good'?'✓':'i'}</i><span>${a.h}</span></li>`).join('')}</ul></div>`+dailyChart(d));
  h+=`<nav class="st-jump" aria-label="Sections">${jump}</nav>`;
  h+=A('pay',realBlocks(d))+A('fn',funnel(d)+why(d))+A('it',items(d))+A('tr',Q.k===''||Q.k==='tr'?transfers(d):'')+A('au',audience(d)+heat(d)+journey(d));
  h+=slot+`<p class="st-foot">${t('foot','<code>'+site+'</code>')}</p>`;
  put();bind();drawDaily(d);
}
function bind(){
  root.querySelectorAll('[data-days]').forEach(b=>b.onclick=()=>{Q.days=+b.dataset.days;load()});
  root.querySelectorAll('[data-k]').forEach(b=>b.onclick=()=>{Q.k=b.dataset.k;load()});
  root.querySelectorAll('[data-lang]').forEach(b=>b.onclick=()=>{L=b.dataset.lang;LS.setItem('st_lang',L);document.cookie='adm_lang='+L+'; path=/; max-age=31536000; samesite=lax';location.reload()});
  root.querySelectorAll('[data-sort]').forEach(b=>b.onclick=()=>{const c=b.dataset.sort;sort=sort.c===c?{c,dir:-sort.dir}:{c,dir:c==='name'?1:-1};render()});
  const tb=root.querySelector('[data-team]');if(tb)tb.onclick=()=>{tmOpen(true);const go=()=>TM.el.scrollIntoView({behavior:tmMoves()?'smooth':'auto',block:'start'});go();setTimeout(go,450);TM.el.querySelector('.tm-hd').focus({preventScroll:true})};
  const ck=$('#stest');if(ck)ck.onchange=()=>{Q.test=ck.checked?1:0;load()};
}
let seq=0;
function load(){
  const my=++seq;DATA=DATA&&DATA.range?DATA:null;if(!DATA)render();else root.style.opacity='.55';
  fetch('/stats/data?days='+Q.days+'&k='+encodeURIComponent(Q.k)+(Q.test?'&test=1':''),{credentials:'same-origin',headers:{Accept:'application/json'}})
   .then(r=>{if(r.status===401){location.href='/login';throw 0}if(!r.ok)throw 0;return r.json()}).then(j=>{if(my!==seq)return;DATA=j;root.style.opacity='';render()})
   .catch(e=>{if(my!==seq)return;root.style.opacity='';if(!DATA)root.innerHTML=head(null)+`<div class="st-ban">${t('error')}</div>`});
}
let rt=0;addEventListener('resize',()=>{clearTimeout(rt);rt=setTimeout(()=>DATA&&drawDaily(DATA),150)});
load();
})();
