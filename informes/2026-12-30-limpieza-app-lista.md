# App de limpieza lista para usar

- **Fecha:** 2026-12-30
- **Quién:** Claude, para Mohamed
- **Entorno:** pruebas locales

## Qué se ha hecho
La persona de limpieza recibe ahora un aviso en el móvil cuando se le asigna una limpieza (apartamento, día y horas, nada de clientes) y puede activar o apagar las notificaciones en su pestaña Compte. La app de Android no necesita paquete nuevo: se actualiza sola desde el servidor, porque no hay complementos nuevos.

## Por qué
Tarea de Mohamed del 30-dic: preparar la app para limpieza.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
`clean_test.php` (123 comprobaciones, incluye el aviso) y `appshell_test.php`.

## Cómo deshacerlo
Revertir el PR.

## Pendiente
Probar en un teléfono real con una cuenta Ménage; crear las cuentas y asignar las primeras limpiezas.
