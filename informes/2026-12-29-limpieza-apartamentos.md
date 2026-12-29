# Equipo de limpieza y estado de los apartamentos

- **Fecha:** 2026-12-29
- **Quién:** Claude, para Mohamed
- **Entorno:** pruebas locales (nada publicado todavía)

## Qué se ha hecho
Hay un rango nuevo, **Ménage**, que entra solo por la app y ve únicamente sus limpiezas: apartamento, hora prevista y real, y una sucesión de seis pasos (clientes se van, llegada, limpieza, controles, problemas, listo). La app está en francés, inglés, español y árabe (de derecha a izquierda). En el admin hay una sección nueva, **Appartements**: lista con foto, título y estado (ocupado, a limpiar, listo, inactivo), y una ficha por apartamento donde se activa o desactiva lo que tiene (aire, piscina, lavadora…). Cada equipamiento añade su control a la limpieza. Un problema que bloquea deja el apartamento inactivo hasta que la dirección lo marca como resuelto.

## Por qué
Tarea H de Mohamed (27-dic), con la versión A elegida y la maqueta del personal de limpieza del 29-dic.

## Cambios de contenido (fotos, textos y precios)
Ninguno. Los controles, problemas y equipamientos de partida están en el código y se pueden cambiar en el admin (Appartements > Réglages); lo que se guarde vive en la base de datos, no en GitHub.

## Cómo se ha comprobado
- `admin/tests/clean_test.php` (nuevo, 122 comprobaciones): etapas en orden, estados, cada rol en web, app y admin.
- `perms_test.php` (1265), `app_test`, `task_test`, `teamcal_test`, `appshell_test`, `lang_test` y `bank_test` siguen en verde.
- Pantalla vista en móvil, en francés y en árabe.
- Regla de seguridad: el rango Ménage tiene una lista blanca en el servidor; cualquier otra dirección de la app responde 403 (probado con 35 direcciones). No abre el calendario web. Recepción, lectura y soporte reciben 403 en Appartements, también al escribir. No se ha probado en un teléfono real ni con MariaDB (lo hace el CI).

## Cómo deshacerlo
Revertir el PR. Las tablas nuevas (cl_task, cl_issue, cl_apt) quedan vacías e inofensivas; las cuentas Ménage se desactivan desde Équipe.

## Pendiente
- Falta decidir si un apartamento inactivo debe dejar de ofrecerse en la web pública (ahora no cambia nada allí).
- Revisión del árabe por una persona nativa.
- Qué ve la limpiadora del acceso (código de la caja de llaves): ahora solo el día de su limpieza.
- Quién marca los problemas como resueltos: ahora solo propietario y gestor.
- Las etapas pueden cambiar tras hablar con Badr.
