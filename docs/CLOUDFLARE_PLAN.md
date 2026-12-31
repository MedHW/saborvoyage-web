# Cloudflare delante de Hostinger (plan gratuito) · plan sin cortes

**Estado:** solo plan. No se ha cambiado ningún DNS ni nada en Hostinger o Cloudflare. Cada paso de abajo lo hace Mohamed, uno a uno.
**Idea:** no se migra nada. La web, el admin y la base de datos siguen en Hostinger. Cloudflare se pone delante (gratis) para guardar copias de lo público y absorber picos.

## Lo medido antes de decidir (31-dic, desde fuera, 3 peticiones sueltas por URL, sin ráfagas)
- Portada `saborvoyage.com`: primer byte 0,16 a 0,35 s. Hoja de estilo de 15 KB: 0,19 a 0,34 s.
- Catálogo `admin.saborvoyage.com/api/catalogue` (47 KB): 1,3 s la primera vez (en frío), luego 0,19 a 0,29 s.
- Hostinger ya pone su propia red delante (`server: hcdn`, `x-hcdn-cache-status: DYNAMIC`): las páginas y el catálogo pasan por PHP cada vez.
- Antes de este cambio, cada llamada pública del catálogo enviaba además una cookie de sesión (`Set-Cookie: svadm`), y eso impide que cualquier caché lo guarde. Arreglado en el mismo PR; sin ese arreglo Cloudflare no habría guardado nada.

## Qué se guarda y qué NUNCA
| Dirección | Caché de Cloudflare |
|---|---|
| `saborvoyage.com`: imágenes, `.js`, `.css`, fuentes (los `?v=` ya cambian la dirección al publicar) | **Sí**, regla «Cache Everything» solo para esas extensiones; imágenes 30 días, js/css 1 día |
| `saborvoyage.com`: páginas `.html`, `/en/`, `/es/`… (las genera `lang.php`) | **No** (siempre al servidor; así una versión nueva se ve al instante) |
| `admin.saborvoyage.com/api/catalogue` | **Sí**, 60 s (el servidor ya lo anuncia con `s-maxage=60`), una sola copia para todos |
| Todo lo demás de `/api/` (disponibilidad, plazas, distancia, estadísticas, reservas, pago, gestionar reserva, enlaces de partner y de cliente) | **Nunca** |
| `/pay/` (ida a Payzone y aviso de Payzone) | **Nunca** |
| `admin.`, `calendar.`, `tasks.`, `essai.` y sus variantes `-essai` (panel, app, calendario, tareas, pruebas) | **Nunca** (regla «Bypass cache» para todo el nombre salvo el catálogo) |

## Registros DNS: copia antes de tocar nada
1. En hPanel, Dominios, `saborvoyage.com`, DNS / Servidores de nombres: **exportar o fotografiar la tabla completa** (A, AAAA, CNAME, MX, TXT, SRV, CAA). Guardarla fuera de Git (contiene nombres de correo).
2. Cloudflare, al añadir el dominio, escanea y copia los registros solo. **Comparar uno a uno con la fotografía.** Faltan a menudo los TXT de DKIM y los SRV.
3. Nombres a revisar: raíz y `www` (web), `admin`, `calendar`, `tasks`, `essai`, `admin-essai`, `calendar-essai`, y todo lo de correo (`MX`, `SPF`, `DKIM`, `DMARC`, `autodiscover`).
4. **Correo = nube gris («solo DNS»)**: MX, `mail.`, `smtp.`, `imap.` y cualquier registro que apunte a un servidor de correo nunca pasan por el proxy.
5. Poner el TTL de los registros actuales a 300 s un día antes, para poder volver rápido.

