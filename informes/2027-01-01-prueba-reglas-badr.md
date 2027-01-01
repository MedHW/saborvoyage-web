# Prueba de las reglas de publicación

- **Fecha:** 2027-01-01
- **Quién:** Badr con Claude
- **Entorno:** solo el repositorio; la web real y essai no cambian de aspecto ni de funcionamiento

## Qué se ha hecho
Se ha cambiado una sola línea de `informes/README.md` (se añade «con facilidad») y se ha abierto una propuesta de cambio sin informe, a propósito. Después se ha añadido este informe.

## Por qué
Badr pidió esta prueba para comprobar, antes de empezar a trabajar, que ningún cambio suyo se puede publicar sin dejar un informe para Mohamed.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Sin informe, el control `informe` salió en rojo con el mensaje «No hay informe» y GitHub marcó la fusión como bloqueada, aunque `db-smoke` ya estaba en verde. No se intentó saltar el bloqueo. El cambio no toca accesos, roles, pagos, admin ni app, así que no hacía falta probar con cada rol.

## Cómo deshacerlo
En GitHub, abrir la propuesta de cambio de esta prueba, ya fusionada, y pulsar «Revert». No hay nada que deshacer en el admin.

## Pendiente
Nada. Mohamed ya ha dado el visto bueno a Badr para empezar a trabajar.
