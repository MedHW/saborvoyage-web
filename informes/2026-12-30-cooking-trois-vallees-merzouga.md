# Dos actividades nuevas: cooking class y Merzouga (Trois Vallées ya publicada aparte)

- **Fecha:** 2026-12-30
- **Quién:** Mohamed, con Claude
- **Entorno:** rama de pruebas, PR en borrador (nada en la web real todavía)

## Qué se ha hecho
Se añaden tres fichas en «Excursions et attractions»: una cooking class en Marrakech (té de menta y tajine que preparan y se comen allí), «Les Trois Vallées» (un día desde Marrakech) y «Merzouga, nuit dans le désert» (tres días, una noche bajo la tienda). Textos breves, traducidos a los nueve idiomas. Se crean una sola vez al publicar; después se editan en el admin.

## Por qué
Lo pidió Mohamed el 30-12. No dio precios ni duraciones: dijo que se estimaran y que Badr los corrija cuando vuelva.

## Cambios de contenido (fotos, textos y precios)
Valores ESTIMADOS, provisionales. En la web real y en essai se crean al publicar (pantalla Admin > Contenu > Excursions). Antes: no existían.
- Cooking class: 3 h, 400 MAD por persona, 4 fotos (té a la menta, tajine, especias y zoco de Marrakech).
- Trois Vallées (datos reales de Mohamed, 30-12): 12 h, 700 MAD por persona, mínimo 2 personas, sin modalidad grupo/privada, salidas todos los días, oferta del 30 % (490 MAD por persona) sin fecha de fin. 4 fotos de pueblos y montañas del Alto Atlas.
- Merzouga: 3 días y 2 noches (hotel en el Sur la primera, tienda en las dunas la segunda), 2 200 MAD por persona en un solo precio; 4 fotos reales de las dunas del Erg Chebbi.
Qué incluye cada una también es una suposición: Badr debe confirmarlo.

## Cómo se ha comprobado
Prueba nueva `admin/tests/exc_new3_test.php` (añadida a CI): las tres se crean una vez, no se pisa lo que el equipo edite y el servidor calcula el precio. `node tests/lang.test.js` pasa. Subido el `?v=` de index.html.

## Cómo deshacerlo
Admin > Contenu > Excursions: borrar las tres fichas. No se vuelven a crear solas (queda un marcador interno).

## Fotos y créditos
Fotos de Flickr con licencia Creative Commons que permite uso comercial (CC BY 2.0 o CC BY-SA 2.0), reducidas a 1 000 px. El crédito (autor y licencia) sale al pie de cada ficha, en el campo `cr` de la ficha del admin: no hay que quitarlo mientras se usen esas fotos. Si Badr las sustituye por fotos propias, se borra ese campo.
Cooking class: Thibaut Démare, Donna McNiel, patrick janicek, cattan2011. Trois Vallées: macchi, John Fielding, G M Hampshire. Merzouga: cattan2011, Julio Gago, Dimitry B.
Las fotos de los valles son del Alto Atlas en general, no de un valle concreto; las de cocina no son de una escuela concreta.

## Pendiente: lista corta para Badr
1. Cooking class y Merzouga: precios, duraciones y qué incluyen (estimados). Trois Vallées ya tiene precio real.
2. Cooking class: lugar, si hay recogida y mínimo de personas. El programa (té, tajine, comida) es el que pidió Mohamed.
3. Trois Vallées: cuáles son las tres vallées, el programa real (ahora es genérico) y hasta cuándo dura la oferta del 30 %.
4. Merzouga: ruta propuesta Marrakech, Tichka y Aït-Ben-Haddou, noche en el valle del Dadès, gargantas del Todra, Merzouga con noche en tienda, vuelta el tercer día. Confirmar la ruta y que el último día (unos 550 km) es aceptable; confirmar dónde se duerme la primera noche.
5. Cambiar las fotos por propias cuando las haya.
6. Las traducciones a los cinco idiomas nuevos y al árabe siguen pendientes de revisión nativa.
Con precios estimados no conviene publicar: un cliente podría reservar y pagar.
