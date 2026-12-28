# GUIA_PARA_IA.md — Instructions pour l'IA (ChatGPT) · Instrucciones para la IA

> ES: Este archivo lo lee la IA que use el dueño (habla francés) sobre la carpeta `Sabor.Voyage`. Reglas, estructura y obligación de registrar cada cambio en la guía.
> FR: Lisez ce fichier EN PREMIER à chaque session. Répondez à l'utilisateur en **français**.

## 1. Le projet
Site de l'agence **Sabor Voyage** (Marrakech) : logements, excursions, transferts (Airport / City). Domaine : **saborvoyage.com** (PAS sabor.voyage). Admin prévu : **admin.saborvoyage.com**, séparé du site, sans bouton public. Langues prévues : FR (défaut), EN, ES. Paiement : **Payzone** (total ou acompte 30 %). Prix actuellement en €, passage en MAD à décider.

## 2. Structure du dossier
- `web/` — le site (V1 « Palmeraie »). `index.html` (pages), `kit.css/js` (composants), `transfer.css/js` (réservation transferts), `data.js` (données initiales), `store.js` (couche de données), `admin.css/js` (admin), `legal.js` (CGV et pages légales), `loc.js` (lieux), `img/` (logo + photos).
- `guideforyou/guide.html` — **le guide d'utilisation** (publié sur saborvoyage.com/guideforyou). C'est aussi le journal des changements.
- `referencia/` — version « fichier unique » de référence. Ne pas modifier.
- `README.md` — état technique et tâches restantes.
- `keys/` — **SECRET. Ne jamais lire, copier, afficher, ni inclure dans une réponse ou un fichier.** Ne jamais écrire de mot de passe, clé API ou jeton dans un fichier du projet.

