# Logo de la cabecera y del pie más ligero

- **Fecha:** 2026-12-31
- **Quién:** Claude, a petición de Mohamed
- **Entorno:** web real (tras fusionar)

## Qué se ha hecho
La cabecera y el pie cargaban el logo grande (1000 px, 46 KB) para mostrarlo a 85 px. Ahora usan una copia del mismo logo a 260 px (unos 6 KB), y el navegador la pide antes que el resto (`preload`). El logo grande solo se usa en el centro de la portada. No se ha redibujado nada: es el mismo archivo reducido. Archivo nuevo `img/logo-s.png`, cambios en `index.html` con `?v=` subido.

## Por qué
Mohamed dijo que los logos tardan en aparecer. Medido en la web real: en una carga en frío el logo de la cabecera terminaba a casi 1 s; las peticiones a Hostinger tienen picos de espera de 0,2 a 0,8 s incluso en archivos diminutos, así que cuanto menos pese y antes se pida, mejor.

## Cambios de contenido (fotos, textos y precios)
Ninguno. Si en Admin > Réglages se sube un logo propio, sigue mandando ese.

## Cómo se ha comprobado
Comparación visual de ambos logos sobre fondo oscuro (idénticos a simple vista) y medición antes y después en la ficha de excursión, en frío y repetida.

## Cómo deshacerlo
Revertir el PR. No hay datos que restaurar.

## Pendiente
Nada. Los picos de espera de Hostinger no dependen de la web.
