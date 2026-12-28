# App Android del equipo (Sabor Voyage Équipe)

Proyecto Android real (Capacitor). La interfaz es la misma de `calendar.saborvoyage.com/app`
(`calendar/assets` + `admin/assets`), pero va **empaquetada dentro del APK**: no abre ninguna web.
Solo los datos viajan a `https://calendar.saborvoyage.com/app/api/*`, por HTTP nativo, con la misma
sesión y los mismos permisos por rol que comprueba el servidor. No hay ningún cambio de accesos en el servidor.

- `build-www.js` monta `www/` y fija `window.SV_BASE` y `window.SV_NATIVE`.
- `make-icons.py` regenera iconos y pantalla de arranque desde `calendar/assets/app-*.png`.
- La pestaña Admin se ve **dentro de la app**, igual que en la web. Para eso el paquete se sirve a sí mismo con el nombre interno
  `app.saborvoyage.com` (`capacitor.config.json`, `server.hostname`): no existe en ningún servidor, solo dentro del teléfono, y al ser del
  mismo dominio que la administración su sesión se conserva. La administración sigue pidiendo su propio acceso y 2FA.
  `allowNavigation` lista las dos administraciones (real y de pruebas) para que sus enlaces no salten al navegador del teléfono.
- La sesión de la app no caduca: el servidor la cierra solo por «Se déconnecter», cambio de clave, cuenta desactivada o corte del aparato en Équipe.
  El paquete guarda además el jeton del aparato y lo envía en cada petición (`X-SV-Token`), por si Android vacía las cookies.
- Permisos de Android: cámara y ubicación.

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

- Avisos con la app cerrada (Firebase): hace falta un proyecto de Firebase de la cuenta de Google de la agencia.
- Subida a pruebas internas de Google Play (cuenta de Play Console).
- Probar en teléfonos reales con cada rol antes de fusionar.
