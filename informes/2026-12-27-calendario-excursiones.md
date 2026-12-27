# Calendario de precios y fechas cerradas para todas las excursiones

- **Fecha:** 2026-12-27
- **Quién:** Mohamed con Claude
- **Entorno:** rama de pruebas (essai) antes de la web real

## Qué se ha hecho
El calendario de precios que ya tenían las atracciones se abre a todas las excursiones. En Admin > Prix & saisons cada excursión aparece en la lista, con su calendario: precio de un día, temporadas y, nuevo, «Fermer ces dates à la réservation» para bloquear fechas. En la web, al elegir la fecha se abre el calendario con el precio por persona de cada día; los días cerrados salen tachados y no se pueden elegir. El precio que se muestra es el mismo que cobra el servidor, que además rechaza un día cerrado.

## Por qué
Petición de Mohamed (tarea D del 27-dic): calendario de excursiones como el de los apartamentos, con filtro por actividad, bloqueo de fechas y precio por día.

## Cambios de contenido (fotos, textos y precios)
Ninguno. Ningún precio se ha tocado: mientras no se guarde un precio de día o una temporada, cada excursión cobra el precio de su ficha. En la ficha, el texto fijo «Par personne» de las excursiones pasa a «À partir de, par personne». Los precios los gestiona Badr en el admin.

## Cómo se ha comprobado
- Pruebas del servidor (`admin/tests/exc_px_test.php`, `perms_test.php`, `exc_min_test.php`, `exc_soldout_test.php`, `promo_att_test.php`): todas correctas; se añadieron casos de precio por día en excursiones y de día cerrado rechazado.
- Calendario de la web en móvil (390 px) revisado con captura: precios por día, días cerrados tachados.
- Prueba con cada rol en un entorno local con cuentas de prueba, abriendo el admin y la app en un navegador:
  - Dirección: abre el calendario, cambia un precio, cierra y reabre días, también desde la pestaña Admin de la app.
  - Lectura: lo ve, pero el servidor rechaza guardar.
  - Recepción: no recibe ninguna excursión ni sus precios, ni en el admin ni en la pestaña Admin de la app, y el servidor rechaza guardar.
  - Chófer: no tiene pestaña Admin, y el admin le pide iniciar sesión.
- Precio mostrado y precio del servidor comparados en todas las excursiones y fórmulas durante 380 días: 4.940 comparaciones, ninguna diferencia.
- Un cliente tampoco puede pedir el cambio de su reserva a un día cerrado; el equipo sí puede hacerlo a mano.
- `tests/pay-amounts.test.js` fallaba también en la versión publicada. Era la prueba, no los cobros: usaba la excursión de Agafay, que está en «Complet» desde el 25-dic y ya no abre la reserva, y esperaba un texto en minúsculas que ahora sale en mayúsculas. Corregida, pasa también sobre la versión publicada.

## Cómo deshacerlo
Revertir el PR. Los datos guardados (precios de día, días cerrados) quedan en el admin sin efecto: los precios de la ficha vuelven a ser los únicos usados en excursiones.

## Pendiente
Visto bueno de Mohamed y prueba en essai desde un móvil real. La prueba de importes no se ejecuta sola en GitHub: conviene añadirla.
