# Fechas de los calendarios: dónde viven y cómo migrarlas

## Dónde se guardan
- **Fechas vivas** (lo que lee la web, el iCal público y el admin): tabla `docs`, `kind='cal'`, una fila por apartamento, clave `<residencia>--<apto>`, campo `blocks`.
- **Registro permanente**: tabla `cal_dates` (MariaDB/MySQL), una fila por periodo. Se alimenta sola en cada cambio y **no borra nunca**: si Airbnb/Booking quitan un periodo, se rellena `gone_at`.
- **Reservas del sitio**: tabla `bookings` (`starts_on`, `ends_on`, `item_id`, `unit_id`). No se duplican aquí; se bloquean en el calendario al pagar.

## Tabla `cal_dates`
| columna | significado |
|---|---|
| `cal_key` | `<residencia>--<apto>` |
| `a`, `b` | `AAAA-MM-JJ`; noches `[a, b)`, `b` = día de salida (exclusivo) |
| `src` | `airbnb`, `booking`, `autre`, `manuel`, `site` |
| `title`, `uid` | nota y UID del iCal de origen |
| `first_seen`, `last_seen` | UTC |
| `gone_at` | NULL = activo; fecha = retirado por la plataforma/admin |
Única por `(cal_key, a, b, src)`.

## Exportar / importar (Admin > Calendriers > « Sauvegarde des dates »)
- Exportar JSON o CSV: propietario y gestor. Los enlaces iCal (secretos) solo salen para el propietario.
- Importar JSON: solo propietario. **Fusiona**: no borra ni duplica; se puede repetir sin riesgo. Rechaza archivos con formato, versión, clave o fechas inválidos.
- Formato `sabor-voyage-calendar` versión 1: `{format, version, exported_at, calendars:[{key, urls, dates:[{a,b,src,title,uid,first_seen,gone_at}]}]}`.
- Si el formato cambia, sube `version` y se mantiene el lector de la anterior.

## Si cambia mucho la web
Estas tablas y el JSON no dependen del diseño. Basta conservar la base de datos, o exportar el JSON antes y importarlo en la nueva.
