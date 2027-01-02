# Empezar a trabajar en la web (Badr)

Decisión de Mohamed (1-ene): Badr **publica él mismo** sus cambios, y todo queda en el registro. Tienes acceso de escritura en el repositorio, pero `main` solo admite cambios por PR.

## Una sola vez
1. Tu usuario de GitHub es `saborvoyage`. Acepta la invitación a `MedHW/saborvoyage-web` que llega a tu correo de GitHub.
2. Clona el repositorio, instala Claude Code y ábrelo dentro. Lee antes `CLAUDE.md`.

## Cada cambio
1. Rama nueva desde `main`: `badr/<tema>`. Nunca trabajes en `main`.
2. Pide a Claude el cambio. Lo prueba en local (`php -S 127.0.0.1:8080`) y lanza los tests de `admin/tests`.
3. Claude escribe el informe `informes/AAAA-MM-DD-tema.md` con la plantilla, en el mismo cambio.
4. Sube la rama y abre un PR hacia `main`. Las comprobaciones `db-smoke` e `informe` deben estar en verde.
5. Con `db-smoke` e `informe` en verde, fusiona tú mismo el PR (squash), sin pedir permiso a Mohamed. Nada pasa por Mohamed, tampoco lo sensible (accesos, roles, pagos, dinero), así que la responsabilidad es tuya.
6. **Si el cambio toca accesos, sesiones, roles, login, la app o el admin:** prueba antes entrando con cada rol (dirección, recepción, chófer) en la web y en la app, incluida la pestaña Admin, y comprueba que cada uno solo ve lo suyo. `admin/tests/perms_test.php` corre en `db-smoke`: si falla, no fusiones; si añades una página o API nueva, amplía su matriz. Ante la duda, no fusiones.

## PR de otras personas
Puedes leer, probar y fusionar **cualquier PR abierto**, también los de Mohamed y los de ramas `claude/...`, sin pedirle permiso. Mismas condiciones: checks en verde, prueba por cada rol si toca accesos, y un comentario en el PR con lo que comprobaste. Los borradores se marcan como listos antes de fusionar; si un PR tiene conflicto, fusiona `main` en su rama.

## Contenido, sin código
Fotos, textos y precios se cambian en el admin y no pasan por GitHub. Apunta cada cambio en un informe (pantalla, antes, después).

## Lo que debes saber
- Lo que fusionas en `main` se publica solo, en la web real, a los pocos minutos. Essai ejecuta el mismo código.
- No puedes borrar ni reescribir `main`.
- Nunca subas claves, contraseñas ni datos de clientes: el repositorio es público.
