# Fotos de portada y primera foto de Coralia

- **Fecha:** 2026-12-31
- **Quién:** Mohamed, con Claude
- **Entorno:** web real (fusión pedida por Mohamed)

## Qué se ha hecho
La portada enseña ahora tres fotos reveladas: el Toyota, la piscina y los camellos de la Palmeraie. En Coralia, la primera foto (y la de la lista) es el salón, no la terraza con el coche.

## Por qué
Lo pidió Mohamed. Las tres fotos salen de lo que ya estaba subido a la web; no se ha subido nada nuevo.

## Cambios de contenido (fotos, textos y precios)
- Admin > Réglages > carrusel de portada, web real. Antes: Villa Targa, Atlas, camellos del desierto, Essaouira, Villa Targa (valor por defecto del código; el admin no tenía carrusel propio). Después: Toyota, piscina, camellos de la Palmeraie, Atlas, Essaouira. Si alguien guarda el carrusel desde el admin, ese valor manda.
- Admin > Logements > Coralia, web real. Antes: foto de portada y primera = terraza con el coche (la primera de la lista era el dormitorio). Después: salón en primero y como portada; las demás se conservan. Se aplica una sola vez, sola, al desplegar.

## Cómo se ha comprobado
Portada en móvil y escritorio con las fotos reales de la web. Prueba nueva `admin/tests/coralia_first_test.php` (en CI). Subido el `?v=`.

## Cómo deshacerlo
Admin > Réglages: cambiar el carrusel de portada. Admin > Logements > Coralia: poner otra foto primera. No se repite sola.

## Pendiente
Nada.
