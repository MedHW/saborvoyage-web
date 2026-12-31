/* Sabor Voyage Équipe : application des chauffeurs et de la direction (PWA).
   Données : /app/api/* (même serveur que les réservations). Aucune bibliothèque. */
(() => {
'use strict';
const LANGS = ['fr', 'en', 'es', 'ar'];
const D = {
  login_t: ['Équipe Sabor Voyage', 'Sabor Voyage team', 'Equipo Sabor Voyage', 'فريق صابور فوياج'],
  user: ['Utilisateur', 'Username', 'Usuario', 'اسم المستخدم'],
  pass: ['Mot de passe', 'Password', 'Contraseña', 'كلمة المرور'],
  enter: ['Entrer', 'Sign in', 'Entrar', 'دخول'],
  today: ['Aujourd\'hui', 'Today', 'Hoy', 'اليوم'],
  total: ['Total', 'Total', 'Total', 'المجموع'],
  todo: ['Pas commencé', 'Not started', 'Sin empezar', 'لم تبدأ'],
  doing: ['En cours', 'In progress', 'En curso', 'جارية'],
  done: ['Terminé', 'Finished', 'Finalizado', 'منتهية'],
  late: ['En retard', 'Late', 'Con retraso', 'متأخرة'],
  nodrv: ['Sans chauffeur', 'No driver', 'Sin conductor', 'بدون سائق'],
  all: ['Tout', 'All', 'Todo', 'الكل'],
  trf: ['Trajets', 'Transfers', 'Traslados', 'التوصيل'],
  exc: ['Excursions', 'Excursions', 'Excursiones', 'الرحلات'],
  acc: ['Logements', 'Stays', 'Alojamientos', 'الإقامات'],
  chauf: ['Chauffeur privé', 'Private driver', 'Chófer privado', 'سائق خاص'],
  t_trf: ['Transfert', 'Transfer', 'Traslado', 'توصيل'],
  t_acc: ['Arrivée logement', 'Stay arrival', 'Llegada alojamiento', 'وصول إلى الإقامة'],
  t_exc: ['Excursion', 'Excursion', 'Excursión', 'رحلة'],
  start: ['Commencer le service', 'Start service', 'Comenzar servicio', 'بدء الخدمة'],
  finish: ['Terminer le service', 'Finish service', 'Terminar servicio', 'إنهاء الخدمة'],
  force_done: ['Marquer terminé', 'Mark finished', 'Marcar finalizado', 'تعليم كمنتهية'],
  call: ['Appeler', 'Call', 'Llamar', 'اتصال'],
  call_client: ['Appeler le client', 'Call client', 'Llamar al cliente', 'اتصال بالعميل'],
  call_s: ['Appeler', 'Call', 'Llamar', 'اتصال'],
  call_drv: ['Appeler le chauffeur', 'Call driver', 'Llamar al conductor', 'اتصال بالسائق'],
  wa: ['WhatsApp', 'WhatsApp', 'WhatsApp', 'واتساب'],
  msg: ['Message', 'Message', 'Mensaje', 'رسالة'],
  route: ['Itinéraire', 'Directions', 'Itinerario', 'المسار'],
  driver: ['Chauffeur', 'Driver', 'Conductor', 'السائق'],
  unassigned: ['Non attribué', 'Unassigned', 'Sin asignar', 'غير معيَّن'],
  time_set: ['Heure à fixer', 'Set a time', 'Fijar hora', 'تحديد الوقت'],
  send: ['Envoyer', 'Send', 'Enviar', 'إرسال'],
  sent: ['Message envoyé', 'Message sent', 'Mensaje enviado', 'تم الإرسال'],
  write: ['Votre message…', 'Your message…', 'Tu mensaje…', 'رسالتك…'],
  q1: ['Où êtes-vous ?', 'Where are you?', '¿Dónde estás?', 'أين أنت؟'],
  q2: ['Appelez-moi', 'Call me', 'Llámame', 'اتصل بي'],
  q3: ['Le client attend', 'The client is waiting', 'El cliente espera', 'العميل ينتظر'],
  notif_ask: ['Activer les notifications', 'Turn on notifications', 'Activar notificaciones', 'تفعيل الإشعارات'],
  notif_why: ['Pour recevoir les avis, même application fermée.', 'To get alerts even when the app is closed.', 'Para recibir avisos con la app cerrada.', 'لتصلك التنبيهات حتى والتطبيق مغلق.'],
  notif_off: ['Notifications bloquées : autorisez-les dans les réglages du téléphone.', 'Notifications blocked: allow them in phone settings.', 'Notificaciones bloqueadas: permítelas en los ajustes del móvil.', 'الإشعارات محظورة: اسمح بها من إعدادات الهاتف.'],
  notif_ok: ['Notifications activées', 'Notifications on', 'Notificaciones activadas', 'تم تفعيل الإشعارات'],
  install: ['Installer l\'application', 'Install the app', 'Instalar la app', 'تثبيت التطبيق'],
  wait_t: ['Connexion au serveur…', 'Connecting to the server…', 'Conectando con el servidor…', 'جارٍ الاتصال بالخادم…'],
  retry: ['Réessayer', 'Try again', 'Reintentar', 'أعد المحاولة'],
  keep: ['Rester connecté', 'Stay signed in', 'Mantener sesión iniciada', 'ابقَ متصلًا'],
  inst_hint: ['Pas de bouton ? Dans Chrome : menu ⋮ puis « Installer l\'application ».', 'No button? In Chrome: ⋮ menu, then “Install app”.', '¿Sin botón? En Chrome: menú ⋮ y «Instalar aplicación».', 'لا يظهر الزر؟ في Chrome: القائمة ⋮ ثم «تثبيت التطبيق».'],
  inst_then: ['Installez d\'abord, connectez-vous ensuite.', 'Install first, sign in afterwards.', 'Primero instala, luego inicia sesión.', 'ثبّت التطبيق أولًا ثم سجّل الدخول.'],
  messages: ['Messages', 'Messages', 'Mensajes', 'الرسائل'],
  no_msgs: ['Aucun message.', 'No messages.', 'Sin mensajes.', 'لا توجد رسائل.'],
  none: ['Aucun service ce jour.', 'No services this day.', 'Ningún servicio este día.', 'لا توجد خدمات في هذا اليوم.'],
  ver: ['Version', 'Version', 'Versión', 'الإصدار'],
  logout: ['Se déconnecter', 'Sign out', 'Cerrar sesión', 'تسجيل الخروج'],
  offline: ['Hors ligne : dernière liste enregistrée.', 'Offline: showing the last saved list.', 'Sin conexión: última lista guardada.', 'بدون اتصال: آخر قائمة محفوظة.'],
  loc_note: ['La position n\'est suivie que lorsque l\'application est ouverte.', 'Location is only tracked while the app is open.', 'La ubicación solo se sigue con la app abierta.', 'يُتتبَّع الموقع فقط أثناء فتح التطبيق.'],
  pos: ['Dernière position', 'Last position', 'Última posición', 'آخر موقع'],
  ago: ['il y a %d min', '%d min ago', 'hace %d min', 'منذ %d دقيقة'],
  in_: ['dans %s', 'in %s', 'en %s', 'بعد %s'],
  delay: ['%s de retard', '%s late', '%s de retraso', 'تأخر %s'],
  pax: ['pers.', 'pax', 'pers.', 'أشخاص'],
  geo_end: ['terminé par position', 'finished by location', 'terminado por ubicación', 'انتهت حسب الموقع'],
  confirm_finish: ['Terminer ce service ?', 'Finish this service?', '¿Terminar este servicio?', 'إنهاء هذه الخدمة؟'],
  e_wait: ['Trop d\'essais. Patientez un quart d\'heure.', 'Too many attempts. Wait fifteen minutes.', 'Demasiados intentos. Espera un cuarto de hora.', 'محاولات كثيرة. انتظر ربع ساعة.'],
  e_noaccess: ['Ce compte n\'a pas accès à l\'application.', 'This account has no access to the app.', 'Esta cuenta no tiene acceso a la app.', 'هذا الحساب لا يملك صلاحية استخدام التطبيق.'],
  e_weak: ['Clé trop courte : demandez-en une nouvelle à la direction.', 'Key too short: ask management for a new one.', 'Clave demasiado corta: pide una nueva a la dirección.', 'المفتاح قصير جدًا: اطلب مفتاحًا جديدًا من الإدارة.'],
  err: ['Erreur : réessayez.', 'Error: try again.', 'Error: inténtalo de nuevo.', 'خطأ: حاول مجددًا.'],
  chat_off: ['Pas de réseau : message non envoyé. Il reste dans la case.', 'No network: message not sent. It stays in the box.', 'Sin red: mensaje no enviado. Sigue en la casilla.', 'لا توجد شبكة: لم تُرسل الرسالة. ما زالت في الخانة.'],
  bad: ['Identifiant ou mot de passe incorrect.', 'Wrong username or password.', 'Usuario o contraseña incorrectos.', 'اسم المستخدم أو كلمة المرور غير صحيحة.'],
  adm_open: ['Ouvrir l\'administration', 'Open administration', 'Abrir la administración', 'فتح الإدارة'],
  adm_hint: ['Elle s\'ouvre à part, avec sa propre connexion.', 'It opens separately, with its own sign-in.', 'Se abre aparte, con su propio acceso.', 'تُفتح على حدة، بتسجيل دخول خاص بها.'],
  bg_t: ['Service en cours', 'Service in progress', 'Servicio en curso', 'خدمة جارية'],
  bg_m: ['Votre position est partagée avec la direction.', 'Your location is shared with management.', 'Tu ubicación se comparte con la dirección.', 'يُشارَك موقعك مع الإدارة.'],
  unsupported: ['Ce navigateur ne gère pas les notifications. Utilisez Chrome.', 'This browser does not support notifications. Use Chrome.', 'Este navegador no admite notificaciones. Usa Chrome.', 'هذا المتصفح لا يدعم الإشعارات. استخدم Chrome.'],
  next: ['Prochain service', 'Next service', 'Próximo servicio', 'الخدمة التالية'],
  alerts: ['À traiter', 'Needs attention', 'Requiere atención', 'يتطلب انتباهًا'],
  issue: ['Signaler un problème', 'Report a problem', 'Informar de un problema', 'الإبلاغ عن مشكلة'],
  ik_noshow: ['Client absent', 'Client not there', 'Cliente ausente', 'العميل غائب'],
  ik_clientlate: ['Client en retard', 'Client late', 'Cliente con retraso', 'العميل متأخر'],
  ik_breakdown: ['Panne / accident', 'Breakdown / accident', 'Avería / accidente', 'عطل / حادث'],
  ik_other: ['Autre', 'Other', 'Otro', 'أخرى'],
  issue_sent: ['Direction prévenue', 'Management alerted', 'Dirección avisada', 'تم إبلاغ الإدارة'],
  pick_kind: ['Choisissez le type de problème.', 'Pick the type of problem.', 'Elige el tipo de problema.', 'اختر نوع المشكلة.'],
  f_btn: ['Carte en direct', 'Live map', 'Mapa en vivo', 'الخريطة المباشرة'],
  f_sub: ['Où sont les chauffeurs', 'Where the drivers are', 'Dónde están los conductores', 'أين السائقون'],
  drv_l: ['Chauffeur', 'Driver', 'Conductor', 'السائق'],
  q_del: ['Déléguer', 'Delegate', 'Delegar', 'تفويض'], q_col: ['Encaisser', 'Collect', 'Cobrar', 'تحصيل'], q_ct: ['Contacter', 'Contact', 'Contactar', 'اتصال'], q_more: ['Plus', 'More', 'Más', 'المزيد'],
  q_all: ['Toute la réservation', 'Full booking', 'Toda la reserva', 'الحجز كاملاً'], q_cli: ['Client', 'Customer', 'Cliente', 'الزبون'],
  tp_see: ['Voir le lien', 'See the link', 'Ver el enlace', 'عرض الرابط'], tp_chg: ['Changer ou retirer', 'Change or remove', 'Cambiar o quitar', 'تغيير أو إزالة'], tp_add: ['Assigner un partenaire', 'Assign a partner', 'Asignar un partner', 'إسناد إلى شريك'], tp_p: ['Partenaire', 'Partner', 'Partner', 'شريك'],
  tp_d: ['Déléguée', 'Delegated', 'Delegada', 'مُفوَّضة'], tp_out: ['Retirer la délégation', 'Remove the delegation', 'Quitar la delegación', 'إلغاء التفويض'], tp_out_sure: ['Confirmer : retour à mon équipe ?', 'Confirm: back to my team?', 'Confirmar: ¿vuelve a mi equipo?', 'تأكيد: إعادته إلى فريقي؟'], tp_out_ok: ['Délégation retirée. Le service revient à votre équipe.', 'Delegation removed. The service is back with your team.', 'Delegación quitada. El servicio vuelve a tu equipo.', 'أُلغي التفويض. عادت الخدمة إلى فريقك.'],
  tp_l: ['Tiers', 'Third party', 'Tercero', 'الطرف الثالث'], tp_none: ['À indiquer', 'To be named', 'Por indicar', 'يُحدَّد'], tp_ok: ['acceptée', 'accepted', 'aceptada', 'مقبولة'], tp_wait: ['en attente', 'waiting', 'en espera', 'في الانتظار'], tp_th: ['à un tiers', 'to a third party', 'a un tercero', 'لطرف ثالث'], tp_back: ['Reprendre avec mon équipe', 'Take it back to my team', 'Volver a mi equipo', 'إعادته إلى فريقي'],
  th_v: ['Géré par un tiers', 'Third party', 'Por terceros', 'طرف ثالث'],
  pk_th: ['Gérée par un tiers. Si vous choisissez un chauffeur, elle revient à votre équipe et l’encaissement noté est annulé.', 'Handled by a third party. If you choose a driver, it comes back to your team and the recorded payment is cancelled.', 'Gestionada por terceros. Si eliges un conductor, vuelve a tu equipo y se anula el cobro apuntado.', 'يتولاها طرف ثالث. إذا اخترت سائقًا، تعود إلى فريقك ويُلغى التحصيل المسجل.'],
  pk_dir: ['Gérée par un tiers. Seule la direction peut la reprendre.', 'Handled by a third party. Only management can take it back.', 'Gestionada por terceros. Solo la dirección puede recuperarla.', 'يتولاها طرف ثالث. الإدارة وحدها يمكنها استرجاعها.'],
  pk_done: ['Service déjà réalisé : le chauffeur ne change plus.', 'Service already done: the driver can no longer change.', 'Servicio ya realizado: el conductor no se puede cambiar.', 'أُنجزت الخدمة: لا يمكن تغيير السائق.'],
  gain_l: ['Gain du chauffeur (MAD)', 'Driver earnings (MAD)', 'Ganancia del chófer (MAD)', 'ربح السائق (درهم)'], gain_p: ['À fixer à la validation', 'Set at approval', 'Se fija al validar', 'يُحدَّد عند الموافقة'],
  choose: ['Choisir', 'Choose', 'Elegir', 'اختيار'],
  remove: ['Retirer le chauffeur', 'Remove driver', 'Quitar conductor', 'إزالة السائق'],
  off_l: ['Hors ligne', 'Offline', 'Sin conexión', 'غير متصل'],
  f_ons: ['en ligne', 'online', 'en línea', 'متصلون'],
  f_on1: ['en ligne', 'online', 'en línea', 'متصل'],
  f_none: ['Aucun en ligne', 'None online', 'Ninguno en línea', 'لا أحد متصل'],
  f_live: ['En ligne', 'Online', 'En línea', 'متصل'],
  f_seen: ['Vu il y a', 'Seen', 'Visto hace', 'آخر ظهور'],
  f_noloc: ['Pas de position', 'No position', 'Sin posición', 'لا موقع'],
  f_free: ['Libre', 'Free', 'Libre', 'متاح'],
  f_now: ['à l\'instant', 'just now', 'ahora', 'الآن'],
  f_onsite: ['Sur place', 'On site', 'En el sitio', 'في المكان'],
  n_adm: ['Admin', 'Admin', 'Admin', 'الإدارة'],
  n_gs: ['Guesser', 'Guesser', 'Guesser', 'Guesser'],
  n_day: ['Jour', 'Day', 'Día', 'اليوم'],
  n_home: ['Accueil', 'Home', 'Inicio', 'الرئيسية'], n_resa: ['Réservations', 'Bookings', 'Reservas', 'الحجوزات'], hl_list: ['Liste', 'List', 'Lista', 'قائمة'],
  tomorrow: ['Demain', 'Tomorrow', 'Mañana', 'غدًا'], up_more: ['Afficher plus de jours', 'Show more days', 'Ver más días', 'عرض أيام أخرى'], up_none: ['Aucune autre réservation dans les %d prochains jours.', 'No other bookings in the next %d days.', 'Ninguna otra reserva en los próximos %d días.', 'لا توجد حجوزات أخرى خلال %d يومًا القادمة.'],
  hf_all: ['Tout', 'All', 'Todo', 'الكل'], hf_resa: ['Réservations', 'Bookings', 'Reservas', 'الحجوزات'], hf_msg: ['Messages', 'Messages', 'Mensajes', 'الرسائل'], hf_start: ['Débuts de tâche', 'Tasks started', 'Inicios de tarea', 'بدء المهام'], hf_end: ['Fins de tâche', 'Tasks finished', 'Fines de tarea', 'انتهاء المهام'], hf_alert: ['Alertes', 'Alerts', 'Alertas', 'التنبيهات'],
  hf_team: ['Toute l’équipe', 'Whole team', 'Todo el equipo', 'كل الفريق'], hf_n1: ['%d événement', '%d event', '%d evento', '%d حدث'], hf_nn: ['%d événements', '%d events', '%d eventos', '%d أحداث'],
  hf_pm: ['Après-midi', 'Afternoon', 'Tarde', 'بعد الظهر'], hf_am: ['Matin', 'Morning', 'Mañana', 'الصباح'], hf_none: ['Aucune activité enregistrée ce jour-là.', 'No activity recorded that day.', 'Ninguna actividad registrada ese día.', 'لا يوجد نشاط مسجَّل في هذا اليوم.'], hf_nof: ['Rien pour ce filtre.', 'Nothing for this filter.', 'Nada con este filtro.', 'لا شيء لهذا الفلتر.'],
  ha_new: ['Nouvelle réservation', 'New booking', 'Nueva reserva', 'حجز جديد'], ha_new_ext: ['Réservation ajoutée à la main', 'Booking added by hand', 'Reserva añadida a mano', 'حجز أُضيف يدويًا'], ha_cancel: ['Réservation annulée', 'Booking cancelled', 'Reserva cancelada', 'حجز ملغى'], ha_edit: ['Réservation modifiée', 'Booking changed', 'Reserva modificada', 'تعديل على الحجز'], ha_assign: ['Chauffeur attribué', 'Driver assigned', 'Conductor asignado', 'تعيين السائق'],
  ha_start: ['%s a commencé', '%s started', '%s ha empezado', 'بدأ %s'], ha_end: ['%s a terminé', '%s finished', '%s ha terminado', 'أنهى %s'], ha_valid: ['%s a validé', '%s approved', '%s ha validado', 'وافق %s'], ha_msg: ['%1 à %2', '%1 to %2', '%1 a %2', '%1 إلى %2'],
  n_cal: ['Calendrier', 'Calendar', 'Calendario', 'التقويم'],
  n_alerts: ['Alertes', 'Alerts', 'Alertas', 'تنبيهات'],
  srch: ['Rechercher', 'Search', 'Buscar', 'بحث'],
  srch_ph: ['Client, référence, lieu, vol…', 'Client, reference, place, flight…', 'Cliente, referencia, lugar, vuelo…', 'عميل، مرجع، مكان، رحلة…'],
  srch_none: ['Aucun résultat.', 'No results.', 'Sin resultados.', 'لا نتائج.'],
  n_team: ['Chauffeurs', 'Drivers', 'Conductores', 'السائقون'],
  n_bank: ['Gains', 'Earnings', 'Ganancias', 'الأرباح'],
  n_msg: ['Messages', 'Messages', 'Mensajes', 'الرسائل'],
  n_acc: ['Compte', 'Account', 'Cuenta', 'الحساب'],
  pl_h: ['À répartir', 'To assign', 'Por repartir', 'للتوزيع'], pl_none: ['Aucun service à répartir.', 'Nothing to assign.', 'Nada que repartir.', 'لا شيء للتوزيع.'], pl_to: ['Choisir', 'Choose', 'Elegir', 'اختر'], pl_me: ['Moi', 'Me', 'Yo', 'أنا'], pl_rm: ['Retirer', 'Remove', 'Quitar', 'إزالة'], pl_run: ['Commencé', 'Started', 'Empezado', 'بدأ'], pl_lock: ['Chez un tiers', 'With a partner', 'Con un tercero', 'لدى طرف ثالث'], pl_ok: ['Attribué', 'Assigned', 'Asignado', 'تم التعيين'], pl_err: ['Impossible pour l\'instant.', 'Not possible right now.', 'No se puede ahora.', 'غير ممكن الآن.'],
  n_crew: ['Flotte', 'Fleet', 'Flota', 'الأسطول'], n_veh: ['Véhicule', 'Vehicle', 'Vehículo', 'المركبة'], n_vehs: ['Véhicules', 'Vehicles', 'Vehículos', 'السيارات'],
  c_fixed: ['Réglée', 'Fixed', 'Resuelta', 'تم الإصلاح'], c_sure: ['Confirmer ?', 'Confirm?', '¿Confirmar?', 'تأكيد؟'], c_fixby: ['réglée par', 'fixed by', 'resuelta por', 'أصلحها'], c_fine: ['Rien à signaler', 'Nothing to report', 'Sin avisos', 'لا ملاحظات'], v_mine: ['Déclarer l\'état', 'Report a condition', 'Declarar estado', 'تصريح بالحالة'],
  cat_fleet: ['Chef des chauffeurs', 'Head of drivers', 'Jefe de conductores', 'رئيس السائقين'],
  v_title: ['État du véhicule', 'Vehicle status', 'Estado del vehículo', 'حالة المركبة'],
  v_km: ['Kilométrage', 'Mileage', 'Kilometraje', 'عداد الكيلومترات'], v_note: ['Remarque', 'Note', 'Observación', 'ملاحظة'], v_save: ['Enregistrer', 'Save', 'Guardar', 'حفظ'],
  v_saved: ['Enregistré. Rien ne peut être modifié ni supprimé.', 'Saved. Nothing can be edited or deleted.', 'Guardado. Nada se puede editar ni borrar.', 'تم الحفظ. لا يمكن التعديل أو الحذف.'],
  v_lower: ['Kilométrage inférieur au précédent : signalé à la direction.', 'Mileage lower than the previous one: flagged.', 'Kilometraje inferior al anterior: queda señalado.', 'العداد أقل من السابق: تم التنبيه.'],
  v_km_low: ['Vérifiez le kilométrage, ou que la voiture choisie est la bonne.', 'Check the mileage, or that you picked the right car.', 'Verifica el kilometraje, o que el coche elegido es el correcto.', 'تحقق من العداد أو من اختيار السيارة الصحيحة.'],
  v_err: ['Vérifiez les champs.', 'Check the fields.', 'Revisa los campos.', 'تحقق من الحقول.'],
  v_hist: ['Historique', 'History', 'Historial', 'السجل'],
  v_oil: ['Huile', 'Oil', 'Aceite', 'الزيت'], v_battery: ['Batterie', 'Battery', 'Batería', 'البطارية'], v_brakes: ['Freins', 'Brakes', 'Frenos', 'الفرامل'], v_adblue: ['AdBlue', 'AdBlue', 'AdBlue', 'AdBlue'],
  v_washer: ['Lave-glace', 'Washer fluid', 'Agua parabrisas', 'ماء المساحات'], v_tyres: ['Pneus', 'Tyres', 'Neumáticos', 'الإطارات'], v_lights: ['Feux', 'Lights', 'Luces', 'الأضواء'],
  v_0: ['OK', 'OK', 'Bien', 'جيد'], v_1: ['À surveiller', 'Watch', 'Vigilar', 'للمراقبة'], v_2: ['Problème', 'Problem', 'Problema', 'مشكلة'],
  v_name: ['Nom du véhicule', 'Car name', 'Nombre del coche', 'اسم السيارة'],
  v_emo: ['Mascotte de la voiture', 'Car mascot', 'Muñequito del coche', 'تميمة السيارة'],
  v_car: ['Véhicule', 'Car', 'Coche', 'السيارة'], v_addcar: ['Ajouter un véhicule', 'Add a car', 'Añadir un coche', 'إضافة سيارة'], v_plate: ['Immatriculation', 'Plate', 'Matrícula', 'رقم اللوحة'], v_cars: ['Véhicules', 'Cars', 'Coches', 'السيارات'], v_nocar: ['Aucun véhicule enregistré.', 'No car registered.', 'Ningún coche registrado.', 'لا توجد سيارات.'],
  v_check: ['Contrôle', 'Check', 'Revisión', 'فحص'], v_start: ['Départ', 'Start', 'Salida', 'انطلاق'], v_end: ['Arrivée', 'End', 'Llegada', 'وصول'],
  v_none: ['Aucune déclaration.', 'No entries yet.', 'Sin registros.', 'لا توجد سجلات.'],
  v_chief_on: ['Nommer chef des chauffeurs', 'Make head of drivers', 'Nombrar jefe de conductores', 'تعيين رئيسًا للسائقين'], v_chief_off: ['Retirer le rôle de chef', 'Remove head role', 'Quitar el rol de jefe', 'إزالة دور الرئيس'],
  c_tasks: ['Aujourd\'hui', 'Today', 'Hoy', 'اليوم'], c_nothing: ['Rien de prévu.', 'Nothing planned.', 'Nada previsto.', 'لا شيء مخطط.'], c_nokm: ['Pas de relevé', 'No reading', 'Sin lectura', 'لا قراءة'],
  go_pickup: ['Itinéraire · départ', 'Directions · pickup', 'Ruta · recogida', 'المسار · الانطلاق'],
  go_dest: ['Itinéraire · destination', 'Directions · destination', 'Ruta · destino', 'المسار · الوجهة'],
  start_s: ['Commencer', 'Start', 'Comenzar', 'ابدأ'],
  finish_s: ['Terminer', 'Finish', 'Terminar', 'أنهِ'],
  finish_ok: ['Confirmer la fin ?', 'Confirm finish?', '¿Confirmar el fin?', 'تأكيد الإنهاء؟'],
  next_s: ['Prochain', 'Next', 'Próximo', 'التالي'],
  upcoming: ['À venir', 'Upcoming', 'Próximos', 'القادمة'],
  finished: ['Terminés', 'Finished', 'Finalizados', 'المنتهية'],
  swipe: ['Glissez ›', 'Swipe ›', 'Desliza ›', 'اسحب ›'],
  geo_ask: ['Activer la position', 'Turn on location', 'Activar ubicación', 'تفعيل الموقع'],
  geo_why: ['Pour que la direction sache que vous êtes sur place.', 'So management knows you are at the pickup.', 'Para que dirección sepa que estás en el punto de recogida.', 'ليعرف المكتب أنك في مكان الاستلام.'],
  loc_t: ['Partage de votre position', 'Sharing your location', 'Compartir tu ubicación', 'مشاركة موقعك'],
  loc_d: ['Sabor Voyage Team transmet votre position à la direction, à la réception et au chef des chauffeurs tant que l’application est ouverte et, pendant un service en cours ou prévu dans les 90 minutes, même écran éteint.', 'Sabor Voyage Team sends your location to management, reception and the head driver while the app is open and, during a service in progress or due within 90 minutes, even with the screen off.', 'Sabor Voyage Team envía tu ubicación a dirección, recepción y al jefe de conductores mientras la app está abierta y, durante un servicio en curso o previsto en 90 minutos, también con la pantalla apagada.', 'يرسل Sabor Voyage Team موقعك إلى الإدارة والاستقبال ورئيس السائقين ما دام التطبيق مفتوحًا، وأثناء خدمة جارية أو خلال 90 دقيقة حتى والشاشة مطفأة.'],
  loc_yes: ['J’accepte', 'I agree', 'Acepto', 'أوافق'],
  loc_no: ['Plus tard', 'Not now', 'Más tarde', 'لاحقًا'],
  geo_blocked: ['Position bloquée : autorisez-la dans les réglages du téléphone.', 'Location blocked: allow it in phone settings.', 'Ubicación bloqueada: permítela en los ajustes.', 'الموقع محظور: اسمح به من الإعدادات.'],
  geo_on: ['Position activée', 'Location on', 'Ubicación activada', 'الموقع مفعّل'],
  at_pickup: ['Sur place', 'On site', 'En el lugar', 'في المكان'],
  notices: ['Avis', 'Notices', 'Avisos', 'إشعارات'],
  mark_read: ['Tout lu', 'Mark all read', 'Todo leído', 'تعليم الكل كمقروء'],
  onb_t: ['Bienvenue', 'Welcome', 'Bienvenido', 'مرحبًا'],
  onb_s: ['Deux minutes pour que la direction puisse vous joindre.', 'Two minutes so management can reach you.', 'Dos minutos para que dirección pueda contactarte.', 'دقيقتان ليتمكن المكتب من الاتصال بك.'],
  phone: ['Téléphone', 'Phone', 'Teléfono', 'الهاتف'],
  wa_same: ['WhatsApp : même numéro', 'WhatsApp: same number', 'WhatsApp: mismo número', 'واتساب: نفس الرقم'],
  wa_num: ['Numéro WhatsApp', 'WhatsApp number', 'Número de WhatsApp', 'رقم واتساب'],
  email_opt: ['Email (facultatif)', 'Email (optional)', 'Correo (opcional)', 'البريد (اختياري)'],
  cont: ['Continuer', 'Continue', 'Continuar', 'متابعة'],
  save: ['Enregistrer', 'Save', 'Guardar', 'حفظ'],
  e_name: ['Indiquez le nom.', 'Enter the name.', 'Indique el nombre.', 'أدخل الاسم.'],
  e_user: ['Utilisateur : 3 à 30 caractères (lettres, chiffres, . _ -), sans espace.', 'Username: 3–30 characters (letters, digits, . _ -), no spaces.', 'Usuario: 3–30 caracteres (letras, cifras, . _ -), sin espacios.', 'اسم المستخدم: 3–30 حرفاً بدون مسافات.'],
  e_pw: ['Mot de passe : 10 caractères minimum.', 'Password: at least 10 characters.', 'Contraseña: mínimo 10 caracteres.', 'كلمة المرور: 10 أحرف على الأقل.'],
  e_dup: ['Cet utilisateur existe déjà.', 'This username already exists.', 'Ese usuario ya existe.', 'اسم المستخدم موجود.'],
  e_dupname: ['Un chauffeur porte déjà ce nom.', 'A driver already has this name.', 'Ya hay un conductor con ese nombre.', 'يوجد سائق بنفس الاسم.'],
  e_forbidden: ['Action réservée à la direction avec droit de modification.', 'Reserved for management with edit rights.', 'Solo dirección con permiso de edición.', 'مخصص للإدارة مع صلاحية التعديل.'],
  pw_hint: ['4 caractères minimum', 'At least 4 characters', 'Mínimo 4 caracteres', '4 أحرف على الأقل'],
  e_phone: ['Numéro de téléphone invalide.', 'Invalid phone number.', 'Teléfono no válido.', 'رقم الهاتف غير صالح.'],
  e_wa: ['Numéro WhatsApp invalide.', 'Invalid WhatsApp number.', 'WhatsApp no válido.', 'رقم واتساب غير صالح.'],
  e_email: ['Email invalide.', 'Invalid email.', 'Correo no válido.', 'بريد غير صالح.'],
  city: ['Ville', 'City', 'Ciudad', 'المدينة'],
  type_: ['Type', 'Type', 'Tipo', 'النوع'],
  dir: ['Direction', 'Management', 'Dirección', 'الإدارة'],
  chat_ph: ['Message', 'Message', 'Mensaje', 'رسالة'],
  qr1: ['J\'arrive', 'On my way', 'Voy llegando', 'أنا قادم'],
  qr2: ['Je suis sur place', 'I\'m here', 'Estoy en el lugar', 'أنا في المكان'],
  qr3: ['Retard 10 min', '10 min late', '10 min de retraso', 'تأخير 10 دقائق'],
  qr4: ['Appelez-moi', 'Call me', 'Llámame', 'اتصل بي'],
  no_chat: ['Aucun message. Écrivez le premier.', 'No messages yet.', 'Sin mensajes aún.', 'لا رسائل بعد.'],
  add_drv: ['+ Ajouter', '+ Add', '+ Añadir', '+ إضافة'],
  new_drv: ['Nouveau chauffeur', 'New driver', 'Nuevo conductor', 'سائق جديد'],
  name_: ['Nom', 'Name', 'Nombre', 'الاسم'],
  create: ['Créer le profil', 'Create profile', 'Crear perfil', 'إنشاء الملف'],
  cancel: ['Annuler', 'Cancel', 'Cancelar', 'إلغاء'],
  drv_note: ['Il complétera son téléphone et son WhatsApp à sa première connexion.', 'They will add phone and WhatsApp at first sign-in.', 'Completará teléfono y WhatsApp en su primer acceso.', 'سيُكمل هاتفه وواتساب عند أول دخول.'],
  cico_in: ['Confirmer le check-in', 'Confirm check-in', 'Confirmar check-in', 'تأكيد تسجيل الوصول'],
  cico_out: ['Confirmer le check-out', 'Confirm check-out', 'Confirmar check-out', 'تأكيد المغادرة'],
  cico_by: ['Confirmé par', 'Confirmed by', 'Confirmado por', 'أكده'],
  drv_created: ['Chauffeur créé', 'Driver created', 'Conductor creado', 'تم إنشاء السائق'],
  unassigned_s: ['Libre ?', 'Free?', '¿Libre?', 'شاغر؟'],
  nothing: ['Rien aujourd\'hui.', 'Nothing today.', 'Nada hoy.', 'لا شيء اليوم.'],
  all_ok: ['Tout est en ordre.', 'All clear.', 'Todo en orden.', 'كل شيء على ما يرام.'],
  tap_svc: ['Touchez un service pour le détail.', 'Tap a service for details.', 'Toca un servicio para ver el detalle.', 'المس خدمة لعرض التفاصيل.'],
  th_: ['Affichage', 'Appearance', 'Apariencia', 'المظهر'], th_light: ['Clair', 'Light', 'Claro', 'فاتح'], th_dark: ['Sombre', 'Dark', 'Oscuro', 'داكن'], th_auto: ['Auto', 'Auto', 'Auto', 'تلقائي'],
  lang_: ['Langue', 'Language', 'Idioma', 'اللغة'],
  contact: ['Contact', 'Contact', 'Contacto', 'الاتصال'],
  edit: ['Modifier', 'Edit', 'Editar', 'تعديل'],
  last_pos: ['position', 'position', 'posición', 'الموقع'],
  client_: ['Client', 'Client', 'Cliente', 'العميل'],
  report: ['Signaler', 'Report', 'Avisar', 'إبلاغ'],
  pwa_t: ['Demander un nouveau mot de passe', 'Request a new password', 'Pedir una contraseña nueva', 'طلب كلمة مرور جديدة'],
  pwa_b: ['Mot de passe demandé', 'Password requested', 'Pide contraseña nueva', 'طلب كلمة مرور جديدة'],
  pwa_ok: ['Demande envoyée à l’administration.', 'Request sent to administration.', 'Petición enviada a la administración.', 'تم إرسال الطلب إلى الإدارة.'],
  back_trip: ['retour', 'return', 'regreso', 'عودة'],
  k_ville: ['Trajet en ville', 'City transfer', 'Traslado en ciudad', 'نقل داخل المدينة'],
  k_depart: ['Départ vers l\'aéroport', 'Departure to airport', 'Salida al aeropuerto', 'مغادرة إلى المطار'],
  k_arrive: ['Arrivée à l\'aéroport', 'Airport arrival', 'Llegada al aeropuerto', 'وصول إلى المطار'],
  k_chauf: ['Chauffeur privé', 'Private driver', 'Conductor privado', 'سائق خاص'],
  k_exc: ['Excursion', 'Excursion', 'Excursión', 'رحلة'],
  k_ci: ['Check-in', 'Check-in', 'Check-in', 'تسجيل الوصول'],
  k_co: ['Check-out', 'Check-out', 'Check-out', 'تسجيل المغادرة'],
  from_l: ['Départ', 'From', 'Origen', 'من'], to_l: ['Arrivée', 'To', 'Destino', 'إلى'], pax_l: ['Personnes', 'People', 'Personas', 'الأشخاص'], flight_l: ['Vol', 'Flight', 'Vuelo', 'الرحلة'], email_l: ['E-mail', 'Email', 'Correo', 'البريد'], note_l: ['Note', 'Note', 'Nota', 'ملاحظة'],
  f_stay: ['Logement', 'Stay', 'Alojamiento', 'الإقامة'], f_dur: ['Durée', 'Length', 'Duración', 'المدة'],
  cat_owner: ['Propriétaire', 'Owner', 'Propietario', 'المالك'], cat_reception: ['Réception', 'Reception', 'Recepción', 'الاستقبال'], cat_boss: ['Direction', 'Management', 'Dirección', 'الإدارة'], cat_coord: ['Coordination', 'Coordination', 'Coordinación', 'التنسيق'], cat_coordv: ['Coordination (lecture)', 'Coordination (read only)', 'Coordinación (lectura)', 'التنسيق (قراءة)'], cat_driver: ['Chauffeur', 'Driver', 'Chófer', 'سائق'], cat_stays: ['Gestionnaire de logements', 'Stays manager', 'Gestor de alojamientos', 'مدير الإقامات'], cat_tours: ['Gestionnaire d\'excursions', 'Tours manager', 'Gestor de excursiones', 'مدير الرحلات'],
  my_role: ['Votre rôle', 'Your role', 'Tu rol', 'دورك'], my_see: ['Vous voyez', 'You can see', 'Puedes ver', 'يمكنك رؤية'], my_items: ['Vos éléments', 'Your items', 'Tus elementos', 'عناصرك'], all_items: ['Tous', 'All', 'Todos', 'الكل'],
  ext_b: ['Réservation externe · saisie à la main', 'External booking · added by hand', 'Reserva externa · añadida a mano', 'حجز خارجي · أُضيف يدويًا'],
  legend: ['Couleurs', 'Colours', 'Colores', 'الألوان'],
  no_hour: ['Sans heure', 'No time', 'Sin hora', 'بدون وقت'],
  pax_n: ['%d pers.', '%d pax', '%d pers.', '%d أشخاص'],
  lg_t: ['Changements', 'Changes', 'Cambios', 'تغييرات'],
  lg_addr: ['Adresse', 'Address', 'Dirección', 'العنوان'], lg_day: ['Jour', 'Day', 'Día', 'اليوم'], lg_time: ['Heure', 'Time', 'Hora', 'الوقت'], lg_pax: ['Personnes', 'People', 'Personas', 'الأشخاص'], lg_note: ['Note', 'Note', 'Nota', 'ملاحظة'],
  lg_add: ['Ajouter une note de changement', 'Add a change note', 'Añadir nota de cambio', 'إضافة ملاحظة تغيير'],
  lg_ph: ['Ex. : nouvelle adresse du client…', 'E.g. client\'s new address…', 'Ej.: nueva dirección del cliente…', 'مثال: عنوان العميل الجديد…'],
  lg_ok: ['Note ajoutée', 'Note added', 'Nota añadida', 'تمت الإضافة'],
  offline_l: ['Connexion impossible. Vérifiez le réseau.', 'No connection. Check the network.', 'Sin conexión. Revisa la red.', 'تعذر الاتصال. تحقق من الشبكة.'],
  details: ['Voir la fiche', 'Open the card', 'Ver la ficha', 'عرض البطاقة'],
  loading: ['Chargement…', 'Loading…', 'Cargando…', 'جارٍ التحميل…'],
  tk_rev: ['Services à valider', 'Services to approve', 'Servicios por validar', 'خدمات للموافقة'], tk_open: ['Dossier du service', 'Service record', 'Expediente del servicio', 'ملف الخدمة'],
  col_np: ['le client n’a pas payé', 'the client did not pay', 'el cliente no pagó', 'لم يدفع الزبون'], col_wait: ['à valider', 'to validate', 'por validar', 'في انتظار التأكيد'], col_val: ['validé', 'validated', 'validado', 'تم التأكيد'], col_run: ['en cours', 'in progress', 'en curso', 'جارٍ'],
  col_q: ['Le client a payé sur place ?', 'Did the client pay on site?', '¿El cliente ha pagado en mano?', 'هل دفع الزبون في عين المكان؟'], col_cash: ['Encaissé · Espèces', 'Collected · Cash', 'Cobrado · Efectivo', 'تم التحصيل · نقدًا'], col_card: ['Encaissé · Carte (TPE)', 'Collected · Card terminal', 'Cobrado · Datáfono', 'تم التحصيل · بطاقة'], col_transfer: ['Encaissé · Virement', 'Collected · Bank transfer', 'Cobrado · Transferencia', 'تم التحصيل · تحويل'],
  col_sure: ['Confirmer : %s encaissés ? La facture de solde part au client.', 'Confirm: %s collected? The balance invoice goes to the client.', 'Confirmar: ¿%s cobrados? La factura del saldo se envía al cliente.', 'تأكيد: تم تحصيل %s؟ تُرسل فاتورة الرصيد إلى الزبون.'], col_ok: ['Solde marqué comme encaissé', 'Balance marked as collected', 'Saldo marcado como cobrado', 'تم تسجيل تحصيل الرصيد'], col_no: ['Déjà encaissé, ou action non autorisée', 'Already collected, or not allowed', 'Ya cobrado, o acción no permitida', 'تم التحصيل مسبقًا أو غير مسموح'],
  p_total: ['Total', 'Total', 'Total', 'المجموع'], p_paid: ['Payé', 'Paid', 'Pagado', 'المدفوع'], p_rest: ['Reste à encaisser', 'Left to collect', 'Pendiente de cobro', 'المتبقي للتحصيل'],
  f_veh: ['Véhicule', 'Vehicle', 'Vehículo', 'السيارة'], f_seats: ['Sièges enfant', 'Child seats', 'Sillas infantiles', 'مقاعد أطفال'], f_hotel: ['Prise en charge', 'Pick-up', 'Recogida', 'نقطة الانطلاق'], f_slot: ['Horaire', 'Time slot', 'Horario', 'الموعد'], f_sign: ['Pancarte', 'Name sign', 'Cartel', 'لافتة'], f_nights: ['%d nuit(s)', '%d night(s)', '%d noche(s)', '%d ليلة'], f_ref: ['Réf.', 'Ref.', 'Ref.', 'المرجع'],
};
/* Clair par défaut (chauffeurs en plein soleil) ; sombre ou « comme le téléphone » au choix, par appareil. Les styles lisent html[data-th]. */
const TH = { get: () => { const v = localStorage.getItem('sv_th'); return v === 'dark' || v === 'auto' ? v : 'light'; }, mq: matchMedia('(prefers-color-scheme: dark)'), put() { const v = TH.get(); document.documentElement.dataset.th = v === 'auto' ? (TH.mq.matches ? 'dark' : 'light') : v; } };
TH.put(); TH.mq.addEventListener('change', TH.put);
let LANG = localStorage.getItem('sv_lang') || (navigator.language || 'fr').slice(0, 2);
if (!LANGS.includes(LANG)) LANG = 'fr';
const T = (k, a) => { const r = (D[k] || [k])[LANGS.indexOf(LANG)] || (D[k] || [k])[0]; return a === undefined ? r : r.replace(/%[sd]/, a); };
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const $ = (s, r = document) => r.querySelector(s);
const root = $('#root');
const fresh = () => ({ iss: {}, ik: {}, dr: {}, data: null, day: null, sig: '', f: { city: 'all', drv: 'all', type: 'all', st: 'all' }, tab: 'day', msgs: [], ob: { same: true }, chat: [], contacts: [], cw: null, threads: [], th: null, fleet: [], card: null, pickId: null, nf: null, nk: 'note', add: false, addv: null, err: '', map: false, showDone: false, ver: null, chatId: null, pend: false, offline: false, focus: null, tab0: false, hday: null, feed: null, hf: { cat: 'all', who: 'all' }, up: null, upN: 14 });
const S = Object.assign(fresh(), { geo: undefined, push: 'default', installEv: null });
S.focus = new URLSearchParams(location.search).get('ev'); S.trip = new URLSearchParams(location.search).get('trip');

/* Chauffeur : le service étape par étape (app-trip.js). Direction : le dossier à valider (svtask.js). */
const isProxy = () => !!(S.data && S.data.role === 'admin' && S.data.add);   // dirección: puede rellenar el servicio en lugar del chófer asignado (el servidor lo comprueba)
const trip = SVTrip({ proxy: isProxy, api: (p, b) => api(p, b, true), lang: () => LANG, uid: () => S.data ? S.data.me.id : 0, svc: ev => (S.data && S.data.services.find(s => s.id === ev)) || null, geo: async () => lastPos || geoOnce(), toast: m => toast(m), maps: s => mapsUrl({ ...s, state: 'doing' }), changed: local => { if (!S.data) return; if (local) render(); else load(undefined, true); } });
let revS = null;
const tsk = s => S.data && S.data.role === 'driver' ? trip.stageOf(s) : s.task || null;
/* l'état affiché suit le dossier : un service envoyé est terminé pour le chauffeur, même hors ligne */
const stOf = s => { const t = tsk(s); return !t ? s.state : t.status === 'sent' || t.status === 'ok' ? 'done' : 'doing'; };

/* Aucune donnée d'une personne ne doit rester dans le navigateur quand une autre se connecte ou que la session se termine. */
function wipeCache() { pics.forEach(p => p.then(u => u && URL.revokeObjectURL(u))); pics.clear(); Object.assign(S, fresh()); if (cal) { cal.destroy(); cal = null; } if (cardS) cardS.hide(true); if (pickS) pickS.hide(true); if (revS) revS.close(); if (locS) locS.hide(true); trip.wipe(); stopFleet(); stopGeo(); try { Object.keys(localStorage).filter(k => k.startsWith('sv_day_')).forEach(k => localStorage.removeItem(k)); } catch (e) {} }
let cal = null, cardS = null, pickS = null, locS = null, srS = null;
/* Photos privées : demandées avec la session (aussi dans l'application installée, où une simple adresse d'image n'envoie pas la session), gardées en mémoire seulement. */
const pics = new Map();
/* En haut à droite : prénom et photo cerclée de la couleur de la personne ; l'initiale reste dessous si la photo manque ou ne charge pas. */
const poliSel = p => `<select class="poli" data-poli aria-label="Rôle de test">${Object.keys(p.opts).map(k => `<option value="${k}"${k === p.role ? ' selected' : ''}>${esc(p.opts[k])}</option>`).join('')}</select>`;
const meChip = m => { const n = m.first || ''; return `<button class="who" data-tab="acc" aria-label="${esc(T('n_acc'))}${n ? ' : ' + esc(n) : ''}">${n ? `<span>${esc(n)}</span>` : ''}<i style="--c:${esc(m.color || '#5C6B73')}">${esc((n || m.name || '?').slice(0, 1).toUpperCase())}${m.photo ? `<img src="${esc((window.SV_BASE || '') + m.photo)}" alt="" width="30" height="30">` : ''}</i></button>`; };
/* Application installée : le jeton de l'appareil est aussi gardé par l'application et joint à chaque demande. Si Android vide les cookies, la session reste ouverte.
   Sur le web il n'existe pas : le navigateur ne connaît que le cookie, illisible par la page. */
const tokGet = () => { try { return (window.SV_NATIVE && localStorage.getItem('sv_tok')) || ''; } catch (e) { return ''; } };
const tokSet = t => { try { if (t) localStorage.setItem('sv_tok', t); else localStorage.removeItem('sv_tok'); } catch (e) {} };
const hdr = h => { const t = tokGet(); if (t) h['X-SV-Token'] = t; return h; };
/* « Déjà entré sur cet appareil » : tant que le serveur n'a pas refusé la session, l'écran de connexion ne revient pas (réseau lent, serveur occupé…). */
const inGet = () => { try { return localStorage.getItem('sv_in') === '1'; } catch (e) { return false; } };
const inSet = v => { try { if (v) localStorage.setItem('sv_in', '1'); else localStorage.removeItem('sv_in'); } catch (e) {} };
const picUrl = id => { if (!pics.has(id)) pics.set(id, fetch((window.SV_BASE || '') + '/app/api/file?id=' + id, { headers: hdr({ 'X-SV-App': '1' }), credentials: window.SV_BASE ? 'include' : 'same-origin', cache: 'no-store' }).then(r => { if (!r.ok) throw new Error('img'); return r.blob(); }).then(b => URL.createObjectURL(b)).catch(() => { pics.delete(id); return ''; })); return pics.get(id); };
const picFill = n => { (n.querySelectorAll ? n.querySelectorAll('img[data-fid]:not([src])') : []).forEach(i => picUrl(+i.dataset.fid).then(u => { if (u) i.src = u; })); };
new MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => { if (n.nodeType === 1) { if (n.matches('img[data-fid]:not([src])')) picFill(n.parentNode); else picFill(n); } }))).observe(document.body, { childList: true, subtree: true });
const rawApi = (path, body) => fetch((window.SV_BASE || '') + '/app/api/' + path, { method: body ? 'POST' : 'GET', headers: hdr({ 'X-SV-App': '1', 'Content-Type': 'application/json' }), body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin', cache: 'no-store' });
/* Sans réseau : un envoi qui porte un `cid` est gardé dans l'appareil (app-outbox.js) et part dès que le réseau revient. La réponse est alors { queued: true }. */
let flushing = false;
async function flushOutbox() {
  const me = S.data && S.data.me; if (!window.SVOutbox || !me || flushing || S.offline) return;
  flushing = true;
  try { const n = await SVOutbox.flush(me.id, async it => (await rawApi(it.path, it.body)).status); if (n) load(); } catch (e) {}
  flushing = false;
}
/* own : l'appelant tient déjà sa propre file hors réseau (le service par étapes, app-trip.js) ; l'envoi n'est alors pas gardé une seconde fois ici. */
async function api(path, body, own) {
  let r;
  try { r = await rawApi(path, body); }
  catch (e) { const me = S.data && S.data.me; if (!own && body && body.cid && window.SVOutbox && me) { await SVOutbox.put({ cid: String(body.cid), uid: me.id, path, body, t: Date.now() }); return { queued: true }; } throw e; }
  if (r.status === 401 && path !== 'login') { tokSet(''); inSet(false); wipeCache(); renderLogin(); throw new Error('auth'); }   // seul un refus du serveur ramène à l'écran de connexion
  const j = await r.json().catch(() => ({}));
  if (!r.ok) { const e = new Error(j.error || 'err'); e.msg = j.error; e.http = r.status; throw e; }
  return j;
}
let toastT = 0;
function toast(m) {
  let t = $('#toast'); if (!t) { t = document.createElement('div'); t.id = 'toast'; t.className = 'toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); void t.offsetWidth; }
  t.textContent = m; t.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(() => t.classList.remove('on'), 2800);
}
/* Chaque zone n'est réécrite que si son contenu change : pas de clignotement, le texte saisi et le défilement restent en place. */
const put = (el, html) => { if (!el || el._h === html) return false; const top = el.scrollTop; el.innerHTML = html; el._h = html; el.scrollTop = top; return true; };
const calm = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
const enter = (el, x) => { if (el && el.animate && !calm()) el.animate([{ opacity: 0, transform: x ? `translateX(${x * (LANG === 'ar' ? -1 : 1) * 18}px)` : 'translateY(8px)' }, { opacity: 1, transform: 'none' }], { duration: 240, easing: 'cubic-bezier(.22,.8,.24,1)' }); };
const setDir = () => { document.documentElement.lang = LANG; document.documentElement.dir = LANG === 'ar' ? 'rtl' : 'ltr'; };
const pad = n => String(n).padStart(2, '0');
const addDays = (d, n) => { const x = new Date(d + 'T12:00:00Z'); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
const fmtDay = d => new Date(d + 'T12:00:00Z').toLocaleDateString({ ar: 'ar-MA-u-nu-latn', en: 'en-GB' }[LANG] || LANG, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
const dur = m => { m = Math.abs(m); return m >= 60 ? Math.floor(m / 60) + ' h ' + (m % 60 ? pad(m % 60) : '').trim() : m + ' min'; };
const tel = p => String(p || '').replace(/[^\d+]/g, '');
const waNum = p => tel(p).replace(/^\+/, '').replace(/^00/, '');

/* Onglet Admin : dans l'application installée il s'affiche à l'intérieur, comme sur le web, dès que le paquet tourne sous une adresse du même domaine
   que l'administration (native/capacitor.config.json). Les anciens paquets (« localhost ») gardent le bouton qui ouvre le navigateur. */
const admInside = !window.SV_NATIVE || /\.saborvoyage\.com$/.test(location.hostname);
/* ---------- Connexion ---------- */
const standalone = () => !!window.SV_NATIVE || matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const verTxt = () => { const a = window.SVUp && SVUp.at(); return S.appv + (a ? ' · ' + a.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Casablanca' }).replace(',', '') : ''); };   // date des écrans reçus depuis l'installation
const verLine = () => S.appv ? `<p class="lver">${esc(T('ver'))} <bdi>${esc(verTxt())}</bdi></p>` : '';
function renderLogin(err, user) {
  setDir();
  root.innerHTML = `<main class="login"><form id="lf"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="150" height="78"><h1>${esc(T('login_t'))}</h1>
    <label>${esc(T('user'))}<input name="u" autocomplete="username" autocapitalize="none" required value="${esc(user || '')}"></label>
    <label>${esc(T('pass'))}<input name="p" type="password" autocomplete="current-password" required></label>
    ${window.SV_NATIVE ? '' : `<label class="ck"><input type="checkbox" name="k" checked> ${esc(T('keep'))}</label>`}
    ${err ? `<p class="er">${esc(err)}</p>` : ''}<button class="bt">${esc(T('enter'))}</button>
    <div class="lgs">${LANGS.map(l => `<button type="button" data-lang="${l}" class="${l === LANG ? 'on' : ''}">${l.toUpperCase()}</button>`).join('')}</div>
    ${standalone() ? '' : `<div class="inst"><p>${esc(T('inst_then'))}</p>${S.installEv ? `<button type="button" class="bt big go" data-install>${esc(T('install'))}</button>` : `<small>${esc(T('inst_hint'))}</small>`}</div>`}</form>${verLine()}</main>`;
  $('#lf').addEventListener('submit', async e => {
    e.preventDefault(); const f = e.target;
    try { const r = await api('login', { username: f.u.value, password: f.p.value, keep: f.k ? f.k.checked : true, native: !!window.SV_NATIVE }); tokSet(window.SV_NATIVE ? r.tok : ''); wipeCache(); boot(); }
    catch (x) { renderLogin(x.msg ? (D['e_' + x.msg] ? T('e_' + x.msg) : T('bad')) : T('offline_l'), f.u.value); }
  });
}

/* ---------- Données ---------- */
let loadN = 0;
async function load(day, quiet) {
  day = day || S.day || undefined; const n = ++loadN;
  try {
    const d = await api('day' + (day ? '?d=' + day : ''));
    if (n !== loadN) return;   // une demande plus récente est partie : on garde la dernière
    const sig = JSON.stringify(d, (k, v) => k === 'now' ? undefined : v);
    if (!S.offline && S.data && S.sig === sig && d.day === S.day && quiet) { S.data.now = d.now; if (d.review && S.revs === null) aux(); return; }
    S.sig = sig; S.data = d; S.day = d.day; S.offline = false; inSet(true);
    try { localStorage.setItem('sv_day_' + d.day, JSON.stringify(d)); } catch (e) {}
  } catch (e) {
    if (e.message === 'auth' || e.msg) return;   // une réponse du serveur n'est jamais remplacée par la copie locale
    const c = localStorage.getItem('sv_day_' + (day || new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Casablanca' })));   // réouverture sans réseau : le jour même
    if (c) { S.data = JSON.parse(c); S.offline = true; S.day = S.data.day; } else return;
  }
  const dir = S.dir || 0; S.dir = 0; render(dir); trackSync(); aux();
  if (S.tab === 'home' && S.feed) loadFeed(true); if (S.data.role === 'admin' && S.up && S.tab === 'day') loadUp(true); if (S.data.role === 'driver' || isProxy()) trip.refresh();
}
async function loadMsgs() { try { S.msgs = (await api('inbox')).msgs; } catch (e) {} }
async function act(path, body, ok) {
  try { await api(path, Object.assign({ d: S.day }, body)); if (ok) toast(ok); await load(); if (cal) cal.refresh(); }
  catch (e) { if (e.message !== 'auth') { toast(e.msg || T('err')); await load(); } }
}

/* ---------- Position : seulement application ouverte ---------- */
let watchId = null, lastPos = null, pingTimer = null;
/* Application native : rien ne demande la position avant l'accord donné dans l'application. */
const locKey = () => 'sv_loc_ok:' + (S.data ? S.data.me.id : 0);
const locOk = () => !window.SV_NATIVE || localStorage.getItem(locKey()) === '1';
function locAsk() { if (locS && !locS.on) locS.show(`<div class="locd"><h2>${esc(T('loc_t'))}</h2><p>${esc(T('loc_d'))}</p><button class="bt go" data-locyes>${esc(T('loc_yes'))}</button><button class="bt ghost" data-locno>${esc(T('loc_no'))}</button></div>`, T('loc_t')); }
const geoOnce = () => new Promise(res => { if (!locOk() || !navigator.geolocation) return res(null); navigator.geolocation.getCurrentPosition(p => res({ lat: p.coords.latitude, lng: p.coords.longitude }), () => res(null), { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 }); });
async function geoState() {
  try { if (navigator.permissions) { const r = await navigator.permissions.query({ name: 'geolocation' }); S.geo = r.state; r.onchange = () => { S.geo = r.state; if (S.data) render(); }; return; } } catch (e) {}
  S.geo = S.geo || 'prompt';
}
async function askGeo() { if (!locOk()) return locAsk(); const p = await geoOnce(); S.geo = p ? 'granted' : (await geoState(), S.geo); if (p) lastPos = p; render(); trackSync(); }
const pingable = s => s.state === 'doing' || (s.state === 'todo' && s.mins !== null && s.mins <= 90 && s.mins > -240);
/* Application native : pendant un service (en cours ou imminent), la position continue d'arriver écran éteint,
   avec un avis permanent d'Android. Elle s'arrête dès qu'il n'y a plus de service. */
/* Version réellement installée : lue dans le paquet Android, jamais écrite à la main. Sur le web il n'y en a pas. */
(async () => { try { const A = window.SV_NATIVE && window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.App; if (A) { S.appv = (await A.getInfo()).version; const lm = $('main.login'); if (lm && !lm.querySelector('.lver')) lm.insertAdjacentHTML('beforeend', verLine()); if (S.data && S.tab === 'acc') render(); } } catch (e) {} })();
const BG = () => (window.SV_NATIVE && window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.BackgroundGeolocation) || null;
let bgId = null, bgLast = 0;
async function bgSync(on) {
  const P = BG(); if (!P) return;
  if (on && bgId === null) {
    bgId = '';
    try {
      bgId = await P.addWatcher({ backgroundTitle: T('bg_t'), backgroundMessage: T('bg_m'), requestPermissions: true, stale: false, distanceFilter: 20 }, (loc, err) => {
        if (err || !loc) return;
        lastPos = { lat: loc.latitude, lng: loc.longitude, acc: Math.round(loc.accuracy || 0) };
        if (Date.now() - bgLast > 25000) { bgLast = Date.now(); geoTick(); }
      }) || null;
    } catch (e) { bgId = null; }
  }
  if (!on && bgId) { const id = bgId; bgId = null; try { await P.removeWatcher({ id }); } catch (e) {} }
}
async function geoTick() {
  sendLoc();   // la direction voit la position tant que l'application est ouverte (ou, en natif, pendant un service)
  const cur = (S.data?.day === S.data?.today ? S.data?.services || [] : []).filter(pingable); if (!cur.length || !lastPos) return;
  for (const s of cur) { try { const r = await api('ping', { ev: s.id, lat: lastPos.lat, lng: lastPos.lng }); if (r.done) { toast(T('done')); load(); } } catch (e) {} }
}
function trackSync() {
  const d = S.data; if (!d || d.role !== 'driver' || !locOk()) return;
  bgSync(d.day === d.today && d.services.some(pingable));
  const need = S.geo === 'granted' || (d.day === d.today && d.services.some(pingable));
  if (need && watchId === null && navigator.geolocation) {
    let first = true;
    watchId = navigator.geolocation.watchPosition(p => { lastPos = { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy || 0) }; if (first) { first = false; sendLoc(); } }, () => {}, { enableHighAccuracy: true, maximumAge: 15000 });
    pingTimer = setInterval(() => { if (!bgId) geoTick(); }, 30000);
  }
  if (!need && watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; clearInterval(pingTimer); }
}
function stopGeo() { bgSync(false); if (watchId !== null && navigator.geolocation) navigator.geolocation.clearWatch(watchId); watchId = null; lastPos = null; clearInterval(pingTimer); }
async function sendLoc() { if ((document.hidden && !bgId) || !lastPos) return; try { await api('loc', { lat: lastPos.lat, lng: lastPos.lng, acc: lastPos.acc || 0 }); } catch (e) {} }

/* ---------- Carte en direct (direction) ---------- */
let fleetMap = null, fleetTimer = null, fleetMk = {}, fleetFit = false;
function loadMapLib() {
  if (window.maplibregl) return Promise.resolve();
  return new Promise((ok, ko) => { const l = document.createElement('link'); l.rel = 'stylesheet'; l.href = '/assets/maplibre/maplibre-gl.css'; document.head.appendChild(l); const sc = document.createElement('script'); sc.src = '/assets/maplibre/maplibre-gl.js'; sc.onload = ok; sc.onerror = ko; document.head.appendChild(sc); });
}
function stopFleet() { clearInterval(fleetTimer); fleetTimer = null; if (fleetMap) { try { fleetMap.remove(); } catch (e) {} } fleetMap = null; fleetMk = {}; fleetFit = false; S.mapOn = false; }
const ago = sec => sec < 60 ? T('f_now') : sec < 3600 ? Math.round(sec / 60) + ' min' : sec < 86400 ? Math.round(sec / 3600) + ' h' : Math.round(sec / 86400) + ' j';
const kmTxt = m => m < 150 ? T('f_onsite') : m < 1000 ? Math.round(m / 10) * 10 + ' m' : (m / 1000).toFixed(m < 10000 ? 1 : 0) + ' km';
function fleetRows(F) {
  return F.map(x => {
    const st = x.lat === null ? `<span class="flx off">${esc(T('f_noloc'))}</span>` : x.live ? `<span class="flx on">● ${esc(T('f_live'))}</span>` : `<span class="flx off">${esc(T('f_seen'))} ${esc(ago(x.age))}</span>`;
    const sv = x.svc ? `<div class="fls">${x.svc.state === 'doing' ? '▶' : '○'} ${esc([x.svc.time, (x.svc.state === 'doing' ? x.svc.to : x.svc.from) || x.svc.label].filter(Boolean).join(' · '))}${x.svc.dist !== null && x.live ? ` · <b>${esc(kmTxt(x.svc.dist))}</b>` : ''}</div>` : `<div class="fls">${esc(T('f_free'))}</div>`;
    const gm = x.lat !== null ? `<a class="ib" href="https://www.google.com/maps/search/?api=1&query=${x.lat},${x.lng}" target="_blank" rel="noopener" aria-label="Maps">${I('nav')}</a>` : '';
    return `<div class="flr" data-fly="${x.id}"><span class="av" style="background:${esc(x.color)}">${esc(x.name[0])}</span><span class="m"><b>${esc(x.name)}</b> ${st}${sv}</span>${gm}${x.phone ? iconLink('phone', T('call_client'), 'tel:' + tel(x.phone)) : ''}<button class="ib" data-thread="${x.id}" aria-label="${esc(T('n_msg'))}">${I('mail')}</button></div>`;
  }).join('');
}
async function refreshFleet() {
  let r; try { r = await api('fleet'); } catch (e) { return; }
  S.fleet = r.drivers; const list = $('#fleetlist'); if (list) list.innerHTML = fleetRows(S.fleet) || `<p class="no">${esc(T('none'))}</p>`;
  if (!fleetMap) return;
  const gl = window.maplibregl, seen = new Set(), pts = [];
  S.fleet.forEach(x => {
    if (x.lat === null) return; seen.add(x.id); pts.push([x.lng, x.lat]);
    let m = fleetMk[x.id];
    if (!m) { const el = document.createElement('div'); el.className = 'fmk'; el.textContent = x.name[0]; m = fleetMk[x.id] = new gl.Marker({ element: el }).setLngLat([x.lng, x.lat]).addTo(fleetMap); }
    const el = m.getElement(); el.style.background = x.color; el.classList.toggle('stale', !x.live); el.title = x.name; m.setLngLat([x.lng, x.lat]);
  });
  Object.keys(fleetMk).forEach(id => { if (!seen.has(+id)) { fleetMk[id].remove(); delete fleetMk[id]; } });
  if (!fleetFit && pts.length) { fleetFit = true; if (pts.length === 1) fleetMap.jumpTo({ center: pts[0], zoom: 13 }); else { const b = new gl.LngLatBounds(pts[0], pts[0]); pts.forEach(p => b.extend(p)); fleetMap.fitBounds(b, { padding: 60, maxZoom: 13, duration: 0 }); } }
}
async function initFleet() {
  if (S.mapOn) return; S.mapOn = true; const fl = $('#fleetlist'); if (fl && (S.fleet || []).length) fl.innerHTML = fleetRows(S.fleet);
  try { await loadMapLib(); } catch (e) { const el = $('#fleetmap'); if (el) el.textContent = T('err'); return; }
  const el = $('#fleetmap'); if (!el || !S.mapOn) return;
  fleetMap = new maplibregl.Map({ container: el, style: 'https://tiles.openfreemap.org/styles/positron', center: [-8, 31.63], zoom: 8, attributionControl: { compact: true } });
  fleetMap.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');
  await refreshFleet(); clearInterval(fleetTimer); fleetTimer = setInterval(() => { if (!document.hidden) refreshFleet(); }, 5000);
}
function fleetView() {
  return `<button class="lk back" data-mapback>‹ ${esc(T('n_team'))}</button><div id="fleetmap" class="fmap"></div><div id="fleetlist" class="flist"></div>`;
}

/* ---------- Notifications ---------- */
const u8 = b => { const p = '='.repeat((4 - b.length % 4) % 4); const r = atob((b + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map(c => c.charCodeAt(0))); };
async function subscribePush(ask) {
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) { if (ask) toast(T('unsupported')); return false; }
  if (Notification.permission === 'denied') { S.push = 'denied'; if (ask) toast(T('notif_off')); render(); return false; }
  if (Notification.permission !== 'granted') { if (!ask) return false; const p = await Notification.requestPermission(); if (p !== 'granted') { S.push = p; render(); return false; } }
  try {
    const reg = await navigator.serviceWorker.ready;
    let sub = await reg.pushManager.getSubscription();
    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8((await api('vapid')).key) });
    await api('push', { endpoint: sub.endpoint });
    S.push = 'granted'; if (ask) toast(T('notif_ok')); render(); return true;
  } catch (e) { if (ask) toast(T('err')); return false; }
}

/* ---------- Icônes (le glyphe WhatsApp est celui du site) ---------- */
const IC = {
  home: '<path d="M3 11.5 12 4l9 7.5M5.5 10v10h13V10M10 20v-5.5h4V20"/>',
  prev: '<path d="m15 5-7 7 7 7"/>', next: '<path d="m9 5 7 7-7 7"/>',
  day: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>', cal: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
  bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 21a2 2 0 0 0 4 0"/>', team: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c2.3.6 3.5 2.6 3.5 5.5"/>',
  pulse: '<path d="M3 17l5-6 4 3 5-8 4 5M3 21h18"/>',
  gear: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
  mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>', user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/>',
  phone: '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>', map: '<path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
  nav: '<path d="m3 11 18-8-8 18-2-8z"/>', warn: '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17.5v.01"/>', msg: '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-5.4A8 8 0 1 1 21 12z"/>',
  wallet: '<rect x="3" y="6" width="18" height="14" rx="2.5"/><path d="M3 10h18M16 15h2"/>', play: '<path d="M7 4v16l13-8z"/>', check: '<path d="m4 12 5 5L20 6"/>', chev: '<path d="m9 6 6 6-6 6"/>', send: '<path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/>', users: '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5M16 5a3.2 3.2 0 0 1 0 6M18 14.8c1.8.6 3 2.4 3 5.2"/>',
  plane: '<path d="M10.5 13.5 3 11l1-2 8 .5 4-5 2 .5-2 5.5 5 2-.5 2-6-.5-3 4.5-2-.5z"/>', car: '<path d="M4 17v-4.5l1.8-4.6A2 2 0 0 1 7.7 6.6h8.6a2 2 0 0 1 1.9 1.3l1.8 4.6V17M4 12.5h16M2.8 17h18.4M6.5 17v2M17.5 17v2M7.5 14.8h.01M16.5 14.8h.01"/>', compass: '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/>', key: '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3"/>', pin: '<circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/>'
};
const WA = 'M16.04 3C9.4 3 4 8.4 4 15.03c0 2.12.55 4.19 1.6 6.01L4 28l7.1-1.86a12 12 0 0 0 4.94 1.06C22.68 27.2 28 21.8 28 15.17 28 8.4 22.68 3 16.04 3zm0 21.9a9.9 9.9 0 0 1-5.04-1.38l-.36-.21-4.21 1.1 1.12-4.1-.24-.38a9.8 9.8 0 0 1-1.5-5.2c0-5.4 4.4-9.8 9.83-9.8 5.4 0 9.8 4.4 9.8 9.8s-4.4 9.8-9.8 9.8zm5.4-7.35c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.78-1.47-1.75-1.64-2.05-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.6-.92-2.2-.24-.58-.48-.5-.67-.5h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.47 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.48.7.3 1.26.48 1.7.62.72.23 1.37.2 1.88.12.57-.08 1.75-.72 2-1.4.25-.7.25-1.3.17-1.42-.07-.12-.27-.2-.57-.35z';
const I = n => n === 'wa' ? `<svg class="ico" viewBox="0 0 32 32" aria-hidden="true" style="fill:currentColor;stroke:none"><path d="${WA}"/></svg>` : `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${IC[n]}</svg>`;

/* ---------- Affichage ---------- */
const stClass = s => s.state === 'todo' && s.late ? 'late' : s.state;
const stLabel = s => s.state === 'done' ? T('done') : s.state === 'doing' ? T('doing') : (s.late ? T('late') : T('todo'));
const stColor = s => ({ late: 'var(--late)', todo: 'var(--clay)', doing: 'var(--doing)', done: 'var(--done)' })[stClass(s)];
const kindOf = s => s.type === 'trf' || s.type === 'chauf' ? 'trf' : s.type;
const tyIcon = s => s.type === 'exc' ? 'compass' : s.type === 'acc' ? 'key' : 'car';
const short = x => String(x || '').replace(/^Aéroport (de )?(Marrakech[- ]Menara|RAK)$/i, 'Aéroport');
function routeTxt(s) { if (s.type === 'trf') return esc(short(s.from)) + ' <i>→</i> ' + esc(short(s.to)); if (s.type === 'chauf') return esc(s.from); return esc(s.label || s.from || ''); }
function routeSub(s) { return s.type === 'exc' ? (s.hotel ? esc(s.hotel) : '') : s.type === 'chauf' ? esc(s.to || '') : ''; }
/* Couleur par type de service : transferts (ville bleu, départ vert, arrivée rouge), chauffeur privé, excursion, check-in / check-out ; cadre jaune = réservation externe */
const kcOf = s => s.kc || (s.type === 'chauf' ? 'chauf' : s.type === 'exc' ? 'exc' : s.type === 'acc' ? 'ci' : 'ville');
const kcol = s => ((S.data && S.data.kinds) || {})[kcOf(s)] || '#555';
const kLabel = s => T('k_' + kcOf(s));
const kBadge = s => `<span class="kb ${s.ext ? 'ext' : ''}" style="--k:${esc(kcol(s))}">${esc(kLabel(s))}</span>`;
const logTxt = l => (l.old ? esc(l.old) + ' → ' : '') + `<b>${esc(l.new)}</b>`;
/* La fiche d'une réservation est celle du calendrier commun (svcal.js) : mêmes données, mêmes couleurs partout. */
const toEv = (s, d) => Object.assign({}, s, { date: s.day, whoc: (d.colors || {})[s.who] || '#555' });
const chipOf = s => s.late ? `<i class="cp late">${esc(T('late'))}</i>` : s.nodrv ? `<i class="cp late">${esc(T('unassigned_s'))}</i>` : s.state === 'doing' ? `<i class="cp doing">${esc(T('doing'))}</i>` : s.at_pickup && s.state === 'todo' ? `<i class="cp done">${esc(T('at_pickup'))}</i>` : '';
const lineCard = (s, d) => SVCal.item(toEv(s, d), { lang: LANG, chip: chipOf, who: d.role === 'driver' ? false : undefined }, false);
function noteForm(s) {
  const dr = S.dr['n' + s.id] || '';
  return S.nf === s.id
    ? `<form class="nf" data-nf="${esc(s.id)}"><b>${esc(T('lg_add'))}</b><div class="qs">${['addr', 'day', 'time', 'pax', 'note'].map(k => `<button type="button" data-nk="${k}" aria-pressed="${S.nk === k}" class="${S.nk === k ? 'on' : ''}">${esc(T('lg_' + k))}</button>`).join('')}</div><div class="row"><input name="t" maxlength="300" data-dr="n${esc(s.id)}" value="${esc(dr)}" placeholder="${esc(T('lg_ph'))}"><button class="bt s">${esc(T('save'))}</button></div><button type="button" class="lk" data-nf-close>${esc(T('cancel'))}</button></form>`
    : `<button class="bt s ghost full" data-nf-open="${esc(s.id)}">${esc(T('lg_add'))}</button>`;
}
function cardHtml() {
  const d = S.data, c = S.card; if (!d || !c) return '';
  const s = d.day === c.day ? d.services.find(v => v.id === c.id) : null, e = s ? toEv(s, d) : c.ev; if (!e) return '';
  let a = '';
  if (s && d.role === 'admin') a = pickBtn(s, d) + cardMenu(s, d);
  else if (s && d.role === 'driver') a = primaryBtn(s, d) + driverActions(s);
  else if (!s && d.role !== 'viewer') a = (d.role === 'admin' && c.ev ? pickBtn(c.ev, d) : '') + `<p class="mt">${esc(T('loading'))}</p>`;
  return SVCal.card(e, { lang: LANG, who: d.role === 'driver' || /data-pick=/.test(a) ? false : undefined, top: d.role === 'admin', actions: a });
}
async function openCard(id, day, from, ev) {
  S.card = { id, day, ev: ev || null }; S.nf = null; S.cp = ''; const h = cardHtml(); if (!h) { S.card = null; return; }
  cardS.show(h, '', from); if (S.data.day !== day) await load(day);
}
/* Direction : la liste part toujours d'aujourd'hui ; une fiche d'un autre jour charge ce jour-là, on revient à aujourd'hui en la fermant. */
function backToday() { const d = S.data; if (d && d.role === 'admin' && d.day !== d.today && !S.card) load(d.today, true); }
function closeCard() { const was = !!S.card; S.card = null; S.nf = null; if (cal) cal.close(); if (cardS && cardS.on) cardS.hide(true); if (was) backToday(); }
function mini(s, admin, d) {
  const px = s.pax ? `<span>${I('users')} ${s.pax}</span>` : '', fl = s.flight ? `<span>${I('plane')} ${esc(s.flight)}</span>` : '';
  const who = admin && s.who ? `<span style="color:${esc(d.colors[s.who] || '#555')}"><i class="dot" style="background:${esc(d.colors[s.who] || '#555')}"></i>${esc(s.who)}</span>` : '';
  const here = s.at_pickup && s.state === 'todo' ? `<span class="here">${I('pin')} ${esc(T('at_pickup'))}</span>` : '';
  return `<div class="mn">${px}${fl}${who}${here}</div>`;
}
function when(s) {
  if (s.state !== 'todo' || s.mins === null || s.type === 'acc') return '';
  return s.mins < 0 ? `<div class="wn neg">${esc(T('delay', dur(s.mins)))}</div>` : (s.mins <= 180 ? `<div class="wn">${esc(T('in_', dur(s.mins)))}</div>` : '');
}
/* Google Maps : destination déjà remplie, navigation directe depuis la position du téléphone. */
function mapsUrl(s) {
  const goDest = s.state === 'doing';
  let q = '';
  if (goDest && s.tlat != null) q = s.tlat + ',' + s.tlng;
  else if (!goDest && s.flat != null) q = s.flat + ',' + s.flng;
  else q = goDest ? (s.to && s.type !== 'chauf' ? s.to : (s.hotel || s.label || '')) : (s.hotel || s.from || s.label || '');
  if (!q) return s.map || '';
  return 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(q) + '&travelmode=driving&dir_action=navigate';
}
const goLabel = s => s.state === 'doing' ? T('go_dest') : T('go_pickup');
const iconBtn = (ic, label, attrs) => `<button class="ib" aria-label="${esc(label)}" ${attrs}>${I(ic)}</button>`;
const capLink = (ic, cap, label, href, ext) => `<a class="ib cap" aria-label="${esc(label)}" href="${esc(href)}" ${ext ? 'target="_blank" rel="noopener"' : ''}>${I(ic)}<span>${esc(cap)}</span></a>`;
const iconLink = (ic, label, href, ext) => `<a class="ib" aria-label="${esc(label)}" href="${esc(href)}" ${ext ? 'target="_blank" rel="noopener"' : ''}>${I(ic)}</a>`;
function issueForm(s) {
  if (!S.iss[s.id]) return '';
  return `<form class="issue" data-if="${esc(s.id)}"><div class="qs">${['noshow', 'clientlate', 'breakdown', 'other'].map(k => `<button type="button" data-ik="${k}" data-ev="${esc(s.id)}" class="${S.ik[s.id] === k ? 'on' : ''}">${esc(T('ik_' + k))}</button>`).join('')}</div>
    <div class="row"><input name="t" maxlength="300" data-dr="i${esc(s.id)}" value="${esc(S.dr['i' + s.id] || '')}" placeholder="${esc(T('write'))}"><button class="bt s">${esc(T('send'))}</button></div></form>`;
}
function driverActions(s, hero) {
  let h = '<div class="act">';
  if (s.state !== 'done') {
    const u = mapsUrl(s);
    if (u) h += `<a class="bt gm ${hero ? '' : 'ghost'}" href="${esc(u)}" target="_blank" rel="noopener">${I('nav')} ${esc(goLabel(s))}</a>`;
    if (s.phone) h += iconLink('phone', T('call_client'), 'tel:' + tel(s.phone)) + iconLink('wa', T('wa'), 'https://wa.me/' + waNum(s.phone), 1);
    h += iconBtn('warn', T('issue'), `data-iss="${esc(s.id)}"`);
  }
  return h + '</div>' + issueForm(s);
}
/* Commencer se glisse ; ensuite un seul bouton ramène à l'étape en cours. */
function primaryBtn(s, d) {
  const t = tsk(s), go = (k, cls) => `<button class="bt big ${cls}" data-trip="${esc(s.id)}">${esc(k)} · ${esc(s.time || '')}</button>`;
  if (!t) return d.day >= d.today && s.state !== 'done' ? trip.slider(s.id, trip.T('slide_go')) : '';
  return t.status === 'back' ? go(trip.T('back_t'), 'ok') : t.status === 'run' ? go(trip.T('resume'), 'go') : `<button class="bt ghost full" data-trip="${esc(s.id)}">${esc(T('tk_open'))}</button>`;
}
function heroCard(s, label, d) {
  return `<section class="hero st-${stClass(s)} ${s.ext ? 'ext' : ''}" style="--k:${esc(kcol(s))}"><div class="hl"><span>${esc(label)}${s.late ? ' · ' + esc(T('late')) : ''}</span>${kBadge(s)}</div>
    <div class="big">${esc(s.time || '—')}</div><div class="rt">${routeTxt(s)}${routeSub(s) ? `<small>${routeSub(s)}</small>` : ''}</div>
    ${mini(s, false, d)}${s.client ? `<div class="cl">${esc(s.client)}</div>` : ''}${when(s)}${s.note ? `<div class="nt">${esc(s.note)}</div>` : ''}${(s.log || []).length ? `<div class="nt">${(s.log || []).slice(-2).map(l => esc(T('lg_' + l.f)) + ' : ' + logTxt(l)).join('<br>')}</div>` : ''}${s.rest ? `<div class="cash"><span>${esc(T('p_rest'))}</span><b>${esc(s.rest)}</b></div>` : ''}${driverActions(s, 1)}<button class="lk more" data-card="${esc(s.id)}">${esc(T('details'))}</button></section>`;
}
const groupRows = (list, d) => `<div class="svc lst">${list.map(s => lineCard(s, d)).join('')}</div>`;
function noticeStrip() {
  const n = (S.msgs || []).filter(m => !m.read && m.kind !== 'msg' && m.kind !== 'reply' && m.kind !== 'day').filter((m, i, l) => !m.ev || l.findIndex(x => x.ev === m.ev) === i).slice(0, 2);
  if (!n.length) return '';
  return `<div class="notes">${n.map(m => `<div class="nc" ${m.ev ? `data-go="${esc(m.ev)}"` : ''}>${I('bell')}<span><b>${esc(m.title)}</b>${m.body ? `<small>${esc(m.body)}</small>` : ''}</span></div>`).join('')}<button class="lk" data-readall>${esc(T('mark_read'))}</button></div>`;
}
/* Un partenaire vient de répondre : l'avis reste en haut des réservations jusqu'à « lu », et s'annonce une fois à l'arrivée. */
function ptnStrip() {
  const n = (S.msgs || []).filter(m => !m.read && m.kind === 'ptn').slice(0, 3); if (!n.length) return '';
  return `<div class="notes ptn">${n.map(m => `<div class="nc" ${m.ev ? `data-go="${esc(m.ev)}"` : ''}>${I('bell')}<span><b>${esc(m.title)}</b>${m.body ? `<small>${esc(m.body)}</small>` : ''}</span></div>`).join('')}<button class="lk" data-readall>${esc(T('mark_read'))}</button></div>`;
}
function ptnSay() {
  const l = (S.msgs || []).filter(m => m.kind === 'ptn'); if (!l.length) return; const top = Math.max(...l.map(m => m.id)); let seen = 0; try { seen = +localStorage.getItem('sv_ptn_m') || 0; } catch (e) {}
  if (top > seen) { try { localStorage.setItem('sv_ptn_m', String(top)); } catch (e) {} const m = l.find(x => x.id === top); if ((seen || Date.now() - Date.parse(String(m.at).replace(' ', 'T') + 'Z') < 60000) && m && !m.read) toast(m.title + ' · ' + String(m.body).split(' · ')[0]); }
}
function geoStrip() {
  if (S.geo === 'granted' && locOk()) return '';
  if (S.geo === 'denied') return `<p class="bn off">${esc(T('geo_blocked'))}</p>`;
  return `<div class="bn"><div><b>${esc(T('geo_ask'))}</b><small>${esc(T('geo_why'))}</small></div><button class="bt s go" data-geo>${I('pin')}</button></div>`;
}
function driverDay(d) {
  const all = d.services.slice().sort((a, b) => (a.time || '99').localeCompare(b.time || '99'));
  const doing = all.filter(s => stOf(s) === 'doing'), todo = all.filter(s => stOf(s) === 'todo'), done = all.filter(s => stOf(s) === 'done');
  let h = noticeStrip(), prim = null;
  const open = (d.open || []).filter(t => !d.services.some(s => s.id === t.ev));
  if (open.length) h += `<div class="sec">${esc(trip.T('opens'))}</div><div class="opn">${open.map(t => SVTask.item(t, LANG)).join('')}</div>`;
  if (doing.length === 1) { prim = doing[0]; h += heroCard(prim, T('doing'), d); }
  else if (doing.length > 1) {
    prim = doing[0];
    h += `<div class="sec2"><span>${esc(T('doing'))} · ${doing.length}</span><span>${esc(T('swipe'))}</span></div><div class="car">${doing.map(s => `<div class="vr big2" style="--c:var(--doing)"><button class="cdl" data-card="${esc(s.id)}"><span class="tm3">${esc(s.time)}</span>${kBadge(s)}<span class="rt">${routeTxt(s)}</span></button>${mini(s, false, d)}${driverActions(s)}${primaryBtn(s, d)}</div>`).join('')}</div>`;
  } else if (todo.length) { prim = todo[0]; h += heroCard(prim, T('next_s'), d); }
  h += geoStrip();
  /* Con un trayecto en curso, el siguiente se puede empezar igual: la hora no bloquea nunca. */
  const nxt = doing.length && todo.length ? todo[0] : null;
  if (nxt) h += `<div class="sec">${esc(T('next_s'))}</div><div class="svc lst">${lineCard(nxt, d)}</div>${primaryBtn(nxt, d)}`;
  const rest = todo.filter(s => s !== prim && s !== nxt);
  if (rest.length) h += `<div class="sec">${esc(T('upcoming'))}</div>` + groupRows(rest, d);
  if (done.length) { h += `<button class="sec tog" data-done>${esc(T('finished'))} · ${done.length} ${S.showDone ? '▾' : '▸'}</button>`; if (S.showDone) h += groupRows(done, d); }
  if (!all.length) h += `<p class="no">${esc(T('none'))}</p>`;
  S.pin = prim && doing.length <= 1 ? (btn => btn ? `<div class="pk" style="--k:${esc(kcol(prim))}">${btn}</div>` : '')(primaryBtn(prim, d)) : '';
  return h;
}
/* ---- Gestionnaires et coordination en lecture : leurs services du jour, sans acciones ---- */
function viewerDay(d) {
  const list = d.services.slice().sort((a, b) => (a.time || '99').localeCompare(b.time || '99'));
  let h = '';
  if (!list.length) return h + `<p class="no">${esc(T('none'))}</p>`;
  return h + groupRows(list, d);
}
/* ---- Direction ---- */
function filtered(d) {
  return d.services.filter(s => (S.f.city === 'all' || s.city === S.f.city) && (S.f.drv === 'all' || (S.f.drv === '-' ? !s.who : s.who === S.f.drv)) && (S.f.type === 'all' || kindOf(s) === S.f.type || s.type === S.f.type));
}
function filterBar(d, noType, list) {
  const cities = [...new Set((list || d.services).map(s => s.city).filter(Boolean))].sort();
  const sel = (k, opts) => `<select class="fs ${S.f[k] !== 'all' ? 'on' : ''}" data-f="${k}">${opts.map(([v, t]) => `<option value="${esc(v)}" ${v === S.f[k] ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select>`;
  return `<div class="fr">${sel('city', [['all', T('city')]].concat(cities.map(c => [c, c])))}${sel('drv', [['all', T('driver')], ['-', T('unassigned')]].concat(d.drivers.map(x => [x.name, x.name])))}${noType ? '' : sel('type', [['all', T('type_')], ['trf', T('trf')], ['exc', T('exc')], ['acc', T('acc')], ['chauf', T('chauf')]])}</div>`;
}
function pickHtml() {
  const d = S.data, s = S.pickId && d && d.edit ? d.services.find(v => v.id === S.pickId) : null; if (!s) return '';
  const fl = {}; (S.fleet || []).forEach(x => { fl[x.id] = x; });
  const busy = n => d.services.filter(v => v.who === n && v.id !== s.id && v.type !== 'acc' && v.state !== 'done').map(v => v.time).filter(Boolean).slice(0, 4);
  const lock = s.task && s.task.status !== 'run' ? T('pk_done') : s.end_how === 'third' && d.review === null ? T('pk_dir') : '';   // le serveur refuserait : le dire, ne pas laisser un bouton sans effet
  if (lock) return `<h3 class="ph3">${esc(T('drv_l'))}</h3><p class="mt pkw">${esc(lock)}</p>`;
  const gn = d.review !== null && s.type !== 'acc' && s.gain !== undefined ? `<label class="gn">${esc(T('gain_l'))}<input id="gain" inputmode="decimal" value="${s.gain != null ? esc(String(s.gain / 100).replace('.', ',')) : ''}" placeholder="${esc(T('gain_p'))}"></label>` : '';
  return `<h3 class="ph3">${esc(T('drv_l'))}</h3><p class="mt">${esc([s.time, SVCal.title(toEv(s, d))].filter(Boolean).join(' · '))}</p>${s.end_how === 'third' ? `<p class="mt pkw">${esc(T('pk_th'))}</p>` : ''}${gn}<div class="pos">` + d.drivers.map(x => { const f = fl[x.id] || {}, on = s.who === x.name, bs = busy(x.name);
    return `<button class="po ${on ? 'on' : ''}" data-assign="${esc(s.id)}" data-who="${esc(x.name)}" aria-pressed="${on}"><span class="av" style="background:${esc(d.colors[x.name] || '#555')}">${esc(x.name[0])}</span><span class="m"><b>${esc(x.name)}</b><small class="${f.live ? 'lv' : ''}">${esc([f.live ? T('f_live') : '', bs.join(', ')].filter(Boolean).join(' · ') || T('f_free'))}</small></span>${on ? I('check') : ''}</button>`; }).join('')
    + (d.drivers.length ? '' : `<p class="no">${esc(T('none'))}</p>`) + (s.who ? `<button class="po rm" data-assign="${esc(s.id)}" data-who="">${esc(T('remove'))}</button>` : '') + '</div>';
}
/* Solde encaissé sur place : dans la fiche d'un service, pour la direction. Deux appuis : choisir le mode, puis confirmer. */
function collectBox(s, d) {
  return s.rest && s.total !== undefined && s.ref && d.edit ? `<div class="colb">${(s.decl || []).map(x => `<p class="dc">${esc(x.who)} · ${esc(x.cat === 'unpaid' ? T('col_np') : x.amount + ' · ' + SVTask.T('pay_' + x.cat, LANG))} · <i>${esc(T(x.status === 'ok' ? 'col_val' : x.status === 'sent' ? 'col_wait' : 'col_run'))}</i></p>`).join('')}<p>${esc(T('col_q'))}</p>${['cash', 'card', 'transfer'].map((k, i) => `<button class="bt s ${i ? 'alt' : 'go'} full" data-col="${k}" data-ref="${esc(s.ref)}" data-amt="${esc(s.rest)}">${esc(T('col_' + k))}</button>`).join('')}</div>` : '';   // seulement pour qui voit les montants ; le serveur revérifie
}
/* Le chauffeur d'abord : c'est ce qu'on vient faire le plus souvent */
function pickBtn(s, d) {
  if (!d.edit || (s.type === 'acc' && s.state === 'done')) return '';
  const c = s.who ? (d.colors[s.who] || '#555') : '', v = s.who || T(s.end_how === 'third' ? 'th_v' : 'choose');
  /* Confiée à un tiers ou proposée à un partenaire : la ligne dit qui et où en est son lien ; le chauffeur maison devient le geste secondaire. */
  const tp = s.ptn && s.ptn.st !== 'no' ? s.ptn : null, own = d.admin_sso && s.ref && d.review !== null;
  if (tp) {   /* Déléguée, dès que le lien existe : à qui, où en est son lien, et le geste pour la reprendre en interne. */
    const line = `<button class="pick has tp" ${own ? `data-adm="${esc(s.ref)}" data-at="d"` : 'disabled'} style="--c:#2F6FB0"><span class="pd"></span><span class="pt"><small>${esc(T('tp_d'))} · ${esc(T('tp_' + tp.st))}</small><b>${esc(tp.who || T('tp_l'))}</b></span>${own ? `<i class="more" aria-hidden="true">···</i>` : ''}</button>`;
    if (own) return line + `<div class="tpa"><button type="button" class="bt" data-adm="${esc(s.ref)}" data-at="d">${esc(T(tp.who || tp.st !== 'th' ? 'tp_see' : 'tp_add'))}</button><button type="button" class="bt out" data-ptnout="${esc(s.ref)}">${esc(T('tp_out'))}</button></div>`;
    if (s.end_how === 'third' || tp.st === 'ok') return line + `<button type="button" class="lk tpb" data-pick="${esc(s.id)}">${esc(T('tp_back'))}</button>`;
    return line + `<button class="pick ${s.who ? 'has' : ''}" data-pick="${esc(s.id)}" style="--c:${esc(c || '#999')}"><span class="pd"></span><span class="pt"><small>${esc(T('drv_l'))}</small><b>${esc(v)}</b></span><i class="more" aria-hidden="true">${s.who ? '···' : '+'}</i></button>`;
  }
  /* Pas encore de partenaire : le propriétaire peut en assigner un d'ici, sous la ligne du chauffeur. */
  const addp = own && s.type !== 'acc' && s.state !== 'done' && s.state !== 'doing' ? `<button class="pick tp add" data-adm="${esc(s.ref)}" data-at="d" style="--c:#2F6FB0"><span class="pd"></span><span class="pt"><small>${esc(T('tp_p'))}</small><b>${esc(T('tp_add'))}</b></span><i class="more" aria-hidden="true">+</i></button>` : '';
  return `<button class="pick ${s.who ? 'has' : ''}" data-pick="${esc(s.id)}" style="--c:${esc(c || '#999')}"><span class="pd"></span><span class="pt"><small>${esc(T('drv_l'))}</small><b>${esc(v)}</b></span><i class="more" aria-hidden="true">${s.who ? '···' : '+'}</i></button>` + addp;
}
/* Fiche côté direction : le chauffeur, quatre gestes au plus, puis « Toute la réservation ». Un seul panneau ouvert à la fois. L'administration revérifie chaque droit. */
function cardMenu(s, d) {
  const own = d.admin_sso && s.ref && d.review !== null, n = waNum(s.phone || ''), box = { col: collectBox(s, d), ct: contactBox(s, d, n), more: adminActions(s, d) + (d.edit ? noteForm(s) : '') };
  const tile = (k, ic, l) => box[k] ? `<button type="button" class="qt ${S.cp === k ? 'on' : ''}" data-cp="${k}" aria-expanded="${S.cp === k}">${I(ic)}<span>${esc(T(l))}</span></button>` : '';
  const go = own && s.type !== 'acc' ? `<button type="button" class="qt" data-adm="${esc(s.ref)}" data-at="d">${I('send')}<span>${esc(T('q_del'))}</span></button>` : '';
  return `<div class="qts">${go}${tile('col', 'wallet', 'q_col')}${tile('ct', 'msg', 'q_ct')}${tile('more', 'gear', 'q_more')}</div>` + (box[S.cp] ? `<div class="qp">${box[S.cp]}</div>` : '')
    + (own ? `<button type="button" class="bt full" data-adm="${esc(s.ref)}">${esc(T('q_all'))}</button>` : '');
}
function contactBox(s, d, n) {
  const drvo = d.drivers.find(x => x.name === s.who); let h = '';
  if (n) h += `<h4>${esc(T('q_cli'))}</h4><div class="act">` + capLink('phone', T('call_s'), T('call_s') + ' ' + (s.client || ''), 'tel:' + tel(s.phone)) + capLink('wa', T('wa'), T('wa') + ' ' + (s.client || ''), 'https://wa.me/' + n, 1) + '</div>';
  if (drvo) h += `<h4>${esc(drvo.name)}</h4><div class="act">` + (drvo.phone ? capLink('phone', T('call_s'), T('call_drv'), 'tel:' + tel(drvo.phone)) + capLink('wa', T('wa'), T('wa') + ' ' + drvo.name, 'https://wa.me/' + waNum(drvo.wa || drvo.phone), 1) : '') + `<button class="ib cap" data-thread="${drvo.id}">${I('msg')}<span>${esc(T('msg'))}</span></button></div>`;
  return h;
}
function adminActions(s, d) {
  let h = '', a = '';
  if ((!s.time && s.type !== 'acc') || (d.edit && s.type === 'exc')) h += `<label class="tl">${esc(T('time_set'))}<input type="time" data-time="${esc(s.id)}" value="${esc(s.time)}"></label>`;
  if (isProxy() && s.who && ((!s.task && s.state !== 'done') || (s.task && ['run', 'back'].includes(s.task.status)))) h += `<button class="bt s ghost full" data-trip="${esc(s.id)}">${esc(trip.T('proxy_btn', s.who))}</button>`;
  if (s.task && d.review !== null) h += `<button class="bt s ghost full" data-rev="${esc(s.id)}">${esc(T('tk_open'))} · ${esc(SVTask.T(s.task.status, LANG))}</button>`;
  if (s.pos) { const m = Math.max(0, Math.round((Date.now() - Date.parse(s.pos.at + 'Z')) / 60000)); a += `<a class="bt s ghost" target="_blank" rel="noopener" href="https://www.google.com/maps?q=${s.pos.lat},${s.pos.lng}">${I('map')} ${esc(T('ago', m))}</a>`; }
  if (d.cico && s.type === 'acc' && s.state !== 'done') a += `<button class="bt s go full" data-cico="${esc(s.id)}" data-d="${esc(s.day || d.day)}">${esc(T(s.kc === 'co' ? 'cico_out' : 'cico_in'))}</button>`;
  if (s.type === 'acc' && s.state === 'done' && s.cb) a += `<p class="mt">${esc(T('cico_by'))} ${esc(s.cb)} · ${esc(fmtAt ? fmtAt(s.ended_at) : '')}</p>`;
  if (s.state === 'doing') a += `<button class="bt s ghost" data-finish="${esc(s.id)}" data-force="1">${esc(T('force_done'))}</button>`;
  return h + (a ? '<div class="act">' + a + '</div>' : '');
}
/* ---- Réservations (direction et réception) : une seule liste qui descend, aujourd'hui puis demain et les jours suivants ; le calendrier s'ouvre avec le bouton en haut à droite ---- */
async function loadUp(quiet) {
  const d = S.data; if (!d || d.role !== 'admin' || S.upBusy) return;
  const from = d.today, n = S.upN || 14; S.upBusy = true;
  try { let ev = []; for (let o = 0; o < n; o += 30) ev = ev.concat((await api(`range?from=${addDays(from, o)}&to=${addDays(from, Math.min(n, o + 30) - 1)}`)).events); S.up = { from, n, events: ev }; }
  catch (e) { if (!S.up || S.up.from !== from) S.up = { from, n, events: [], err: true }; else S.up.n = n; }
  S.upBusy = false; if (S.tab === 'day') render();
}
function adminDay(d) {
  const U = S.up, ready = !!U && U.from === d.today, tom = addDays(d.today, 1);
  const fl = s => (S.f.city === 'all' || s.city === S.f.city) && (S.f.drv === 'all' || (S.f.drv === '-' ? !s.who : s.who === S.f.drv)) && (S.f.type === 'all' || kindOf(s) === S.f.type || s.type === S.f.type);
  const byT = (a, b) => (a.time || '99').localeCompare(b.time || '99');
  const tdy = d.day === d.today ? d.services : ready ? U.events.filter(e => e.date === d.today) : [], next = ready ? U.events.filter(e => e.date > d.today) : [];
  const svc = tdy.filter(s => s.type !== 'acc');
  const cnt = { all: svc.length, todo: svc.filter(s => s.state === 'todo').length, doing: svc.filter(s => s.state === 'doing').length, done: svc.filter(s => s.state === 'done').length };
  const tile = (k, cls) => `<button class="tile ${cls} ${S.f.st === k ? 'on' : ''}" data-st="${k}"><b>${cnt[k]}</b><span>${esc(T(k === 'all' ? 'total' : k))}</span></button>`;
  let h = `<div class="tiles">${tile('all', '')}${tile('todo', 't')}${tile('doing', 'd')}${tile('done', 'f')}</div>`;
  const nal = tdy.filter(s => s.late || s.nodrv).length + (d.review || 0);
  if (nal) h += `<button class="alert" data-tab="alerts">${I('warn')}<span>${nal} · ${esc(T('alerts'))}</span>${I('chev')}</button>`;
  const pwr = d.drivers.filter(x => x.pwreq);
  if (pwr.length) h += `<button class="alert" data-tab="team">${I('bell')}<span>${esc(T('pwa_b'))} · ${esc(pwr.map(x => x.name).join(', '))}</span>${I('chev')}</button>`;
  h += ptnStrip();
  h += filterBar(d, false, tdy.concat(next));
  const dayH = (day, n) => `<div class="dayh"><b>${esc(day === d.today ? T('today') : day === tom ? T('tomorrow') : fmtDay(day))}</b>${day === d.today || day === tom ? `<span>${esc(fmtDay(day))}</span>` : ''}<em>${n}</em></div>`;
  const list = tdy.filter(fl).sort(byT).filter(s => S.f.st === 'all' || (s.type !== 'acc' && s.state === S.f.st));
  const doing = list.filter(s => s.state === 'doing' && s.type !== 'acc'), dlg = s => !!(s.ptn && s.end_how === 'third'), rest = list.filter(s => !(s.state === 'doing' && s.type !== 'acc') && (s.state !== 'done' || dlg(s))), done = list.filter(s => s.state === 'done' && !dlg(s));   /* déléguée et acceptée : elle reste visible dans la journée, pas repliée avec les terminés */
  h += dayH(d.today, list.length);
  if (doing.length) h += `<div class="sec">${esc(T('doing'))}</div>` + groupRows(doing, d);
  if (rest.length) h += (doing.length ? `<div class="sec">${esc(T('upcoming'))}</div>` : '') + groupRows(rest, d);
  if (done.length) { h += `<button class="sec tog" data-done>${esc(T('finished'))} · ${done.length} ${S.showDone ? '▾' : '▸'}</button>`; if (S.showDone) h += groupRows(done, d); }
  if (!list.length) h += `<p class="no">${esc(T('none'))}</p>`;
  if (S.f.st !== 'all') return h;   // un état choisi dans les compteurs : seulement aujourd'hui
  if (!ready) return h + `<p class="no">${esc(T('loading'))}</p>`;
  const days = {}; next.filter(fl).forEach(e => { (days[e.date] = days[e.date] || []).push(e); });
  Object.keys(days).sort().forEach(day => { h += dayH(day, days[day].length) + groupRows(days[day].sort(byT), d); });
  if (U.err) h += `<p class="bn off">${esc(T('offline'))}</p>`;
  else if (!Object.keys(days).length) h += `<p class="no">${esc(T('up_none', U.n))}</p>`;
  if (U.n < 180) h += `<button type="button" class="upm" data-upmore>${esc(T('up_more'))}</button>`;
  return h;
}
/* ---- Accueil (propriété) : le journal du jour, comme les mouvements d'un compte. Le serveur ne donne l'onglet « home » et /app/api/feed qu'à la propriété. ---- */
const HC = ['resa', 'msg', 'start', 'end', 'alert'], HI = { resa: 'cal', msg: 'msg', start: 'play', end: 'check', alert: 'warn' };
const hDay = () => S.hday || (S.data && S.data.today);
async function loadFeed(quiet) {
  const d = S.data; if (!d || !(d.tabs || []).includes('home') || S.feedBusy) return;
  const day = hDay(); S.feedBusy = true;
  try { const r = await api('feed?d=' + day); if (day === hDay()) S.feed = r; } catch (e) { if (!quiet || !S.feed || S.feed.day !== day) S.feed = { day, events: [], err: true }; }
  S.feedBusy = false; if (S.tab === 'home') render();
}
const hDur = m => m < 60 ? m + ' min' : Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0');
const hSvc = e => {
  const s = e.s; if (!s) return e.gone ? [e.gone.label, e.gone.client].filter(Boolean).join(' · ') : '';
  const r = s.type === 'trf' ? short(s.from) + ' → ' + short(s.to) : s.type === 'chauf' ? [kLabel(s), s.from].filter(Boolean).join(' · ') : s.type === 'acc' ? [kLabel(s), s.label].filter(Boolean).join(' · ') : (s.label || kLabel(s));   // la couleur dit déjà le type
  return [r, s.client, s.day !== S.feed.day ? fmtDay(s.day) : ''].filter(Boolean).join(' · ');
};
const hGo = e => e.a === 'msg' && e.th ? 'th' : e.s ? 'svc' : e.a === 'pwreq' ? 'team' : '';
function hRow(e) {
  let ti, sub = hSvc(e), rt = '', rc = '';
  if (e.a === 'msg') { ti = T('ha_msg').replace('%1', e.who || '…').replace('%2', e.with || '…'); sub = e.txt || ''; }
  else if (e.c === 'alert') { ti = e.title || T('hf_alert'); sub = e.txt || sub; }
  else if (e.a === 'start' || e.a === 'end' || e.a === 'valid') { ti = T('ha_' + e.a, e.who || '—'); if (e.a === 'end' && e.min !== undefined) rt = hDur(e.min); if (e.a === 'valid') sub = [e.with, sub].filter(Boolean).join(' · '); }
  else if (e.a === 'assign') { ti = T('ha_assign'); sub = [e.with, sub, e.who].filter(Boolean).join(' · '); }
  else if (e.a === 'edit') { ti = T('ha_edit'); sub = [(e.old ? e.old + ' → ' : '') + (e.new || ''), sub, e.who].filter(Boolean).join(' · '); }
  else { ti = T('ha_' + e.a); rt = e.r || ''; if (e.a === 'cancel') rc = 'bad'; }
  const go = hGo(e), warn = (e.c === 'alert' && e.a !== 'arrive' && e.a !== 'ptn') || e.a === 'cancel', col = warn ? 'var(--bad)' : e.s ? kcol(e.s) : '', tag = go ? 'button' : 'div';
  return `<${tag} class="hv${rc ? ' ' + rc : ''}" ${go ? `type="button" data-hv="${esc(e.id)}"` : ''} ${col ? `style="--k:${esc(col)}${!warn && e.s && kcOf(e.s) === 'ci' ? ';--kt:#1a1208' : ''}"` : ''}><time>${esc(e.t)}</time><i class="hic">${I(HI[e.c] || 'day')}</i><span class="htx"><b>${esc(ti)}</b>${sub ? `<small>${esc(sub)}</small>` : ''}</span>${rt ? `<span class="hrt">${esc(rt)}</span>` : ''}</${tag}>`;
}
function homeTab(d) {
  const F = S.feed, day = hDay();
  if (!F || F.day !== day) return `<p class="no">${esc(T('loading'))}</p>`;
  const hit = (e, c, w) => (c === 'all' || e.c === c) && (w === 'all' || e.who === w || e.with === w);
  const ppl = [...new Set(F.events.flatMap(e => [e.who, e.with]).filter(Boolean).concat(d.drivers.map(x => x.name)))].sort((a, b) => a.localeCompare(b));
  if (S.hf.who !== 'all' && !ppl.includes(S.hf.who)) S.hf.who = 'all';
  const cnt = c => F.events.filter(e => hit(e, c, S.hf.who)).length, l = F.events.filter(e => hit(e, S.hf.cat, S.hf.who));
  const chips = `<div class="hchips" role="group">${['all'].concat(HC).map(c => `<button type="button" class="hchip" data-hc="${c}" aria-pressed="${S.hf.cat === c}">${esc(T('hf_' + c))}<em>${cnt(c)}</em></button>`).join('')}</div>`;
  const who = `<label class="hwho">${I('user')}<select data-hw aria-label="${esc(T('hf_team'))}"><option value="all">${esc(T('hf_team'))}</option>${ppl.map(p => `<option value="${esc(p)}" ${S.hf.who === p ? 'selected' : ''}>${esc(p)}</option>`).join('')}</select>${I('chev')}</label>`;
  const grp = (k, a) => a.length ? `<div class="hgrp">${esc(T(k))}</div>` + a.map(hRow).join('') : '';
  const body = l.length ? grp('hf_pm', l.filter(e => e.t >= '12:00')) + grp('hf_am', l.filter(e => e.t < '12:00')) : `<p class="no">${esc(T(F.err ? 'offline' : F.events.length ? 'hf_nof' : 'hf_none'))}</p>`;
  return chips + who + `<section class="hsheet"><div class="htop"><h2>${esc(day === d.today ? T('today') : fmtDay(day))}</h2><span>${esc(T(l.length === 1 ? 'hf_n1' : 'hf_nn', l.length))}</span></div>${body}</section>`;
}
function alertsTab(d) {
  const a = d.services.filter(s => s.late || s.nodrv).sort((x, y) => (x.time || '').localeCompare(y.time || ''));
  let h = `<h2 class="h">${esc(T('alerts'))}</h2>`;
  if (d.review) h += `<div class="sec">${esc(T('tk_rev'))} · ${d.review}</div><div class="opn">${(S.revs || []).map(t => SVTask.item(t, LANG)).join('') || `<p class="no">${esc(T('loading'))}</p>`}</div>`;
  if (!a.length) return d.review ? h : h + `<p class="no">${esc(T('all_ok'))}</p>`;
  a.forEach(s => { h += `<div class="card al"><div class="svc lst">${lineCard(s, d)}</div>${adminActions(s, d)}</div>`; });
  return h;
}
/* ---- Calendrier : la pièce commune (mois, semaine, jour) ; en vue Jour, la direction voit une colonne par chauffeur ---- */
function mountCal() {
  const d = S.data, admin = d.role === 'admin', host = $('#calx'); if (!host) return;
  cal = SVCal.mount(host, {
    lang: LANG, date: d.day, view: S.cv || undefined, who: d.role === 'driver' ? false : undefined,
    kinds: d.cat === 'stays' ? ['ci', 'co'] : d.cat === 'tours' ? ['exc'] : undefined,
    load: (a, b) => api(`range?from=${a}&to=${b}`).then(r => r.events),
    filter: admin ? e => (S.f.city === 'all' || e.city === S.f.city) && (S.f.drv === 'all' || (S.f.drv === '-' ? !e.who : e.who === S.f.drv)) : null,
    people: admin ? () => S.f.drv !== 'all' ? [] : S.data.drivers.map(x => ({ name: x.name, color: S.data.colors[x.name] })) : null,
    onNav: (date, v) => { S.cv = v; }, onSelect: (e, from) => openCard(e.id, e.date, from, e)
  });
}
/* ---- Messagerie ---- */
function bubbles(msgs, me) { return `<div class="bub">${msgs.length ? msgs.map(m => { const mine = m.uid === S.data.me.id; return `<div class="b ${mine ? 'me' : 'ot'}">${esc(m.body)}<small>${esc(!mine ? m.from + ' · ' : '')}${esc(new Date(m.at.replace(' ', 'T') + 'Z').toLocaleTimeString(LANG, { hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Casablanca' }))}</small></div>`; }).join('') : `<p class="no">${esc(T('no_chat'))}</p>`}</div>`; }
function chatBar(admin) {
  const q = admin ? [] : ['qr1', 'qr2', 'qr3', 'qr4'];
  return `<div class="chatp">${q.length ? `<div class="qs">${q.map(k => `<button data-qr="${esc(T(k))}">${esc(T(k))}</button>`).join('')}</div>` : ''}<form data-chat><input name="t" maxlength="500" placeholder="${esc(T('chat_ph'))}" autocomplete="off"><button class="bt">${I('send')}</button></form></div>`;
}
function msgTab(d) {
  if (!S.cw) { S.pin = ''; return `<h2 class="h">${esc(T('dir'))}</h2>` + ((S.contacts || []).length ? '<div class="grp">' + S.contacts.map(c => `<button class="drv btn" data-cw="${c.id}"><span class="av" style="background:#555">${esc((c.name || '?')[0])}</span><span class="m"><b>${esc(c.name)}</b><div class="mt ${c.unread ? 'strong' : ''}">${esc(c.last || '')}</div></span>${c.unread ? `<span class="chip" style="--c:var(--late)">${c.unread}</span>` : I('chev')}</button>`).join('') + '</div>' : `<p class="no">${esc(T('no_chat'))}</p>`); }
  S.pin = chatBar(false); const c = (S.contacts || []).find(v => v.id === S.cw) || {};
  return `<button class="lk back" data-back>‹ ${esc(T('dir'))}</button><div class="drv"><span class="av" style="background:#555">${esc((c.name || '?')[0])}</span><span class="m"><b>${esc(c.name || '')}</b></span></div>` + bubbles(S.chat || [], 'driver');
}
function teamTab(d) {
  if (S.map && !S.th) return fleetView();
  if (S.th) {
    S.pin = chatBar(true); const x = d.drivers.find(v => v.id === S.th.id) || {};
    return `<button class="lk back" data-back>‹ ${esc(T('n_team'))}</button><div class="drv"><span class="av" style="background:${esc(d.colors[S.th.name] || '#555')}">${esc(S.th.name[0])}</span><span class="m"><b>${esc(S.th.name)}</b></span>${x.phone ? iconLink('phone', T('call'), 'tel:' + tel(x.phone)) + iconLink('wa', T('wa'), 'https://wa.me/' + waNum(x.wa || x.phone), 1) : ''}</div>${d.vman ? `<button class="bt s" data-vfleet="${x.id}" data-on="${x.chief ? 0 : 1}">${esc(T(x.chief ? 'v_chief_off' : 'v_chief_on'))}</button>` : ''}` + bubbles(S.th.msgs || [], 'boss');
  }
  let h = `<div class="h hrow"><span>${esc(T('n_team'))}</span>${d.add ? `<button class="bt s" data-addt>${esc(T('add_drv'))}</button>` : ''}</div>`;
  if (S.add) h += `<form class="card addf" data-addf novalidate><div class="ty">${esc(T('new_drv'))}</div><label>${esc(T('name_'))}<input name="n" required maxlength="80" autocomplete="off" value="${esc((S.addv||{}).n||'')}"></label><label>${esc(T('user'))}<input name="u" required maxlength="30" autocapitalize="none" autocomplete="off" value="${esc((S.addv||{}).u||'')}"></label><label>${esc(T('pass'))}<input name="p" required autocomplete="new-password" placeholder="${esc(T('pw_hint'))}"></label>${S.err ? `<p class="er">${esc(S.err)}</p>` : ''}<p class="mt">${esc(T('drv_note'))}</p><div class="act"><button class="bt go full">${esc(T('create'))}</button><button type="button" class="bt ghost" data-addt>${esc(T('cancel'))}</button></div></form>`;
  let gh = '';
  if (d.vman) {
    if (S.carsAt === undefined) { S.carsAt = 1; api('cars').then(r => { S.dcars = r.cars; S.emojis = r.emojis || []; render(); }).catch(() => {}); }
    const cs = S.dcars || [];
    gh += `<button class="fleetbtn" data-carsopen aria-expanded="${!!S.carsOpen}">${I('car')}<span><b>${esc(T('v_cars'))}</b><small>${cs.length ? esc(cs.map(cn).slice(0, 3).join(' · ')) + (cs.length > 3 ? ' +' + (cs.length - 3) : '') : esc(T('v_nocar'))}</small></span><i>${S.carsOpen ? '⌄' : '›'}</i></button>`;
    const emo = (cur, id) => `<div class="emo" role="group" aria-label="${esc(T('v_emo'))}">${(S.emojis || []).map(e => `<button type="button" data-emo="${e}" data-car="${id}" aria-pressed="${cur === e}">${e}</button>`).join('')}</div>`;
    if (S.carsOpen) gh += `<div class="carsb">${cs.length ? `<ul class="vh">${cs.map(c => `<li class="carli"><button type="button" class="emob" data-emofor="${c.id}" aria-expanded="${S.emoFor === c.id}" aria-label="${esc(T('v_emo') + ' · ' + c.plate)}">${c.emoji || '＋'}</button><span><b>${esc(c.plate)}${c.label ? ' · ' + esc(c.label) : ''}</b><small>${c.last && c.last.km !== null ? esc(Number(c.last.km).toLocaleString('fr-FR')) + ' km' : ''}</small></span>${S.emoFor === c.id ? emo(c.emoji, c.id) : ''}</li>`).join('')}</ul>` : ''}<form class="addf" data-carf novalidate><div class="row2"><input data-cf="plate" maxlength="20" autocapitalize="characters" autocomplete="off" placeholder="${esc(T('v_plate'))}" aria-label="${esc(T('v_plate'))}" value="${esc((S.cf || {}).plate || '')}"><input data-cf="label" maxlength="60" autocomplete="off" placeholder="${esc(T('v_name'))}" aria-label="${esc(T('v_name'))}" value="${esc((S.cf || {}).label || '')}"></div><p class="mt">${esc(T('v_emo'))}</p>${emo((S.cf || {}).emoji, 0)}<button type="button" class="bt s ghost full" data-caradd>${esc(T('v_addcar'))}</button></form></div>`;
  }
  const lv = (S.fleet || []).filter(x => x.live);
  gh += `<button class="fleetbtn" data-map>${I('pin')}<span><b>${esc(T('f_btn'))}</b>${lv.length ? `<span class="lvl"><em>${lv.length}</em> ${esc(T(lv.length > 1 ? 'f_ons' : 'f_on1'))} ${lv.map(x => `<i class="lvd" style="background:${esc(x.color)}" title="${esc(x.name)}">${esc(x.name[0])}</i>`).join('')}</span>` : `<small>${esc(T('f_none'))}</small>`}</span><i>›</i></button>`;
  if (gh) h += `<div class="grp">${gh}</div>`;
  const th = S.threads || [];
  if (d.drivers.length) h += '<div class="grp">';
  d.drivers.forEach(x => { const t = th.find(v => v.id === x.id) || {}; h += `<button class="drv btn" data-thread="${x.id}"><span class="av" style="background:${esc(d.colors[x.name] || '#555')}">${esc(x.name[0])}</span><span class="m"><b>${esc(x.name)}</b>${x.pwreq ? `<div class="mt strong">${esc(T('pwa_b'))}</div>` : ''}<div class="mt ${t.unread ? 'strong' : ''}">${esc(t.last ? (t.last_role === 'boss' ? '→ ' : '') + t.last : '')}</div></span>${t.unread ? `<span class="chip" style="--c:var(--late)">${t.unread}</span>` : I('chev')}</button>`; });
  if (d.drivers.length) h += '</div>';
  return h;
}
/* ---- Véhicule (chaque chauffeur : le sien) et Flotte (chef des chauffeurs : lecture seule, sans montants) ---- */
const cn = c => (c.emoji ? c.emoji + ' ' : '') + c.plate;
const VCH = ['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'];
const vBad = r => VCH.filter(k => +r[k] > 0).map(k => `${T('v_' + k)}: ${T('v_' + r[k])}`).join(' · ');
/** Jefe de conductores: cada coche con su estado y lo que falla; los que tienen averías, primero. */
function fleetCars() {
  if (!S.carsAt2 || Date.now() - S.carsAt2 > 8000) { S.carsAt2 = Date.now(); api('cars').then(r => { const a = JSON.stringify(S.fc); S.fc = r.cars || []; if (a !== JSON.stringify(S.fc) && S.tab === 'veh') render(); }).catch(() => {}); }
  return (S.fc || []).map(c => {
    const km = c.last && c.last.km !== null ? Number(c.last.km).toLocaleString('fr-FR') + ' km' : T('c_nokm'), watch = c.last ? VCH.filter(k => +c.last[k] === 1).map(k => T('v_' + k) + ' : ' + T('v_1')).join(' · ') : '';
    const bad = c.faults.map(f => { const key = c.id + ':' + f.item; return `<li><span><b>${esc(T('v_' + f.item))}</b><small>${esc([f.by, fmtAt(f.at), f.note].filter(Boolean).join(' · '))}</small></span>${f.photo ? `<button type="button" class="tr-th" data-zoom><img data-fid="${f.photo}" alt=""></button>` : ''}<button type="button" class="bt s" data-fix="${key}">${esc(T(S.fix === key ? 'c_sure' : 'c_fixed'))}</button></li>`; }).join('');
    return `<section class="crw fc${c.faults.length ? ' bad' : ''}"><div class="crh"><span class="fc-e" aria-hidden="true">${esc(c.emoji || '·')}</span><span class="m"><b dir="ltr">${esc(c.plate)}</b><small>${esc([c.label, km].filter(Boolean).join(' · '))}</small></span></div>${bad ? `<ul class="fc-l">${bad}</ul>` : `<p class="cw0">${esc(T('c_fine'))}</p>`}${watch ? `<p class="cwv b1">${esc(watch)}</p>` : ''}${c.fixed.map(x => `<p class="fc-ok">${esc(T('v_' + x.item) + ' · ' + T('c_fixby') + ' ' + x.by + ' · ' + fmtAt(x.at))}</p>`).join('')}</section>`;
  }).join('');
}
function vehTab(d) {
  if (S.veh === undefined) { S.veh = null; api('veh').then(r => { S.veh = r.history; S.cars = r.cars || []; render(); }).catch(() => { S.veh = []; }); }
  S.vf = S.vf || { phase: 'check', km: '', note: '' };
  const f = S.vf, cars = S.cars || []; if (!f.car_id && cars.length) f.car_id = cars[0].id;
  const st = (cars.find(c => c.id === +f.car_id) || {}).state; if (st && !f.touched) VCH.forEach(k => { f[k] = st.checks[k]; });   // le dernier état de la voiture, à confirmer ou corriger
  const chief = (d.tabs || []).includes('crew');
  let h = (chief ? `<h2 class="h">${esc(T('n_vehs'))}</h2>${fleetCars()}<div class="sec">${esc(T('v_mine'))}</div>` : `<button class="lk back" data-tab="acc">‹ ${esc(T('n_acc'))}</button><h2 class="h">${esc(T('v_title'))}</h2>`) + `<form class="vcard" data-vform novalidate>`
    + (cars.length > 1 ? `<div class="ch car">${cars.map(c => `<button type="button" data-vcar="${c.id}" aria-pressed="${+f.car_id === c.id}"><b>${esc(cn(c))}</b>${c.label ? `<small>${esc(c.label)}</small>` : ''}</button>`).join('')}</div>` : cars.length ? `<p class="vone"><b>${esc(cn(cars[0]))}</b>${cars[0].label ? ' · ' + esc(cars[0].label) : ''}</p>` : '')
    + `<label class="kmf"><span>${esc(T('v_km'))}</span><input data-vf="km" inputmode="numeric" pattern="[0-9]*" maxlength="7" placeholder="000 000" value="${esc(f.km)}"></label>`
    + `<ul class="ck3">${VCH.map(k => `<li><span>${esc(T('v_' + k))}</span><div role="radiogroup" aria-label="${esc(T('v_' + k))}">${[0, 1, 2].map(n => `<button type="button" role="radio" class="c${n}" data-vchk="${k}:${n}" aria-checked="${(+f[k] || 0) === n}">${esc(T('v_' + n))}</button>`).join('')}</div></li>`).join('')}</ul>`
    + `<textarea rows="2" data-vf="note" maxlength="300" placeholder="${esc(T('v_note'))}">${esc(f.note)}</textarea>${S.vmsg ? `<p class="vmsg" role="status">${esc(S.vmsg)}</p>` : ''}<button type="button" class="bt big go" data-vsave>${esc(T('v_save'))}</button></form>`;
  const hist = S.veh || [];
  h += `<div class="sec">${esc(T('v_hist'))}</div>` + (hist.length ? `<ul class="vh">${hist.map(r => `<li class="${VCH.some(k => +r[k] === 2) ? 'b2' : VCH.some(k => +r[k] === 1) ? 'b1' : ''}"><span><b>${esc(T('v_' + r.phase))}${r.km !== null ? ' · ' + esc(Number(r.km).toLocaleString('fr-FR')) + ' km' : ''}</b><small>${esc([vBad(r), r.note].filter(Boolean).join(' · '))}</small></span><time>${esc(fmtAt(r.at))}</time></li>`).join('')}</ul>` : `<p class="no">${esc(T('v_none'))}</p>`);
  return h;
}
const fmtAt = a => { const t = new Date(String(a).replace(' ', 'T') + 'Z'); return isNaN(t) ? '' : t.toLocaleString(LANG, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }); };
function planBlock() {
  const P = S.plan; if (!P || !P.services) return '';
  const sv = P.services; if (!sv.length) return `<div class="sec">${esc(T('pl_h'))}</div><p class="no">${esc(T('pl_none'))}</p>`;
  const col = n => (P.drivers.find(x => x.name === n) || {}).color || '#888', me = (S.data && S.data.me && S.data.me.name) || '';
  let day = '', h = `<div class="sec">${esc(T('pl_h'))}</div>`;
  sv.forEach(x => {
    if (x.day !== day) { day = x.day; h += `<div class="sec sub">${esc(new Date(day + 'T12:00:00Z').toLocaleDateString(LANG, { weekday: 'long', day: 'numeric', month: 'short', timeZone: 'UTC' }))}</div>`; }
    const lock = x.state !== 'todo' || x.locked, open = S.planOpen === x.id && !lock;
    const route = x.from ? x.from + ' → ' + x.to : x.label || '';
    h += `<section class="crw pl${x.who ? '' : ' need'}"><div class="crh"><time>${esc(x.time || '')}</time><span class="m"><b>${esc(route)}</b><small>${esc([x.client, x.pax ? x.pax + ' pers.' : ''].filter(Boolean).join(' · '))}</small></span>`
      + (lock ? `<span class="flx off">${esc(T(x.locked ? 'pl_lock' : 'pl_run'))}${x.who ? ' · ' + esc(x.who) : ''}</span>`
        : `<button type="button" class="bt${x.who ? '' : ' go'}" data-crewop="${esc(x.id)}" aria-expanded="${open}">${x.who ? `<span class="av" style="background:${esc(col(x.who))}">${esc(x.who[0])}</span>${esc(x.who)}` : esc(T('pl_to'))}</button>`) + `</div>`
      + (open ? `<div class="ch car">${P.drivers.map(d => `<button type="button" data-crewas="${esc(x.id)}" data-who="${esc(d.name)}" aria-pressed="${x.who === d.name}"><b>${esc(d.name === me ? T('pl_me') + ' · ' + d.name : d.name)}</b></button>`).join('')}${x.who ? `<button type="button" data-crewas="${esc(x.id)}" data-who="">${esc(T('pl_rm'))}</button>` : ''}</div>` : '') + `</section>`;
  });
  return h;
}
function crewTab(d) {
  if (!S.crewAt || Date.now() - S.crewAt > 6000) { S.crewAt = Date.now(); api('crew').then(r => { const a = JSON.stringify([S.crew, S.crewCars]), b = JSON.stringify([r.drivers, r.cars]); S.crew = r.drivers; S.crewCars = r.cars || []; if (a !== b && S.tab === 'crew') render(); }).catch(() => {}); }
  if (S.planAt === undefined || (!S.planBusy && Date.now() - S.planAt > 8000)) { S.planAt = Date.now(); api('crew/plan').then(r => { const a = JSON.stringify(S.plan), b = JSON.stringify(r); S.plan = r; if (a !== b && S.tab === 'crew' && !S.planBusy) render(); }).catch(() => {}); }
  const C = S.crew; if (!C) return `<h2 class="h">${esc(T('n_crew'))}</h2>`;
  const lvl = r => r && VCH.some(k => +r[k] === 2) ? 'b2' : r && VCH.some(k => +r[k] === 1) ? 'b1' : '';
  const km = r => r && r.km !== null ? Number(r.km).toLocaleString('fr-FR') + ' km' : '';
  return `<h2 class="h">${esc(T('n_crew'))}</h2>` + planBlock() + C.map(x => {
    const st = x.lat === null ? `<span class="flx off">${esc(T('f_noloc'))}</span>` : x.live ? `<span class="flx on">● ${esc(T('f_live'))}</span>` : `<span class="flx off">${esc(T('f_seen'))} ${esc(ago(x.age))}</span>`;
    const gm = x.lat !== null ? `<a class="ib" href="https://www.google.com/maps/search/?api=1&query=${x.lat},${x.lng}" target="_blank" rel="noopener" aria-label="Maps">${I('nav')}</a>` : '';
    const tk = x.tasks.length ? `<ul class="cw">${x.tasks.map(t => `<li class="${esc(t.state)}"><time>${esc(t.time || '')}</time><span><b>${esc(t.from ? t.from + ' → ' + t.to : t.label || '')}</b><small>${esc([t.client, t.pax ? t.pax + ' pers.' : ''].filter(Boolean).join(' · '))}</small></span></li>`).join('')}</ul>` : `<p class="cw0">${esc(T('c_nothing'))}</p>`;
    const v = x.veh ? `<p class="cwv ${lvl(x.veh)}">${esc([x.car ? cn(x.car) : '', km(x.veh), fmtAt(x.veh.at), vBad(x.veh)].filter(Boolean).join(' · '))}</p>` : '';
    return `<section class="crw"><div class="crh"><span class="av" style="background:${esc(x.color)}">${esc(x.name[0])}</span><span class="m"><b>${esc(x.name)}</b> ${st}</span>${gm}${x.phone && !x.me ? iconLink('phone', T('call'), 'tel:' + tel(x.phone)) : ''}</div>${tk}${v}</section>`;
  }).join('');
}
/* ---- Compte ---- */
function accTab(d) {
  const drv = d.role === 'driver';
  const prof = drv ? (S.editProf ? profForm(d, true) : `<div class="set"><div><span><b>${esc(d.me.name)}</b></span></div><div class="clk" data-editprof><span>${esc(T('phone'))}<div class="mt">${esc(d.me.phone || '—')}</div></span>${I('chev')}</div><div class="clk" data-editprof><span>${esc(T('wa'))}<div class="mt">${esc(d.me.wa === d.me.phone ? T('wa_same').split(':')[1].trim() : (d.me.wa || '—'))}</div></span>${I('chev')}</div><div class="clk" data-editprof><span>Email<div class="mt">${esc(d.me.email || '—')}</div></span>${I('chev')}</div></div>`) : `<div class="set"><div><span><b>${esc(d.me.name)}</b><div class="mt">${esc(T('cat_' + d.cat))}</div></span></div></div>`;
  const TN = { day: 'n_day', cal: 'n_cal', alerts: 'n_alerts', team: 'n_team', gs: 'n_gs', adm: 'n_adm', bank: 'n_bank', msg: 'n_msg', acc: 'n_acc', crew: 'n_crew', veh: 'n_veh' };
  const role = `<div class="rolec"><small>${esc(T('my_role'))}</small><b>${esc(T('cat_' + d.cat))}</b><div class="rsee"><small>${esc(T('my_see'))}</small>${(d.tabs || []).map(k => `<i>${esc(T(TN[k] || k))}</i>`).join('')}</div>${(d.scope || []).length ? `<div class="rsee"><small>${esc(T('my_items'))}</small>${d.scope.map(x => `<i>${esc(x === '*' ? T('all_items') : x)}</i>`).join('')}</div>` : ''}</div>`;
  const vehRow = (d.tabs || []).includes('veh') ? `<div class="set"><div class="clk" data-tab="veh">${I('car')}<span class="gr"><b>${esc(T('v_title'))}</b></span>${I('chev')}</div></div>` : '';
  return `<h2 class="h">${esc(T('n_acc'))}</h2>${vehRow}${prof}${role}<div class="set">
    <div><span>${esc(T('lang_'))}</span><span class="lgs">${LANGS.map(l => `<button data-lang="${l}" class="${l === LANG ? 'on' : ''}">${l.toUpperCase()}</button>`).join('')}</span></div>
    ${`<div><span>${esc(T('th_'))}</span><span class="lgs">${['light', 'dark', 'auto'].map(k => `<button data-th="${k}" aria-pressed="${k === TH.get()}" class="${k === TH.get() ? 'on' : ''}">${esc(T('th_' + k))}</button>`).join('')}</span></div>`}
    <div><span>${esc(T('notif_ask').replace(/^Activer les n/, 'N').replace(/^Turn on n/, 'N'))}</span><button class="sw ${S.push === 'granted' ? 'on' : ''}" data-push aria-label="${esc(T('notif_ask'))}"></button></div>
    ${drv ? `<div><span>${esc(T('geo_on').replace(/ activée| on| activada|ة$/, ''))}${S.geo === 'denied' ? `<div class="mt">${esc(T('geo_blocked'))}</div>` : ''}</span><button class="sw ${S.geo === 'granted' && locOk() ? 'on' : ''}" data-geo aria-label="${esc(T('geo_ask'))}"></button></div>` : ''}</div>
    ${drv ? `<div class="set"><div ${d.me.pwreq ? '' : 'class="clk" role="button" tabindex="0" data-pwask'}><span>${esc(T(d.me.pwreq ? 'pwa_ok' : 'pwa_t'))}</span>${d.me.pwreq ? '' : I('chev')}</div></div>` : ''}
    <div class="set">${S.installEv ? `<div class="clk" data-install><span>${esc(T('install'))}</span>${I('chev')}</div>` : ''}<div class="clk" data-logout><span style="color:var(--late);font-weight:700">${esc(T('logout'))}</span></div></div>${S.appv ? `<p class="fn" style="text-align:center">${esc(T('ver'))} <bdi>${esc(verTxt())}</bdi></p>` : ''}`;
}
function profForm(d, edit) {
  const same = S.ob.same, v = S.ob;
  return `<form class="onb" data-prof><label>${esc(T('phone'))}<input name="phone" inputmode="tel" required value="${esc(v.phone ?? d.me.phone ?? '')}"></label>
    <label class="ck2"><input type="checkbox" name="same" ${same ? 'checked' : ''} data-same><span>${esc(T('wa_same'))}</span></label>
    ${same ? '' : `<label>${esc(T('wa_num'))}<input name="wa" inputmode="tel" value="${esc(v.wa ?? '')}"></label>`}
    <label>${esc(T('email_opt'))}<input name="email" inputmode="email" value="${esc(v.email ?? d.me.email ?? '')}"></label>
    ${S.err ? `<p class="er">${esc(S.err)}</p>` : ''}<button class="bt go big">${esc(edit ? T('save') : T('cont'))}</button></form>`;
}
function renderOnb() {
  const d = S.data;
  root.innerHTML = `<header class="hd"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"></header><main class="body"><h1 class="h big1">${esc(T('onb_t'))}, ${esc(d.me.name)}</h1><p class="mt" style="font-size:15px;margin:0 0 16px">${esc(T('onb_s'))}</p>${profForm(d, false)}</main>`;
}
const admOrigin = u => { try { return new URL(u).origin; } catch (e) { return '*'; } };
/* Une structure fixe ; render() ne remplit que ce qui change. */
const SHELL = '<header class="hd"></header><div class="dbar" hidden></div><main class="body" id="mainb"></main><div class="calw" hidden><div class="calf"></div><div id="calx"></div></div><div class="pin" hidden></div><nav class="nav"></nav><div id="lay" class="svc"></div>';
function layout() {
  if ($('#lay')) return;
  if (cal) { cal.destroy(); cal = null; } if (cardS) cardS.destroy(); if (pickS) pickS.destroy(); if (locS) locS.destroy(); if (srS) srS.destroy(); if (revS) revS.destroy();
  root.innerHTML = SHELL; root._h = null; S.shown = null;
  cardS = SVCal.sheet($('#lay'), { lang: LANG, onClose: () => { S.card = null; S.nf = null; if (cal) cal.close(); backToday(); } });
  pickS = SVCal.sheet($('#lay'), { lang: LANG, cls: 'up', top: true, onClose: () => { S.pickId = null; } });
  locS = SVCal.sheet($('#lay'), { lang: LANG, cls: 'up', top: true });
  srS = SVCal.sheet($('#lay'), { lang: LANG, cls: 'up', top: true });
  revS = SVTask.review($('#lay'), { lang: () => LANG, lazy: true,
    get: ev => api('task?ev=' + encodeURIComponent(ev)).then(r => r.task), act: (ev, a, text, f) => api('task', { ev, act: a, text, f }),
    onDone: (ev, a, m) => {
      toast(m);
      /* Sale de la lista al instante (sin esperar a la red); después se recarga lo real. */
      if (S.data) { const had = (S.revs || []).some(t => t.ev === ev); S.revs = (S.revs || []).filter(t => t.ev !== ev); if (typeof S.data.review === 'number' && S.data.review > 0 && (had || S.revs === null)) S.data.review--; S.data.services.forEach(v => { if (v.id === ev && v.task) v.task.status = a === 'ok' ? 'ok' : 'back'; }); S.sig = ''; render(); }
      load(); } });
}
function render(dir) {
  const d = S.data; if (!d) return; setDir();
  if (d.role === 'clean') { if (window.SVClean) SVClean.render(d, { root, S, api, toast, TH, lang: () => LANG, invalidate: () => { S.sig = ''; } }); return; }   // rang Ménage : pantalla propia (app-clean.js)
  if (d.role === 'driver' && !d.me.prof) return renderOnb();
  layout();
  const admin = d.role === 'admin', ro = d.role === 'viewer', all = d.tabs || ['day', 'cal', 'acc'];
  if (!all.includes(S.tab)) S.tab = 'day';
  if (!S.tab0) { S.tab0 = true; if (all.includes('home') && S.tab === 'day' && !S.focus && !S.trip) S.tab = 'home'; }   // la propriété arrive sur Accueil
  const chief = all.includes('crew'), tabs = all.filter(k => k !== 'alerts' && (k !== 'veh' || chief)), TI = { home: 'home', day: 'day', cal: 'cal', team: 'team', gs: 'pulse', adm: 'gear', bank: 'wallet', msg: 'mail', acc: 'user', crew: 'team', veh: 'car' };
  const fleetOn = S.tab === 'team' && S.map && !S.th; if (!fleetOn && (S.mapOn || fleetMap)) stopFleet();
  const alertsN = admin ? d.services.filter(s => s.late || s.nodrv).length + (d.review || 0) : 0;
  const badge = k => ((k === 'team' && admin) || (k === 'msg' && !admin)) && d.chat_unread ? `<em>${d.chat_unread}</em>` : '';
  S.pin = '';
  let main = '';
  if (S.tab === 'adm' && window.SV_NATIVE && !admInside) main = `<div class="admn"><button type="button" class="bt big go" data-admopen>${esc(T('adm_open'))}</button><small>${esc(T('adm_hint'))}</small></div>`;
  else if (S.tab === 'adm') main = `<iframe id="admf" class="admf" ${d.admin_sso ? '' : `src="${esc(d.admin_url)}"`} title="Administration" allow="clipboard-write; fullscreen"></iframe>`;
  else if (S.tab === 'gs') main = '<div id="gsx" class="gs"></div>';
  else if (S.tab !== 'cal') {
    /* Admin : plus dans la barre du bas. Grand bouton en haut de Jour, pour ceux à qui le serveur donne l'onglet (d.tabs) ; l'accès lui-même reste vérifié par l'administration. */
    if ((S.tab === 'day' || S.tab === 'home') && all.includes('adm')) main += `<button type="button" class="admgo" data-tab="adm">${I('gear')}<b>${esc(T('n_adm'))}</b>${I('chev')}</button>`;
    if (S.offline) main += `<p class="bn off">${esc(T('offline'))}</p>`;
    if (S.push === 'denied' && S.tab === 'day' && !ro) main += `<p class="bn off">${esc(T('notif_off'))}</p>`;
    main += S.tab === 'home' ? homeTab(d) : S.tab === 'day' ? (admin ? adminDay(d) : ro ? viewerDay(d) : driverDay(d)) : S.tab === 'alerts' ? alertsTab(d) : S.tab === 'team' ? teamTab(d) : S.tab === 'crew' ? crewTab(d) : S.tab === 'veh' ? vehTab(d) : S.tab === 'msg' ? msgTab(d) : S.tab === 'bank' ? bankTab() : accTab(d);
    if (S.tab === 'day' && !admin && !ro && d.day === d.today) main += `<p class="fn">${esc(T('loc_note'))}</p>`;
  }
  const isCal = S.tab === 'cal', mb = $('#mainb'), cw = $('.calw'), pin = $('.pin'), bar = $('.dbar'), isToday = d.day === d.today;
  put($('.hd'), `<img src="/assets/logo-v2.png" alt="Sabor Voyage" width="62" height="32"><button class="bell" data-srch aria-label="${esc(T('srch'))}">${I('search')}</button>${all.includes('alerts') ? `<button class="bell ${S.tab === 'alerts' ? 'on' : ''}" data-tab="alerts" aria-label="${esc(T('n_alerts'))}${alertsN ? ' : ' + alertsN : ''}">${I('bell')}${alertsN ? `<em>${alertsN}</em>` : ''}</button>` : ''}${d.me.poli ? poliSel(d.me.poli) : ''}${meChip(d.me)}`);
  bar.hidden = !(S.tab === 'day' || S.tab === 'home' || (admin && isCal));
  const hd = hDay(), hT = hd === d.today;
  put(bar, S.tab === 'home' ? `<button class="dpr" data-hday="-1" aria-label="‹">${I('prev')}</button><div class="dcur"><b>${esc(fmtDay(hd))}</b></div><button class="dpr" data-hday="1" aria-label="›" ${hT ? 'disabled' : ''}>${I('next')}</button><button class="tdy ${hT ? 'on' : ''}" data-hday="0" ${hT ? 'disabled' : ''}>${esc(T('today'))}</button>`
    : admin ? `<div class="dcur rvt"><b>${esc(T(isCal ? 'n_cal' : 'n_resa'))}</b></div><button class="tdy rvc" data-tab="${isCal ? 'day' : 'cal'}">${I(isCal ? 'day' : 'cal')}<span>${esc(T(isCal ? 'hl_list' : 'n_cal'))}</span></button>`
    : `<button class="dpr" data-day="-1" aria-label="‹">${I('prev')}</button><div class="dcur"><b>${esc(fmtDay(d.day))}</b></div><button class="dpr" data-day="1" aria-label="›">${I('next')}</button><button class="tdy ${isToday ? 'on' : ''}" data-day="0" ${isToday ? 'disabled' : ''}>${esc(T('today'))}</button>`);
  mb.hidden = isCal; cw.hidden = !isCal; mb.className = 'body' + (S.tab === 'gs' ? ' gsb' : S.tab === 'adm' ? ' adm' : S.tab === 'bank' ? ' gn-b' : '');
  if (isCal) {
    put($('.calf'), (S.offline ? `<p class="bn off">${esc(T('offline'))}</p>` : '') + (admin ? filterBar(d, true) : ''));
    if (!cal) mountCal(); else if (S.calDirty) cal.set({}); S.calDirty = false;
  } else { if (cal) { cal.destroy(); cal = null; } put(mb, main); }
  pin.hidden = !S.pin; put(pin, S.pin);
  put($('.nav'), tabs.filter(k => k !== 'adm' && !(admin && k === 'cal')).map(k => `<button class="${S.tab === k || (k === 'acc' && S.tab === 'veh' && !chief) || (k === 'day' && (S.tab === 'adm' || (admin && isCal))) ? 'on' : ''}" ${S.tab === k ? 'aria-current="page"' : ''} data-tab="${k}"><svg viewBox="0 0 24 24" aria-hidden="true">${IC[TI[k] || 'user']}</svg>${esc(T(k === 'veh' && chief ? 'n_vehs' : k === 'day' && admin ? 'n_resa' : 'n_' + k))}${badge(k)}</button>`).join(''));
  const shown = [S.tab, S.tab === 'day' ? (admin ? '' : d.day) : S.tab === 'home' ? hd : '', S.th ? S.th.id : '', S.cw || '', S.map ? 1 : ''].join('|');
  if (S.shown !== shown) { const first = S.shown === null; S.shown = shown; if (!isCal) { mb.scrollTop = 0; if (S.tab !== 'adm' && !first) enter(mb, dir); } }
  if (S.tab === 'adm' && d.admin_sso) { const fr = $('#admf'); if (fr && !fr.getAttribute('src') && !fr._go) { fr._go = 1; api('admin/link', S.admTo || {}).then(r => { S.admTo = null; const f2 = $('#admf'); if (f2 && !f2.getAttribute('src')) f2.src = r.url; }).catch(() => { fr._go = 0; }); } }
  if (S.tab === 'gs') mountGs();
  if (S.tab === 'home' && (!S.feed || S.feed.day !== hd)) loadFeed();
  if (admin && S.tab === 'day' && (!S.up || S.up.from !== d.today || S.up.n !== (S.upN || 14))) loadUp();
  if (fleetOn) initFleet();
  if (S.trip) { const f = S.trip; S.trip = null; if (d.role === 'driver') trip.open(f); else history.replaceState(null, '', '/app'); }
  if (S.focus) { const f = S.focus, s = d.services.find(v => v.id === f); S.focus = null; if (!trip.on) history.replaceState(null, '', '/app'); if (d.role === 'driver' && (!s || tsk(s))) trip.open(f); else if (s) openCard(f, d.day); else if (d.review !== null && d.role === 'admin') revS.open(f); }
  if (cardS.on) { const h = cardHtml(); if (h) cardS.set(h, true); else closeCard(); }
  if (S.pickId) { const h = pickHtml(); if (!h) pickS.hide(); else if (pickS.on) pickS.set(h, true); else pickS.show(h, T('drv_l')); } else if (pickS.on) pickS.hide(true);
}
async function aux() {
  const d = S.data; if (!d) return;
  if (d.role !== 'driver' && d.role !== 'clean') { await loadMsgs(); ptnSay(); }   /* direction : la réponse d'un partenaire arrive comme un avis */
  if (d.role === 'driver') { await loadMsgs(); if (S.geo === undefined) { await geoState(); if (!locOk()) locAsk(); else if (S.geo === 'prompt') askGeo(); else trackSync(); } }
  else if (S.tab === 'team') loadThreads();
  if (d.review) { try { S.revs = (await api('reviews')).tasks; } catch (e) {} }
  render();
}
/* Guesser (propriété seulement : le serveur ne met l'onglet « gs » dans d.tabs que pour elle, et /app/api/guesser répond 403 aux autres). */
function mountGs() {
  const host = $('#gsx'); if (!host || !window.SVGuesser) return;
  const opt = { lang: () => LANG, scroller: $('#mainb'), event: (a, p) => api('guesser/event', Object.assign({ do: a }, p), true).then(d => (S.gs = d), e => { const x = new Error('gs'); x.gs = e.msg && e.msg.length > 12 ? e.msg : ''; throw x; }) };
  const draw = d => { const h = $('#gsx'); if (h) SVGuesser.mount(h, d, opt); };
  if (S.gs) draw(S.gs);
  api('guesser', undefined, true).then(d => { const first = !S.gs; S.gs = d; if (first) draw(d); }).catch(() => { if (!S.gs && $('#gsx')) $('#gsx').textContent = T('err'); });
}
function bankTab() { SVBank.setup({ lang: LANG, esc, api, rerender: () => { if (S.tab === 'bank') render(); } }); return SVBank.html(); }
async function loadThreads() { try { api('fleet').then(r => { const a = JSON.stringify((S.fleet || []).map(x => x.live)), b = JSON.stringify(r.drivers.map(x => x.live)); S.fleet = r.drivers; if (a !== b && S.tab === 'team' && !S.map && !S.th) render(); }).catch(() => {}); const was = JSON.stringify(S.threads || []); S.threads = (await api('chat')).threads; if (S.th) await openThread(S.th.id, true); else if (S.tab === 'team' && !S.map && !S.add && !typing() && was !== JSON.stringify(S.threads)) render(); /* sin esto la lista no enseñaba el último mensaje ni los «sin leer» hasta el siguiente cambio */ } catch (e) {} }
const nearBottom = () => { const mb = $('#mainb'); return !mb || mb.scrollHeight - mb.scrollTop - mb.clientHeight < 120; };
async function openThread(id, quiet, soft) {
  const d = S.data, x = d.drivers.find(v => v.id === id); if (!x) return;
  const stick = !soft || nearBottom();
  try { const r = await api('chat?with=' + id); S.th = { id, name: x.name, msgs: r.thread }; await api('chat/read', { with: id }); } catch (e) {}
  if (!quiet) { S.tab = 'team'; } const keep = ($('#mainb') || {}).scrollTop || 0; render();
  const mb = $('#mainb'); if (mb) mb.scrollTop = stick ? mb.scrollHeight : keep;
}
async function openChat(soft) {
  const stick = !soft || nearBottom(), keep = ($('#mainb') || {}).scrollTop || 0;
  try {
    S.contacts = (await api('chat')).contacts || [];
    if (S.cw && !S.contacts.some(c => c.id === S.cw)) S.cw = null;
    if (S.cw) { S.chat = (await api('chat?with=' + S.cw)).thread; await api('chat/read', { with: S.cw }); S.contacts.forEach(c => { if (c.id === S.cw) c.unread = 0; }); await load(undefined, true); }
  } catch (e) {}
  render(); const mb = $('#mainb'); if (mb) mb.scrollTop = stick ? mb.scrollHeight : keep;
}

/* ---------- Événements ---------- */
trip.bindSlide(root);
/* ---- Recherche par mots : le serveur applique le périmètre du rôle (les services que cette personne voit déjà dans le calendrier) ---- */
let srT = 0, srN = 0;
function searchOpen() {
  S.sr = [];
  srS.show(`<div class="srw"><h2 class="h">${esc(T('srch'))}</h2><input id="srq" class="srq" type="search" autocomplete="off" enterkeyhint="search" maxlength="80" placeholder="${esc(T('srch_ph'))}" aria-label="${esc(T('srch'))}"><div id="srr" class="srr"></div></div>`, T('srch'));
  setTimeout(() => { const i = $('#srq'); if (i) i.focus(); }, 60);
}
function searchRows(list) {
  if (!list.length) return `<p class="fn">${esc(T('srch_none'))}</p>`;
  return list.map(x => `<button type="button" class="srx" style="--k:${esc(kcol(x))}" data-sro="${esc(x.id)}"><b>${esc(x.client || x.label || x.id)}</b><em>${esc(String(x.id).replace(/-(out|back|co)$/, ''))} · ${esc(kLabel(x))}</em><span>${esc(fmtDay(x.date))}${x.time ? ' · ' + esc(x.time) : ''}${x.from ? ' · ' + esc(x.from) + (x.to ? ' → ' + esc(x.to) : '') : x.label ? ' · ' + esc(x.label) : ''}</span></button>`).join('');
}
root.addEventListener('input', e => {
  if (e.target.id !== 'srq') return;
  clearTimeout(srT); const v = e.target.value.trim(), n = ++srN;
  if (v.length < 2) { S.sr = []; const r = $('#srr'); if (r) r.innerHTML = ''; return; }
  srT = setTimeout(() => api('search?q=' + encodeURIComponent(v)).then(r => { if (n !== srN) return; S.sr = r.events || []; const o = $('#srr'); if (o) o.innerHTML = searchRows(S.sr); }).catch(() => {}), 250);
});
root.addEventListener('click', async e => {
  const b = e.target.closest('[data-cp],[data-ptnout],[data-adm],[data-srch],[data-sro],[data-trip],[data-task],[data-rev],[data-vchk],[data-vcar],[data-fix],[data-carsopen],[data-emo],[data-emofor],[data-finish],[data-day],[data-hday],[data-hc],[data-hv],[data-upmore],[data-tab],[data-st],[data-lang],button[data-th],[data-logout],[data-push],[data-install],[data-q],[data-go],[data-iss],[data-ik],[data-card],[data-ev],[data-assign],[data-pick],[data-thread],[data-back],[data-cw],[data-nf-open],[data-nf-close],[data-nk],[data-addt],[data-cico],[data-col],[data-geo],[data-map],[data-mapback],[data-fly],[data-readall],[data-done],[data-qr],[data-editprof],[data-same],[data-vsave],[data-crewop],[data-crewas],[data-vfleet],[data-caradd],[data-admopen],[data-locyes],[data-locno],[data-pwask]');
  if (!b) return;
  if (b.matches('a') || b.closest('#calx')) return;   // le calendrier gère ses propres boutons
  const g = k => b.dataset[k];
  if (g('srch') !== undefined) searchOpen();
  else if (g('sro') !== undefined) { const ev = (S.sr || []).find(x => x.id === g('sro')); if (ev) { srS.hide(); openCard(ev.id, ev.date, null, ev); } }
  else if (g('trip') !== undefined) { closeCard(); trip.open(g('trip')); }
  else if (g('task') !== undefined) { if (S.data.role === 'driver') trip.open(g('task')); else revS.open(g('task'), b); }
  else if (g('rev') !== undefined) revS.open(g('rev'), b);
  else if (g('finish') !== undefined) { const pos = g('force') ? null : await geoOnce(); await act('finish', Object.assign({ ev: g('finish') }, pos || {})); }
  else if (g('day') !== undefined) { const n = +g('day'), to = n === 0 ? S.data.today : addDays(S.want || S.day, n); S.dir = n || (to > S.day ? 1 : -1); S.want = to; await load(to); if (S.want === to) S.want = null; }
  else if (g('tab') !== undefined) { const same = S.tab === g('tab'); S.tab = g('tab'); S.th = null; S.cw = null; if (S.tab !== 'cal' && !same) S.cv = null; if (S.tab === 'team' && same) S.map = false; closeCard(); if (S.tab === 'day' && same && S.day !== S.data.today) load(S.data.today); render(); if (S.tab === 'msg') openChat(); if (S.tab === 'team') loadThreads(); if (S.tab === 'bank') SVBank.load(); }
  else if (g('vchk') !== undefined) { const [k, n] = g('vchk').split(':'); S.vf = S.vf || {}; S.vf[k] = +n; S.vf.touched = true; S.vmsg = ''; render(); }
  else if (g('fix') !== undefined) {
    if (S.fix !== g('fix')) { S.fix = g('fix'); render(); }
    else { const [id, item] = g('fix').split(':'); S.fix = null; try { const r = await api('car/fix', { id: +id, item }); S.fc = r.cars; S.veh = undefined; } catch (x) { toast(T('v_err')); S.carsAt2 = 0; } render(); }
  }
  else if (g('vcar') !== undefined) { S.vf = S.vf || {}; S.vf.car_id = +g('vcar'); S.vf.touched = false; render(); }
  else if (g('emofor') !== undefined) { S.emoFor = S.emoFor === +g('emofor') ? null : +g('emofor'); render(); }
  else if (g('emo') !== undefined) {
    const id = +g('car');
    if (!id) { S.cf = S.cf || {}; S.cf.emoji = S.cf.emoji === g('emo') ? '' : g('emo'); render(); }
    else { try { await api('car/emoji', { id, emoji: g('emo') }); S.emoFor = null; S.carsAt = undefined; } catch (x) { toast(T('v_err')); } render(); }
  }
  else if (b.hasAttribute('data-crewop')) { S.planOpen = S.planOpen === g('crewop') ? '' : g('crewop'); render(); }
  else if (b.hasAttribute('data-crewas')) {
    if (S.planBusy) return; S.planBusy = true;
    try { await api('crew/assign', { ev: g('crewas'), who: g('who') || '' }); toast(T('pl_ok')); S.planOpen = ''; } catch (x) { toast(x.msg || T('pl_err')); }
    S.planBusy = false;
    try { S.plan = await api('crew/plan'); S.crewAt = 0; } catch (x) {}
    render();
  }
  else if (b.hasAttribute('data-carsopen')) { S.carsOpen = !S.carsOpen; render(); }
  else if (b.hasAttribute('data-vsave')) {
    const f = S.vf || {}; S.vmsg = '';
    try { const r = await api('veh', Object.assign({ phase: 'check' }, f)); S.vmsg = T(r.warn ? 'v_lower' : 'v_saved'); S.vf = null; S.veh = undefined; } catch (x) { S.vmsg = T(x.message === 'km_low' ? 'v_km_low' : 'v_err'); }
    render();
  }
  else if (b.hasAttribute('data-caradd')) { const f = S.cf || {}; try { await api('car/add', { plate: f.plate || '', label: f.label || '', emoji: f.emoji || '' }); S.cf = null; S.carsAt = undefined; } catch (x) { toast(T('v_err')); } render(); }
  else if (b.hasAttribute('data-vfleet')) { try { await api('driver/fleet', { id: +g('vfleet'), on: g('on') === '1' }); await load(S.day); } catch (x) { toast(T('v_err')); } }
  else if (g('hday') !== undefined) { const n = +g('hday'), to = n === 0 ? S.data.today : addDays(hDay(), n); S.hday = to > S.data.today ? S.data.today : to; S.dir = n; render(n); }
  else if (g('hc') !== undefined) { S.hf.cat = S.hf.cat === g('hc') ? 'all' : g('hc'); render(); }
  else if (g('upmore') !== undefined) { S.upN = Math.min(180, (S.upN || 14) + 14); b.disabled = true; loadUp(); }
  else if (g('hv') !== undefined) {   // chaque ligne du journal mène à sa fiche : la réservation ou la tâche, la conversation, l'équipe
    const e = ((S.feed || {}).events || []).find(x => x.id === g('hv')); if (!e) return;
    if (hGo(e) === 'th') { S.tab = 'team'; S.map = false; render(); loadThreads(); openThread(e.th); }
    else if (hGo(e) === 'svc') openCard(e.s.id, e.s.day, b, Object.assign({ date: e.s.day, whoc: (S.data.colors || {})[e.s.who] || '#555' }, e.s));
    else if (hGo(e) === 'team') { S.tab = 'team'; render(); loadThreads(); }
  }
  else if (g('st') !== undefined) { S.f.st = S.f.st === g('st') ? 'all' : g('st'); render(); }
  else if (g('th')) { localStorage.setItem('sv_th', g('th')); TH.put(); render(); }
  else if (g('lang') !== undefined) { LANG = g('lang'); localStorage.setItem('sv_lang', LANG); if (S.data) { api('lang', { lang: LANG }).catch(() => {}); const l = $('#lay'); if (l) l.remove(); render(); } else renderLogin(); }
  else if (b.hasAttribute('data-logout')) { if (trip.pending && !S.quit) { S.quit = true; toast(trip.T('q_quit')); setTimeout(() => { S.quit = false; }, 6000); return; } S.quit = false; await api('logout', {}).catch(() => {}); tokSet(''); inSet(false); if (window.SVBank) SVBank.reset(); if (window.SVClean) SVClean.reset(); wipeCache(); renderLogin(); }
  else if (b.hasAttribute('data-push')) { if (S.push === 'granted') { try { await api('push/off', {}); const reg = await navigator.serviceWorker.ready; const sub = await reg.pushManager.getSubscription(); if (sub) await sub.unsubscribe(); } catch (x) {} S.push = 'default'; render(); } else await subscribePush(true); }
  else if (b.hasAttribute('data-admopen')) { const d = S.data; let url = d.admin_url; if (d.admin_sso) { try { url = (await api('admin/link', S.admTo || {})).url; S.admTo = null; } catch (e) { toast(T('err')); return; } } const B = window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.Browser; if (B) B.open({ url }); else window.open(url, '_blank', 'noopener'); }
  else if (b.hasAttribute('data-install')) { const ev = S.installEv; S.installEv = null; if (ev) { ev.prompt(); await ev.userChoice.catch(() => {}); } S.data ? render() : renderLogin(); }
  else if (g('q') !== undefined) { const i = b.closest('form').t; i.value = g('q'); i.focus(); }
  else if (g('iss') !== undefined) { S.iss[g('iss')] = !S.iss[g('iss')]; render(); }
  else if (b.hasAttribute('data-nf-open')) { S.nf = g('nfOpen'); S.nk = 'note'; render(); }
  else if (b.hasAttribute('data-nf-close')) { S.nf = null; render(); }
  else if (g('nk') !== undefined) { S.nk = g('nk'); render(); }
  else if (g('ik') !== undefined) { S.ik[b.dataset.ev] = g('ik'); render(); }
  else if (g('go') !== undefined) { await openCard(g('go'), S.day, b); }
  else if (g('card') !== undefined) { await openCard(g('card'), S.day, b); }
  else if (b.classList.contains('svc-i')) { const u = S.tab === 'day' && S.up && S.up.events.find(x => x.id === g('ev')); if (u && u.date !== S.day) await openCard(u.id, u.date, b, u); else await openCard(g('ev'), S.day, b); }
  else if (g('cp') !== undefined) { S.cp = S.cp === g('cp') ? '' : g('cp'); S.nf = null; render(); const q = $('#lay .qp'); if (q) q.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
  else if (g('adm') !== undefined) { S.admTo = { r: g('adm'), at: g('at') || '' }; S.tab = 'adm'; S.th = null; S.cw = null; closeCard(); render(); }
  else if (b.hasAttribute('data-pick')) { S.pickId = g('pick'); if (S.card && !S.data.services.some(v => v.id === S.pickId)) { const id = S.pickId; await load(S.card.day); if (!S.data.services.some(v => v.id === id)) { S.pickId = null; toast(T('err')); return; } S.pickId = id; } render(); try { S.fleet = (await api('fleet')).drivers; if (S.pickId) render(); } catch (e) {} }
  else if (g('assign') !== undefined) { const s0 = S.data.services.find(v => v.id === g('assign')), gi = document.getElementById('gain'), gv = gi ? gi.value : undefined; S.pickId = null; pickS.hide(true); if (s0 && s0.who === g('who') && (gv === undefined || gv === (s0.gain != null ? String(s0.gain / 100).replace('.', ',') : ''))) return; await act('assign', Object.assign({ ev: g('assign'), who: g('who') }, gv !== undefined && g('who') ? { gain: gv } : {}, s0 && s0.end_how === 'third' ? { back: 1 } : {})); }
  else if (g('thread') !== undefined) { closeCard(); await openThread(+g('thread')); }
  else if (b.hasAttribute('data-cw')) { S.cw = +g('cw'); S.chat = []; render(); openChat(); }
  else if (b.hasAttribute('data-back') && S.data.role === 'driver') { S.cw = null; S.chat = []; render(); openChat(); }
  else if (b.hasAttribute('data-back')) { S.th = null; render(); loadThreads(); }
  else if (b.hasAttribute('data-map')) { S.map = true; render(); }
  else if (b.hasAttribute('data-mapback')) { S.map = false; render(); }
  else if (b.hasAttribute('data-fly')) { const x = (S.fleet || []).find(v => v.id === +b.dataset.fly); if (x && x.lat !== null && fleetMap) fleetMap.flyTo({ center: [x.lng, x.lat], zoom: 15 }); }
  else if (b.hasAttribute('data-ptnout')) { if (b.dataset.armed !== '1') { b.dataset.armed = '1'; b.textContent = T('tp_out_sure'); return; } b.disabled = true; try { await api('ptn/release', { ref: b.dataset.ptnout }); toast(T('tp_out_ok')); } catch (x) { toast(T('err')); } await load(undefined, true); }
  else if (b.hasAttribute('data-col')) { if (b.dataset.armed !== '1') { document.querySelectorAll('[data-col][data-armed]').forEach(o => { o.removeAttribute('data-armed'); o.textContent = T('col_' + o.dataset.col); }); b.dataset.armed = '1'; b.textContent = T('col_sure', b.dataset.amt); return; } b.disabled = true; try { await api('collect', { ref: b.dataset.ref, how: b.dataset.col }); toast(T('col_ok')); } catch (x) { toast(x.http === 409 || x.http === 403 ? T('col_no') : T('err')); } await load(undefined, true); }
  else if (b.hasAttribute('data-cico')) { try { await api('cico', { ev: b.dataset.cico, d: b.dataset.d }); await load(undefined, true); } catch (x) { toast(T('err')); } }
  else if (b.hasAttribute('data-addt')) { S.add = !S.add; S.err = ''; render(); }
  else if (b.hasAttribute('data-geo')) { await askGeo(); }
  else if (b.hasAttribute('data-locyes')) { localStorage.setItem(locKey(), '1'); locS.hide(true); await askGeo(); }
  else if (b.hasAttribute('data-locno')) { locS.hide(true); }
  else if (b.hasAttribute('data-readall')) { (S.msgs || []).forEach(m => m.read = true); render(); api('read', {}).catch(() => {}); }
  else if (b.hasAttribute('data-done')) { S.showDone = !S.showDone; render(); }
  else if (g('qr') !== undefined) { await sendChat(g('qr')); }
  else if (b.hasAttribute('data-pwask')) { if (S.pwBusy) return; S.pwBusy = true; try { await api('pw/ask', {}); S.data.me.pwreq = true; toast(T('pwa_ok')); render(); } catch (x) { toast(T('err')); } S.pwBusy = false; }
  else if (b.hasAttribute('data-editprof')) { S.editProf = true; S.ob = { same: S.data.me.wa === S.data.me.phone || !S.data.me.wa, phone: S.data.me.phone, wa: S.data.me.wa, email: S.data.me.email }; render(); }
  else if (b.hasAttribute('data-same')) { const f = b.closest('form'); S.ob = { same: b.checked, phone: f.phone.value, wa: f.wa ? f.wa.value : '', email: f.email.value }; render(); }
});
async function sendChat(text) {
  text = String(text || '').trim(); if (!text) return;
  try {
    if (S.data.role === 'driver') { S.chat = (await api('chat', { with: S.cw, text })).thread; }
    else { S.th.msgs = (await api('chat', { with: S.th.id, text })).thread; }
  } catch (x) { toast(x.msg || T(navigator.onLine === false || !x.http ? 'chat_off' : 'err')); return false; }
  render(); const mb = $('#mainb'); if (mb) mb.scrollTop = mb.scrollHeight;
  return true;
}
root.addEventListener('change', async e => {
  if (e.target.matches('[data-poli]')) { try { await api('poli/role', { role: e.target.value }, true); location.reload(); } catch (x) { toast('Rôle refusé'); } return; }
  const t = e.target;
  if (t.dataset.vf !== undefined) { S.vf = S.vf || {}; S.vf[t.dataset.vf] = t.value; return; }
  if (t.dataset.time !== undefined) { const v = t.value; t.blur(); await act('time', { ev: t.dataset.time, time: v }); }
  else if (t.dataset.hw !== undefined) { S.hf.who = t.value; t.blur(); render(); }
  else if (t.dataset.f !== undefined) { S.f[t.dataset.f] = t.value; S.calDirty = true; t.blur(); render(); }
});
root.addEventListener('input', e => { const cf = e.target.dataset && e.target.dataset.cf; if (cf) { S.cf = S.cf || {}; S.cf[cf] = e.target.value; return; } const vf = e.target.dataset && e.target.dataset.vf; if (vf) { S.vf = S.vf || {}; S.vf[vf] = e.target.value; return; } const k = e.target.dataset && e.target.dataset.dr; if (k) S.dr[k] = e.target.value; });
root.addEventListener('submit', async e => {
  e.preventDefault(); const f = e.target;
  if (f.hasAttribute('data-nf')) { const ev = f.dataset.nf, t = f.t.value.trim(); if (!t) return; try { await api('note', { ev, d: S.day, field: S.nk || 'note', text: t }); S.nf = null; delete S.dr['n' + ev]; f.t.blur(); toast(T('lg_ok')); await load(undefined, true); if (cal) cal.refresh(); } catch (x) { toast(x.msg || T('err')); } return; }
  if (f.hasAttribute('data-if')) { const ev = f.dataset.if; if (!S.ik[ev]) return toast(T('pick_kind')); try { await api('issue', { ev, d: S.day, kind: S.ik[ev], text: f.t.value }); S.iss[ev] = false; S.ik[ev] = null; delete S.dr['i' + ev]; f.t.blur(); toast(T('issue_sent')); render(); } catch (x) { toast(x.msg || T('err')); } return; }
  if (f.hasAttribute('data-chat')) { const t = f.t.value; f.t.value = ''; if ((await sendChat(t)) === false) { const i = document.querySelector('form[data-chat] [name=t]'); if (i && !i.value) i.value = t; } return; }   /* sin red o con error, el texto vuelve a la caja: un mensaje no se pierde */
  if (f.hasAttribute('data-prof')) {
    try { await api('profile', { phone: f.phone.value, same: f.same.checked, wa: f.wa ? f.wa.value : '', email: f.email.value }); S.err = ''; S.editProf = false; S.ob = { same: true }; await load(); }
    catch (x) { S.err = D['e_' + x.msg] ? T('e_' + x.msg) : T('err'); S.ob = { same: f.same.checked, phone: f.phone.value, wa: f.wa ? f.wa.value : '', email: f.email.value }; render(); }
    return;
  }
  if (f.hasAttribute('data-addf')) {
    const nm = f.n.value.trim(), un = f.u.value.trim(); S.addv = { n: nm, u: un };
    if (!nm) { S.err = T('e_name'); return render(); }
    if (!/^[A-Za-z0-9._-]{3,30}$/.test(un)) { S.err = T('e_user'); return render(); }
    if (f.p.value.length < 4) { S.err = T('e_pw'); return render(); }
    try { await api('driver/create', { name: f.n.value, username: f.u.value, password: f.p.value }); S.add = false; S.addv = null; S.err = ''; toast(T('drv_created')); await load(); loadThreads(); }
    catch (x) { S.err = D['e_' + x.msg] ? T('e_' + x.msg) : T('err'); render(); }
  }
});
window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); S.installEv = e; if (!S.data && $('#lf') && !$('#lf').u.value && !$('#lf').p.value) renderLogin(); });
window.addEventListener('appinstalled', () => { S.installEv = null; if (!S.data) renderLogin(); });
document.addEventListener('visibilitychange', () => { if (!document.hidden && S.data) syncTick(); });
/* Temps réel léger : toutes les 2 s une requête minuscule (version de l'état) ; la page ne se recharge que si quelque chose a changé. En arrière-plan : pause. */
/* Le champ de la conversation vit dans sa propre zone, jamais réécrite : on reçoit donc les messages même en écrivant. */
const typing = () => { const f = document.querySelector('input:focus,select:focus,textarea:focus'); return !!f && !f.closest('form[data-chat]'); };
async function refreshNow() {
  if (cal) cal.refresh();
  if (S.tab === 'bank') { await load(undefined, true); SVBank.load(); } else if (S.tab === 'msg') { await load(undefined, true); await openChat(1); } else if (S.tab === 'team' && S.th) { await load(undefined, true); await openThread(S.th.id, true, 1); } else await load(undefined, true);
}
let syncBusy = false, lastFull = 0;
async function syncTick() {
  if (document.hidden || !S.data || syncBusy || S.tab === 'adm' || S.tab === 'gs') return;
  syncBusy = true;
  try {
    const r = await api('sync');
    const changed = r.v !== S.ver || r.chat !== S.chatId, stale = Date.now() - lastFull > 30000;
    if (changed || stale) {
      if (typing()) { S.pend = true; }
      else { S.ver = r.v; S.chatId = r.chat; lastFull = Date.now(); S.pend = false; await refreshNow(); if (S.offline) S.ver = null; }
    }
  } catch (e) {} finally { syncBusy = false; }
}
setInterval(syncTick, 2000);
document.addEventListener('focusout', () => setTimeout(() => { if (S.pend && !typing()) syncTick(); }, 300));
navigator.serviceWorker?.addEventListener('message', e => { if (e.data?.go) { S.focus = e.data.go; S.tab = 'day'; load(e.data.day).then(() => { if (S.data && S.focus) render(); }); } });

/* Altura real visible (Chrome Android con/sin barra, teclado, modo instalado): la barra inferior siempre queda en pantalla */
(function () {
  const fit = () => { const h = (window.visualViewport && window.visualViewport.height) || window.innerHeight; document.documentElement.style.setProperty('--appH', Math.round(h) + 'px'); };
  fit(); window.addEventListener('resize', fit); window.addEventListener('orientationchange', fit);
  if (window.visualViewport) window.visualViewport.addEventListener('resize', fit);
})();
/* Session ouverte mais serveur injoignable à l'ouverture : on attend et on réessaie, sans jamais redemander le mot de passe. */
let waitT = 0, booted = false;
function renderWait() {
  setDir(); clearTimeout(waitT);
  root.innerHTML = `<main class="login"><div class="lwait"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="150" height="78"><p role="status">${esc(T('wait_t'))}</p><button type="button" class="bt" data-retry>${esc(T('retry'))}</button></div>${verLine()}</main>`;
  $('[data-retry]').addEventListener('click', () => boot());
  waitT = setTimeout(() => { if (!S.data && $('.lwait')) boot(); }, 5000);
}
async function boot() {
  setDir();
  if (!booted) { booted = true; window.addEventListener('online', flushOutbox); document.addEventListener('visibilitychange', () => { if (!document.hidden) flushOutbox(); }); setInterval(flushOutbox, 30000); }
  if (!window.SV_BASE && 'serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
  S.push = 'Notification' in window ? Notification.permission : 'default';
  const dd = new URLSearchParams(location.search).get('d');
  try { await load(dd || undefined); } catch (e) { console.error(e); }
  if (!S.data) { if ($('#lf')) return; if (inGet()) renderWait(); else if (!root.innerHTML) renderLogin(); return; }
  if (S.data.role === 'driver' || isProxy()) { await trip.boot(); render(); }
  if ('Notification' in window && Notification.permission === 'granted') subscribePush(false);
}
window.addEventListener('online', () => { if (!S.data && !$('#lf input[name=u]')?.value) boot(); });
document.addEventListener('visibilitychange', () => { if (!document.hidden && !S.data && $('.lwait')) boot(); });
/* Rien en cours : l'application peut prendre ses nouveaux écrans sans rien couper (app-up.js) */
async function idleUp() {
  const txt = [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]),textarea')].some(i => i.value && i.value !== i.defaultValue);
  if (txt || typing()) return false;
  if (!S.data) return !!$('#lf');
  if (S.offline || S.tab === 'adm' || bgId !== null || trip.on || trip.pending || flushing) return false;
  if (S.data.role === 'driver' && (S.data.day !== S.data.today || S.data.services.some(s => stOf(s) === 'doing'))) return false;
  try { return !(window.SVOutbox && await SVOutbox.count(S.data.me.id)); } catch (e) { return false; }
}
/* Paquet récent : un lien de l'administration qui prendrait toute la fenêtre reste dans l'onglet Admin ; ailleurs, dans le navigateur. */
const SN = window.SV_NATIVE && window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.SvNative;
if (SN) SN.addListener('open', e => { const f = $('#admf'); if (f && f.src && new URL(f.src).origin === new URL(e.url).origin) f.src = e.url; else { const B = window.Capacitor.Plugins.Browser; if (B) B.open({ url: e.url }); } });
const booting = boot();
if (window.SVUp) SVUp.start({ shown: () => !!root.firstElementChild, stuck: () => !!S.data, idle: async () => { await booting; return idleUp(); } });
})();
