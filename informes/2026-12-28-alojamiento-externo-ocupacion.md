# Alojamiento en el botón rojo y ocupación visible en el calendario

- **Fecha:** 2026-12-28
- **Quién:** Mohamed con Claude
- **Entorno:** web real (admin)

## Qué se ha hecho
El botón rojo «Ajouter une tâche» del Calendrier tiene un tercer tipo, Logement: apartamento, entrada, salida y por dónde llegó la reserva. Encima del calendario hay una franja «Occupation des logements» con todas las noches cerradas de cada apartamento y su origen (web, externa, a mano, Airbnb, Booking). En Prix & saisons y en Contenu, Calendriers, una reserva externa ya dice «Réservation externe» y no «Réservé sur le site».

## Por qué
Mohamed creó una reserva externa (Coralia, 31 de diciembre a 3 de enero) y no la veía en el calendario ni en Prix & saisons. Las noches sí estaban cerradas en la web; el admin solo pintaba el día de entrada y el de salida.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
En navegador, escritorio y móvil, creando una reserva externa y un bloqueo a mano y mirando el Calendrier, Prix & saisons y Calendriers. Con la prueba automática de permisos, entrando con cada rol (propietario, gestor, lectura, recepción, cuenta limitada, sin sesión) y con la app: solo dirección crea, recepción no entra, nadie recibe nombres ni importes en la franja. También se comprobó que la web pública y el iCal exportado cierran las noches y que se liberan al anular la reserva.

## Cómo deshacerlo
Revertir este PR en GitHub. Las reservas y los bloqueos creados no se pierden. Para quitar una reserva externa: Réservations externes, Logement, «Annuler». Para quitar un bloqueo a mano: Contenu, Calendriers, «Retirer».

## Pendiente
La franja es provisional: el calendario nuevo por apartamento (versión A elegida por Mohamed) la sustituirá. Las noches de una reserva en curso ya no se pueden quitar a mano desde Calendriers: hay que anular la reserva.
