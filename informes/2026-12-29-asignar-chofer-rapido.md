# Asignar un chófer en uno o dos toques

- **Fecha:** 2026-12-29
- **Quién:** Claude, a petición de Mohamed
- **Entorno:** pendiente de probar en essai antes de la web real

## Qué se ha hecho
La ficha de cada reserva (interna o externa) tiene ahora un bloque «Chauffeur»: un botón por trayecto (ida y vuelta por separado), se abre la lista de chóferes y un toque asigna o cambia. Si el chófer ya tiene un servicio a menos de 3 horas, sale «déjà un service» junto a su nombre; si el trayecto está cedido a un partner, un aviso lo dice. En la lista de reservas cada fila muestra el chófer o «À attribuer». El calendario del admin también avisa del doble servicio.

## Por qué
Mohamed pidió una forma rápida de asignar un trayecto a un conductor, tanto en reservas internas como externas.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Prueba nueva admin/tests/assign_test.php (asignar, cambiar, aviso de doble servicio, nombre inventado rechazado, recepción sin acceso) y las de calendario, app y permisos, todas en verde.

## Cómo deshacerlo
Revertir el PR. No toca datos ni esquema.

## Pendiente
Probar en el navegador con cada rol (dirección, recepción, chófer) en essai; la app móvil ya permitía asignar y ahora comparte la misma función en el servidor.
