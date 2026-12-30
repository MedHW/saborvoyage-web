# Excursión al Valle de Ourika: etapas y fotos reales

- **Fecha:** 2026-12-30
- **Quién:** Mohamed con Claude
- **Entorno:** código (aún no desplegado)

## Qué se ha hecho
La ficha de la excursión «Vallée de l'Ourika» pasa a mostrar cinco fotos reales de hoy, ordenadas como el viaje: mirador sobre el pueblo bereber, parada en Dar da Ali (terraza, salón y vista desde arriba) y vista aérea de la comida junto al río. El programa tiene cinco etapas cortas: salida, panorama, Dar da Ali, comida y regreso. Todo está traducido a los nueve idiomas.

## Por qué
Mohamed pasó fotos del día de hoy y pidió enseñar las etapas del viaje, con parada en Dar da Ali y final en el punto de la ubicación que indicó.

## Cambios de contenido (fotos, textos y precios)
Pantalla del admin: Excursions › Vallée de l'Ourika (se aplica sola una vez al desplegar, solo si la ficha sigue como estaba).
- Fotos, antes: las dos de siempre (p172 y u_ourika). Después: las cinco nuevas.
- Campo «Lieu» (solo para el buscador del admin), antes: «Ourika Valley, Setti Fadma». Después: «Vallée de l'Ourika, Dar da Ali · 31.2402737, -7.8762989» (punto final indicado por Mohamed).
- Programa, antes: 9 h salida, 10 h 30 pueblo, 11 h 30 Setti Fatma y cascadas, 17 h regreso. Después: Départ, Panorama, Dar da Ali, Déjeuner, Retour, sin horas.
- Texto de la tarjeta, antes: «Setti Fatma, les villages berbères et les cascades au pied de l'Atlas.» Después: «Villages berbères, maison rurale sur la vallée et déjeuner au bord de la rivière.»
- Precios, duración y «compris»: no se tocan.

## Cómo se ha comprobado
Pruebas nuevas `admin/tests/exc_ourika_test.php` (también en la integración continua con MariaDB), `exc_short_test.php` y `tests/lang.test.js`. No probado en la web real.

## Cómo deshacerlo
La ficha de antes queda guardada en la base de datos (clave `bak_exc_ourika`). En el admin se pueden volver a poner las fotos y las etapas a mano, o revertir el PR.

## Pendiente
- Se descartaron dos fotos del río (comensales en primer plano y un niño en la pasarela) y las que tienen caras de clientes, niños o matrículas se han dejado fuera. Para usarlas hace falta el permiso de los clientes.
- Son capturas de WhatsApp (1600 px). Con los originales enviados como documento se podría subir la calidad.
- La web no tiene mapa por excursión: el punto final solo queda en el campo «Lieu». Si se quiere un enlace a Google Maps en la ficha, es una función nueva.
- Mohamed debe confirmar si las horas deben aparecer en el programa.
