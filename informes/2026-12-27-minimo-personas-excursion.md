# Mínimo de personas por excursión

- **Fecha:** 2026-12-27
- **Quién:** Mohamed con Claude
- **Entorno:** pruebas locales; pendiente de essai

## Qué se ha hecho
El campo «Personnes minimum» ya existía en el admin (ficha de cada excursión o atracción) y el servidor ya rechazaba las reservas por debajo del mínimo. Faltaba lo visible: ahora la web explica el mínimo con una frase breve bajo el selector de personas, en francés, inglés, español y árabe. El campo del admin lleva además una pequeña ayuda.

## Por qué
Mohamed pidió poder fijar un mínimo de personas por excursión o atracción desde el admin (tarea A del 27-dic).

## Cambios de contenido (fotos, textos y precios)
ninguno. No se ha tocado ningún valor del admin. Un mínimo vacío o 1 significa sin mínimo.

## Cómo se ha comprobado
Pruebas del servidor `exc_min_test` y `lang_test` en verde. Captura en móvil de la reserva con mínimo 2: la frase aparece y el selector no baja de 2.

## Cómo deshacerlo
Revertir este PR. Los mínimos ya guardados en el admin no cambian.

## Pendiente
Subir el `?v=` ya está hecho (20261227d). Falta probarlo en essai y que Mohamed lo vea.
