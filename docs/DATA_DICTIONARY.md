# Dictionnaire de données · statistiques anonymes

**Version du schéma : 2** (constante `ST_SCHEMA` dans `admin/src/stats.php`). Chaque ligne porte sa version dans la colonne `sv` : les lignes d'avant sont en version 1 et restent lisibles.

Règle : si le sens ou le nom d'une colonne change, on augmente `ST_SCHEMA` et on ajoute une ligne au journal ci-dessous. On n'efface ni ne renomme jamais une colonne existante sans migration. Le test `admin/tests/db_smoke.php` (section 8) échoue si ce dictionnaire et les vraies colonnes divergent.

## Ce que l'on ne stocke jamais
Nom, e-mail, téléphone, IP, cookies, texte saisi à la main dans une adresse. Une adresse libre est enregistrée uniquement comme « Autre adresse » + ville, avec des coordonnées arrondies à ~11 km. Un lieu choisi dans la liste (hôtel, riad, rue, quartier, ville) garde son identifiant, son nom et des coordonnées à ~1 km.

## Export
Admin > Statistiques > **Exporter** (propriétaire et gestionnaire) : CSV par table, ou JSON complet avec le dictionnaire. L'export suit la période affichée. Le même dictionnaire est lisible sur `/stats/dictionary`.

## Tables
### `st_ev` (export : `events`)

| Colonne | Sens |
|---|---|
| `id` | identifiant de ligne |
| `sv` | version du schéma (1 = avant la v2) |
| `d` | date locale Maroc AAAA-MM-JJ |
| `h` | heure locale 0-23 |
| `sid` | identifiant de visite aléatoire (disparaît à la fermeture de l'onglet) |
| `t` | type d'événement : pv vue de page, dw temps passé, ph photos, sec section vue, bo début de réservation, st étape, er erreur (code), se recherche transfert, sy dates de séjour/excursion, ct contact, pd paiement réussi, pf paiement refusé |
| `k` | famille : home, acc, exc, tr, legal, pay, other |
| `i` | identifiant produit |
| `u` | identifiant unité (appartement) |
| `s` | sous-type / code |
| `v` | valeur numérique (secondes, nombre de personnes, montant MAD) |
| `x` | détail court : trajet « lieu\|ville > lieu\|ville » ; sy « arrivée\|départ\|personnes » |
| `dev` | m mobile, t tablette, d ordinateur |
| `lg` | langue de la page |
| `src` | source du trafic : direct, search, social, ads, email, other, site |

### `st_se` (export : `transfer_searches`)

| Colonne | Sens |
|---|---|
| `id` | identifiant de ligne |
| `sv` | version du schéma |
| `d` | date locale |
| `h` | heure locale |
| `sid` | identifiant de visite aléatoire |
| `kind` | air (aéroport) ou city (ville) |
| `trip` | one (aller simple) ou ret (aller-retour) |
| `pax` | passagers (9 = plus de 8) |
| `travel_date` | date du trajet recherchée |
| `return_date` | date du retour recherchée |
| `from_id` | Départ : identifiant stable du lieu (catalogue, g:<Google placeId> ou o:<OSM>) ; vide pour une adresse libre |
| `from_src` | Départ : origine (catalog, google, osm, free) |
| `from_name` | Départ : nom du lieu choisi (« Autre adresse » si saisie libre) |
| `from_city` | Départ : ville |
| `from_type` | Départ : type (air, rail, port, zone, hotel, site, sabor, addr) |
| `from_lat` | Départ : latitude arrondie à 2 décimales (1 pour une adresse libre) |
| `from_lng` | Départ : longitude, même arrondi |
| `to_id` | Arrivée : identifiant stable du lieu (catalogue, g:<Google placeId> ou o:<OSM>) ; vide pour une adresse libre |
| `to_src` | Arrivée : origine (catalog, google, osm, free) |
| `to_name` | Arrivée : nom du lieu choisi (« Autre adresse » si saisie libre) |
| `to_city` | Arrivée : ville |
| `to_type` | Arrivée : type (air, rail, port, zone, hotel, site, sabor, addr) |
| `to_lat` | Arrivée : latitude arrondie à 2 décimales (1 pour une adresse libre) |
| `to_lng` | Arrivée : longitude, même arrondi |
| `dev` | appareil |
| `lg` | langue |
| `src` | source du trafic |

Les paiements (`pd`, `pf`) sont écrits par le serveur après vérification Payzone, jamais par le navigateur.

## Journal des versions
| Version | Date | Changement |
|---|---|---|
| 1 | 2026-12-13 | Table `st_ev` (événements anonymes), `st_bk` (lien visite → réservation). |
| 2 | 2026-12-15 | Colonne `sv`. Table `st_se` : recherches de transfert structurées (lieux avec id, nom, ville, type, coordonnées arrondies ; dates ; passagers). Événement `sy` : dates de séjour/excursion. `x` passe à 200 caractères. |

## Exclusion de l'équipe

Les visites de l'équipe ne sont jamais supprimées : elles sont ignorées à la lecture (statistiques, Accueil, exports).
- `st_ex` : visites marquées (`sid`, `why` = manual|test, `d`). La ligne réservée `sid='~before'` porte la date de départ : rien avant ne compte.
- `st_exip` : réseaux de l'équipe (empreinte HMAC de l'IP, jamais l'IP), valable 90 jours ; le serveur n'enregistre alors aucun événement venant de ce réseau.
- Sur chaque appareil : ouvrir `https://saborvoyage.com/?stats=off`.
Gestion : Admin > Statistiques > « Visites de l'équipe » (propriétaire et gestionnaire).
