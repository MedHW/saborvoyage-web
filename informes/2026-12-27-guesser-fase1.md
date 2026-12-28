# Guesser, fase 1 (nota 1 a 10 por día)

- **Fecha:** 2026-12-27
- **Quién:** Mohamed, con Claude
- **Entorno:** código listo para probar en essai; aún no está en la web real

## Qué se ha hecho
Una pantalla nueva en el admin, «Guesser», solo para el propietario. Da a cada día de los próximos 12 meses una nota de 1 (día más tranquilo) a 10 (día más cargado). Muestra también las reservas de transfer ya pagadas de mañana, hora por hora, y una lista de eventos que se añaden a mano (maratón, festivales).

## Por qué
Mohamed pidió saber cuántos turistas pueden llegar cada día para decir a los chóferes cuándo y dónde esperar.

## Rediseño del 28 de diciembre
Mohamed pidió otro aspecto. Ahora la entrada muestra la nota de mañana en grande y cuatro mosaicos: hora por hora, calendario, eventos y fuentes. Sigue el estilo de la app (hoja blanca sobre gris, cifras grandes). Está en francés, inglés y español. En el entorno de pruebas, si mañana no hay traslados pagados, la gráfica enseña curvas de ejemplo con la etiqueta «Exemple»; en la web real nunca hay datos de ejemplo.

## Qué entra en la nota
Temporada típica (estimación), vacaciones y fiestas ya cargadas para los precios, eventos escritos a mano y nuestras reservas pagadas reales (nunca las de prueba). Vuelos, trenes, tiempo y tráfico todavía NO están conectados: necesitan cuentas de pago y se activarán cuando Mohamed lo decida.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Pruebas de accesos (`admin/tests/perms_test.php`, 896 comprobaciones): solo el propietario abre Guesser; gestor, lectura, recepción y chófer reciben 403 también en los datos y al crear eventos; el propietario recibe 365 días con notas de 1 a 10. También se abrió en un navegador (móvil y escritorio) con cada rol: solo el propietario ve el enlace y la pantalla; se añadió y borró un evento. Falta repetirlo a mano en essai con cada rol, en la web y en la pestaña Admin de la app.

## Cómo deshacerlo
Revertir el PR. La tabla `gs_events` queda vacía e inofensiva.

## Pendiente
- Probar en essai con cada rol antes de fusionar.
- Decidir si se activan AeroDataBox, el plan comercial de Open-Meteo y el tráfico de Google (no se ha puesto ninguna clave).
