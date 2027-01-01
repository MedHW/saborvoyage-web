# Essai separado de la web real

> **Vigente (1-ene-2027): Badr publica él mismo.** Lo que sigue hasta «Camino vigente» es el plan original del 26-dic (aprobación de Mohamed, hosting aparte) y queda como historia. Manda la sección «Camino vigente», al final.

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

## Orden obligatorio para dar acceso a Badr
1. Settings > Actions > General: «Workflow permissions» en **Read repository contents** y «Allow GitHub Actions to create and approve pull requests» **desactivado**. La acción essai-sync declara sus permisos (`contents: write`, `issues: write`) en el propio archivo, así que sigue funcionando con el valor por defecto en solo lectura.
2. Ruleset «Proteger main» **activo**: PR obligatorio, 1 aprobación, «Require approval of the most recent reviewable push», `db-smoke` e `informe` obligatorios, sin force-push ni borrado. Bypass solo **Repository admin, solo para PR**. No añadir `github-actions` ni a Badr al bypass.
3. Ruleset para `essai`: sin force-push ni borrado.
4. Invitar a Badr con rol **Write**. **Que no empiece a trabajar todavía.**
5. Prueba con Badr, ya con escritura: `git push origin main` debe ser rechazado, y no debe poder fusionar un PR suyo ni aprobarlo él mismo.
6. **Si algo de la prueba pasa**: Mohamed quita a Badr de Settings > Collaborators (efecto inmediato) y se revisa el historial de `main`; no se le deja trabajar hasta corregir la regla.
7. Solo si todo ha sido rechazado, Badr empieza.

Editar un workflow en su rama no le da acceso a `main`: la regla de `main` se aplica también al token de las acciones, y el repositorio no tiene secretos propios: la clave de firma de la app vive en el entorno `google-play`, limitado a `main` (ver PLAY_AUTOMATICO.md).

## Informes obligatorios
Todo lo que haga Badr (o su Claude) deja un informe en `informes/AAAA-MM-DD-tema.md`, con la plantilla `informes/PLANTILLA.md`, para que Mohamed pueda leerlo y tomar el relevo. Las reglas para su Claude están en `CLAUDE.md`, en la raíz.
- **PR de otra persona a `main` o `essai`:** la comprobación `informe` falla si no hay un informe nuevo con todos los apartados, o si parece llevar claves, huellas, correos, teléfonos o referencias de reserva. Al ser obligatoria en el ruleset, no se puede fusionar sin informe. Los PR de Mohamed no la necesitan.
- **Push directo a `essai`:** no se puede bloquear, pero si no trae informe se abre un aviso (Issue) con el commit.
- **Contenido del admin** (fotos, textos, precios): vive en la base de datos, no en Git. El informe apunta pantalla, valor de antes y de después y entorno; con eso se deshace o se repite en la web real.
- **Límite:** la comprobación no puede saber si el informe es completo y veraz; lo lee Mohamed. Los informes son públicos: nunca claves ni datos de clientes.

## Camino vigente (1-ene): Badr publica él mismo
Mohamed decidió que Badr fusione sus PR, con todo registrado. Ruleset de `main`: PR obligatorio, **0 aprobaciones**, `db-smoke` e `informe` obligatorios, sin borrado ni force-push. Bypass solo Repository admin (Mohamed), solo en PR. Decisión de Mohamed (1-ene): Badr puede cambiarlo todo, también lo sensible, sin su aprobación; no hay CODEOWNERS. La regla de probar con cada rol sigue vigente: `perms_test.php` va dentro de `db-smoke`.
**Riesgo que se acepta:** el código de Badr corre en la misma cuenta de hosting que las claves y las reservas reales. El ruleset frena errores, pero Badr puede fusionar también cambios de pagos, permisos o del propio `.github/`, incluidas las comprobaciones que lo frenan; nada impide que un cambio defectuoso pase si las pruebas no lo detectan. El hosting aparte sigue siendo la única barrera total.
