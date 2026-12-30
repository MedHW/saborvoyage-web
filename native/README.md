# App Android del equipo (Sabor Voyage Équipe)

Proyecto Android real (Capacitor). La interfaz es la misma de `calendar.saborvoyage.com/app`
(`calendar/assets` + `admin/assets`), pero va **empaquetada dentro del APK**: no abre ninguna web.
Solo los datos viajan a `https://calendar.saborvoyage.com/app/api/*`, por HTTP nativo, con la misma
sesión y los mismos permisos por rol que comprueba el servidor. No hay ningún cambio de accesos en el servidor.

- `build-www.js` monta `www/` y fija `window.SV_BASE`, `window.SV_NATIVE` y `window.SV_ID` (la versión de las pantallas).
- **Archivos de la app**: la lista está en `admin/src/appshell/files.json`, la misma para la web `/app`, el paquete y la actualización automática.
  Un archivo nuevo se añade solo ahí.
- **Se actualiza sola** (paquetes con el complemento `@capawesome/capacitor-live-update`, desde el número 19): el servidor ofrece sus pantallas en
  `/app/www.json` y `/app/www/<id>.zip` (`admin/src/appshell.php`) y la app las baja, las comprueba y las usa al volver a abrirse
  (`calendar/assets/app-up.js`), nunca con un servicio en curso, un envío pendiente o un texto a medias. Si no arrancan en 20 segundos, vuelve a las del paquete.
  Fusionar en `main` basta para que llegue a todos los teléfonos.
- Sigue haciendo falta un paquete nuevo para: icono, permisos, complementos de Android y `capacitor.config.json`. Si las pantallas nuevas necesitan un
  complemento nuevo, sube `native.min` en `files.json` al número de ese paquete; los teléfonos con uno anterior no las bajarán.
- **Rescate**: si unas pantallas bajadas arrancan pero no consiguen hablar con el servidor en siete días y cinco aperturas, Android vuelve solo a las del paquete.
  Manteniendo pulsado el icono, «Reparar la aplicación» hace lo mismo al instante. Ninguno de los dos toca la sesión ni los envíos pendientes.
- **Cambio de servidor**: con el mismo dominio no hay nada que hacer en la app (basta mover la web y apuntar el DNS). Si cambia el dominio, `node native/adresse.mjs`
  firma `native/adresse.json` con la clave de los paquetes; al fusionarlo, los teléfonos que llevan 20 minutos sin servidor lo leen de GitHub (o de jsDelivr),
  comprueban la firma y que el servidor nuevo responde, y siguen con la misma cuenta. El servidor nuevo debe aceptar su dominio en `appshell_base()`, enseñar Admin a
  `https://app.saborvoyage.com` y dar a sus cookies `SameSite=None; Secure`, porque Admin pasa a ser de otro dominio.
- **Versión obligatoria**: `native.must` en `files.json` es el número de paquete mínimo. Con uno menor, la app se cierra detrás de «Actualiza la aplicación», pero solo
  si Google Play ya ofrece la nueva a ese teléfono y sin servicio en curso, envío pendiente ni texto a medias. Al publicar un paquete, súbelo a su número.
  La 9.1 y la 9.2 no saben hacerlo: el servidor les entrega una sola tarjeta con ese aviso (`appshell_old_day`). `must: 0` lo apaga todo. En pruebas no se aplica a las antiguas.
- **Complementos ya dentro y todavía sin usar**, para no necesitar otro paquete: avisos con la app cerrada, recordatorios, huella, archivos, compartir, vibración,
  estado de la red, pantalla encendida y abrir otras apps. `SvNative.firebase({ appId, apiKey, projectId, senderId })` enciende los avisos con los datos públicos que dé el servidor;
  llamar a `PushNotifications.register()` antes de que responda `ok` cierra la app.
- `make-icons.py` regenera iconos y pantalla de arranque desde `calendar/assets/app-*.png`.
- La pestaña Admin se ve **dentro de la app**, igual que en la web. Para eso el paquete se sirve a sí mismo con el nombre interno
  `app.saborvoyage.com` (`capacitor.config.json`, `server.hostname`): no existe en ningún servidor, solo dentro del teléfono, y al ser del
  mismo dominio que la administración su sesión se conserva. La abre el servidor
  con un enlace de un solo uso (propietarios y recepción, cada uno a su cuenta) y se cierra al salir de la app en ese aparato.
  `allowNavigation` lista las dos administraciones (real y de pruebas) para que sus enlaces no salten al navegador del teléfono.
- La sesión de la app no caduca: el servidor la cierra solo por «Se déconnecter», cambio de clave, cuenta desactivada o corte del aparato en Équipe.
  El paquete guarda además el jeton del aparato y lo envía en cada petición (`X-SV-Token`), por si Android vacía las cookies.
- Permisos de Android que se preguntan: cámara, ubicación y avisos. El micrófono está declarado para futuras notas de voz: no se pregunta hasta la primera grabación (`getUserMedia`). Las facturas y demás archivos de Admin se guardan en Descargas y se abren.

## Generar

    cd native && npm install && npm run sync          # Node 24
    cd android && ./gradlew assembleDebug             # APK de prueba: app/build/outputs/apk/debug/
    ./gradlew bundleRelease                           # paquete para Google Play: app/build/outputs/bundle/release/

Hace falta el SDK de Android (plataforma 37) y Java 21. Para firmar la publicación, `android/keystore.properties`
(fuera de Git) con `storeFile`, `storePassword`, `keyAlias` y `keyPassword`. Antes de cada subida a Play hay que
aumentar `vc` en `version.json`. El nombre visible sale solo: 9.1, 9.2… Para una versión grande, `major: 10` y `base` = el `vc` de ese paquete: se llamará «10» y las siguientes 10.1, 10.2…

## App de pruebas

«SV TEST» (`com.saborvoyage.equipe.essai`, banda amarilla) se instala al lado de la real y solo habla con el entorno de
pruebas (el script se niega a apuntar a producción). Sirve para cualquier cuenta: lo que se ve lo decide el servidor.

    SV_ESSAI=1 SV_BASE=https://<entorno-de-pruebas> node build-www.js && npx cap copy android
    cd android && ./gradlew clean assembleRelease -Pessai
    cd .. && node build-www.js && npx cap copy android               # dejar de nuevo la app real

## Qué hace de nativo

- **Ubicación en segundo plano**: solo mientras el chófer tiene un servicio en curso o inminente, con el aviso
  permanente de Android «Service en cours». Se apaga al terminar o al cerrar sesión.
- **Cola sin cobertura** (`calendar/assets/app-outbox.js`): un envío con `cid` que falla por falta de red se guarda en
  el teléfono y sale en orden al volver la red; `api()` devuelve entonces `{ queued: true }`. Nada se borra hasta que
  el servidor lo acepta, y cada envío queda ligado a la cuenta que lo creó.
- La pestaña Admin se ve dentro de la app (ver arriba).

## Pendiente

- Avisos con la app cerrada: el paquete ya está preparado; faltan un proyecto de Firebase de la cuenta de Google de la agencia y el envío desde el servidor.
- `/.well-known/assetlinks.json` en el calendario, para que los enlaces a `/app` se abran en la app.
- Subida a pruebas internas de Google Play (cuenta de Play Console).
- Probar en teléfonos reales con cada rol antes de fusionar.
