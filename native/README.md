# App Android del equipo (Sabor Voyage Équipe)

Proyecto Android real (Capacitor). La interfaz es la misma de `calendar.saborvoyage.com/app`
(`calendar/assets` + `admin/assets`), pero va **empaquetada dentro del APK**: no abre ninguna web.
Solo los datos viajan a `https://calendar.saborvoyage.com/app/api/*`, por HTTP nativo, con la misma
sesión y los mismos permisos por rol que comprueba el servidor. No hay ningún cambio de accesos en el servidor.

- `build-www.js` monta `www/` y fija `window.SV_BASE` y `window.SV_NATIVE`.
- `make-icons.py` regenera iconos y pantalla de arranque desde `calendar/assets/app-*.png`.
- La pestaña Admin no va en un marco: se abre en una pestaña del sistema, con su propio acceso y 2FA.
- Permisos de Android: cámara y ubicación.

## Generar el APK de prueba

    cd native && npm install && npm run sync
    cd android && ./gradlew assembleDebug    # app/build/outputs/apk/debug/app-debug.apk

Hace falta el SDK de Android (plataforma 35) y Java 17 o superior.

## Pendiente

- Avisos con la app cerrada (Firebase): hace falta un proyecto de Firebase de la cuenta de Google de la agencia.
- Ubicación con la app en segundo plano (servicio en primer plano).
- Cola de envío sin cobertura.
- Firma de publicación y subida a pruebas internas de Google Play.
- Las imágenes del servidor deben pedirse por `api()` y mostrarse como blob: un `<img src>` directo no lleva la sesión.
