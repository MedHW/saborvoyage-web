# ESTADO · saborvoyage.com

> Foto actual del proyecto. Se actualiza tras CADA PR fusionado (regla en [MANIFIESTO.md §0bis](MANIFIESTO.md)); el detalle cronológico va en [REGISTRO_CAMBIOS.md](REGISTRO_CAMBIOS.md).
> **Última revisión: 17-dic-2026 · último PR fusionado: #110** · PRs abiertos: ninguno.

## En producción (saborvoyage.com)
- **4 servicios**: Transfers (Airport / City, precio fijo por tramos; 7,7 MAD/km entre ciudades; 50 MAD fijos <5 km), Logement (Marrakech y Tánger), Excursions et attractions (con la Excursión Especial Plateau de Kik 4x4, 400 MAD/pers, hasta 4) y **Voiture avec chauffeur privé** (8 ciudades × 4 duraciones, precios MAD ya cargados; km 50/100/200/500).
- **Idiomas**: FR, EN, ES y AR (RTL), y desde el 28-dic-2026 alemán, ruso, chino, japonés y coreano (web y correos al cliente; condiciones completas y factura PDF en inglés para esos cinco; traducciones pendientes de revisión por nativos). Admin en FR·EN·ES.
- **Marca**: «Sabor Voyage» (singular) en todo, con el logo sin la «S» final. Cabecera opción B: idioma a la derecha, moneda con icono, WhatsApp junto al teléfono, «Chauffeur privé» como botón arcilla aparte.
- **Reservas y pago**: Payzone (total o señal 30 %), solo confirma el servidor; facturas PDF y avoirs; reservas TEST fuera de contabilidad. WhatsApp dedicado +212 661 16 49 90.
- **Disponibilidad** de alojamientos en la primera etapa de la ficha (iCal Airbnb/Booking + reservas propias); calendario con el mes entero.
- **Promociones**: códigos de un solo uso (12 caracteres), personalizados, «solo pago total», campañas con comisión; promo fija sin código por excursión; categoría obligatoria (incluye `chauf`).
- **Textos**: descripciones de alojamientos breves (límite 320 caracteres en admin). Regla de oro: nada de textos largos ni listas de amenities/distancias.
- **Equipo**: roles (chófer, gestores, soporte, coordinación), calendar.saborvoyage.com con tareas, Telegram (@SaborVoyageBot, 4 Temas), estadísticas anónimas, `sabor.voyage` redirige 301.

## Hecho hoy (17-dic, PRs #102-#110)
Excursiones y promo fija (#102) · descripciones breves (#103) · disponibilidad en ficha (#104) · chófer privado (#105) · calendario mes entero (#106) · precios del chófer (#107) · cabecera B (#108) · marca singular (#109) · logo/foto -v2 por la caché (#110).

## Pendiente de Mohamed
1. Purgar la caché de Hostinger (hPanel, en francés: Sites web > Gérer > Performances > Gestionnaire de cache > Purger tout) para ver logo y marca nuevos.
2. Chófer: elegir eslogan (A por defecto), definir políticas de horas/km extra y de fin en otra ciudad, confirmar el 60 % camello, rellenar la razón social en Réglages.
3. Prueba real de pago con tarjeta en Payzone; correo acreditativo y requisitos de homologación.
4. Histórico de Telegram (botón «Envoyer les paiements déjà encaissés»); invitar a Badr al grupo.
5. Accesos de calendar.saborvoyage.com y de tareas (Admin > Équipe).
6. Datos fiscales, IVA con el contable, CNDP con un jurista, revisión nativa del árabe.
7. WhatsApp: confirmar si +212 661 15 20 52 también lo es (Badr).
8. Marcar `db-smoke` como comprobación obligatoria en GitHub; cron iCal; correos del equipo; factura SV-TBX5RKP desde Accueil; cambiar la contraseña FTP.
9. Pendiente de definir: copia en la nube cifrada y conservación anonimizada de los datos de búsqueda.

## En curso / abierto
- Nada abierto en GitHub. Pendientes técnicos sin hilo: i18n de textos nuevos que salgan del admin (aparecen en FR hasta añadirlos al diccionario), segunda fase de fidelidad («tras 5 viajes, uno gratis»).

## Cómo actualizar este archivo
Tras cada PR fusionado: cambiar la fecha y el último PR de arriba, añadir el PR a «Hecho» (o crear la sección del día), mover pendientes cerrados, anotar lo abierto. Mismo formato, frases cortas, sin secretos.
