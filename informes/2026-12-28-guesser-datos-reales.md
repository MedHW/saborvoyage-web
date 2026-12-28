# Guesser: datos reales gratuitos en el entorno de pruebas

- **Fecha:** 2026-12-28
- **Quién:** Mohamed con Claude
- **Entorno:** essai (en la web real no cambia nada)

## Qué se ha hecho
Guesser, solo en el entorno de pruebas, ya lee el tiempo real de Marrakech (unos 9 días) y el horario tipo de los trenes que llegan a la ciudad. Quedan preparados, a falta de una clave gratuita en el servidor, los vuelos que llegan al aeropuerto (por horas y cancelados) y el tráfico en directo entre el aeropuerto y el centro.

## Por qué
Mohamed pidió conectar en la app de pruebas vuelos, trenes, tráfico y demás, todo gratuito.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Pruebas automáticas por rol (1047 comprobaciones): solo la propiedad recibe los datos, ninguna clave viaja al navegador, los vuelos cancelados o repetidos no se cuentan y las llamadas se guardan para no repetirlas. En el modo «web real» se comprueba que no sale ninguna llamada. El tiempo se ha visto con datos reales del servicio; vuelos y tráfico solo con respuestas de ejemplo, porque aún no hay clave.

## Cómo deshacerlo
Revertir este cambio en GitHub. No toca reservas, precios ni accesos.

## Pendiente
- Vuelos: crear la cuenta gratuita de AeroDataBox y poner la clave en el archivo privado del servidor. Su plan gratuito no permite uso comercial: vale para probar, no para la versión definitiva.
- Tráfico: activar «Routes API» en la cuenta de Google que ya se usa para las direcciones.
- Waze no ofrece datos a empresas privadas; el tráfico sale de Google.
- Los trenes son un horario tipo no oficial: sin retrasos ni horario de Ramadán.
