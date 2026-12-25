# App Android del equipo (Sabor Voyage Équipe)

Proyecto Android real (Capacitor). La interfaz es la misma de `calendar.saborvoyage.com/app`
(`calendar/assets` + `admin/assets`), pero va **empaquetada dentro del APK**: no abre ninguna web.
Solo los datos viajan a `https://calendar.saborvoyage.com/app/api/*`, por HTTP nativo, con la misma
sesión y los mismos permisos por rol que comprueba el servidor. No hay ningún cambio de accesos en el servidor.

- `build-www.js` monta `www/` y fija `window.SV_BASE` y `window.SV_NATIVE`.
- `make-icons.py` regenera iconos y pantalla de arranque desde `calendar/assets/app-*.png`.
- La pestaña Admin no va en un marco: se abre en una pestaña del sistema, con su propio acceso y 2FA.
- Permisos de Android: cámara y ubicación.

## Generar

    cd native && npm install && npm run sync          # Node 24
    cd android && ./gradlew assembleDebug             # APK de prueba: app/build/outputs/apk/debug/
    ./gradlew bundleRelease                           # paquete para Google Play: app/build/outputs/bundle/release/

Hace falta el SDK de Android (plataforma 37) y Java 21. Para firmar la publicación, `android/keystore.properties`
(fuera de Git) con `storeFile`, `storePassword`, `keyAlias` y `keyPassword`. Antes de cada subida a Play hay que
aumentar `versionCode` en `android/app/build.gradle`.

## Apps de pruebas

Se instalan al lado de la real y solo hablan con el entorno de pruebas (el script se niega a apuntar a producción).
El modo es solo un rótulo y un color: lo que ve cada cuenta lo decide el servidor.

| Modo | Identificador | Nombre | Color |
|---|---|---|---|
| `driver` | `com.saborvoyage.equipe.essai` | DRIVER TEST | amarillo |
| `admin` | `com.saborvoyage.equipe.essaiadmin` | ADMIN TEST | naranja |

    SV_ESSAI=driver SV_BASE=https://<entorno-de-pruebas> node build-www.js && npx cap copy android
    cd android && ./gradlew clean assembleRelease -Pessai=driver      # o admin en los dos sitios
    cd .. && node build-www.js && npx cap copy android               # dejar de nuevo la app real

## Qué hace de nativo

- **Ubicación en segundo plano**: solo mientras el chófer tiene un servicio en curso o inminente, con el aviso
  permanente de Android «Service en cours». Se apaga al terminar o al cerrar sesión.
- **Cola sin cobertura** (`calendar/assets/app-outbox.js`): un envío con `cid` que falla por falta de red se guarda en
  el teléfono y sale en orden al volver la red; `api()` devuelve entonces `{ queued: true }`. Nada se borra hasta que
  el servidor lo acepta, y cada envío queda ligado a la cuenta que lo creó.
- La pestaña Admin se abre en una pestaña del sistema, con su propio acceso y 2FA.

## Pendiente

- Avisos con la app cerrada (Firebase): hace falta un proyecto de Firebase de la cuenta de Google de la agencia.
- Subida a pruebas internas de Google Play (cuenta de Play Console).
- Probar en teléfonos reales con cada rol antes de fusionar.
