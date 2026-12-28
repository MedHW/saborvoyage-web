# Contactos del chat: solo Badr

- **Fecha:** 2026-12-27
- **Quién:** Mohamed con Claude
- **Entorno:** código (aún sin desplegar)

## Qué se ha hecho
En la app, cada chófer ve únicamente a Badr (cuenta de dirección) como contacto. El servidor rechaza escribir a cualquier otra persona, también si se intenta por la API, y también en sentido contrario (otra persona de dirección hacia un chófer).

## Por qué
Mohamed no quería que en los contactos de cada chófer apareciera todo el mundo.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se comprobó
Pruebas automáticas de `admin/tests/app_test.php`: lista por defecto solo Badr, envío a otra persona rechazado, conversación con Badr correcta, conversaciones antiguas con otros ocultas. No hace falta app nueva: es solo servidor.

## Cómo deshacerlo
Ampliar la lista sin tocar código: guardar en la tabla `meta` la clave `chat_contacts` con los usuarios separados por comas (por ejemplo `badr,mohamed`). Para volver al comportamiento anterior basta con listar todos los usuarios de dirección.

## Pendiente
Las conversaciones existentes con otras personas no se han borrado, solo quedan ocultas. Falta decidir cuándo se añaden más contactos.
