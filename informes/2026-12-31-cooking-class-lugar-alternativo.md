# Cooking class: lugar alternativo cuando la villa está ocupada

**Fecha:** 31-12-2026 · **Pedido por:** Mohamed

## Qué se hizo
- La cooking class se hace en Cycas Villa Targa. Si la villa está ocupada ese día (Airbnb, Booking, bloqueo del equipo o reserva de la web, contando el día de llegada y el de salida), el atelier pasa a la terraza de la residencia Prestigia.
- El cliente lo ve en el calendario antes de pagar («Ce jour-là, l'atelier a lieu à…»).
- El lugar queda escrito en la reserva al pagar: sale en el correo de confirmación, en el bono y en el texto que ve el equipo (con aviso «lugar de reemplazo»), con enlace al mapa.
- Si los dos sitios están ocupados, ese día no se vende.
- Las reservas ya hechas no cambian de lugar. Si un cliente o el equipo cambia la fecha de una reserva, el lugar se recalcula con la fecha nueva.

## Contenido en la base de datos
Pantalla: Contenu > Excursions > Cooking class (campos `host` y `alt`, aún sin pantalla propia: se pusieron por migración única). Antes: sin lugar de reemplazo. Después: villa (`villa`) como lugar principal; terraza Prestigia (`prestigia-luxury-golf-pool-view-residenc`, unidad `umxnu73hu`) como reemplazo. Entorno: web real y essai.

## Cómo se comprobó
`exc_place_test.php`: día libre, villa ocupada, las dos ocupadas, y que la API pública solo marca los días que cambian. No toca accesos, sesiones ni roles.

## Cómo deshacerlo
Quitar `host`/`alt` de la ficha (hoy lo puede hacer quien tenga acceso a la base) o cerrar días desde Prix & saisons.

## Pendiente
- Decisión mía: la villa cuenta como ocupada también el día de llegada y de salida, porque la hora de la clase no está fijada.
- Mohamed escribió «Que no aparezca…» sin terminar: no sé qué no debe aparecer. Por ahora los días sin lugar libre aparecen cerrados.
- El nombre exacto y la dirección de la terraza Prestigia los he tomado de su ficha de alojamiento; que Mohamed los confirme.
- Falta una pantalla en el admin para cambiar estos dos lugares sin tocar la base.
