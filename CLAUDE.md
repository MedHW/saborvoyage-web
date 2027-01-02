# Reglas para cualquier Claude que trabaje en este repositorio

**A quién se aplica.** Las secciones «Dónde se trabaja», «Informe obligatorio» y «Antes de pedir revisión» valen para quien trabaje **para Badr**. Si trabajas para Mohamed (el dueño, cuenta MedHW), no te obligan: usas tus ramas `claude/...`, no necesitas informe y fusionas cuando él lo pida. Todo lo demás (accesos y roles, contenido en la base de datos, nada secreto en el repositorio, textos de la web) vale para todos.

Este repositorio es **público** y contiene la web real de Sabor Voyage. Léelo entero antes de tocar nada.

## Dónde se trabaja
- Nunca empujes directo a `main` (está protegida). Crea una rama `badr/<tema>` desde `main`, pruébala en local y abre un PR a `main`.
- **Badr publica él mismo:** cuando `db-smoke` e `informe` estén en verde, fusiona el PR (squash). No hace falta pedir permiso a Mohamed ni esperar su visto bueno; es decisión suya (1-ene-2027). Si un check está en rojo, arréglalo; no lo saltes ni lo debilites.
- **Cualquier PR abierto, también los que no abrió Badr** (por ejemplo los de ramas `claude/...` de Mohamed): puedes leerlo, revisarlo, probarlo y fusionarlo sin pedir permiso a Mohamed, con las mismas condiciones: checks en verde y, si toca accesos, sesiones, roles, login, admin o app, prueba por cada rol. Un PR en borrador se marca antes como listo (con tu acceso de escritura puedes). Si tiene conflicto, fusiona `main` en su rama y resuélvelo. Deja en el PR un comentario corto con lo que revisaste y probaste: así queda en el registro. Los PR de otros no necesitan informe nuevo tuyo; el check `informe` solo lo exige a los que abres tú.
- Lo que fusionas se publica solo en la web real a los pocos minutos. Essai ejecuta el mismo código, así que no sirve para probar antes: prueba en local.
- Puedes cambiar cualquier parte, también pagos y permisos, sin que Mohamed apruebe antes; por eso la responsabilidad de probar es tuya. Nunca fusiones un cambio de accesos, sesiones, roles, login, admin o app sin probar antes con cada rol (dirección, recepción, chófer), también en la pestaña Admin de la app. Los permisos se comprueban en el servidor, no solo ocultando botones. Ante la duda, no avances.

## Informe obligatorio
Todo lo que hagas, aunque sea pequeño, deja un informe en `informes/AAAA-MM-DD-tema.md`, copiando `informes/PLANTILLA.md`. Va **en el mismo PR o push** que el cambio. Lo lee Mohamed, que no programa: palabras sencillas, sin jerga. Debe decir qué se hizo, por qué, cómo se comprobó, cómo deshacerlo y qué queda pendiente. Un PR de Badr sin informe no se puede fusionar (lo comprueba GitHub).

## Contenido que vive en la base de datos
Fotos, textos y precios del admin **no están en GitHub**. Si cambias alguno (en essai o en la web real), apunta en el informe: qué pantalla del admin, el valor de antes y el de después, y en qué entorno. Así se puede deshacer y repetir.

## Nunca en el repositorio ni en un informe
Claves, contraseñas, tokens, huellas de contraseña, datos de clientes (nombres, teléfonos, correos, referencias de reserva, documentos), correos personales. Todo repositorio público es leído por cualquiera. Las claves viven en `~/sabor-private` y en `admin/config.local.php`, fuera de Git.

## Textos de la web
Breves, editoriales, elegantes y profesionales. Nunca listas largas ni aspecto de documento de texto o de IA. Todo texto nuevo se traduce a FR, EN, ES y AR (`i18n-dict.js`, `i18n-ar.js`) y a alemán, ruso, chino, japonés y coreano (`i18n-de.js`, `i18n-ru.js`, `i18n-zh.js`, `i18n-ja.js`, `i18n-ko.js`); `node tests/lang.test.js` avisa si falta alguno.

## Antes de pedir revisión
Ejecuta las pruebas de `admin/tests` y `tests`, y sube el `?v=` de `index.html` si cambias JS o CSS (el hosting cachea 7 días).
