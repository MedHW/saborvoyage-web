# Carrusel «Autres excursions et attractions» en la ficha de excursión

- **Fecha:** 2026-12-27
- **Quién:** Mohamed con Claude
- **Entorno:** código en el repositorio (pendiente de probar en essai)

## Qué se ha hecho
Al final de cada ficha de excursión o atracción, la fila de «Autres excursions et attractions» ya no enseña solo tres. Ahora muestra todas las demás en una sola fila que se desliza hacia los lados, como en Netflix. En el móvil se desliza con el dedo y las tarjetas se paran bien alineadas. En ordenador se arrastra con el ratón o se usan dos flechas. En árabe la fila va de derecha a izquierda.

## Por qué
Tarea B del 27-dic pedida por Mohamed: ver todas las demás excursiones sin salir de la ficha, fluido en móvil.

## Cambios de contenido (fotos, textos y precios)
Ninguno. El título de la sección es el mismo, así que las traducciones existentes valen.

## Cómo se ha comprobado
Navegador automático con la ficha de Ouzoud: móvil (390 px), escritorio (1280 px) y árabe. Las 10 tarjetas aparecen, la fila se desliza, la flecha avanza y en árabe el desplazamiento va al revés sin errores en consola. Falta probarlo en un móvil real en essai.

## Cómo deshacerlo
Revertir este cambio en GitHub. La web vuelve a mostrar tres tarjetas.

## Pendiente
Probar en essai desde un móvil real. Se ha subido el `?v=` de index.html.
