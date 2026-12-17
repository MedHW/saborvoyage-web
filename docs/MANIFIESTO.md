# MANIFIESTO · Sabor Voyage (saborvoyage.com)

> Documento de traspaso. Si empiezas un chat nuevo, lee esto ENTERO antes de tocar nada.
> Escrito el 16-dic-2026 a partir del código del repo (rama `main` hasta el PR #89; después se añadió #90-#93 en el registro) y del historial de PRs.
> Sin secretos: nunca los escribas aquí ni en ningún archivo del repo.
> Estado actual: [ESTADO.md](ESTADO.md). Historial cronológico: [REGISTRO_CAMBIOS.md](REGISTRO_CAMBIOS.md). Reglas para la IA del dueño: [../GUIA_PARA_IA.md](../GUIA_PARA_IA.md).

## 0. Qué es esto
Web, admin y reservas de **Sabor Voyage**, agencia de **turismo y transporte** de Marrakech que cubre todo Marruecos: transfers (Airport / City), alojamientos (Marrakech y Tánger) y excursiones. El dueño habla francés; Mohamed (quien encarga) escribe en español. Repo: `medhw/saborvoyage-web` (rama `main`). PHP + MySQL/MariaDB en Hostinger, sin framework.

## 0bis. REGLA PARA CUALQUIER IA / LLM (sin excepción)
**Quien trabaje en este proyecto (Claude, ChatGPT, Gemini u otro) debe, tras CADA PR final, es decir cuando se fusiona a `main`, hacer siempre lo mismo:**
1. Añadir en [REGISTRO_CAMBIOS.md](REGISTRO_CAMBIOS.md), en la sección del día, una línea `#PR · qué cambia · por qué` (formato de las líneas existentes).
2. Actualizar [ESTADO.md](ESTADO.md): fecha y último PR, lo que hay en la web, pendientes de Mohamed y trabajo en curso (mismo formato; mover a «Hecho» lo que se cierra).
3. Si el PR cambia una regla de este Manifiesto, corregir la sección afectada; subir la versión de la guía (`guideforyou/guide.html` + `GUIA_PARA_IA.md` §4) y el `?v=` si toca JS/CSS.
4. Dar esas actualizaciones en el propio PR si aún no está fusionado, o en un PR de docs inmediatamente después (patrón de #95, #98, #101). No dejar un PR fusionado sin registro ni estado.
5. Si un PR queda abierto o se cierra sin fusionar, anotarlo en «Abierto» de ESTADO.md.
Es una obligación, no una sugerencia: si no consta en el registro, para el siguiente chat no ocurrió.

## 1. Dominios y hosting (no tocar lo que no toca)
- **Dominio definitivo: `saborvoyage.com`.** NO `sabor.voyage`.
- **`sabor.voyage`** es el WordPress antiguo y ahora redirige 301 a saborvoyage.com (regla en `.htaccess`, PR #78). **No tocar ni conectar nada a ese hosting**: una vez se conectó Git a él por error y sobrescribió producción (se restauró un backup).
- Subdominios: `admin.saborvoyage.com` (carpeta `admin/`), `tasks.saborvoyage.com` (raíz `public_html/tasks`), `calendar.saborvoyage.com` (carpeta `calendar/`). La guía vive en `saborvoyage.com/guideforyou`.
- **Despliegue**: Git de Hostinger/GitHub con despliegue automático al fusionar a `main` (el único workflow del repo es `db-smoke`; el despliegue lo hace Hostinger). El FTP (puerto 21) está bloqueado desde el entorno de Claude; no depender de él. Los archivos de fuera del repo (ver §7) sobreviven a los despliegues.
- La web pública está en la **raíz del repo** (no en `web/`; el README antiguo habla de `web/` y está obsoleto).

## 2. Contenido, idiomas y tono
- Idiomas: **FR (por defecto), EN, ES y AR** (`/en/`, `/es/`, `/ar/`, el árabe de derecha a izquierda). El admin también es FR·EN·ES (selector discreto a la derecha del logo).
- El texto se escribe en **francés**; la traducción vive en archivos aparte. **Al añadir o cambiar un texto FR hay que añadir su traducción**:
  - web pública: `i18n-dict.js` (`"texto francés exacto": [EN, ES]` + reglas al final), `i18n-ar.js` (árabe), `i18n-legal.js` (legales EN/ES/AR; prevalece el francés);
  - admin: `admin/assets/adm-dict.js`;
  - CSS nuevo con `left/right/margin-left/padding-left` → equivalente en `rtl.css`. Teléfonos y números siempre de izquierda a derecha.
  - Sin traducción, se ve en francés en /en/ /es/ /ar/. Comprobar abriendo las tres y buscando palabras francesas.
- **Todo (textos, contacto, fotos, precios) debe poder editarse desde el admin**, en FR/EN/ES (Mohamed lo exige; pestaña «Textes»/«Contenu»). Los textos nuevos que salgan del admin aparecen en FR hasta que se añadan al diccionario.
- **Marca**: siempre «**Sabor Voyage**» (corporativo). **Nunca «Badr»** en la web ni en el admin (Badr es una persona del equipo; solo existe como usuario de `tasks`).
- **Nunca «agencia de viajes»**: «agence de tourisme et de transport» (FR), *tourism and transport agency* (EN), *agencia de turismo y transporte* (ES), وكالة سياحة ونقل (AR).
- Eslogan: «Keep travel simple» (en versalitas espaciadas).
- Textos **cortos**, que no suenen a IA. Nada de «agencia de viajes», ni jerga de marketing.
- Contacto oficial: **saborvoyage@gmail.com** (sustituye a contact@saborvoyage.com, que no existe). WhatsApp dedicado `site.wa` = +212 661 16 49 90; `tel1` solo llamadas; `tel2` fijo sin WhatsApp. Los avisos de la empresa van a ese Gmail, nunca al correo personal de Mohamed.

## 3. Estilo y diseño (lo que Mohamed ya rechazó)
- **Sobrio, elegante, limpio, austero, profesional.** Elegido: portada «C2 · Tirages» (papel/yeso, serif fina solo en títulos, acento arcilla, 3 fotos del carrusel «reveladas»). Código: `look.css` / `look.js` (`html.look`).
- **RECHAZADOS**: estilo Majorelle, lienzos de diseño, geometría fina/CAD, «sol» y tonos dorados, mashrabiya/zellige/rosace («horteras», «PowerPoint 2006»), tipografía cursiva «de IA». No reintroducirlos. No parecer PowerPoint ni «web de IA».
- Propuestas de diseño: **opciones A/B/C/D** y Mohamed elige; páginas HTML reales y navegables, no lienzos.
- **Móvil primero** («súper importante»): comprobar siempre en móvil. Fotos reales de cada alojamiento; logo original (`img/logo.png` y `admin/assets/logo.png`), nunca redibujarlo.
- Admin sobrio: `admin/assets/ui.css` (radios 3 px, sin sombras, acento arcilla), menú lateral (en móvil, barra inferior). Clases `sv-*` (no `ad-*`: los bloqueadores de anuncios las ocultaban, PR #18).
- Portada: Transfers primero, luego Logement, luego Excursions. Buscador de transfer arriba. Logos de pago (Payzone) en el pie; PayPal no se muestra porque Payzone no lo procesa.

## 4. Reglas técnicas que rompen la web si se olvidan
1. **Caché Hostinger (7 días en JS/CSS)**: cada vez que cambies un `.js` o `.css` de la web pública, sube el `?v=AAAAMMDDx` en `index.html` (valor actual: `?v=20261215w`). Si no, hay visitantes con archivos viejos y portada vacía (ya pasó). El `.htaccess` pone `no-cache` en js/css/html, pero el `?v=` sigue siendo la regla.
2. **Copias que deben ser idénticas** en `admin/assets/`: `loc.js`, `legal.js` y `px.js` respecto a los de la raíz (hoy son byte a byte iguales). `kit.js` NO es copia: el del admin es distinto a propósito.
3. **Caches/hosting**: `.htaccess` fuerza HTTPS, rutas limpias sin `#` (`/transferts`, `/logement/ID`, `/paiement/<ref>/<clave>`…), `/en|es|ar/` vía `lang.php`. Al añadir una ruta nueva hay que añadirla en las dos reglas de `.htaccess`.
4. **PHP**: lo probado en MariaDB real (el CI usa MariaDB 10.11 + PHP 8.3). Cuidado con diferencias SQLite↔MariaDB (p. ej. `ESCAPE '\\'` rompió las facturas, PR #62; `rowCount` exige `MYSQL_ATTR_FOUND_ROWS`).
5. **CI `db-smoke`** (`.github/workflows/db-smoke.yml`): sintaxis PHP de todos los `.php` + `admin/tests/db_smoke.php` + `pay_e2e.php` contra MariaDB. Debe pasar siempre. *Pendiente de Mohamed*: marcarla como comprobación obligatoria en GitHub (Settings > Branches). Hay además `tests/places.test.js` y `tests/pay-amounts.test.js` (Playwright + `php -S`).
6. Auditorías de seguridad hechas (PR #42, #64): no relajar validaciones del servidor, límites de intentos, cabeceras ni el instalador (`install.php` solo acepta MySQL localhost, PR #12; tras instalar queda bloqueado).
7. **Estadísticas anónimas** (`track.js`, `admin/src/stats.php`): sin cookies, sin IP, sin datos personales; esquema versionado (`ST_SCHEMA`, ahora 2; ver `docs/DATA_DICTIONARY.md`). Nunca renombrar/borrar columnas sin migración y sin subir versión. `?stats=off` excluye un dispositivo.

## 5. Pagos (Payzone) y reservas
- Pasarela: **Payzone PayWall** (no CMI directo). El servidor firma el pago (SHA-256 de secreto + JSON) y `/pay/go/<ref>` hace POST al paywall; aviso en `POST /pay/notify/payzone` con `X-Callback-Signature` (HMAC). Solo `CHARGED` + `APPROVED` + `resultCode` 0 confirma. Código: `admin/src/pay.php`, `booking.php`.
- **El estado de una reserva cambia SOLO por verificación servidor-a-servidor** (notificación firmada / consulta de estado, con control de importe y moneda). **El navegador nunca confirma un pago.** Idempotente: un aviso repetido no hace nada más (un correo, un bloqueo de fechas).
- **Moneda base: MAD** en precios, reservas, Payzone y facturas. El selector de moneda (`cur.js`, `rates.php`) es solo conversión indicativa; el cobro y la factura son siempre MAD.
- Pago: total, o señal **30 %** online y resto en el sitio (`deposit_pct`). Importes con una sola fuente (`K.split` en `kit.js`; céntimos enteros, señal = `round(neto×30/100)`); el servidor verifica el importe debido.
- **Reservas TEST** (gateway `sandbox`): etiquetadas, **fuera de la contabilidad y de las estadísticas**, y con avoir si tenían factura real. **Nunca dejar `sandbox` en producción pública.** Pasarela `none` = cerrado.
- **Facturas** (admin > Bureaucratie): numeración `FA-AAAA-000001` **sin huecos** (tabla `inv_seq`), snapshot inmutable, avoirs al reembolsar, serie `TEST-` en sandbox, rescate automático de pagos sin factura. Código de reserva `SV-<tipo><ciudad>-<servicio>-<AAMMDD>-<nº>`, fijado al crear; la ref de las URLs no cambia.
- **Códigos promo** (el PR #94, en revisión, añade códigos personalizados, «solo pago total» e ilimitados con comisión: léelo si ya está fusionado): 12 caracteres MAYÚSCULAS sin 0/O/1/I/L, sin guiones, genéricos de un solo uso; retención atómica al crear la reserva, consumo solo al confirmarse el pago; el cliente paga mínimo 10 MAD.
- Avisos y límites: antes de aceptar una reserva de alojamiento, el servidor relee los iCal; retención de fechas 15 min; límites por IP; pendiente caduca a las 2 h.
- Requisitos Payzone/legales: la web tiene CGV, anulación/reembolso, confidencialidad y menciones legales (`legal.js`). **No inventar datos legales** (RC, ICE, IF, patente, licencia, CNDP): los rellena el dueño en admin.

## 6. Transfers: ubicaciones y tarifas
- **Las ubicaciones SIEMPRE vienen de Google Places** (vía `places.php`; sin dirección libre). OSM/Photon solo es respaldo si Google no responde (503/cuota). Los aeropuertos salen de `loc.js`, no de Google. Mohamed insiste en esto.
- **El servidor valida ubicaciones, precios y distancias** (PR #76, #77, #42): el precio sale de coordenadas del servidor, nunca del navegador. Rechaza lugares mal situados; alertas de cordura (`transfer_sanity`). Bug histórico: Ouarzazate→«Marrakech centre» (PR #70/#76); no reintroducir (con origen no-aeropuerto el destino ofrece todo; el tipo pasa solo a «ville»).
- **Tarifas** (todo en admin > Transferts, doc `tarif/conf`; valores por defecto en `admin/src/booking.php`):
  - Aeropuerto↔ciudad y misma ciudad: **precio fijo por tramos de km** (`bands`, por vehículo).
  - Entre ciudades (X→Y): **7,7 MAD/km** (`rate`, ajustable por ciudad de salida) × **coeficiente por vehículo** (`mult`; si está vacío se deduce de los tramos fijos).
  - **Pares fijos** (`pairs`): Marrakech–Casablanca 230 km, Marrakech–Fès 550 km (los km son la base del precio).
  - **Trayecto corto: 50 MAD fijos** si <5 km en una misma ciudad (`short_on/short_km/short_price`, precio por ciudad); no aplica a aeropuertos ni entre ciudades; mismo precio para todos los vehículos.
  - **Antelación mínima**: aeropuerto de Marrakech 30 min (`lead_air`), Marrakech ciudad 30 min (`lead_city`), fuera de la ciudad 1 h (`lead_out`; «fuera» = entre ciudades o ≥ `out_km`=10 km); según la ciudad de SALIDA. Más cerca → WhatsApp.
  - Grupos de >8 pasajeros y trayectos muy largos → derivar a contacto (siempre «Sabor Voyage», no a una persona).
  - Distancia: `/api/distance` (OSRM público sin clave; con `google_key` u `ors_key` usa carretera). Mapa A→B en vivo (`route.js`, OpenFreeMap + OSRM, MapLibre en `vendor/`).
  - Sin fotos de coches. La foto del chófer/cartel («Voici ce que vous verrez», `img/accueil-chauffeur.jpg`) solo si el origen es aeropuerto; la sustituye una foto real desde admin > Réglages.
  - Teléfonos: `phone.js` (prefijos con banderas de `flag-icons`, validación de cifras por país).

## 7. Secretos (NUNCA en el repo ni en chats)
- **No escribas, pegues ni reenvíes claves, contraseñas ni tokens**, ni en chat ni en archivos. Si Mohamed pega una, pídele que la cambie.
- Dónde viven (en el servidor, fuera de Git):
  - `admin/config.local.php` (gitignorado): base de datos, `payments` (gateway, `payzone` con `paywall_url`, `merchant_account`, `paywall_secret`, `notification_key`; opcionales `api_base`, `caller_*`), `mail_from`, opcionales `ors_key`, `google_key`.
  - `~/sabor-private/config.php` (junto a `public_html`): `google_key`, `places_daily`, `telegram_token` (y opcionales `telegram_lang`, `telegram_chat_id`). `places.php` lee de aquí; sin clave responde 503 y se usa OSM.
  - `tasks/users.php`: solo hashes bcrypt de los códigos de `tasks` (nunca en claro).
  - La contraseña de `guideforyou` (solo su hash en el repo).
  - Carpeta local `keys/` del PC de Mohamed: está en `.gitignore` y no se lee nunca.
- Nunca pegar el token de Telegram ni claves en el admin. `.gitignore` ya excluye `keys/`, `*.env`, `*secret*`, `*password*`, `admin/config.local.php`, `admin/storage/*`, `admin/uploads/*`, `tasks/data/*`.
- Los subidos (`admin/uploads/`) y `tasks/data/` sobreviven a los despliegues porque Git los ignora.

## 8. Telegram, calendarios y equipo
- Bot `@SaborVoyageBot` + **un grupo con 4 Temas**: Total, Trajets, Logements, Excursions (`TG_DEST` en `admin/src/notify.php`). Avisos de cobro/reembolso reales; **las reservas TEST nunca se envían**; avisos en inglés por defecto (`telegram_lang`). Botón «Envoyer les paiements déjà encaissés» (histórico, lotes de 12, sin TEST ni duplicados).
- Calendarios: iCal público por apartamento (`/ical/<residencia>-<apto>.ics?t=<clave>&for=airbnb|booking|autre`), importación Airbnb/Booking cada 15 min por cron (comando en admin > Calendriers) y feeds de estancias/trayectos pagados. El calendario de equipo (`calendar.saborvoyage.com`) tiene accesos en Admin > Équipe.
- **Tareas**: desde el PR #93 las tareas viven en la pestaña «Tâches» de `calendar.saborvoyage.com` (tabla `cal_tasks`; permiso «Accès aux tâches» por persona en Admin > Équipe; Mohamed y Badr necesitan cuenta ahí). `tasks.saborvoyage.com` (PHP sin BD, `tasks/data/tasks.json` fuera de Git) fue la versión anterior; compruébalo en el código antes de tocarlo.
- **Roles del equipo** (admin > Équipe, `admin/src/team_views.php`): Administrador, Soporte técnico (cuenta admin `viewer` + columna `users.scope` con secciones; `sup_gate` en `index.php`), Coordinación, Chófer, Gestor de logements y Gestor de excursiones (cuentas `cal_users` con `role`/`scope`). El filtrado es SIEMPRE en servidor (`tc_filter`, `tc_can_edit`, `sup_gate`); un chófer se enlaza con sus viajes por el nombre visible (`cal_assign.who`), por eso al renombrar se actualizan asignaciones y color. Un chófer puede no tener login (`pass_hash` vacío). Colores de chóferes únicos (`TC_PALETTE`, 16).
- Admin: login con 2FA, roles (propietario, gestor, solo lectura), papelera, registro de actividad. Admin sin botón en la web pública.
- Reseñas de Booking: copiadas a mano o importadas con un clic desde el navegador; **sin scraping** (Booking lo prohíbe).

## 9. Forma de trabajar con Mohamed
- Español, respuestas **cortas**, resultado primero.
- En cada decisión de diseño/producto: **opciones A, B, C y D** y él elige. Papel: diseñador UX + director de marketing/turismo.
- **Un PR por cambio; Mohamed lo aprueba antes de fusionar.** Claude no fusiona sin su OK explícito (el modo automático ya bloqueó fusiones sin él).
- Se pide que cada PR: pase `db-smoke`, suba `?v=` si toca JS/CSS, lleve traducciones, y actualice la guía (`guideforyou/guide.html`: tarjeta de versión en FR y ES + `GUIA_PARA_IA.md` §4; hoy v2.13) y `docs/REGISTRO_CAMBIOS.md`.
- No publicar ni enviar nada externo (servidor, correos, pagos) sin su acuerdo. Cambios reversibles: hacerlos y avisar.
- No inventar datos: legales, precios, números.

## 10. Dónde seguir (pendientes abiertos)
Del código y de las notas del proyecto a 16-dic-2026; Mohamed confirma el estado real.
1. **Prueba real de pago con tarjeta** en Payzone (claves reales ya puestas en `config.local.php`; falta verificar formato de `price` «160.00» y `skin`). Los pagos de prueba se detectan solos como TEST desde el PR #90.
2. **Histórico Telegram**: pulsar «Envoyer les paiements déjà encaissés»; invitar a Badr al grupo.
3. **Accesos del calendario** (`calendar.saborvoyage.com`): crearlos en Admin > Équipe.
4. **Accesos a tareas**: crear las cuentas de Mohamed y Badr en Équipe > Calendrier & tâches con «Accès aux tâches» (el login antiguo de tasks ya no existe tras #93); usar códigos largos.
5. **Datos fiscales** (ICE, IF, RC, patente) en Bureaucratie; **IVA/TVA** a validar con el contable (por defecto 0 %); **CNDP**: que un jurista confirme si hay que declarar las estadísticas y datos.
6. **WhatsApp**: confirmar si +212 661 15 20 52 también es WhatsApp (pregunta a Badr).
7. **Árabe**: revisión por un nativo.
8. **Marcar `db-smoke` como obligatoria** en GitHub.
9. **Factura SV-TBX5RKP**: emitirla desde Accueil (Mohamed).
10. **Cron iCal** en Hostinger y correos del equipo en Destinataires.
11. Copia en la nube cifrada y conservación anonimizada de los datos de búsqueda (pedido de Mohamed; sin hacer).
12. Cambiar la contraseña FTP (se leyó en una herramienta); confirmar que sabor.voyage sigue redirigiendo.
13. Confirmar con Payzone la lista de requisitos de homologación y enviar el correo acreditativo.

## 11. Cómo empezar un chat nuevo
**Lee, por este orden:**
1. Este archivo, `docs/ESTADO.md` (foto actual) y `docs/REGISTRO_CAMBIOS.md`.
2. `GUIA_PARA_IA.md` y `README.md` (el README está desactualizado en la estructura: la web está en la raíz).
3. `admin/LISEZMOI.md` (reservas, pago, iCal, seguridad) y `docs/DATA_DICTIONARY.md` (estadísticas).
4. `git log --oneline | head -30` y los PRs abiertos (`gh api repos/medhw/saborvoyage-web/pulls?state=open`).
5. `guideforyou/guide.html`: cartas de versión y tabla «Vos demandes».

**Pide a Mohamed:**
- Que añada el repo `medhw/saborvoyage-web` al proyecto/conexión de GitHub de la cuenta nueva (y la app de Claude en GitHub). Sin eso no se puede abrir PR.
- La carpeta local `C:\Users\medla\OneDrive\Documentos\10_STARTUPS\01_2026\Sabor.Voyage` solo si hace falta leer `keys/` (que Claude NO debe leer) o subir/bajar un zip; el trabajo normal es vía Git/PR. Si se pide acceso, una sola vez y de lectura, y si basta con el repo, no pedirla.
- Cualquier dato que falte (legal, fiscal, precios, números): no inventar.
- Que sus claves sigan solo en el servidor; si necesita pegarse una en algún sitio, que lo haga él en `config.local.php`/`sabor-private/config.php`, no en el chat.

**Memoria del proyecto**: si la cuenta nueva no hereda la memoria de Claude, este manifiesto la sustituye. Mantén registro y estado al día tras cada PR fusionado (§0bis).