## IP real del cliente (hacerlo ANTES de encender el proxy)
Con Cloudflare delante, PHP ve la dirección de Cloudflare, no la del cliente. Los límites (12 reservas cada 10 min, 120 consultas por minuto, estadísticas, antibots) se contarían todos juntos y **bloquearían a clientes reales**. El código ya lo prevé (`client_ip()` en `admin/src/lib.php`):
- Añadir en `admin/config.local.php` (fuera de Git): `'real_ip_header' => 'HTTP_CF_CONNECTING_IP',`
- Se hace antes del cambio. Mientras Cloudflare no esté delante, la cabecera no llega y se usa la IP normal: no rompe nada.
- Comprobación: tras activarlo, una reserva de prueba en `essai` debe guardar la IP del navegador, no una de Cloudflare.
- Riesgo pequeño: mientras el servidor acepte conexiones directas, alguien podría falsificar esa cabecera para esquivar el límite. Mitigación posterior (opcional): aceptar la cabecera solo desde las IP publicadas de Cloudflare.

## Payzone (no debe quedar bloqueado)
- `POST /pay/notify/payzone` es servidor a servidor. En Cloudflare: regla WAF «Skip» para esa ruta, y la ruta nunca en caché.
- **No activar «Bot Fight Mode»** en el plan gratis (no se puede excluir con una regla y podría rechazar el aviso de Payzone ni a clientes en el pago). Si se quiere, se activa más tarde y se prueba un pago real.
- Prueba obligatoria tras el cambio: un pago real pequeño (o el de pruebas de Payzone) y comprobar en el admin que llega «pagado» y sale la factura.
- Nuestras llamadas hacia Payzone salen de Hostinger, no de Cloudflare: la IP de salida no cambia.

## Certificado y HTTPS
- En Cloudflare, SSL/TLS en **«Full (strict)»**. Nunca «Flexible»: el `.htaccess` ya obliga a HTTPS y haría un bucle infinito de redirecciones.
- Desactivar «Always Use HTTPS» de Cloudflare (ya lo hace el `.htaccess`) para no duplicar reglas.
- Hostinger conserva su certificado; Cloudflare añade el suyo en el borde. Comprobar que el certificado de origen no está caducado antes de cambiar.

## Orden de los clics (de menos a más riesgo)
1. Copiar los DNS (arriba). Poner TTL 300 s.
2. Crear cuenta gratuita en Cloudflare y añadir `saborvoyage.com` (plan Free). Revisar los registros copiados. Dejar **todo en nube gris** al principio.
3. Añadir `real_ip_header` en `config.local.php` (lo hace Claude con tu sí, o tú desde el Administrador de archivos).
4. En el registrador (hPanel, Servidores de nombres): cambiar a los dos de Cloudflare. Con todo en gris, para el visitante no cambia nada. Esperar a que Cloudflare diga «Activo».
5. Probar web, admin, app, calendario, correo (enviar y recibir) y un pago de pruebas.
6. Subir a **nube naranja** primero solo `saborvoyage.com` y `www`; probar. Después `admin` (con la regla «solo el catálogo en caché»); probar el admin entrando con cada rol y la app. `calendar`, `tasks` y `essai` pueden quedarse en gris: no reciben tráfico de campaña.
7. Reglas de caché (tabla de arriba) una a una, probando tras cada una.
8. Un pago real de prueba.

## Cómo volver atrás (en minutos)
- Rápido: en Cloudflare, nube naranja → gris en cada registro (los visitantes vuelven a Hostinger directo en menos de 5 minutos con TTL 300).
- Total: en hPanel, Servidores de nombres, volver a los de Hostinger. Tarda lo que tarde la propagación (hasta unas horas) y por eso se deja la copia de DNS de Hostinger sin tocar.
- No hay nada que desinstalar: el único cambio en el servidor es la línea `real_ip_header`, inofensiva sin Cloudflare.

## Lo que gana (estimado) y lo que no
- El catálogo y los archivos estáticos dejan de llegar a Hostinger casi del todo durante una campaña (una petición cada 60 s en vez de miles). Es **estimado**; no se ha podido medir Cloudflare porque no está puesto.
- Páginas HTML y todo lo de reserva, disponibilidad, plazas y pago siguen llegando a Hostinger: eso se aligera con el código (este PR), no con Cloudflare.
- Plan gratuito: 0 €. Los límites exactos de reglas del plan gratuito (número de reglas WAF, de limitación de peticiones) cambian; comprobarlos en el panel al crear las reglas.
