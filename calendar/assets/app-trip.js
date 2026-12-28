/* Sabor Voyage Équipe : un service, étape par étape (chauffeur).
   Glisser pour commencer → manifeste → compteur → voiture → bon voyage → en route → glisser pour terminer → compteur → envoi.
   L'ordre et ce qui est obligatoire sont imposés par le serveur (task.php) ; ici on guide.
   Sans réseau, le chauffeur continue : chaque envoi attend dans une file (IndexedDB) et part seul, dans l'ordre, dès le retour du réseau. */
(() => {
'use strict';
const L4 = ['fr', 'en', 'es', 'ar'], CAR = ['manifest', 'odo_start', 'road', 'odo_end', 'car', 'close'], FLOW = { ci: ['manifest', 'docs', 'road', 'close'], co: ['road', 'close'] };
const CHECKS = ['oil', 'battery', 'brakes', 'adblue', 'washer', 'tyres', 'lights'], EXP = ['fuel', 'parking', 'toll', 'wash', 'other'], CUR = ['MAD', 'EUR', 'USD', 'GBP'];
const X = {
  slide_go: ['Glissez pour commencer', 'Slide to start', 'Desliza para comenzar', 'اسحب للبدء'], slide_end: ['Glissez pour terminer', 'Slide to finish', 'Desliza para finalizar', 'اسحب للإنهاء'], resume: ['Continuer', 'Continue', 'Continuar', 'متابعة'],
  step: ['Étape %a sur %b', 'Step %a of %b', 'Etapa %a de %b', 'المرحلة %a من %b'], next: ['Continuer', 'Continue', 'Continuar', 'متابعة'], min: ['Réduire', 'Minimise', 'Minimizar', 'تصغير'],
  t_docs: ['Documents des clients', 'Guest documents', 'Documentos de los clientes', 'مستندات العملاء'], h_docs: ['Une photo de la pièce d\'identité de chaque personne.', 'A photo of every guest\'s ID.', 'Una foto del documento de identidad de cada persona.', 'صورة هوية كل شخص.'], guest: ['Personne %a', 'Guest %a', 'Persona %a', 'الشخص %a'], wed: ['Acte de mariage', 'Marriage certificate', 'Acta de matrimonio', 'عقد الزواج'], couple_q: ['Sont-ils en couple ?', 'Are they a couple?', '¿Son pareja?', 'هل هما زوجان؟'], yes: ['Oui', 'Yes', 'Sí', 'نعم'], no: ['Non', 'No', 'No', 'لا'], pax_n: ['Personnes', 'Guests', 'Personas', 'الأشخاص'], docs_why: ['Pourquoi manque-t-il un document ? (obligatoire)', 'Why is a document missing? (required)', '¿Por qué falta un documento? (obligatorio)', 'لماذا ينقص مستند؟ (إلزامي)'], docs_n: ['%a personnes', '%a guests', '%a personas', '%a أشخاص'], h_doc: ['La pièce entière, bien lisible.', 'The whole document, clearly readable.', 'El documento entero, bien legible.', 'الوثيقة كاملة وبوضوح.'], docs_priv: ['Photos réservées à la direction.', 'Photos are for management only.', 'Fotos solo para dirección.', 'الصور للإدارة فقط.'],
  e_docs_couple: ['Dites s\'ils sont en couple.', 'Say whether they are a couple.', 'Indica si son pareja.', 'حدد إن كانا زوجين.'], e_docs_miss: ['Il manque une pièce d\'identité : dites pourquoi.', 'An ID is missing: say why.', 'Falta un documento: explica por qué.', 'هوية ناقصة: اذكر السبب.'], e_docs_wed: ['Il manque l\'acte de mariage : dites pourquoi.', 'The marriage certificate is missing: say why.', 'Falta el acta de matrimonio: explica por qué.', 'عقد الزواج ناقص: اذكر السبب.'], e_doc_bad: ['Étape refusée. Reprenez les photos.', 'Step refused. Retake the photos.', 'Etapa rechazada. Repite las fotos.', 'رُفضت المرحلة. أعد التقاط الصور.'],
  t_manifest: ['Manifeste', 'Manifest', 'Manifiesto', 'بيان الركاب'], h_manifest: ['Date, heure et nombre de personnes bien lisibles.', 'Date, time and number of people clearly readable.', 'Fecha, hora y número de personas bien legibles.', 'التاريخ والساعة وعدد الأشخاص بشكل واضح.'],
  t_odo_start: ['Compteur', 'Odometer', 'Kilómetros', 'عداد الكيلومترات'], h_odo_start: ['Une photo, puis le chiffre écrit.', 'One photo, then type the number.', 'Una foto y después el número escrito.', 'صورة ثم اكتب الرقم.'],
  t_car: ['Voiture', 'Car', 'Coche', 'السيارة'], h_car: ['Un coup d\'œil avant de partir.', 'A quick look before you leave.', 'Un vistazo antes de salir.', 'نظرة سريعة قبل الانطلاق.'],
  t_road: ['En route', 'On the way', 'En ruta', 'في الطريق'], t_stay: ['Sur place', 'On site', 'En el lugar', 'في المكان'],
  t_odo_end: ['Arrivée', 'Arrival', 'Llegada', 'الوصول'], h_odo_end: ['Une photo, puis le chiffre écrit.', 'One photo, then type the number.', 'Una foto y después el número escrito.', 'صورة ثم اكتب الرقم.'],
  t_close: ['Pour finir', 'To finish', 'Para terminar', 'للختام'], h_close: ['Facultatif, puis envoyez.', 'Optional, then send.', 'Opcional, y envía.', 'اختياري، ثم أرسل.'],
  mascot: ['La mascotte doit être visible sur la photo.', 'The mascot must be visible in the photo.', 'Que el muñequito se vea en la foto.', 'يجب أن تظهر التميمة في الصورة.'],
  shoot: ['Prendre la photo', 'Take the photo', 'Hacer la foto', 'التقط الصورة'], again: ['Reprendre', 'Retake', 'Repetir', 'إعادة'], shoot_o: ['Photo (facultatif)', 'Photo (optional)', 'Foto (opcional)', 'صورة (اختياري)'], ticket: ['Photo de la facture', 'Photo of the receipt', 'Foto de la factura', 'صورة الفاتورة'],
  km: ['Kilomètres', 'Kilometres', 'Kilómetros', 'الكيلومترات'], km_was: ['Au départ : %a km', 'At start: %a km', 'Al salir: %a km', 'عند الانطلاق: %a كم'], km_trip: ['%a km parcourus', '%a km driven', '%a km recorridos', 'قُطعت %a كم'], which: ['Voiture', 'Car', 'Coche', 'السيارة'],
  good: ['Tout est bon', 'All good', 'Todo bien', 'كل شيء جيد'], prob: ['Décrivez le problème', 'Describe the problem', 'Describe el problema', 'صف المشكلة'],
  s_start: ['Départ', 'Start', 'Salida', 'الانطلاق'], s_sent: ['Envoi', 'Sending', 'Envío', 'الإرسال'], got: ['Reçu', 'Received', 'Recibido', 'وصل'], added: ['%a ajouts', '%a added', '%a añadidos', '%a إضافات'], of: ['%a sur %b', '%a of %b', '%a de %b', '%a من %b'], frame: ['Le compteur, bien net', 'The odometer, in focus', 'El cuentakilómetros, nítido', 'العداد بوضوح'],
  bye: ['Bon voyage', 'Have a good trip', 'Buen viaje', 'رحلة سعيدة'],
  photo: ['Photo', 'Photo', 'Foto', 'صورة'], note: ['Note', 'Note', 'Nota', 'ملاحظة'], exp: ['Dépense', 'Expense', 'Gasto', 'مصروف'], amount: ['Montant (MAD)', 'Amount (MAD)', 'Importe (MAD)', 'المبلغ (درهم)'], say: ['Commentaire (facultatif)', 'Comment (optional)', 'Comentario (opcional)', 'تعليق (اختياري)'], write: ['Écrivez ici', 'Write here', 'Escribe aquí', 'اكتب هنا'], add: ['Ajouter', 'Add', 'Añadir', 'إضافة'], cancel: ['Annuler', 'Cancel', 'Cancelar', 'إلغاء'],
  kept: ['Tout ce que vous envoyez est conservé.', 'Everything you send is kept.', 'Todo lo que envías queda registrado.', 'كل ما ترسله يُحفظ.'],
  far_t: ['Vous êtes à %a de la destination', 'You are %a from the destination', 'Estás a %a del destino', 'أنت على بعد %a من الوجهة'], far_go: ['Terminer quand même', 'Finish anyway', 'Finalizar igualmente', 'إنهاء على أي حال'], far_no: ['Pas encore arrivé', 'Not there yet', 'Aún no he llegado', 'لم أصل بعد'],
  tip: ['Pourboire', 'Tip', 'Propina', 'الإكرامية'], tip_n: ['Il est entièrement pour vous.', 'It is all yours.', 'Es íntegramente tuya.', 'كلها لك.'], rate: ['Vos clients', 'Your clients', 'Tus clientes', 'عملاؤك'], send: ['Envoyer à la direction', 'Send to management', 'Enviar a dirección', 'إرسال إلى الإدارة'],
  sent_t: ['Service envoyé', 'Service sent', 'Servicio enviado', 'أُرسلت الخدمة'], sent_s: ['La direction le vérifie.', 'Management is checking it.', 'La dirección lo está revisando.', 'الإدارة تراجعها.'], ok_t: ['Service validé', 'Service approved', 'Servicio validado', 'تمت الموافقة على الخدمة'], close: ['Fermer', 'Close', 'Cerrar', 'إغلاق'],
  back_t: ['À compléter', 'To complete', 'Por completar', 'يجب إكمال'], manifest: ['Manifeste', 'Manifest', 'Manifiesto', 'البيان'], odo: ['Compteur', 'Odometer', 'Kilometraje', 'العداد'], resend: ['Renvoyer à la direction', 'Send again', 'Volver a enviar', 'إعادة الإرسال'],
  q_wait: ['Sans réseau · %a en attente', 'No network · %a waiting', 'Sin red · %a en espera', 'بلا شبكة · %a في الانتظار'], q_send: ['Envoi…', 'Sending…', 'Enviando…', 'جارٍ الإرسال…'], q_quit: ['Des envois attendent le réseau. Touchez encore pour les perdre et sortir.', 'Items are waiting for network. Tap again to lose them and sign out.', 'Hay envíos esperando red. Toca otra vez para perderlos y salir.', 'هناك إرسالات بانتظار الشبكة. المس مجددًا للخروج وفقدانها.'],
  itin: ['Itinéraire', 'Directions', 'Itinerario', 'المسار'], call: ['Appeler', 'Call', 'Llamar', 'اتصال'], opens: ['À terminer', 'To finish', 'Por terminar', 'للإنهاء'],
  pay_h_due: ['Reste à encaisser : %a', 'Left to collect: %a', 'Pendiente de cobrar: %a', 'المتبقي للتحصيل: %a'], pay_h_full: ['Le client a tout payé en ligne. Rien à encaisser.', 'The client paid everything online. Nothing to collect.', 'El cliente ha pagado todo online. Nada que cobrar.', 'دفع العميل كل شيء عبر الإنترنت. لا شيء للتحصيل.'], pay_h_done: ['Tout est déjà réglé.', 'Everything is settled.', 'Todo está ya liquidado.', 'تمت تسوية كل شيء.'], pay_h_unk: ['Montant inconnu : indiquez ce que vous encaissez.', 'Amount unknown: enter what you collect.', 'Importe desconocido: indica lo que cobras.', 'المبلغ غير معروف: أدخل ما تحصّله.'],
  pay_amt: ['Montant encaissé', 'Amount collected', 'Importe cobrado', 'المبلغ المحصّل'], pay_why: ['Pourquoi ? (obligatoire)', 'Why? (required)', '¿Por qué? (obligatorio)', 'لماذا؟ (إلزامي)'], pay_last: ['Dernière vérification', 'Last check', 'Última comprobación', 'التحقق الأخير'],
  e_pay: ['Indiquez comment le client a payé.', 'Say how the client paid.', 'Indica cómo ha pagado el cliente.', 'حدد كيف دفع العميل.'], e_pay_online: ['Cette réservation n\'est pas entièrement payée en ligne.', 'This booking is not fully paid online.', 'Esta reserva no está pagada del todo online.', 'هذا الحجز غير مدفوع بالكامل عبر الإنترنت.'], e_pay_none: ['Un montant est dû : espèces, carte ou « n\'a pas payé ».', 'An amount is due: cash, card or "did not pay".', 'Hay un importe pendiente: efectivo, datáfono o «no ha pagado».', 'هناك مبلغ مستحق: نقدًا أو بطاقة أو «لم يدفع».'], e_pay_paid: ['Tout est déjà réglé : choisissez « Déjà payé ».', 'Everything is settled: choose "Already paid".', 'Todo está liquidado: elige «Ya pagado».', 'تمت التسوية: اختر «مدفوع».'], e_pay_text: ['Expliquez pourquoi le client n\'a pas payé.', 'Explain why the client did not pay.', 'Explica por qué no ha pagado.', 'اشرح لماذا لم يدفع.'], e_pay_amount: ['Indiquez le montant encaissé.', 'Enter the amount collected.', 'Indica el importe cobrado.', 'أدخل المبلغ المحصّل.'], e_pay_over: ['Le montant dépasse ce qui reste à payer.', 'The amount is more than what is left to pay.', 'El importe supera lo que falta por pagar.', 'المبلغ أكبر من المتبقي.'],
  collab: ['Commission', 'Commission', 'Comisión', 'عمولة'], collab_h: ['Une boutique vous a remis de l\'argent ? Décrivez-le : la direction valide, le partage est 50/50.', 'A shop gave you money? Describe it: management approves, split 50/50.', '¿Un comercio te ha dado dinero? Descríbelo: dirección valida, se reparte 50/50.', 'أعطاك متجر مالًا؟ صفه: تؤكد الإدارة، والتقسيم 50/50.'], collab_c: ['Qu\'avez-vous vendu ?', 'What was sold?', '¿Qué se ha vendido?', 'ماذا بيع؟'], collab_a: ['Montant reçu du commerçant', 'Amount received from the shop', 'Importe recibido del comercio', 'المبلغ المستلم من المتجر'],
  e_collab_concept: ['Décrivez en quelques mots ce qui a été vendu.', 'Say in a few words what was sold.', 'Describe en pocas palabras qué se ha vendido.', 'صف باختصار ما بيع.'], e_collab_amount: ['Indiquez le montant reçu (1 MAD minimum).', 'Enter the amount received (1 MAD minimum).', 'Indica el importe recibido (mínimo 1 MAD).', 'أدخل المبلغ المستلم (1 درهم على الأقل).'], e_collab_dup: ['Cette commission est déjà déclarée.', 'This commission is already declared.', 'Esta comisión ya está declarada.', 'تم التصريح بهذه العمولة.'], e_collab_kind: ['Pas de commission sur ce service.', 'No commission on this service.', 'Este servicio no admite comisión.', 'لا عمولة على هذه الخدمة.'], e_collab: ['Déclaration impossible. Réessayez.', 'Could not declare it. Try again.', 'No se ha podido declarar. Inténtalo de nuevo.', 'تعذر التصريح. حاول مجددًا.'],
  for_drv: ['Pour %a', 'For %a', 'Para %a', 'لـ %a'], proxy_btn: ['Remplir à la place de %a', 'Fill in for %a', 'Rellenar en lugar de %a', 'التعبئة بدلًا من %a'], e_nodriver: ['Aucun chauffeur assigné à ce service.', 'No driver is assigned to this service.', 'Este servicio no tiene chófer asignado.', 'لا يوجد سائق معيّن لهذه الخدمة.'],
  e_img_none: ['Il manque la photo.', 'The photo is missing.', 'Falta la foto.', 'الصورة ناقصة.'], e_img_bad: ['Photo illisible. Reprenez-la.', 'Unreadable photo. Take it again.', 'Foto ilegible. Repítela.', 'صورة غير صالحة. أعدها.'], e_km: ['Écrivez les kilomètres.', 'Type the kilometres.', 'Escribe los kilómetros.', 'اكتب الكيلومترات.'], e_km_less: ['Moins que le compteur au départ. Vérifiez le chiffre.', 'Lower than at the start. Check the number.', 'Menos que al salir. Revisa el número.', 'أقل من عداد الانطلاق. تحقق من الرقم.'], e_km_low: ['Vérifiez le kilométrage, ou que la voiture choisie est la bonne.', 'Check the mileage, or that you picked the right car.', 'Verifica el kilometraje, o que el coche elegido es el correcto.', 'تحقق من العداد أو من اختيار السيارة الصحيحة.'], e_km_check: ['Vérifiez le kilométrage. S\'il est juste, renvoyez-le.', 'Check the mileage. If it is right, send it again.', 'Verifica el kilometraje. Si es correcto, envíalo de nuevo.', 'تحقق من العداد. إن كان صحيحًا، أرسله من جديد.'], e_km_short: ['Vérifiez le chiffre. S\'il est juste, renvoyez-le.', 'Check the number. If it is right, send it again.', 'Verifica el número. Si es correcto, envíalo de nuevo.', 'تحقق من الرقم. إن كان صحيحًا، أرسله من جديد.'], from_state: ['État relevé le %a. Vérifiez, puis confirmez.', 'Condition noted on %a. Check, then confirm.', 'Estado anotado el %a. Revísalo y confirma.', 'الحالة المسجلة يوم %a. تحقق ثم أكد.'], confirm_state: ['Je confirme l\'état', 'I confirm the condition', 'Confirmo el estado', 'أؤكد الحالة'], nocar: ['Aucune voiture enregistrée pour le moment.', 'No car registered yet.', 'Todavía no hay coches dados de alta.', 'لا توجد سيارة مسجلة بعد.'], e_checks: ['Répondez pour chaque point.', 'Answer every item.', 'Responde a cada punto.', 'أجب عن كل نقطة.'], e_car_note: ['Décrivez le problème.', 'Describe the problem.', 'Describe el problema.', 'صف المشكلة.'], e_car_pick: ['Choisissez la voiture.', 'Choose the car.', 'Elige el coche.', 'اختر السيارة.'], e_amount: ['Montant invalide.', 'Invalid amount.', 'Importe no válido.', 'مبلغ غير صالح.'], e_text: ['Écrivez un texte.', 'Write something.', 'Escribe un texto.', 'اكتب نصًا.'], e_notmine: ['Ce service n\'est plus à vous.', 'This service is no longer yours.', 'Este servicio ya no es tuyo.', 'هذه الخدمة لم تعد لك.'], e_locked: ['Service déjà envoyé.', 'Service already sent.', 'Servicio ya enviado.', 'الخدمة أُرسلت بالفعل.'], e_x: ['Refusé par le serveur. Reprenez cette étape.', 'Refused by the server. Redo this step.', 'Rechazado por el servidor. Repite esta etapa.', 'رفضه الخادم. أعد هذه المرحلة.']
};
const IC = { cam: '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.8"/>', note: '<path d="M4 20l1-4L16 5l3 3L8 19zM14 7l3 3"/>', bill: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>', doc: '<path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6"/>', odo: '<path d="M4 17a8 8 0 1 1 16 0M12 17l4-5"/>', down: '<path d="m6 9 6 6 6-6"/>', chev: '<path d="m7 5 7 7-7 7M13 5l7 7-7 7"/>', star: '<path d="m12 2.500 2.900 6.200 6.800.8-5 4.600 1.300 6.700-6-3.300-6 3.300 1.300-6.700-5-4.600 6.800-.8z"/>', arr: '<path d="M5 12h14M13 6l6 6-6 6"/>', ok: '<path d="m4 12 5 5L20 6"/>', nav: '<path d="m3 11 18-8-8 18-2-8z"/>', phone: '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>' };
const I = n => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${IC[n]}</svg>`;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ---------- File d'envoi, une seule entrée par appareil : { uid, items } ---------- */
const idb = (mode, f) => new Promise((ok, ko) => { const o = indexedDB.open('sv_trip', 1); o.onupgradeneeded = () => o.result.createObjectStore('q'); o.onerror = () => ko(o.error); o.onsuccess = () => { const tx = o.result.transaction('q', mode), r = f(tx.objectStore('q')); tx.oncomplete = () => { o.result.close(); ok(r && r.result); }; tx.onerror = tx.onabort = () => { o.result.close(); ko(tx.error); }; }; });
const cidNew = () => { const a = crypto.getRandomValues(new Uint8Array(12)); return Date.now().toString(36) + '-' + [...a].map(x => x.toString(16).padStart(2, '0')).join(''); };

/* ---------- Photo : redressée et réduite avant l'envoi ---------- */
async function shrink(file) {
  let bmp; try { bmp = await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { bmp = await new Promise((ok, ko) => { const i = new Image(), u = URL.createObjectURL(file); i.onload = () => { ok(i); setTimeout(() => URL.revokeObjectURL(u), 1000); }; i.onerror = ko; i.src = u; }); }
  const w = bmp.width || bmp.naturalWidth, h = bmp.height || bmp.naturalHeight, k = Math.min(1, 1600 / Math.max(w, h)), c = document.createElement('canvas');
  c.width = Math.round(w * k); c.height = Math.round(h * k); const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(bmp, 0, 0, c.width, c.height); if (bmp.close) bmp.close();
  return c.toDataURL('image/jpeg', .82);
}

window.SVTrip = function (o) {   // o : { api, lang(), uid(), geo(), svc(ev), changed(), toast(m), maps(s), logged() }
  const T = (k, a, b) => { const r = X[k] || [k], s = r[L4.indexOf(o.lang())] || r[0]; return a === undefined ? s : s.replace('%a', a).replace('%b', b); };
  const RT = (k, a) => SVTask.T(k, o.lang(), a), N = n => SVTask.num(n, o.lang());
  let el = null, ev = null, t = null, Q = [], busy = false, net = true, timer = 0, F = {}, sheet = null, err = '', bye = false, far = null, shown = '', gen = 0;
  const calm = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
  const save = () => idb('readwrite', s => Q.length ? s.put({ uid: o.uid(), items: Q }, 'q') : s.delete('q')).catch(() => {});
  const flow = k => FLOW[k] || CAR;
  const form = (k = view().stage) => F[ev + '|' + k] || (F[ev + '|' + k] = {});

  /* État affiché = ce que le serveur sait + ce qui attend dans la file */
  function view() {
    const s = o.svc(ev), base = t && t.ev === ev ? t : null;
    const k0 = s && s.task ? s.task : null;   // sans réseau, l'étape connue vient de la liste du jour
    const v = base ? { ...base, recs: [...(base.recs || [])] } : { ev, kind: s ? s.kc : 'ville', stage: k0 ? k0.stage : 'start', status: k0 ? k0.status : 'run', flow: flow(s && s.kc), recs: [], snap: s || {}, km_start: null, km_end: null };
    try { if (base && base.cars) localStorage.setItem('sv_cars', JSON.stringify(base.cars)); else if (!base) v.cars = JSON.parse(localStorage.getItem('sv_cars') || '[]'); } catch (e) {}
    for (const q of Q) {
      if (q.ev !== ev) continue; const b = q.body, fl = v.flow, adv = k => { if (v.stage === k) v.stage = fl[fl.indexOf(k) + (k === 'odo_end' && v.recs.some(r => r.kind === 'car') ? 2 : 1)]; }, now = new Date(q.at).toISOString().slice(0, 19).replace('T', ' ');
      const kind = { expense: 'exp', send: 'sent', docs_done: 'docs' }[q.act] || q.act;
      v.recs.push({ id: 0, kind, at: now, wait: true, body: b.text || '', num: b.km ? +String(b.km).replace(/\D/g, '') : b.pax ? +b.pax : null, amount: b.amount ? Math.round(parseFloat(String(b.amount).replace(/\s/g, '').replace(',', '.')) * 100) : null, cur: 'MAD', cat: b.cat || '', data: b.checks || null, img: b.img || '' });
      if (q.act === 'start') { v.stage = fl[0]; v.started_at = now; } else if (q.act === 'docs_done') adv('docs'); else if (q.act === 'manifest' || q.act === 'odo_start' || q.act === 'car' || q.act === 'odo_end') adv(q.act); else if (q.act === 'arrive') adv('road');
      if ((q.act === 'odo_start' || q.act === 'car') && b.car) v.car = (v.cars || []).find(c => c.id === +b.car) || v.car;
      if (q.act === 'odo_start') v.km_start = +String(b.km).replace(/\D/g, ''); if (q.act === 'odo_end') v.km_end = +String(b.km).replace(/\D/g, '');
      if (q.act === 'send') { v.status = 'sent'; v.sent_at = now; if (b.stars) v.recs.push({ kind: 'rate', num: b.stars, at: now }); if (b.tip) v.recs.push({ kind: 'tip', amount: Math.round(parseFloat(String(b.tip).replace(/\s/g, '').replace(',', '.')) * 100), cur: b.cur, at: now }); }
    }
    return v;
  }
  async function push(act, body = {}) {
    Q.push({ ev, act, body, cid: cidNew(), at: Date.now() }); draw(); await save(); flush(); o.changed(true);
  }
  async function flush() {
    if (busy || !Q.length) return; busy = true; clearTimeout(timer); chip(); const me = gen;   // gen change quand la personne change : une réponse tardive est alors ignorée
    while (Q.length && me === gen) {
      const q = Q[0];
      try {
        const r = await o.api('task', { ev: q.ev, act: q.act, cid: q.cid, ago: Math.round((Date.now() - q.at) / 1000), dv: 3, ...q.body });
        if (me !== gen) return; net = true; Q.shift(); await save(); if (q.ev === ev) t = r.task; if (!Q.length) o.changed();
      } catch (e) {
        if (me !== gen) return; if (e.message === 'auth') { busy = false; return; }
        if (!e.http || e.http >= 500 || e.http === 429) { net = false; timer = setTimeout(flush, 5000); break; }
        Q = Q.filter(x => x.ev !== q.ev); await save(); if (q.act === 'odo_start' || q.act === 'odo_end') F[q.ev + '|' + q.act] = { img: q.body.img, km: q.body.km, car: q.body.car }; else if (q.act === 'car') F[q.ev + '|car'] = { checks: q.body.checks, text: q.body.text, img: q.body.img, car: q.body.car }; err = X['e_' + e.msg] ? T('e_' + e.msg) : T('e_x'); if (q.ev === ev) { await pull(); if (el) shown = ''; } else o.toast(err); o.changed();
      }
    }
    busy = false; chip(); if (el) draw();
  }
  addEventListener('online', () => { net = true; flush(); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) flush(); });
  async function pull() { try { const me = gen, r = await o.api('task?dv=3&ev=' + encodeURIComponent(ev)); if (me !== gen) return; if (r.task.ev === ev) t = r.task; net = true; } catch (e) { if (e.http === 404 || e.http === 403) t = null; else if (!e.http && e.message !== 'auth') net = false; } }

  /* ---------- Curseur « glissez pour… » ---------- */
  const slider = (id, label, cls) => `<div class="sl ${cls || ''}" data-sl="${id}"><span class="sl-f"></span><span class="sl-l">${esc(label)}</span><button type="button" class="sl-k" aria-label="${esc(label)}">${I('chev')}</button></div>`;
  function bindSlide(host) {
    let d = null;
    const rtl = () => document.documentElement.dir === 'rtl' ? -1 : 1;
    const set = (s, x) => { s.style.setProperty('--x', x * rtl() + 'px'); s.style.setProperty('--p', d ? Math.min(1, x / d.max) : 0); };
    host.addEventListener('pointerdown', e => { const k = e.target.closest('.sl-k'); if (!k) return; const s = k.parentNode; if (s.classList.contains('done')) return; d = { s, k, x: e.clientX, max: s.clientWidth - k.offsetWidth - 10, v: 0 }; try { k.setPointerCapture(e.pointerId); } catch (x) {} s.classList.add('drag'); });
    host.addEventListener('pointermove', e => { if (!d) return; d.v = Math.max(0, Math.min(d.max, (e.clientX - d.x) * rtl())); set(d.s, d.v); });
    const up = () => { if (!d) return; const { s, v, max } = d; s.classList.remove('drag'); if (v > max * .8) { set(s, max); d = null; fire(s); } else { set(s, 0); d = null; s.style.setProperty('--p', 0); } };
    host.addEventListener('pointerup', up); host.addEventListener('pointercancel', () => { if (d) { d.v = 0; up(); } });
    host.addEventListener('keydown', e => { const k = e.target.closest && e.target.closest('.sl-k'); if (k && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); fire(k.parentNode); } });
    host.addEventListener('click', e => { const k = e.target.closest('.sl-k'); if (k) { e.preventDefault(); e.stopPropagation(); if (e.detail === 0 && !k.parentNode.classList.contains('done')) fire(k.parentNode); } });   // lecteur d'écran : l'activation vaut le geste
    function fire(s) { if (s.classList.contains('done')) return; s.classList.add('done'); if (navigator.vibrate) try { navigator.vibrate(18); } catch (x) {} const id = s.dataset.sl; setTimeout(() => id === 'end' ? finish() : start(id), calm() ? 0 : 220); }
  }
  async function start(id) { const g = await quick(); if (ev !== id) t = null; ev = id; push('start', g); open(id, true); }
  /* la position ne fait jamais attendre plus de 2,5 s */
  const quick = () => o.proxy && o.proxy() ? Promise.resolve({}) : Promise.race([o.geo().then(p => p ? { lat: p.lat, lng: p.lng } : {}).catch(() => ({})), new Promise(r => setTimeout(() => r({}), 2500))]);
  const dist = (a, b, c, d) => { const r = Math.PI / 180, x = Math.sin((c - a) * r / 2) ** 2 + Math.cos(a * r) * Math.cos(c * r) * Math.sin((d - b) * r / 2) ** 2; return 12742000 * Math.asin(Math.min(1, Math.sqrt(x))); };
  async function finish(force) {
    const v = view(), s = o.svc(ev) || {}, g = force ? far.g : await quick(); if (!el) return;
    if (!force && g.lat && s.tlat != null) { const m = dist(g.lat, g.lng, s.tlat, s.tlng); if (m > 1500) { far = { g, m }; shown = ''; draw(); return; } }
    far = null; if (v.stage === 'road') push('arrive', g);
  }

  /* ---------- Écrans ---------- */
  const mascot = c => c && c.emoji ? `<p class="mascot"><b aria-hidden="true">${esc(c.emoji)}</b><span>${esc(T('mascot'))}<small dir="ltr">${esc(c.plate)}</small></span></p>` : '';
  const cam = (k, label, small) => { const f = form(sheet || undefined), odo = k === 'odo'; if (odo) k = ''; const img = f[k || 'img'], hint = odo ? T('frame') : sheet === 'photo' ? T('shoot') : sheet === 'doc' ? T('h_doc') : T('h_manifest'); return `<label class="cam ${img ? 'has' : ''} ${small ? 'sm' : ''}">${img ? `<img src="${img}" alt=""><span class="rt">${esc(T('again'))}</span>` : small ? `${I('cam')}<b>${esc(label || T('shoot'))}</b>` : `<i></i><i></i><i></i><i></i><p>${esc(hint)}</p>`}<input type="file" accept="image/*" capture="environment" data-cam="${k || 'img'}" aria-label="${esc(label || T('shoot'))}"></label>`; };
  const kmIn = (v, end) => { const f = form(sheet || undefined), n = +String(f.km || '').replace(/\D/g, ''); return `<label class="kmf"><input inputmode="numeric" data-f="km" autocomplete="off" maxlength="9" placeholder="0" aria-label="${esc(T('km'))}" value="${esc(f.km || '')}"><b>km</b></label>${end && v.km_start != null ? `<p class="tr-h" data-kmt>${esc(n > v.km_start ? T('km_trip', N(n - v.km_start)) : T('km_was', N(v.km_start)))}</p>` : ''}`; };
  function recRow(r) {
    const l = o.lang();
    const tx = r.kind === 'collab' ? T('collab') + ' · ' + SVTask.money(r.amount, 'MAD', l) : r.kind === 'exp' ? RT(r.cat) + ' · ' + SVTask.money(r.amount, 'MAD', l) : r.kind === 'photo' ? T('photo') : r.kind === 'comment' ? r.body : r.kind === 'manifest' ? T('manifest') : RT(r.kind) + (r.num ? ' · ' + N(r.num) + ' km' : '');
    return `<li><time>${esc(SVTask.hm(r.done || r.at, l))}</time><span><b>${esc(tx)}</b>${r.body && r.kind !== 'comment' ? `<small>${esc(r.body)}</small>` : ''}</span>${r.img ? `<button type="button" class="tr-th" data-zoom="${esc(r.img)}"><img src="${esc(r.img)}" alt=""></button>` : r.file ? `<button type="button" class="tr-th" data-zoom=""><img data-fid="${r.file}" alt=""></button>` : ''}</li>`;
  }
  const tiles = (v, l) => `<div class="tr-ti${l.length > 3 ? ' t4' : ''}">${l.map(([k, i]) => `<button type="button" data-sheet="${k}">${I(i)}<b>${esc(T(k))}</b></button>`).join('')}</div>`;
  const cm = v => v.kind === 'exc' ? [['collab', 'bill']] : [];   // la commission de collaboration : excursions et attractions seulement, jamais les trajets
  const sent = v => { const r = v.recs.filter(x => /^(photo|comment|exp|collab|manifest|odo_start|odo_end)$/.test(x.kind)); return r.length ? `<ol class="tr-l">${r.slice().reverse().map(recRow).join('')}</ol><p class="tr-k">${esc(T('kept'))}</p>` : ''; };
  function sheetHtml(v) {
    const f = form(sheet); let b = '', title = sheet === 'doc' ? (f.n === 'wed' ? T('wed') : T('guest', f.n)) : T(sheet);
    if (sheet === 'doc') b = cam('img') + `<p class="tr-h">${esc(T('docs_priv'))}</p>`;
    if (sheet === 'photo') b = cam('img') + `<textarea rows="2" maxlength="600" data-f="text" placeholder="${esc(T('say'))}">${esc(f.text || '')}</textarea>`;
    if (sheet === 'manifest') b = cam('img');
    if (sheet === 'odo') b = mascot(v.car) + cam('odo') + kmIn(v, true);
    if (sheet === 'note') b = `<textarea rows="4" maxlength="600" data-f="text" placeholder="${esc(T('write'))}">${esc(f.text || '')}</textarea>`;
    if (sheet === 'collab') b = `<p class="tr-h">${esc(T('collab_h'))}</p><input class="ln" maxlength="80" data-f="text" placeholder="${esc(T('collab_c'))}" value="${esc(f.text || '')}"><label class="kmf"><input inputmode="decimal" data-f="amount" autocomplete="off" maxlength="10" placeholder="0" aria-label="${esc(T('collab_a'))}" value="${esc(f.amount || '')}"><b>MAD</b></label>`;
    if (sheet === 'exp') b = `<div class="ch">${EXP.map(k => `<button type="button" data-set="cat:${k}" aria-pressed="${f.cat === k}">${esc(RT(k))}</button>`).join('')}</div><label class="kmf"><input inputmode="decimal" data-f="amount" autocomplete="off" maxlength="10" placeholder="0" aria-label="${esc(T('amount'))}" value="${esc(f.amount || '')}"><b>MAD</b></label>${cam('img', T('ticket'), 1)}<input class="ln" maxlength="300" data-f="text" placeholder="${esc(T('say'))}" value="${esc(f.text || '')}">`;
    return `<div class="tr-sb" data-shut></div><section class="tr-s" role="dialog" aria-label="${esc(title)}"><h2>${esc(title)}</h2>${b}<p class="tr-e" role="alert">${esc(err)}</p><div class="tr-2"><button type="button" class="bt ghost" data-shut>${esc(T('cancel'))}</button><button type="button" class="bt go" data-add>${esc(T('add'))}</button></div></section>`;
  }
  const head = (v, title) => `<div class="tr-hd"><h1>${esc(title)}</h1><span>${esc(T('of', v.flow.indexOf(v.stage) + 1, v.flow.length))}</span></div>`;
  /* ce que chaque étape faite a laissé, lu sur la feuille rangée derrière */
  const name = (v, k) => k === 'start' ? T('s_start') : k === 'sent' ? T('s_sent') : T(k === 'road' && (v.kind === 'ci' || v.kind === 'co') ? 't_stay' : 't_' + k);
  function left(v, k) {
    const last = x => v.recs.filter(r => r.kind === x).pop(), s = last('start');
    if (k === 'start') return s || v.started_at ? SVTask.hm(s ? s.done || s.at : v.started_at, o.lang()) : '';
    if (k === 'manifest') return T('got');
    if (k === 'docs') { const d = last('docs'); return d && d.num ? T('docs_n', d.num) : T('got'); }
    if (k === 'odo_start' || k === 'odo_end') { const n = k === 'odo_start' ? v.km_start : v.km_end; return n != null ? N(n) + ' km' : ''; }
    if (k === 'car') { const c = last('car'), w = c && c.data ? Math.max(0, ...Object.values(c.data)) : -1; return w < 0 ? '' : w ? RT('c' + w) : T('good'); }
    if (k === 'road') { const n = v.recs.filter(r => /^(photo|comment|exp)$/.test(r.kind)).length; return n ? (n > 1 ? T('added', n) : T('added', n).replace(/s$/, '')) : ''; }
    if (k === 'close') { const p = last('tip'); return p && p.amount ? SVTask.money(p.amount, p.cur, o.lang()) : ''; }
    return '';
  }

  /* Dernier contrôle avant d'envoyer : comment le client a payé. Le serveur vérifie tout ; ici on ne propose que ce qui est possible. */
  function payCard(s, f) {
    const p = s && s.pay ? s.pay : null, known = !!(p && p.known), settled = known && p.due === 0, cu = p ? p.cur : 'MAD', m = f.pm;
    const hint = !p ? '' : settled ? T(p.full ? 'pay_h_full' : 'pay_h_done') : known ? T('pay_h_due', SVTask.money(p.due, cu, o.lang())) : T('pay_h_unk');
    const chip = (k, on) => `<button type="button" data-set="pm:${k}" aria-pressed="${m === k}" ${on === false ? 'disabled' : ''}>${esc(RT('pay_' + k))}</button>`;
    if ((m === 'cash' || m === 'card') && f.pamt === undefined && known) f.pamt = String(p.due / 100).replace('.', ',');
    return `<div class="tr-c tr-pay"><h2>${esc(RT('pay'))}<small>${esc(T('pay_last'))}</small></h2>${hint ? `<p class="tr-h">${esc(hint)}</p>` : ''}`
      + `<div class="ch" role="radiogroup" aria-label="${esc(RT('pay'))}">${settled ? '' : chip('cash') + chip('card')}${chip('online', !p || settled)}${p && !known ? chip('none') : ''}</div>`
      + (m === 'cash' || m === 'card' ? `<label class="kmf"><input inputmode="decimal" data-f="pamt" maxlength="9" placeholder="0" aria-label="${esc(T('pay_amt'))}" value="${esc(f.pamt || '')}"><b>${esc(cu)}</b></label>` : '')
      + (settled ? '' : `<button type="button" class="tr-np" data-set="pm:unpaid" aria-pressed="${m === 'unpaid'}">${esc(RT('pay_unpaid'))}</button>`)
      + (m === 'unpaid' ? `<input class="ln" maxlength="300" data-f="ptext" placeholder="${esc(T('pay_why'))}" value="${esc(f.ptext || '')}">` : '') + `</div>`;
  }
  function body(v) {
    if (!t && !o.svc(ev) && !Q.some(q => q.ev === ev)) return [`<p class="tr-h">${esc(RT('loading'))}</p>`, ''];
    const s = o.svc(ev) || v.snap || {}, f = form(v.stage), st = v.stage, stay = v.kind === 'ci' || v.kind === 'co'; let h = '', foot = '';
    if (v.status === 'sent' || v.status === 'ok') {
      h = `<div class="tr-ok"><span class="tr-ck">${I('ok')}</span><h1>${esc(T(v.status === 'ok' ? 'ok_t' : 'sent_t'))}</h1>${v.status === 'sent' ? `<p>${esc(T('sent_s'))}</p>` : ''}</div>` + (Q.some(q => q.ev === ev) ? '' : `<div class="tr-rec">${SVTask.record(v, { lang: o.lang(), lazy: true })}</div>`);
      return [h, `<button type="button" class="bt big" data-min>${esc(T('close'))}</button>`];
    }
    if (v.status === 'back') {
      h = `<h1>${esc(T('back_t'))}</h1><p class="tr-nb">${esc(v.note || '')}</p>` + tiles(v, [...(v.flow.includes('manifest') ? [['manifest', 'doc']] : []), ...(v.flow.includes('odo_end') ? [['odo', 'odo']] : []), ['photo', 'cam'], ['exp', 'bill'], ['note', 'note']]) + sent(v);
      return [h, `<button type="button" class="bt big go" data-send>${esc(T('resend'))}</button>`];
    }
    if (st === 'start') return [`<h1 class="${s.time ? '' : 'wd'}">${esc(s.time || SVTask.klab(v.kind, o.lang()))}</h1><p class="tr-r">${esc(SVTask.title({ kind: v.kind, snap: s }))}</p><p class="tr-h">${esc([s.client, s.pax ? s.pax + ' ' + RT('pax') : ''].filter(Boolean).join(' · '))}</p>`, slider(ev, T('slide_go'))];
    if (st === 'road') {
      const u = o.svc(ev) && !stay ? o.maps(o.svc(ev)) : '', ph = s.phone ? String(s.phone).replace(/[^\d+]/g, '') : '';
      h = head(v, T(stay ? 't_stay' : 't_road')) + `<p class="tr-r">${esc(stay ? SVTask.title({ kind: v.kind, snap: s }) : (v.kind === 'exc' ? s.label : s.to) || '')}</p><p class="tr-h">${esc([s.client, s.pax ? s.pax + ' ' + RT('pax') : ''].filter(Boolean).join(' · '))}</p>`
        + `<div class="tr-go">${u ? `<a class="bt gm" href="${esc(u)}" target="_blank" rel="noopener">${I('nav')} ${esc(T('itin'))}</a>` : ''}${ph ? `<a class="bt ghost" href="tel:${esc(ph)}">${I('phone')}<span>${esc(T('call'))}</span></a>` : ''}</div>` + tiles(v, [['photo', 'cam'], ['exp', 'bill'], ['note', 'note'], ...cm(v)]) + sent(v);
      return [h, far ? `<div class="tr-far"><b>${esc(T('far_t', far.m < 10000 ? N(Math.round(far.m / 100) / 10) + ' km' : N(Math.round(far.m / 1000)) + ' km'))}</b><div class="tr-2"><button type="button" class="bt ghost" data-farno>${esc(T('far_no'))}</button><button type="button" class="bt fin" data-fargo>${esc(T('far_go'))}</button></div></div>` : slider('end', T('slide_end'), 'end')];
    }
    h = head(v, T('t_' + st)); foot = `<button type="button" class="bt big go" ${/^(manifest|odo_)/.test(st) && !f.img ? `data-shoot>${esc(T('shoot'))}` : `data-next>${esc(T('next'))}`}</button>`;
    if (st === 'manifest') h += cam();
    if (st === 'docs') {
      const D = docState(v), pax = Math.min(TOPAX, Math.max(1, +f.pax || D.pax)), ids = Array.from({ length: pax }, (_, i) => i + 1), miss = ids.filter(n => !D.ids.has(n)), noWed = D.cq && f.couple === '1' && !D.wed;
      h += `<p class="tr-h">${esc(T('h_docs'))}</p><div class="ch" role="group" aria-label="${esc(T('pax_n'))}"><button type="button" data-pax="-1" aria-label="−">−</button><span class="tr-px">${N(pax)} · ${esc(T('pax_n'))}</span><button type="button" data-pax="1" aria-label="+">+</button></div>`
        + `<div class="ch">${ids.map(n => `<button type="button" data-doc="${n}" aria-pressed="${D.ids.has(n)}">${D.ids.has(n) ? '✓ ' : ''}${esc(T('guest', N(n)))}</button>`).join('')}</div>`
        + `${D.cq ? `<h2 class="tr-q">${esc(T('couple_q'))}</h2><div class="ch" role="radiogroup"><button type="button" data-set="couple:1" aria-pressed="${f.couple === '1'}">${esc(T('yes'))}</button><button type="button" data-set="couple:0" aria-pressed="${f.couple === '0'}">${esc(T('no'))}</button></div>` : ''}`
        + (D.cq && f.couple === '1' ? `<div class="ch"><button type="button" data-doc="wed" aria-pressed="${D.wed}">${D.wed ? '✓ ' : ''}${esc(T('wed'))}</button></div>` : '')
        + (miss.length || noWed ? `<textarea rows="2" maxlength="300" data-f="text" placeholder="${esc(T('docs_why'))}">${esc(f.text || '')}</textarea>` : '') + `<p class="tr-h">${esc(T('docs_priv'))}</p>`;
      foot = `<button type="button" class="bt big go" data-next>${esc(T('next'))}</button>`;
    }
    if (st === 'odo_start') { const cs = v.cars || []; h += (cs.length ? `<div class="ch car">${cs.map(c => `<button type="button" data-set="car:${c.id}" aria-pressed="${+f.car === c.id}"><b dir="ltr">${c.emoji ? esc(c.emoji) + ' ' : ''}${esc(c.plate)}</b>${c.label ? `<small>${esc(c.label)}</small>` : ''}</button>`).join('')}</div>` : t ? `<p class="tr-h">${esc(T('nocar'))}</p>` : '') + mascot(cs.find(c => c.id === +f.car)) + cam('odo') + kmIn(v); }
    if (st === 'odo_end') h += mascot(v.car) + cam('odo') + kmIn(v, true);
    if (st === 'car') {
      const cs = v.cars || [], sel = +f.car || (v.car && v.car.id) || 0, s1 = (cs.find(c => c.id === sel) || {}).state;
      if (s1 && !Object.keys(f.checks || {}).length) { f.checks = { ...s1.checks }; f.text = s1.note || ''; f.from = s1.at; }   // le dernier état de la voiture, à confirmer
      if (cs.length > 1) h += `<div class="ch car">${cs.map(c => `<button type="button" data-set="car:${c.id}" aria-pressed="${sel === c.id}"><b dir="ltr">${c.emoji ? esc(c.emoji) + ' ' : ''}${esc(c.plate)}</b>${c.label ? `<small>${esc(c.label)}</small>` : ''}</button>`).join('')}</div>`; else if (v.car) h += `<p class="vone"><b dir="ltr">${v.car.emoji ? esc(v.car.emoji) + ' ' : ''}${esc(v.car.plate)}</b>${v.car.label ? ' · ' + esc(v.car.label) : ''}</p>`;
      if (f.from) h += `<p class="tr-h">${esc(T('from_state', new Date(f.from.replace(' ', 'T') + 'Z').toLocaleDateString(o.lang(), { day: 'numeric', month: 'long' })))}</p>`;
      const c = f.checks || (f.checks = {}), bad = CHECKS.some(k => c[k] === 2), rest = CHECKS.find(k => c[k] === undefined), at = f.at !== undefined ? f.at : rest || '';   // la lumière est sur un seul point ; les autres attendent
      h += `<ul class="ck3">${CHECKS.map(k => `<li class="${k === at ? 'f' : c[k] !== undefined ? 'd' : ''}"><button type="button" class="ck-n" data-at="${k}" ${k === at ? 'aria-current="true"' : ''}><span>${esc(RT(k))}</span>${k !== at && c[k] !== undefined ? `<em class="c${c[k]}">${esc(RT('c' + c[k]))}</em>` : ''}</button>${k === at ? `<div role="radiogroup" aria-label="${esc(RT(k))}">${[0, 1, 2].map(n => `<button type="button" role="radio" class="c${n}" data-chk="${k}:${n}" aria-checked="${c[k] === n}">${esc(RT('c' + n))}</button>`).join('')}</div>` : ''}</li>`).join('')}</ul>${bad || f.text ? `<textarea rows="2" maxlength="600" data-f="text" placeholder="${esc(T('prob'))}">${esc(f.text || '')}</textarea>${cam('img', T('shoot_o'), 1)}` : ''}`;
      if (rest) foot = `<button type="button" class="bt big go" data-allgood>${esc(T('good'))}</button>`; else if (f.from) foot = `<button type="button" class="bt big go" data-next>${esc(T('confirm_state'))}</button>`;
    }
    if (st === 'close') {
      const cu = f.cur || 'MAD';
      h += payCard(s, f) + `<div class="tr-c"><h2>${esc(T('tip'))}<small>${esc(T('tip_n'))}</small></h2><div class="tp"><label class="kmf"><input inputmode="decimal" data-f="tip" maxlength="8" placeholder="0" aria-label="${esc(T('tip'))}" value="${esc(f.tip || '')}"><b data-cur>${cu}</b></label><div class="ch">${CUR.map(c => `<button type="button" data-set="cur:${c}" aria-pressed="${cu === c}">${c}</button>`).join('')}</div></div></div>`
        + `<div class="tr-c"><h2>${esc(T('rate'))}</h2><div class="stars" role="radiogroup" aria-label="${esc(T('rate'))}">${[1, 2, 3, 4, 5].map(n => `<button type="button" role="radio" aria-checked="${+f.stars === n}" class="${n <= (f.stars || 0) ? 'on' : ''}" data-star="${n}" aria-label="${n} / 5">${I('star')}</button>`).join('')}</div><input class="ln" maxlength="600" data-f="text" placeholder="${esc(T('say'))}" value="${esc(f.text || '')}"></div>`
        + tiles(v, [['exp', 'bill'], ['photo', 'cam'], ['note', 'note'], ...cm(v)]) + sent(v);
      foot = `<button type="button" class="bt big go" data-send>${esc(T('send'))}</button>`;
    }
    return [h, foot];
  }
  function chip() {
    const c = el && el.querySelector('.tr-n'); if (!c) return; const n = Q.length;
    c.className = 'tr-n' + (n ? (net ? ' on' : ' on off') : ''); c.textContent = n ? (net ? T('q_send') : T('q_wait', n)) : '';
  }
  function draw() {
    if (!el) return; const v = view(), key = [v.stage, v.status, v.recs.length, sheet, !!far, bye, o.lang(), v.cars ? v.cars.length : 0, t ? 1 : 0, Q.length ? 1 : 0].join('|'), step = v.stage + v.status, i = v.flow.indexOf(v.stage);
    const fresh = shown !== key; chip(); if (!fresh) return; const moved = !shown || shown.split('|').slice(0, 2).join('') !== step; shown = key;
    el.style.setProperty('--k', SVTask.kcol(v.kind)); el.classList.toggle('kl', v.kind === 'ci'); el.style.setProperty('--kt', v.kind === 'ci' ? '#1a1208' : '#fff');
    const live = v.status === 'run' && i >= 0;
    const all = ['start', ...v.flow], at = live ? i + 1 : v.status === 'sent' || v.status === 'ok' ? all.length : 0, s0 = o.svc(ev) || v.snap || {}, w = el.querySelector('.tr-w');
    el.querySelector('.tr-x span').textContent = [o.proxy && o.proxy() && s0.who ? T('for_drv', s0.who) : '', s0.time, SVTask.title({ kind: v.kind, snap: s0 }).split(' → ').pop()].filter(Boolean).join('  ');
    const ghost = moved && at > 0 && !calm() && w.animate && w.querySelector('.tr-b').firstChild ? w.cloneNode(true) : null;
    el.querySelector('.tr-bk').innerHTML = all.slice(Math.max(0, at - 2), at).map((k, n, l) => `<div class="s${l.length - n}"><span>${I('ok')}${esc(name(v, k))}</span><b>${esc(left(v, k))}</b></div>`).join(''); el.dataset.bk = Math.min(2, at);
    const nx = live ? all[at + 1] || 'sent' : ''; el.querySelector('.tr-nx').textContent = nx ? name(v, nx) : ''; el.classList.toggle('dk', v.stage === 'start' && v.status === 'run'); el.classList.toggle('end', !nx);
    const [b, f] = body(v), m = el.querySelector('.tr-b'), top = m.scrollTop;
    m.innerHTML = b + (err && !sheet ? `<p class="tr-e" role="alert">${esc(err)}</p>` : ''); el.querySelector('.tr-f').innerHTML = f;
    if (moved) { m.scrollTop = 0; if (ghost) {   // la feuille faite recule dans l'ombre, la suivante monte dans la lumière
      const ez = 'cubic-bezier(.2,.85,.2,1)', deck = w.parentNode; ghost.className = 'tr-w tr-gh'; ghost.setAttribute('aria-hidden', 'true'); ghost.inert = true; deck.appendChild(ghost);   // après la vraie feuille : elle seule répond aux sélecteurs
      ghost.animate([{ transform: 'none', opacity: 1, filter: 'brightness(1)' }, { transform: 'translateY(-38px) scale(.945)', opacity: 0, filter: 'brightness(.2)' }], { duration: 420, easing: ez, fill: 'forwards' }).onfinish = () => ghost.remove();
      w.animate([{ transform: `translateY(${Math.max(0, w.offsetHeight - 20)}px)` }, { transform: 'none' }], { duration: 560, easing: ez });
    } const h1 = m.querySelector('h1'); if (h1 && !sheet) { h1.tabIndex = -1; h1.focus({ preventScroll: true }); } } else m.scrollTop = top;
    const z = el.querySelector('.tr-z'), was = z.firstChild; if (sheet) { z.innerHTML = sheetHtml(v); z.classList.add('on'); if (!was && !calm()) { const q = z.querySelector('.tr-s'); q.animate([{ transform: 'translateY(100%)' }, { transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.22,.8,.24,1)' }); } } else { z.classList.remove('on'); z.innerHTML = ''; }
  }
  const again = () => { shown = shown ? shown + '~' : ''; draw(); };   // même étape, contenu modifié : pas d'animation
  const fail = m => { err = T(m); const p = el.querySelector(sheet ? '.tr-z .tr-e' : '.tr-b .tr-e'); if (p) p.textContent = err; else again(); const q = el.querySelector(sheet ? '.tr-z .tr-e' : '.tr-b .tr-e'); if (q) q.scrollIntoView({ block: 'nearest', behavior: calm() ? 'auto' : 'smooth' }); if (navigator.vibrate) try { navigator.vibrate([30, 40, 30]); } catch (x) {} };
  const TOPAX = 20;
  /* Ce qui est déjà envoyé (le serveur) ou attend dans la file ; jamais une image */
  const docState = v => { const b = v.docs || { ids: [], wed: false }, ids = new Set(b.ids || []); let wed = !!b.wed; for (const q of Q) if (q.ev === ev && q.act === 'doc') { if (q.body.ty === 'wed') wed = true; else ids.add(+q.body.n); } return { ids, wed, cq: !!b.couple_q, pax: +((o.svc(ev) || v.snap || {}).pax) || 2 }; };
  const kmN = f => +String(f.km || '').replace(/\D/g, '');
  async function next() {
    const v = view(), st = v.stage, f = form(st); err = '';
    if (st === 'manifest') { if (!f.img) return fail('e_img_none'); await push('manifest', { img: f.img }); }
    else if (st === 'docs') {
      const D = docState(v), pax = Math.min(TOPAX, Math.max(1, +f.pax || D.pax)), miss = Array.from({ length: pax }, (_, i) => i + 1).filter(n => !D.ids.has(n)), short = miss.length || (D.cq && f.couple === '1' && !D.wed);
      if (D.cq && f.couple === undefined) return fail('e_docs_couple'); if (short && (f.text || '').trim().length < 3) return fail(miss.length ? 'e_docs_miss' : 'e_docs_wed');
      await push('docs_done', { pax: String(pax), couple: D.cq && f.couple === '1', text: short ? f.text.trim() : '' });
    } else if (st === 'odo_start' || st === 'odo_end') {
      if (st === 'odo_start' && (v.cars || []).length && !f.car) return fail('e_car_pick'); if (!f.img) return fail('e_img_none'); if (!kmN(f)) return fail('e_km'); if (st === 'odo_end' && v.km_start != null && kmN(f) < v.km_start) return fail('e_km_less');
      if (st === 'odo_start') goodbye(); await push(st, { km: String(kmN(f)), img: f.img, ...(f.car ? { car: +f.car } : {}) });
    } else if (st === 'car') {
      if (!CHECKS.every(k => [0, 1, 2].includes((f.checks || {})[k]))) return fail('e_checks'); if (CHECKS.some(k => f.checks[k] === 2) && !(f.text || '').trim()) return fail('e_car_note');
      await push('car', { checks: f.checks, text: f.text || '', ...(f.img ? { img: f.img } : {}), ...(f.car ? { car: +f.car } : {}) });
    }
    delete F[ev + '|' + st];
  }
  function goodbye() {
    const d = document.createElement('div'); d.className = 'tr-bye'; d.setAttribute('role', 'status');
    d.innerHTML = `<b>${esc(T('bye'))}</b>`; el.appendChild(d);
    setTimeout(() => { d.classList.add('off'); setTimeout(() => d.remove(), 450); }, calm() ? 900 : 1900);
  }
  async function add() {
    const v = view(), f = form(sheet), k = sheet; err = '';
    if (k === 'doc') { if (!f.img) return fail('e_img_none'); const n = f.n, img = f.img; delete F[ev + '|doc']; sheet = null; return push('doc', n === 'wed' ? { n: 1, ty: 'wed', img } : { n: +n, ty: 'id', img }); }   // la photo part dans la file et nulle part ailleurs
    if (k === 'photo' || k === 'manifest') { if (!f.img) return fail('e_img_none'); }
    if (k === 'note' && !(f.text || '').trim()) return fail('e_text');
    if (k === 'odo') { if (!f.img) return fail('e_img_none'); if (!kmN(f)) return fail('e_km'); if (v.km_start != null && kmN(f) < v.km_start) return fail('e_km_less'); }
    if (k === 'exp') { if (!f.cat) f.cat = 'other'; if (!/^\d{1,7}([.,]\d{1,2})?$/.test(String(f.amount || '').replace(/\s/g, '')) || !parseFloat(String(f.amount).replace(',', '.'))) return fail('e_amount'); if (!f.img && f.cat !== 'parking') return fail('e_img_none'); }
    if (k === 'collab') { if ((f.text || '').trim().length < 2) return fail('e_collab_concept'); const a = parseFloat(String(f.amount || '').replace(/\s/g, '').replace(',', '.')); if (!/^\d{1,7}([.,]\d{1,2})?$/.test(String(f.amount || '').replace(/\s/g, '')) || !(a >= 1)) return fail('e_collab_amount'); }
    const b = { img: f.img, text: (f.text || '').trim() }; if (!b.img) delete b.img; if (k === 'collab') b.amount = String(f.amount).replace(/\s/g, ''); if (k === 'exp') { b.cat = f.cat; b.amount = String(f.amount).replace(/\s/g, ''); } if (k === 'odo') b.km = String(kmN(f));
    delete F[ev + '|' + k]; sheet = null; await push({ photo: 'photo', manifest: 'manifest', odo: 'odo_end', note: 'comment', exp: 'expense', collab: 'collab' }[k], b);
  }
  async function sendAll() {
    const v = view(), back = v.status === 'back', f = back ? {} : form('close'); err = ''; const tip = String(f.tip || '').replace(/\s/g, ''), pay = {};
    if (tip && !/^\d{1,7}([.,]\d{1,2})?$/.test(tip)) return fail('e_amount');
    if (!back) {   // le paiement est la dernière vérification : sans lui, rien ne part
      const m = f.pm, a = String(f.pamt || '').replace(/\s/g, ''); if (!m) return fail('e_pay');
      if ((m === 'cash' || m === 'card') && a && !/^\d{1,7}([.,]\d{1,2})?$/.test(a)) return fail('e_amount');
      if (m === 'unpaid' && !(f.ptext || '').trim()) return fail('e_pay_text');
      pay.pay = m; if (m === 'cash' || m === 'card') pay.pay_amount = a; if (m === 'unpaid') pay.pay_text = (f.ptext || '').trim();
    }
    const g = await quick(); await push('send', { tip, cur: f.cur || 'MAD', stars: +f.stars || 0, text: (f.text || '').trim(), ...pay, ...g }); delete F[ev + '|close'];
  }

  /* ---------- Ouverture ---------- */
  async function open(id, quiet) {
    if (el && ev === id) return; if (ev !== id) t = null; ev = id; far = null; sheet = null; err = ''; shown = '';
    if (!el) {
      el = document.createElement('div'); el.className = 'trip'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true');
      el.innerHTML = `<header><button type="button" class="tr-x" data-min aria-label="${esc(T('min'))}">${I('down')}<span></span></button><div class="tr-n" role="status"></div></header><div class="tr-d"><div class="tr-bk"></div><div class="tr-w"><main class="tr-b"></main><footer class="tr-f"></footer></div><div class="tr-nx" aria-hidden="true"></div></div><div class="tr-z"></div>`;
      document.body.appendChild(el); bindSlide(el); wire(); if (window.ResizeObserver) new ResizeObserver(x => { if (el) el.classList.toggle('low', x[0].contentRect.height < 700); }).observe(el); if (!calm()) el.animate([{ transform: 'translateY(100%)' }, { transform: 'none' }], { duration: 340, easing: 'cubic-bezier(.22,.8,.24,1)' });
    }
    history.replaceState(null, '', '/app?trip=' + encodeURIComponent(id));   // si Android ferme l'app pendant la photo, elle rouvre ici
    draw(); if (!quiet) { await pull(); if (el && ev === id) { if (!t && !o.svc(id) && net) return shut(); again(); } }
  }
  function shut() { if (!el) return; const x = el; el = null; sheet = null; far = null; history.replaceState(null, '', '/app'); if (calm() || !x.animate) x.remove(); else x.animate([{ transform: 'none' }, { transform: 'translateY(100%)' }], { duration: 260, easing: 'ease-in', fill: 'forwards' }).onfinish = () => x.remove(); o.changed(); }
  function wire() {
    el.addEventListener('click', e => {
      const b = e.target.closest('button,[data-shut]'); if (!b) return; const d = b.dataset;
      if (d.min !== undefined) shut(); else if (d.next !== undefined) next(); else if (d.shoot !== undefined) { const q = el.querySelector('.tr-b [data-cam]'); if (q) q.click(); } else if (d.add !== undefined) add(); else if (d.send !== undefined) { b.disabled = true; sendAll().finally(() => { b.disabled = false; }); }
      else if (d.doc) { sheet = 'doc'; const g = form('doc'); g.n = d.doc; delete g.img; err = ''; draw(); }
      else if (d.pax) { const g = form(), D = docState(view()); g.pax = Math.min(TOPAX, Math.max(1, (+g.pax || D.pax) + +d.pax)); err = ''; again(); }
      else if (d.shut !== undefined) { sheet = null; err = ''; draw(); } else if (d.sheet) { sheet = d.sheet; err = ''; draw(); }
      else if (d.farno !== undefined) { far = null; draw(); } else if (d.fargo !== undefined) finish(true);
      else if (d.allgood !== undefined) { const f = form(), c = f.checks || (f.checks = {}); CHECKS.forEach(k => { if (c[k] === undefined) c[k] = 0; }); delete f.at; err = ''; again(); }
      else if (d.at) { form().at = d.at; again(); }
      else if (d.chk) { const [k, n] = d.chk.split(':'); const f = form(); (f.checks = f.checks || {})[k] = +n; delete f.at; err = ''; again(); el.classList.add('hop'); setTimeout(() => el && el.classList.remove('hop'), 420); }
      else if (d.star) { const f = form(); f.stars = +f.stars === +d.star ? 0 : +d.star; again(); }
      else if (d.set) { const [k, x] = d.set.split(':'); const f = form(sheet || undefined); f[k] = x; if (k === 'car' && view().stage === 'car') { delete f.checks; delete f.text; delete f.from; delete f.at; } err = ''; again(); }
    });
    el.addEventListener('input', e => { const k = e.target.dataset.f; if (!k) return; form(sheet || undefined)[k] = e.target.value; if (err) { err = ''; el.querySelectorAll('.tr-e').forEach(x => { x.textContent = ''; }); } if (k === 'km') { const v = view(), p = el.querySelector('[data-kmt]'), n = kmN({ km: e.target.value }); if (p && v.km_start != null) p.textContent = n > v.km_start ? T('km_trip', N(n - v.km_start)) : T('km_was', N(v.km_start)); } });
    el.addEventListener('change', async e => { const k = e.target.dataset.cam; if (!k || !e.target.files[0]) return; const f = form(sheet || undefined); try { f[k] = await shrink(e.target.files[0]); err = ''; again(); } catch (x) { fail('e_img_bad'); } });
    el.addEventListener('keydown', e => { if (e.key === 'Escape') { if (document.querySelector('.svt-z')) return; if (sheet) { sheet = null; draw(); } else shut(); } if (e.key === 'Tab') { const f = [...(sheet ? el.querySelector('.tr-z') : el).querySelectorAll('button,a[href],input,textarea')].filter(x => x.offsetParent); if (!f.length) return; const a = f[0], z = f[f.length - 1]; if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); } else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); } } });
  }
  return {
    open, shut, slider, bindSlide, T, get on() { return !!el; }, get pending() { return Q.length; }, stageOf: s => { const q = Q.filter(x => x.ev === s.id); if (!q.length) return s.task || null; const e0 = ev, t0 = t; ev = s.id; t = s.task ? { ev: s.id, kind: s.kc, flow: flow(s.kc), stage: s.task.stage, status: s.task.status, recs: [], snap: s } : null; const v = view(); ev = e0; t = t0; return { stage: v.stage, status: v.status }; },
    async boot() { try { const d = await idb('readonly', s => s.get('q')); if (d && d.uid === o.uid()) { Q = d.items || []; flush(); } else if (d) await idb('readwrite', s => s.delete('q')); } catch (e) {} },   // la file d'une autre personne est effacée, jamais envoyée ni montrée
    refresh() { if (el && !Q.length && !busy && ev) { const a = document.activeElement; if (a && el.contains(a) && /INPUT|TEXTAREA/.test(a.tagName)) return; pull().then(draw); } },
    wipe() { gen++; busy = false; Q = []; F = {}; t = null; ev = null; clearTimeout(timer); if (el) { el.remove(); el = null; history.replaceState(null, '', '/app'); } idb('readwrite', s => s.delete('q')).catch(() => {}); try { localStorage.removeItem('sv_cars'); } catch (e) {} }
  };
};
})();
