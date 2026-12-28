# Tareas extra en el calendario del admin

- **Fecha:** 2026-12-28
- **Quién:** Mohamed con Claude
- **Entorno:** código en rama de pruebas, sin fusionar; no se ha tocado la web real

## Qué se ha hecho
En el calendario del admin hay un botón rojo «Ajouter une tâche». Abre un formulario para añadir un trayecto (origen y destino elegidos de la lista del catálogo o de Google, con vuelta opcional) o una excursión o atracción. Obliga a elegir el chófer y, si quien lo crea es el propietario, a poner cuánto cobra el chófer por ese servicio. La tarea sale en el calendario y llega a la app del chófer elegido, que recibe el aviso. El sueldo queda como «gain» previsto en su banco, igual que cuando se asigna un servicio desde el calendario.

## Por qué
Lo pidió Mohamed: poder añadir tareas extra desde el calendario, con quién las hace y cuánto cobra.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Pruebas de permisos por HTTP con cada rol (`admin/tests/perms_test.php`, 890 comprobaciones, todas correctas). Dirección y propietario pueden; gestor puede pero no fijar el sueldo; solo lectura, recepción, soporte y sin sesión, no. Prueba visual con navegador (escritorio y móvil) con cada rol en copia local: propietario y gestor ven el botón y crean; solo lectura, recepción y sin permisos no tienen el botón y la página les da 403 o no lo muestra. Al hacer click en un día futuro aparece el botón rojo con ese día (y la hora, en Jour/Semaine) ya puestos. Se comprobó también: sin chófer no se crea; lugar fuera de la lista no se crea; un intento fallido no deja reserva; el chófer asignado la ve en su app y otro chófer no.

## Cómo deshacerlo
Revertir el PR. Una tarea ya creada se anula desde Admin > Réservations externes (botón Annuler); queda en el historial.

## Pendiente
- Con el gestor, el sueldo no se puede poner (regla de siempre: solo el propietario). Lo fija el propietario después, al asignar.
- En trayectos con vuelta, el sueldo indicado se aplica a cada tramo.
- Probar en essai (con el admin real) antes de pasar a la web real.
