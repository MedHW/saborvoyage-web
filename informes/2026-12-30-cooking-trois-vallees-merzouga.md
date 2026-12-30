# Tres actividades nuevas: cooking class, Trois Vallées y Merzouga

- **Fecha:** 2026-12-30
- **Quién:** Mohamed, con Claude
- **Entorno:** rama de pruebas, PR en borrador (nada en la web real todavía)

## Qué se ha hecho
Se añaden tres fichas en «Excursions et attractions»: una cooking class en Marrakech (té de menta y tajine que preparan y se comen allí), «Les Trois Vallées» (un día desde Marrakech) y «Merzouga, nuit dans le désert» (tres días, una noche bajo la tienda). Textos breves, traducidos a los nueve idiomas. Se crean una sola vez al publicar; después se editan en el admin.

## Por qué
Lo pidió Mohamed el 30-12. No dio precios ni duraciones: dijo que se estimaran y que Badr los corrija cuando vuelva.

## Cambios de contenido (fotos, textos y precios)
Valores ESTIMADOS, provisionales. En la web real y en essai se crean al publicar (pantalla Admin > Contenu > Excursions). Antes: no existían.
- Cooking class: 3 h, 400 MAD por persona, foto provisional del campamento.
- Trois Vallées: 12 h, en grupo 350 MAD por persona o privada 900 MAD fijos para 1-2 personas y 200 MAD por viajero de más (como Ourika y Ouzoud); fotos del Atlas y de Ourika.
- Merzouga: 3 días y 2 noches (hotel en el Sur la primera, tienda en las dunas la segunda), 2 200 MAD por persona en un solo precio; fotos provisionales del desierto de Agafay (no son de Merzouga).
Qué incluye cada una también es una suposición: Badr debe confirmarlo.

## Cómo se ha comprobado
Prueba nueva `admin/tests/exc_new3_test.php` (añadida a CI): las tres se crean una vez, no se pisa lo que el equipo edite y el servidor calcula el precio. `node tests/lang.test.js` pasa. Subido el `?v=` de index.html.

## Cómo deshacerlo
Admin > Contenu > Excursions: borrar las tres fichas. No se vuelven a crear solas (queda un marcador interno).

## Pendiente
Precios, duración, horario y lo incluido reales (Badr). Fotos propias: las provisionales no son del sitio. Cooking class: confirmar lugar y si hay recogida. Merzouga: confirmar itinerario y alojamiento. Las traducciones a los cinco idiomas nuevos y al árabe siguen pendientes de revisión nativa. Con precios estimados no conviene publicar: un cliente podría reservar y pagar.
