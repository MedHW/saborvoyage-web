# Guesser con datos reales, también en la app y el admin definitivos

- **Fecha:** 2026-12-29
- **Quién:** Mohamed con Claude
- **Entorno:** web real y essai

## Qué se ha hecho
El botón Guesser de la app y sus datos externos (tiempo, trenes, vuelos y tráfico) dejan de estar limitados al entorno de pruebas. Sigue siendo solo para los propietarios. Las curvas de ejemplo siguen existiendo únicamente en pruebas.

## Por qué
Mohamed puso la clave de vuelos en el servidor y pidió desplegarlo en la app y el admin definitivos.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Pruebas automáticas (1563 comprobaciones), en modo pruebas y en modo real: el propietario lo ve; recepción, coordinación y chófer reciben un rechazo del servidor. La lectura de vuelos solo se ha probado con respuestas de ejemplo: con la clave real hay que mirarlo en Guesser, Sources, línea «Vols».

## Cómo deshacerlo
Revertir este cambio en GitHub: Guesser vuelve a verse solo en pruebas.

## Pendiente
- Confirmar en pantalla que «Vols» sale conectado. El plan gratuito da 400 unidades al mes; Guesser lee los vuelos de mañana una vez al día y se para solo antes del límite.
- Tráfico: sigue apagado hasta activar «Routes API» en Google.
