# Siempre se puede empezar el siguiente trayecto

- **Fecha:** 2026-12-27
- **Quién:** Mohamed con Claude
- **Entorno:** código (web real y essai, mismo código)

## Qué se ha hecho
En la pantalla del día del chófer, aunque ya tenga un trayecto en curso, el siguiente aparece con su deslizador «Glissez pour commencer». Además se puede empezar un trayecto de hoy o de días futuros; solo los días pasados quedan fuera. La hora nunca bloquea: el servidor ya no comprobaba la hora.

## Por qué
Mohamed pidió que siempre se pueda empezar el siguiente trayecto, sin depender de que sea justo la hora.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Revisión del código del servidor (empezar solo falla si el trayecto ya está terminado o no existe) y comprobación de sintaxis de la app. Falta verlo en un móvil con un chófer de prueba en essai.

## Cómo deshacerlo
Revertir el cambio de `calendar/assets/app.js` (PR de este informe).

## Pendiente
Probarlo en essai con un chófer que tenga dos trayectos el mismo día.
