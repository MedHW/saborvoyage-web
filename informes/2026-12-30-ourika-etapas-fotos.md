# Excursión al Valle de Ourika: etapas y fotos reales

- **Fecha:** 2026-12-30
- **Quién:** Mohamed con Claude
- **Entorno:** código (aún no desplegado)

## Qué se ha hecho
La ficha de la excursión «Vallée de l'Ourika» pasa a mostrar siete fotos reales de hoy, ordenadas como el viaje: mirador sobre el pueblo bereber, parada en Dar da Ali (terraza, salón y vista desde arriba) y comida junto al río. El programa tiene cinco etapas cortas: salida, panorama, Dar da Ali, comida y regreso. Todo está traducido a los nueve idiomas.

## Por qué
Mohamed pasó fotos del día de hoy y pidió enseñar las etapas del viaje, con parada en Dar da Ali y final en el punto de la ubicación que indicó.

## Cambios de contenido (fotos, textos y precios)
Pantalla del admin: Excursions › Vallée de l'Ourika (se aplica sola una vez al desplegar, solo si la ficha sigue como estaba).
- Fotos, antes: las dos de siempre (p172 y u_ourika). Después: las siete nuevas.
- Programa, antes: 9 h salida, 10 h 30 pueblo, 11 h 30 Setti Fatma y cascadas, 17 h regreso. Después: Départ, Panorama, Dar da Ali, Déjeuner, Retour, sin horas.
- Texto de la tarjeta, antes: «Setti Fatma, les villages berbères et les cascades au pied de l'Atlas.» Después: «Villages berbères, maison rurale sur la vallée et déjeuner au bord de la rivière.»
- Precios, duración y «compris»: no se tocan.

## Cómo se ha comprobado
Pruebas nuevas `admin/tests/exc_ourika_test.php` (también en la integración continua con MariaDB), `exc_short_test.php` y `tests/lang.test.js`. No probado en la web real.

## Cómo deshacerlo
La ficha de antes queda guardada en la base de datos (clave `bak_exc_ourika`). En el admin se pueden volver a poner las fotos y las etapas a mano, o revertir el PR.

## Pendiente
- Las fotos con caras de clientes, niños o matrículas se han dejado fuera. Para usarlas hace falta el permiso de los clientes.
- Son capturas de WhatsApp (1600 px). Con los originales enviados como documento se podría subir la calidad.
- El campo interno «Lieu» de la excursión aún dice «Ourika Valley, Setti Fadma»: confirmar si el punto final cambia el lugar.
- Mohamed debe confirmar si las horas deben aparecer en el programa.
