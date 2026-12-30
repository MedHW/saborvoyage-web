# Repertorio de contactos de partners

- **Fecha:** 2026-12-30
- **Quién:** Mohamed con Claude
- **Entorno:** pendiente de probar en essai

## Qué se ha hecho
Nueva pantalla **Terrain › Partenaires** en el admin: un cuaderno de contactos de los partners con los que se subcontrata. Cada ficha lleva nombre, ciudad, persona de contacto, teléfono (con botón WhatsApp), correo y nota. Se clasifica con etiquetas: capacidad (6, 12, 17 o 50 personas), vehículo (bus, minivan, 4x4), público que acogen y actividades que se les subcontratan. La lista se agrupa por ciudad y se filtra por ciudad, capacidad, vehículo o palabra. Se puede archivar una ficha y recuperarla; nada se borra.

## Por qué
Lo pidió Mohamed el 30-12 para tener a mano a quién llamar en cada ciudad según el tamaño del grupo.

## Quién lo ve
Solo dirección (propietario y gestor). Recepción, lectores, cuentas limitadas, chóferes y la app de equipo no ven ni la entrada del menú ni los datos; lo comprueba el servidor, no solo el menú. Probado entrando con cada rol (40 comprobaciones, prueba nueva `admin/tests/partners_test.php`, añadida a la integración continua).

## Cambios de contenido (fotos, textos y precios)
Ninguno. La tabla `pd_partners` se crea sola al abrir la pantalla; empieza vacía.

## Cómo se ha comprobado
Pruebas automáticas con cada rol (acceso, escritura sin permiso, token de seguridad, validación, filtros, archivo, texto escapado) y pruebas existentes de permisos, textos y subcontratación, que siguen pasando.

## Cómo deshacerlo
Quitar el PR. La tabla vacía no molesta; las fichas se pueden archivar.

## Pendiente
- «Tipo de personas que alojan»: de momento es una etiqueta libre (familias, grupos…). Mohamed debe confirmar si quería otra cosa.
- Esta pantalla es independiente de la subcontratación de reservas (PR 327); no se enlazan todavía. Se podría proponer estos partners al subcontratar.
- Probar en essai antes de pasar a real.
