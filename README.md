# Sabor Voyage — web V1 «Palmeraie» (prototipo)

Copia local del prototipo elegido (V1 Palmeraie). Es la base para construir la web definitiva.

## Estructura
- `web/` — el sitio. Abrir `web/index.html` en el navegador (o `python -m http.server` dentro de `web/`).
  - `index.html` — portada y estructura; `kit.css/js` — componentes; `transfer.css/js` — reserva de transfers
  - `data.js` — datos iniciales (alojamientos, excursiones, flota, ajustes); `store.js` — capa de datos
  - `admin.css/js` — modo administrador (hoy en `#admin`); `legal.js` — CGV, anulación, privacidad, menciones legales
  - `loc.js` — lista de ubicaciones para transfers
  - `img/logo-v2.png` — logo original recortado (PNG transparente, sin redibujar)
  - `img/*.jpg` — fotos reales (p###) y de excursiones (u_*), versión reducida (ver «Limitaciones»)
- `referencia/sabor-voyage.html` — versión en un solo archivo (todo incrustado), por si hay que enseñarla sin servidor.
- `referencia/build-html-unico.py` — script que generó ese archivo único (apunta a rutas del contenedor original).

## Limitaciones del prototipo
1. **Los cambios del admin no se guardan en local.** En el artifact los datos vivían en su base de datos; aquí `store.js` cae a `data.js` (solo lectura). Hace falta un backend real.
2. **Fotos reducidas** (680 px, calidad 56; portada 1100 px), extraídas de la versión de un solo archivo. Los originales en alta resolución siguen en el artifact (`2e810aca-e06e-4d12-b14a-1fb3a4dc6c81`) y no se han descargado todavía. Faltan además las fotos que no se usaban en `data.js`.
3. La excursión «Dar Driss» solo existe en el archivo único; `data.js` no la tiene.
4. Logo: el original es un PNG de 1024 px con fondo gris recortado. Pedir vectorial (SVG/AI) al dueño si existe.
5. Faltan datos legales reales (razón social, RC, ICE, licencia, CNDP) para rellenar en Réglages.

## Pasos pendientes
1. **Backend y base de datos** (API + BD) para guardar alojamientos, excursiones, transfers, reservas y precios. Decidir: WordPress a medida o app propia con este admin.
2. **Admin separado** en `admin.saborvoyage.com`, con login real y sin ningún botón/enlace desde la web pública (hoy está en el pie, en `#admin`).
3. **Idiomas FR / EN / ES** (el dueño trabaja en francés; francés por defecto), con URLs por idioma y SEO (title, meta description, H1, hreflang, sitemap).
4. **Transfers «Airport» y «City»** con buscador inteligente de ubicaciones contra base de datos (no texto libre), flujo tipo Booking, sin fotos de coches.
5. **iCal automático por servidor**: leer cada X minutos los enlaces de Airbnb/Booking/otros y exportar un `.ics` propio por apartamento; bloquear fechas ocupadas en la reserva pública.
6. **Pago con Payzone** (confirmado, no CMI directo): contrato, claves de comercio, página de pago, notificación servidor-a-servidor, confirmación y correo. Pago total o señal del 30 %. Decidir precios en MAD (los bancos suelen exigirlo) y obtener de Payzone la lista de requisitos para homologar la web.
7. **Correos transaccionales** (confirmación, seguimiento de reserva) y el correo acreditativo para Payzone.
8. **Despliegue en Hostinger**, dominio `saborvoyage.com`, HTTPS, copias de seguridad; redirecciones desde la web actual para no perder SEO.

## Decisiones ya tomadas
Sin lienzos, solo páginas HTML reales · móvil muy importante · nada que parezca hecho por IA · fotos reales de cada alojamiento · logo original, sin inventar · pago total o 30 % online + resto en el sitio.
