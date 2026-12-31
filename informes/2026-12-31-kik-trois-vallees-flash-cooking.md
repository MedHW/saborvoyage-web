# Kik normal, Trois Vallées en oferta flash y cooking class en la villa

- **Fecha:** 2026-12-31
- **Quién:** Mohamed, con Claude
- **Entorno:** web real (publicación pedida por Mohamed)

## Qué se ha hecho
Plateau du Kik pierde el cuadro especial y queda como una excursión normal. Les Trois Vallées deja la promoción fija y pasa a una oferta flash del 30 % hasta el 6 de enero a las 23:59 (hora de Marruecos), con las fotos propias de Mohamed del valle de Ourika (la del coche con los clientes mirando el paisaje, primera). La cooking class pasa a «attraction» (actividad en el sitio) en la villa Targa y usa fotos de la villa.

## Por qué
Lo pidió Mohamed el 31-12. Las fotos del anuncio de otra empresa NO se usan.

## Cambios de contenido (fotos, textos y precios)
Web real, Admin > Contenu > Excursions y Offres flash:
- Kik: antes con cuadro especial, ahora normal. Precio sin cambios.
- Trois Vallées: antes promoción fija 30 %, ahora oferta flash «Offre de lancement» −30 % (700 → 490 MAD por persona), solo del 31-12 al 6-1; después vuelve a 700. Fotos nuevas, sin crédito Flickr.
- Cooking class: antes excursión en «Marrakech» con fotos de Flickr de souk, ahora actividad en «Cycas Villa Targa, Marrakech», fotos de la villa (cocina, patio, jardín) más té y tajine. Precio 400 MAD sin cambios.

## Cómo se ha comprobado
Pruebas nuevas `exc_tv_flash_test.php` (el 30 % se aplica una sola vez, termina el 6-1 a las 23:59) y las de excursiones, ofertas flash, permisos (1833 comprobaciones) y textos. Subido el `?v=`.

## Cómo deshacerlo
Admin > Offres flash: apagar la oferta. Admin > Contenu > Excursions: volver a poner fotos o tipo.

## Pendiente
Cooking class: lugar alternativo (terraza Prestigia) cuando la villa esté ocupada, mercado/chef/tope de personas/recogida sin confirmar. Fin del 30 % solo para reservas hasta el 6-1 (lo dicho por Mohamed).

## Añadido tras unir con la ficha nueva (#356)
- Cooking class: «Lieu de rendez-vous» rellenado con Cycas Villa Targa (Targa, Marrakech) y su punto en el mapa. Pantalla: Admin > Contenu > Excursions > Cooking class. Antes: vacío. Después: `Cycas Villa Targa / Targa, Marrakech`, coordenadas de la villa. Entorno: web real y essai (migración única).
- Para deshacer: vaciar esos dos campos en la misma pantalla.

## Precio de la oferta en la ficha
- La ficha de Les Trois Vallées enseñaba 700 MAD sin elegir fecha. Ahora, si hay una oferta flash hoy, enseña 700 tachado, 490 MAD, «−30 % · Offre flash» y «Jusqu'au 06/01/2027». El cobro no cambia: el servidor ya aplicaba 490 en las fechas de la oferta.
- Deshacer: quitar el cambio en `index.html` (función `exc`) o desactivar la oferta en Admin > Offres flash.
