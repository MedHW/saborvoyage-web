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

## Simulacro en la app amarilla (essai)
El usuario de prueba «poli» tiene ahora la opción «Ménage» en su selector de rol. Al elegirla se crean tres limpiezas de ejemplo para hoy (apartamentos reales del catálogo) y se puede recorrer todo el flujo. El selector sigue visible para volver a otro rol. Solo funciona en el entorno de pruebas y solo con ese usuario; en la web real el selector responde «no».
