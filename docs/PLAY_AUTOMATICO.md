# Publicar la app en Google Play sin subir archivos

Cuando `main` cambia algo que va dentro de la app y las pruebas quedan en verde, `.github/workflows/play.yml` compila el paquete, le da el número siguiente al último de Play, lo firma y lo publica en la **prueba interna**. Si la app no cambia, no hace nada. Nunca toca otras pistas ni la producción. El nombre visible sigue la cuenta de `native/version.json`: 9.1, 9.2… y «10» para un cambio grande.

## Dónde están las claves
- **Google**: no hay clave. La acción se identifica ante Google (Workload Identity Federation) y solo se acepta si viene de este repositorio, de `main` y del entorno `google-play`.
- **Firma**: secreto `UPLOAD_KEY` del entorno `google-play`, limitado a `main`. Otra rama o una PR no puede leerlo. El trabajo que ejecuta npm y Gradle tampoco lo recibe.
- Antes de publicar, la acción comprueba que `main` sigue protegido y que el entorno solo admite `main`. Si no, se niega.

## Puesta en marcha (una sola vez, Mohamed)
**0. Antes que nada**: `main` protegido, pasos 1 y 2 de [ESSAI_SEPARADO.md](ESSAI_SEPARADO.md).

**1. Google Cloud.** Abrir <https://shell.cloud.google.com> con la cuenta de la agencia y pegar:

```bash
P=sabor-play-$RANDOM; R=1493974027
gcloud projects create $P --name="Sabor Play" && gcloud config set project $P &&
gcloud services enable androidpublisher.googleapis.com iam.googleapis.com iamcredentials.googleapis.com sts.googleapis.com cloudresourcemanager.googleapis.com &&
gcloud iam service-accounts create play-publica &&
gcloud iam workload-identity-pools create github --location=global &&
gcloud iam workload-identity-pools providers create-oidc sabor --location=global --workload-identity-pool=github \
  --issuer-uri="https://token.actions.githubusercontent.com/" \
  --attribute-mapping="google.subject=assertion.sub,attribute.repository_id=assertion.repository_id,attribute.environment=assertion.environment,attribute.ref=assertion.ref" \
  --attribute-condition="assertion.repository_id=='$R' && assertion.environment=='google-play' && assertion.ref=='refs/heads/main'" &&
N=$(gcloud projects describe $P --format='value(projectNumber)') && S=play-publica@$P.iam.gserviceaccount.com && sleep 10 &&
gcloud iam service-accounts add-iam-policy-binding $S --role=roles/iam.workloadIdentityUser \
  --member="principalSet://iam.googleapis.com/projects/$N/locations/global/workloadIdentityPools/github/attribute.repository_id/$R" >/dev/null &&
printf '\nGCP_SERVICE_ACCOUNT = %s\nGCP_PROVIDER = projects/%s/locations/global/workloadIdentityPools/github/providers/sabor\n' $S $N
```

Al final salen dos líneas, `GCP_SERVICE_ACCOUNT` y `GCP_PROVIDER`. No son secretas.

**2. Play Console** > Utilisateurs et autorisations > Inviter un utilisateur: el correo de `GCP_SERVICE_ACCOUNT`, solo para esta app, y solo los permisos de ver la app y publicar en las pistas de prueba. Nada de producción, finanzas ni usuarios.

**3. GitHub** > Settings > Environments > New environment, con el nombre `google-play`:
- Deployment branches and tags: **Selected branches and tags** > rama `main`, nada más.
- Environment secrets: `UPLOAD_KEY`, con todo el contenido de `para-github.txt` (Biblioteca del proyecto, `sabor/app-nativa/firma/`). Solo se pega aquí.
- Environment variables: `GCP_SERVICE_ACCOUNT` y `GCP_PROVIDER`, del paso 1.

**4. Encender**: Settings > Secrets and variables > Actions > Variables > `PLAY_PUBLISH` = `on`. Para apagarlo, borrarla.

## Saber si ha publicado
Pestaña Actions > «play». Mientras Google considere la app un borrador, puede que su API solo deje la versión preparada: la acción sale en rojo y lo dice, y basta con pulsar «Enregistrer et publier» en Play Console.

Los paquetes hechos a mano siguen funcionando (`native/README.md`), con un número mayor que el último de Play.
