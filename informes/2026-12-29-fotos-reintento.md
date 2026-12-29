# Reintento de fotos que no cargan

- **Fecha:** 2026-12-29
- **Quién:** Claude, a petición de Mohamed
- **Entorno:** web real (tras fusionar)

## Qué se ha hecho
Si una foto no carga, la web la pide de nuevo hasta dos veces (a los 1,2 s y a los 3,5 s). Mientras tanto se ve un fondo suave en lugar de un hueco vacío. Archivo nuevo `imgretry.js`, una línea de estilo en `kit.css` y su enlace en `index.html` (con `?v=` subido).

## Por qué
Medido hoy: las fotos pesan poco (unos 40 KB), pero el filtro anti-robots de Hostinger bloquea al azar cerca del 7 % de las peticiones y devuelve una página de comprobación en vez de la foto. Mohamed pidió empezar por aquí y por bajar ese filtro en hPanel.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Pruebas de `tests` ejecutadas, y simulación en navegador de una foto que falla una vez y carga a la segunda.

## Cómo deshacerlo
Quitar la línea de `imgretry.js` en `index.html` (o revertir el PR). No hay datos que restaurar.

## Pendiente
Mohamed debe bajar el nivel de seguridad de la CDN en hPanel (Medium o Low). Es lo que quita la causa; este cambio solo la disimula.
