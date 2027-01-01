# Empezar a trabajar en la web (Badr)

Camino de hoy, sin tocar la web real: trabajas en **tu copia** del repositorio (un fork) y Mohamed fusiona lo que apruebe. No hace falta permiso de escritura ni comprar nada.

## Una sola vez
1. Crea tu cuenta en github.com (o usa la que tengas) y pásale a Mohamed tu nombre de usuario.
2. Entra en https://github.com/MedHW/saborvoyage-web y pulsa **Fork** para crear tu copia.
3. Instala Claude Code y ábrelo dentro de tu copia. Lee antes `CLAUDE.md`: son las reglas del proyecto.

## Cada cambio
1. Rama nueva desde `main`: `badr/<tema>`.
2. Pide a Claude el cambio. Lo prueba en local (`php -S 127.0.0.1:8080`) y lanza los tests de `admin/tests`.
3. Claude escribe el informe `informes/AAAA-MM-DD-tema.md` con la plantilla. Va en el mismo cambio.
4. Sube la rama a tu copia y abre un **Pull Request** hacia `MedHW/saborvoyage-web`, rama `main`.
5. En un PR de un fork, GitHub pide a Mohamed pulsar **Approve and run** para que corran las comprobaciones (`db-smoke` e `informe`). Mohamed lo revisa y, si está bien, lo fusiona. Hasta entonces nada llega a la web real.

## Contenido, sin código
Fotos, textos y precios se cambian en el admin y no pasan por GitHub. Apunta cada cambio en un informe (pantalla, antes, después).

## Lo que no se puede hoy
Probar código tuyo en essai: essai usa el mismo código que la web real y solo cambia cuando se fusiona en `main`. Para probar sin riesgo, usa tu ordenador. El essai con código propio necesita el hosting aparte (ver `ESSAI_SEPARADO.md`).
