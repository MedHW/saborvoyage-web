# Aguantar miles de visitas de una campaña

- **Fecha:** 2026-12-31
- **Quién:** Claude, a petición de Mohamed
- **Entorno:** essai primero; web real tras su visto bueno

## Qué se ha hecho
Se ha recorrido lo que hace un cliente que llega por un anuncio (ficha, disponibilidad, reserva, pago) y se han quitado los puntos que más cargan el servidor compartido. No cambia nada de lo que ve el cliente.
- Las llamadas públicas ya no abren una sesión por visita (dejaban un archivo vacío por llamada durante 30 días: con una campaña, cientos de miles de archivos y riesgo de agotar el límite de archivos del alojamiento).
- El catálogo se guarda en una copia de 30 s: de unas 60 consultas a la base por visita, a 3. Al editar algo en el admin la copia se borra y se rehace.
- Las comprobaciones de migración dejan de repetirse en cada visita.
- Disponibilidad de alojamientos y plazas de excursiones: de unas 60 consultas a 6. La lectura de Airbnb/Booking ya no hace esperar al visitante (hasta 12 s por plataforma) ni se lanza varias veces a la vez.
- Dos clientes que reservan el mismo alojamiento en el mismo instante: ahora solo uno sigue, antes de pagar (con las excursiones y coches ya era así).
- Índices nuevos en reservas (plazas, disponibilidad, límite por IP). Se crean solos, una vez.
- Prueba nueva `admin/tests/scale_test.php` (también en GitHub).
- Plan de Cloudflare gratis, sin ejecutar: `docs/CLOUDFLARE_PLAN.md`.

## Por qué
Mohamed pidió preparar la web para miles de clientes de la nueva campaña de anuncios.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Copia local con SQLite (no se ha hecho ninguna prueba de carga contra la web real). Consultas por llamada, antes y después: catálogo 60 → 3, disponibilidad 60 → 6, plazas 60 → 6. Todas las pruebas de `admin/tests` pasan, incluida la de permisos de cada rol. No se ha podido probar con MariaDB real aquí; el trabajo de GitHub «db-smoke» lo hace.
Sin cambios en accesos, roles ni login: el panel sigue abriendo sesión como antes y una ruta de equipo sin sesión sigue dando 401.

## Cómo deshacerlo
Revertir el PR. Los archivos nuevos de `admin/storage` (marcadores y copia del catálogo) se pueden borrar sin riesgo. Los índices nuevos pueden quedarse.

## Pendiente
- Probar en essai y, con el OK de Mohamed, en la web real.
- Revisar en hPanel cuántos archivos (inodos) usa la cuenta: pueden quedar sesiones vacías antiguas.
- Cloudflare: decidir (ver el plan).
