# REGISTRO DE CAMBIOS · saborvoyage.com

Historial cronológico del repo `medhw/saborvoyage-web`, reconstruido de `git log` (90 commits en `main`, del 12 al 15-dic-2026) y de las notas del proyecto. Cada línea: `#PR · qué · por qué` (el «por qué» viene del título/mensaje del PR o de lo que pidió Mohamed). Reglas que salen de estos cambios: [MANIFIESTO.md](MANIFIESTO.md).

**Cómo mantenerlo (OBLIGATORIO, ver [MANIFIESTO.md §0bis](MANIFIESTO.md))**: cuando un PR se fusiona, añadir en la sección del día una línea `#PR · qué cambia · por qué` y actualizar [ESTADO.md](ESTADO.md); si cambia una regla, actualizar también el Manifiesto y la tarjeta de versión de `guideforyou/guide.html`.

**Estado actual**: ver [ESTADO.md](ESTADO.md) (última revisión: 17-dic-2026, tras #110). Los `?v=` y la versión de la guía cambian en cada PR: mira `index.html` y `guideforyou/guide.html`.

## Antes del repo (9–12-dic)
- Web antigua `sabor.voyage` (WordPress + Astra): SEO flojo, sin pago online. Mohamed decide **recrearla desde cero**. Se rechazan el estilo Majorelle y los lienzos; se hacen 4 webs HTML navegables y se elige **V1 Palmeraie** (prototipo con admin en el artifact).
- Dominio definitivo **saborvoyage.com**; idiomas FR/EN/ES; admin separado; pago con **Payzone**; transfers Airport/City; logo original sin redibujar.

## 2026-12-12 (7 commits; PRs #1-#5)
- `b0797bd` Primera subida: web V1 Palmeraie, guía y despliegue → punto de partida en el repo.
- `82f2e2a` Guía v1.0.1: prueba de despliegue automático GitHub→Hostinger → comprobar que funciona.
- #1 Admin real en PHP+MySQL (login 2FA, roles, registro de actividad, CRUD, API; la web lee de la API) → sustituir el admin de prototipo, que no guardaba.
- #3 Portada «Keep travel simple»: transfer primero, carrusel, precio fijo por km, guía con contraseña → Mohamed rechazó los 3 primeros estilos (texto largo); quiere poco texto y el buscador visible. **Elegido estilo A Nuit.**
- #4 Instalador: error visible arriba (en móvil quedaba fuera de pantalla).
- #2 Guía v1.1: «Comment tout est enregistré».
- #5 Arreglo de portada vacía por caché de Hostinger (7 días) + nueva contraseña de la guía → origen de la regla del `?v=`.

## 2026-12-13 (PRs #6-#39 salvo #37)
- #6 Quitar «badr» del admin (usuario por defecto «admin», contacto «Sabor Voyage») → todo corporativo.
- #7 Buscador de transfer sin cortes, todo «Sabor Voyage», prefijos con banderas.
- #8 Direcciones de todo Marruecos (OSM gratis, Google opcional) y mapa A→B.
- #9 «Voici ce que vous verrez»: foto del chófer y cartel con el nombre del cliente.
- #10 **Reservas conectadas a Payzone** y panel de reservas (tablas `bookings`/`payments`, adaptadores sandbox y payzone, iCal público).
- #11 Transfers: 4 garantías y búsqueda de direcciones más fiable (Google vía `places.php`).
- #12 Instalador: solo MySQL localhost → cualquiera podía instalar el admin y apoderarse de él.
- #13 Correo contact@saborvoyage.com y buscador móvil sin barra inferior encima (el correo se sustituyó después, #50).
- #14 Web en inglés y español (`/en/`, `/es/`) con selector de idioma.
- #15 Texto de recibimiento del transfer más corto.
- #16 Foto del chófer en «Arriver», selector de idioma más visible, correo saborvoyage@gmail.com.
- #17 Admin: pestaña «Textes» para editar todos los textos (FR/EN/ES) → todo editable.
- #18 Admin: clases `ad-*` → `sv-*` (los bloqueadores de anuncios ocultaban el formulario).
- #20 Admin: regenerar clave 2FA desde «Mon compte».
- #21 Admin: `base.css/app.js` con versión (arreglaba el admin sin estilos).
- #22 Admin: Corbeille e historial (restaurar, borrar definitivamente). Las fotos no se borran del servidor.
- #23 Teléfono: cifras por país y aviso si el número está incompleto.
- #24 iCal: sincronización automática Airbnb/Booking y calendario por apartamento.
- #25 Google Places: página de diagnóstico (`places.php?diag=1`) y guía paso a paso.
- #26 Enlaces limpios sin `#`, WhatsApp flotante, sin tabla de precios pública, logo más nítido.
- #27 Reseñas Booking: pestaña «Avis» (copiadas a mano, sin scraping) y sección en la ficha.
- #28 Admin «Prix & saisons»: calendario de precios y temporadas (día > temporada > base).
- #29 Portada: geometría CAD, sol y WhatsApp flotante → **Mohamed lo rechazó** (hortera); #34 quitó el sol.
- #30 Idioma árabe (`/ar/`, RTL).
- #31 Estadísticas anónimas en el admin (visitas, embudo, abandonos, sin cookies).
- #32 **Bureaucratie**: facturas PDF, avoirs, códigos de reserva, plantillas de correo y destinatarios.
- #33 Estadísticas en árabe.
- #34 Portada: quitar sol, línea solar y tono dorado.
- #35 Buscador de transfers: lista de direcciones con scroll en móvil y no tapada en escritorio.
- #36 Portada: cerrar un `@media` roto que dejaba sin estilos botones y secciones.
- #38 **Todo en dirhams (MAD)** con conversión indicativa; «agencia de turismo y transporte» → los bancos exigen MAD; migración única `mad_migrate()`.
- #39 Avis Booking: importación de un clic desde el navegador, sin duplicados.

## 2026-12-14 (PRs #37, #40-#49)
- #37 **Portada C2 «Tirages»**: aspecto sobrio, yeso tallado, fotos reveladas → elegida tras rechazar las 4 geometrías y «tipografía de IA».
- #40 Transfers en 3 pasos, recordatorio del seguimiento de vuelo.
- #41 **Driver Payzone PayWall** real y logo en el pie → la API que se creía era otra (PDF «PayWall tutorial»).
- #42 **Auditoría de seguridad**: direcciones Google verificadas en el servidor, límites de intentos, IP real tras proxy, cabeceras, factura concurrente.
- #43 Admin: pagos, reservas y actividad rediseñados; acciones atómicas.
- #44 Bureaucratie: editor de factura y correos con vista previa en vivo.

## 2026-12-15 (PRs #50-#89)
- #45 Admin: Prix & saisons y Réservations más simples; arregla un 500 al guardar precios.
- #46 Réservations: columna Date y filtros plegados.
- #47 Calendario/hora propios (rango llegada-salida, móvil a pantalla completa, FR/EN/ES/AR).
- #48 Correo de confirmación sobrio con logo y botón de factura PDF.
- #49 Pie: quitar el aviso de medición de audiencia (sigue en confidencialidad).
- #50 Sustituir contact@sabor.voyage (no existe) por **saborvoyage@gmail.com**.
- #51 Transfers: plazos mínimos por zona, **7,7 MAD/km entre ciudades**, pares fijos y WhatsApp dedicado.
- #52, #53, #56, #57 **Códigos promo** de un solo uso: campañas, canje fiable, vista de todos los códigos; luego genéricos y de 12 caracteres sin 0/O/1/I/L → Mohamed los prefiere genéricos.
- #54 Tabla de retornos de pasarela y fechas locales en la papelera.
- #55 Pie: chip CMI ya no pisa el copyright, camas por pieza, nombres de alojamientos corregidos.
- #58 Importes recalculados en todas partes al cambiar 30 %/total; el código promo se conserva hasta pagar; el servidor verifica lo debido.
- #59 Aviso automático de antelación mínima (reloj sobrio).
- #60 Mapa A→B en vivo dentro del buscador.
- #61 Logos centrados (avión, banda Payzone, factura PDF).
- #62 Arregla facturación en MariaDB (`ESCAPE`), motivo exacto de fallos Payzone, repliegue WhatsApp.
- #63 Stats: trayectos con lugar exacto, regrupados y legibles en móvil.
- #64 **Auditoría de pago con MariaDB** de extremo a extremo + 6 correcciones; nace el CI `db-smoke`.
- #65 Esquema de datos v2 versionado, diccionario (`docs/DATA_DICTIONARY.md`), exportación CSV/JSON.
- #66 Stats «Real» (pagos verificados) frente a búsquedas, terminadas/canceladas/reembolsadas; acción «Marcar servicio realizado».
- #67 y #69 **Reservas TEST** etiquetadas y fuera de contabilidad; marcadas SV-THPB8AP, SV-TXQ3EXV, SV-T9TS7P3 como TEST con avoir.
- #68 **Admin sobrio** (`ui.css`, menú lateral, Accueil, buscador de reservas `/`): Mohamed eligió la variante A (lateral).
- #70 Buscador de lugares: «Marrakech centro» sale desde Ouarzazate; imagen de llegada solo en aeropuertos; Places sin sesgo, con tipos e idioma.
- #71 **Trayectos <5 km: 50 MAD fijos** en la misma ciudad (ajustable, por ciudad).
- #72 Entre ciudades el precio por km varía por vehículo (coeficiente).
- #73 Facturas: rescate automático de pagos sin factura, botón «Émettre la facture».
- #74 Avisos de pago/reembolso por **Telegram** y calendarios iCal de estancias y trayectos.
- #75 Correo de aviso único de la sociedad (por defecto saborvoyage@gmail.com), no el personal.
- #76 y #77 **Blindaje de transfers**: sin dirección libre, el servidor valida ubicaciones y precios (bug Ouarzazate→Marrakech).
- #78 **sabor.voyage redirige 301 a saborvoyage.com** (comprobado con curl).
- #79 **tasks.saborvoyage.com** (lista de tareas Mohamed/Badr, PHP sin BD, 32 tareas iniciales).
- #80, #82, #83, #84, #88 Telegram: 4 Temas (Total, Trajets, Logements, Excursions), detección de chat robusta, test con diagnóstico, histórico de pagos por lotes, página simplificada.
- #81, #87 **calendar.saborvoyage.com**: calendario de equipo con accesos en Admin > Équipe; trazo de unión del selector.
- #85, #86 Admin en FR·EN·ES con selector discreto a la derecha del logo.
- #89 Tasks: filtro «Created by» y tareas iniciales firmadas por Claude.

## 2026-12-17 (PRs #102-#110)
- #102 **Excursions et attractions** (sección 3 renombrada), **Excursión Especial** Plateau de Kik 4x4 (400 MAD/pers, hasta 4) y promoción fija sin código por excursión.
- #103 **Descripciones breves**: Anas Majorelle y Villa Targa; migración segura (copia en meta) y límite de 320 caracteres en admin «Présentation» → Mohamed: nunca textos volcados ni listas de amenities/distancias.
- #104 **Disponibilidad** en la primera etapa de la ficha de alojamiento: calendario libre/ocupado (iCal, web, reservas en curso), `/api/avail`.
- #105 **Voiture avec chauffeur privé**, 4.º servicio (tipo `chauf`, ref `SV-C…`): rutas `/chauffeur-prive[/offre|/reservation]`, `chauf.js/css`, `i18n-chauf.js`, doc `tarif/chauf`, admin `/chauffeur`, `/a-venir`, `/taches`; promos con categoría obligatoria (`chauf` añadido; los antiguos pasan a «todos» por `promo_scope_migrate`). Horas/km extra y fin en otra ciudad: «por definir», no inventado.
- #106 Calendario: el mes se ve entero (el badge promo `.off` ocultaba los días pasados); días pasados atenuados.
- #107 **Precios iniciales del chófer** (MAD; 8 ciudades × 4 duraciones 400/750/1200/2400 en Marrakech, Agadir y Essaouira; Ouarzazate/Fès +5 %; Rabat/Casablanca/Tánger +10 %; km 50/100/200/500). Migración idempotente: no pisa precios ya escritos desde el admin.
- #108 **Cabecera opción B**: idioma desplegable a la derecha, moneda con icono a su izquierda, icono WhatsApp junto al teléfono, «Chauffeur privé» como botón arcilla aparte (no es paso del transfer).
- #109 **Marca «Sabor Voyage»** (singular) en web, legales, correos, PDF, admin, Telegram y calendarios; migración `brand_sv` para textos en la BD; logo sin la «S» final.
- #110 Logo y foto de acogida renombrados `-v2` para saltar la caché de Hostinger (7 días).

## 2026-12-16 (PRs #90-#101)
- #90 Pagos de prueba Payzone: detección automática de reservas TEST (cuenta de test, banderas del aviso o tarjeta de prueba conocida), TEST fuera de Accueil y del menú, una reserva TEST de alojamiento ya no bloquea fechas, «Marquer comme TEST» en un clic con avoir → los pagos de prueba de 220 y 350 MAD seguían saliendo en «Prochains services».
- #91 Docs: este registro y `docs/MANIFIESTO.md` → traspaso a otro chat sin perder contexto.
- #92 Admin: sección **Clientes** (`/clients`): una fila por persona (clave e-mail o teléfono), solo reservas pagadas y reales, filtros por umbral y botón para crear una lista promo → base de las promociones por fidelidad («tras 5 viajes, uno gratis», segunda fase sin hacer).
- #93 **Equipo en 3 páginas** (Administración, Calendrier & tâches, Chauffeurs) con foto, **tareas dentro de calendar.saborvoyage.com** (pestaña «Tâches», permiso «Accès aux tâches» por persona, tabla `cal_tasks`) y color fijo por chófer → sustituye el login propio de tasks.saborvoyage.com.
- #94 **Códigos promo**: personalizados (p. ej. SABOR20, 4-16 letras/cifras, únicos), casilla «solo pago total» (el servidor rechaza la señal con ese código) y campañas ilimitadas con colaborador y comisión % → pedido de Mohamed (tarea 5). Los códigos cortos son más fáciles de adivinar: los protege el límite por IP.
- #96 Admin: login y 2FA a todo el ancho, sin franja blanca.
- #95 Docs: este registro actualizado.

- #97 **Lista de medios de pago** en la web (tarjeta, Google Pay, Apple Pay, PayPal): hoy solo sale tarjeta; un método aparece solo si está activado en Admin > Moyens de paiement y hay proveedor listo; `GET /api/pay/methods`; el servidor valida `method`. PayPal sigue sin procesarlo Payzone.
- #98 Docs: registro #94 y #96.
- #100 **Équipe por roles**: una página ordenada por rol con foto; chófer y gestores de logements/excursions ven SOLO lo suyo (filtro en servidor: `tc_filter`), soporte técnico de solo lectura con secciones elegidas (`sup_gate`), lista de chóferes con foto/nombre/color para quien asigna, paleta de 16 colores únicos → Mohamed pidió más estructura y que cada persona vea solo lo suyo.
- #101 Docs: registro #97 y #98.
- #99 (etiqueta «Peut attribuer un chauffeur») se cerró sin fusionar.

## Abierto
- Nada abierto a 17-dic-2026 (tras #110). Estado completo en [ESTADO.md](ESTADO.md).

## Notas sobre la reconstrucción
- El PR #19 no figura en `main` (no se fusionó o se cerró). Las fechas son las del commit en `main` (UTC). La fuente de verdad es `git log`.
- Los pendientes de Mohamed están en [MANIFIESTO.md §10](MANIFIESTO.md).

## 28-dic-2026
- #281 **Cinco idiomas nuevos en la web**: alemán, ruso, chino, japonés y coreano (`/de/`, `/ru/`, `/zh/`, `/ja/`, `/ko/`), con sus correos al cliente. Lo pidió Mohamed. Las condiciones completas y la factura PDF quedan en inglés para esos cinco; pendiente que un nativo repase las traducciones.
