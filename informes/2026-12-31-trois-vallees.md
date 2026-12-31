# Nueva excursión: Les Trois Vallées

- **Fecha:** 2026-12-31
- **Quién:** Mohamed, con Claude
- **Entorno:** web real (publicación pedida por Mohamed el 30-12)

## Qué se ha hecho
Se añade la excursión «Les Trois Vallées» a «Excursions et attractions»: un día desde Marrakech, 4 fotos del Alto Atlas con su crédito, programa breve y la nota «Minimum 2 personnes». Se crea una sola vez al publicar; después se edita en el admin. La cooking class y Merzouga NO salen: siguen en otra propuesta con precios estimados.

## Por qué
Mohamed dio los datos reales y pidió publicarla.

## Cambios de contenido (fotos, textos y precios)
Admin > Contenu > Excursions, ficha nueva (antes no existía), web real:
- 700 MAD por persona, mínimo 2 personas, sin modalidad grupo/privada, salidas todos los días.
- Oferta de lanzamiento del 30 %: 490 MAD por persona, sin fecha de fin.
- Fotos de Flickr con licencia Creative Commons (CC BY / BY-SA 2.0): macchi, John Fielding, G M Hampshire. El crédito sale al pie de la ficha (campo `cr`); si se cambian por fotos propias, se borra.

## Cómo se ha comprobado
Prueba nueva `admin/tests/exc_tv_test.php` (en CI): se crea una vez, 1 persona se rechaza, 2 pagan 980 MAD. `node tests/lang.test.js` pasa. Revisada en móvil. Subido el `?v=` de index.html.

## Cómo deshacerlo
Admin > Contenu > Excursions: borrar la ficha o quitar el interruptor de la oferta. No se vuelve a crear sola.

## Pendiente
Cuáles son las tres vallées y el programa real (ahora genérico, sin nombrarlas). Hasta cuándo dura la oferta del 30 %. Las fotos son del Alto Atlas en general, no de un valle concreto. Traducciones a los cinco idiomas nuevos y al árabe, pendientes de revisión nativa.