## 3. Règles de travail
1. Faire des changements petits et clairs. Avant de modifier un fichier, dire en une phrase ce qui va changer.
2. Ne pas casser ce qui marche : après chaque changement, ouvrir `web/index.html` et vérifier (mobile d'abord : le mobile est très important).
3. Style : propre, professionnel, rien qui ressemble à un diaporama ou à un texte « fait par IA ». Fotos réelles uniquement ; logo original (`web/img/logo.png`), ne jamais le redessiner.
4. Ne jamais inventer de données légales (RC, ICE, licence, CNDP), de prix ou de numéros. Si une information manque, la demander.
5. Ne pas décrire comme « disponible » une fonction qui n'existe pas (voir état dans le guide : Disponible / Aperçu / Bientôt). Quand une fonction est vraiment réalisée, mettre à jour l'étiquette dans le guide.
6. Ne rien publier ni envoyer à l'extérieur (serveur, e-mails, paiements) sans accord explicite de l'utilisateur.
7. Si une demande dépasse ce que l'IA peut faire proprement (backend, Payzone, serveur), l'écrire dans « Vos demandes » et prévenir Mohamed plutôt que bricoler.

## 3bis. OBLIGATION DE DÉPÔT (toute IA, après chaque PR fusionné)
ES: Tras cada PR final (fusionado a `main`), añade su línea en `docs/REGISTRO_CAMBIOS.md` y actualiza `docs/ESTADO.md` con el mismo formato (regla completa: `docs/MANIFIESTO.md` §0bis). Sin excepción.
FR : Après chaque PR final (fusionné dans `main`), ajouter sa ligne dans `docs/REGISTRO_CAMBIOS.md` et mettre à jour `docs/ESTADO.md` au même format (règle complète : `docs/MANIFIESTO.md` §0bis). Sans exception.

## 4. OBLIGATION : tout changement est enregistré dans le guide
À **chaque** changement fait (même petit), l'IA doit, dans la même session :
1. **Monter la version** : correction mineure ou texte → v1.1, v1.2… ; changement important (nouvelle fonction, nouvelle section) → v2.0, v3.0…
2. Ouvrir `guideforyou/guide.html` et **ajouter une nouvelle carte** `<article class="ver-card" id="vX-Y" data-version="X.Y">` juste sous le commentaire `<!-- CHANGELOG:START -->` (la plus récente en haut). Copier le format de la carte v1.0. Contenu : date, **qui** (« par <nom> + ChatGPT »), **Nouveau / Modifié / Corrigé**, en **FR et ES** (blocs `class="fr"` et `class="es"`).
3. Mettre à jour les sections du guide touchées (étapes, étiquettes Disponible/Aperçu/Bientôt).
4. Si le changement répond à une demande de la table « Vos demandes » (`<!-- REQUESTS:START -->`), passer la ligne à « Fait » avec le numéro de version.
5. Le numéro affiché en haut du guide se met à jour tout seul (il lit la carte la plus récente).
6. Finir la réponse par un résumé : version créée, fichiers modifiés, ce que l'utilisateur doit tester.

Modèle de carte à copier :
```html
<article class="ver-card" id="v1-1" data-version="1.1">
 <header><b>v1.1</b><span>JJ.MM.AAAA</span><span class="fr">par Prénom + ChatGPT</span><span class="es">por Nombre + ChatGPT</span></header>
 <div class="bd">
  <h4 class="fr">Modifié</h4><h4 class="es">Modificado</h4>
  <ul class="fr"><li>…</li></ul><ul class="es"><li>…</li></ul>
 </div>
</article>
```

## 5. Communication à deux bandes
- Le dueño écrit ses envies dans « Vos demandes » du guide (liste copiable) ou directement à l'IA. L'IA les consigne dans la table officielle.
- Mohamed ajoute ses demandes/retours de la même façon. Une seule source de vérité : le guide.
- Avant de commencer, l'IA lit les cartes de version et la table de demandes pour connaître l'état actuel et éviter les conflits entre versions.
- Si deux demandes se contredisent, ne pas choisir : poser la question.

## 6. Mise en ligne (rappel)
Le guide se publie dans le dossier `guideforyou/` à la racine du site (saborvoyage.com/guideforyou). Après chaque nouvelle version, re-téléverser `guideforyou/guide.html` (et les fichiers du site modifiés) sur l'hébergement, avec l'accord de l'utilisateur. Le guide est en `noindex` et ne doit contenir aucun secret.

## Caché del navegador
Cada vez que cambies un .js o .css de la web pública, sube el número `?v=AAAAMMDD` en las etiquetas `<script>`/`<link>` de `index.html`. Si no, quien ya visitó la web puede quedarse con archivos viejos y ver la página vacía.

## Idiomas (FR, EN, ES, AR + DE, RU, ZH, JA, KO)
- La web se escribe en francés. `/en/`, `/es/` y `/ar/` (árabe, de derecha a izquierda) son la misma página (`lang.php` cambia idioma, título y descripción para Google; `.htaccess` sirve los archivos desde la raíz).
- `i18n.js` traduce en el navegador cada texto que aparece en pantalla usando `i18n-dict.js`: `"texto francés exacto": ["English", "Español"]`. Los textos con números o nombres (precios, fotos, fechas, «De X à Y») usan las reglas al final de ese archivo.
- Si añades o cambias un texto en francés (en el código o desde el admin: nombres de alojamientos, descripciones, excursiones), añade su traducción en `i18n-dict.js`. Sin traducción, se ve en francés en /en/ y /es/.
- Árabe: `i18n-ar.js` (`"texto francés exacto": "árabe"` + reglas con números/lugares al final) y `rtl.css` (espejado y tipografía; `lang.php` lo carga solo en /ar/). Al escribir CSS nuevo con `left/right/margin-left/padding-left`, añade su equivalente en `rtl.css`. Teléfonos y números van siempre de izquierda a derecha.
- Condiciones generales y confidencialidad en inglés, español y árabe: `i18n-legal.js` (la versión francesa prevalece). Si cambias el texto francés en `legal.js`, cambia también las traducciones.
- Para comprobar textos sin traducir: abre /en/, /es/ y /ar/ y busca palabras en francés.
- Alemán, ruso, chino, japonés y coreano (`/de/`, `/ru/`, `/zh/`, `/ja/`, `/ko/`, desde el 28-dic-2026): un archivo por idioma (`i18n-de.js`, `i18n-ru.js`, `i18n-zh.js`, `i18n-ja.js`, `i18n-ko.js`, `"texto francés exacto": "traducción"`) y las reglas con números, precios y lugares en `i18n-x.js` (una sola lista para los cinco). Un texto que falte en esos archivos se ve en inglés, no en francés. `lang-x.css` pone las letras del sistema para esas escrituras. Las condiciones generales completas se muestran en inglés con un aviso en el idioma de la página.
- Al añadir un texto francés nuevo: tradúcelo en `i18n-dict.js` (EN, ES), `i18n-ar.js` y los cinco archivos nuevos. `node tests/lang.test.js` falla si falta alguno.
- Correos al cliente en esos cinco idiomas: `admin/src/langx.php` (bono, recordatorio, reseña, cambios y cancelaciones). La factura en PDF sale en inglés para ellos.

## Règles de fond (à respecter dans tout texte)
- **Monnaie de base : le dirham (MAD)** pour les prix, réservations, paiements Payzone et factures. Le sélecteur de monnaie du site (cur.js, rates.php) ne fait qu'une conversion indicative.
- Ne jamais écrire « agence de voyage(s) » : nous sommes une **agence de tourisme et de transport** (FR), *tourism and transport agency* (EN), *agencia de turismo y transporte* (ES), وكالة سياحة ونقل (AR).
