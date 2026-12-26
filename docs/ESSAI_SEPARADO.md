# Essai separado de la web real

Objetivo: Badr (y su IA) prueban código en essai sin poder llegar a lo real, y lo real solo cambia con el visto bueno de Mohamed.

## Ramas
- `main` = web real. Protegida: PR obligatorio, 1 aprobación, `db-smoke` en verde. Solo Mohamed (admin) puede saltarse la aprobación en sus propios PR.
- `essai` = lo que se publica en essai. Badr puede empujar aquí; sin borrar ni reescribir historia.
- `badr/<tema>` = una rama por cambio, creada desde `main`.

## Flujo de Badr
1. Crea `badr/<tema>` desde `main`, trabaja y la prueba fusionándola en `essai` (essai se actualiza solo).
2. Cuando Mohamed la aprueba, abre PR de `badr/<tema>` a `main` (nunca de `essai` a `main`, para no arrastrar lo no aprobado). Fusiona Mohamed.
3. Si Badr quiere fusionar algo, se lo pide a Mohamed. Más adelante se le podrá dar permiso.

## Que essai reciba cada versión nueva
`.github/workflows/essai-sync.yml`: tras cada push a `main` fusiona `main` en `essai` (merge, nunca rebase). Los cambios de Badr aún sin aprobar se quedan. Si hay choque, no toca nada, la acción sale en rojo y abre un aviso (Issue) para resolverlo a mano.

## Dónde corre essai
Hosting aparte (cuenta distinta de la real): su propia carpeta, su propia base de datos `essai`, sin `~/sabor-private` real. En la misma cuenta de Hostinger el código de essai podría leer las claves reales; por eso el aislamiento real exige otra cuenta.
Despliegue: Git de hPanel de la cuenta de essai, rama `essai`. Config propia `admin/config.essai.php` (fuera de Git). Los tres sitios: `essai.`, `admin-essai.`, `calendar-essai.saborvoyage.com`.

## Contraseña de la guía
Ya no hace falta que la huella esté en el repositorio: si existe `~/sabor-private/guide-pw.txt` (una línea), la guía la usa. Se crea desde el Administrador de archivos de hPanel.

## Orden obligatorio antes de invitar a Badr con escritura
1. Settings > Actions > General: «Workflow permissions» en **Read repository contents** y «Allow GitHub Actions to create and approve pull requests» **desactivado**. Así una acción (la nuestra o una que Badr edite) no puede aprobar ni empujar a `main`.
2. Ruleset «Proteger main» **activo**: PR obligatorio, 1 aprobación, «Require approval of the most recent reviewable push», `db-smoke` obligatorio, sin force-push ni borrado. Bypass solo **Repository admin, solo para PR**. No añadir `github-actions` ni a Badr al bypass.
3. Ruleset para `essai`: sin force-push ni borrado.
4. Comprobar con una cuenta sin admin (o con Badr tras invitarle, antes de darle nada más) que `git push origin main` es rechazado y que no puede fusionar un PR suyo.
5. Solo entonces, invitar a Badr con rol **Write**.
Editar un workflow en su rama no le da acceso a `main`: la regla de `main` se aplica también al token de las acciones, y el repositorio no tiene secretos.
