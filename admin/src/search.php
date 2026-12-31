<?php
/* Recherche par mots dans l'administration. Chaque résultat est filtré côté serveur par les droits du compte
   (même contrôle que la page visée) ; une référence exacte de réservation ouvre directement la réservation. */

/** Le compte peut-il ouvrir cette page ? Même règle que les barrières sup_gate + rcp_gate. */
function search_can(array $u, string $path): bool {
    if (!sup_allows($u, sup_section_of($path)) || !rcp_page($u, $path)) return false;
    return ($u['role'] ?? '') !== 'reception' || $path === '/' || !preg_match('#^/(reservations(?!-externes)|clients|stats)#', $path) || rcp_feature_ok($u, $path);
}
function search_norm(string $s): string {
    $s = mb_strtolower($s);
    return strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', '’' => "'"]);
}
/** Tous les mots doivent figurer dans le texte (sans accents ni casse). */
function search_hit(array $words, string ...$hay): bool {
    $t = search_norm(implode(' ', $hay));
    foreach ($words as $w) if (!str_contains($t, $w)) return false;
    return true;
}
/** « Ven. 25 déc. » */
function search_day(string $d): string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return $d;
    static $W = ['Dim.', 'Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.'];
    return $W[(int)date('w', strtotime($d . ' 12:00:00 UTC'))] . ' ' . fr_day($d, false);
}
/** @return array<string, list<array{t:string,s:string,h:string}>> */
function search_run(array $u, string $q): array {
    $out = [];
    $q = trim(mb_substr($q, 0, 80));
    $words = array_values(array_filter(preg_split('/\s+/u', search_norm($q)) ?: [], fn($w) => $w !== ''));
    if (!$words) return $out;
    // Pages de l'administration
    $pages = [['/', 'Accueil', 'accueil tableau de bord'], ['/calendriers', 'Calendrier', 'agenda trajets planning'], ['/reservations', 'Réservations', 'reservas bookings'], ['/modifications', 'Modifications', 'changements demandes'],
        ['/reservations-externes', 'Réservations externes', 'booking airbnb manuelle sur mesure lien paiement'], ['/clients', 'Clients', 'fichier clients'], ['/trajets', 'Trajets et alertes', 'transferts retards chauffeurs attribuer'],
        ['/contenu', 'Contenu du site', 'logements excursions textes photos prix véhicules'], ['/chauffeur', 'Chauffeur privé', 'voiture tarifs km'], ['/location', 'Location de voitures', 'alquiler coches rent car franchise aéroport'], ['/promos', 'Codes promo', 'promotion remise réduction'], ['/ambassadeurs', 'Ambassadeurs', 'commission partenaires'],
        ['/encaissements', 'Encaissements', 'paiements argent cobros solde'], ['/encaissements/payzone', 'Payzone', 'encaissements carte en ligne'], ['/encaissements/hors-payzone', 'Hors Payzone', 'encaissements espèces tpe virement'], ['/encaissements/externes', 'Externes', 'réservations externes airbnb booking téléphone comptes'], ['/notifications', 'Notifications', 'paiements reçus alertes'], ['/gains', 'Argent des chauffeurs', 'banque paiements chauffeurs gains bonus commission'], ['/stats', 'Statistiques', 'visites chiffres'], ['/ads', 'Publicité', 'ads annonces anuncios chatgpt openai campagnes'], ['/bureaucratie', 'Factures et bureaucratie', 'facture avoir pdf'],
        ['/synchronisation', 'Synchronisation', 'ical airbnb booking calendrier'], ['/moyens-paiement', 'Moyens de paiement', 'payzone carte'], ['/a-venir', 'Mises à jour en attente', 'nouveautés'], ['/trash', 'Corbeille', 'supprimé restaurer'],
        ['/users', 'Équipe', 'utilisateurs comptes chauffeurs accès'], ['/suivi', 'Suivi des services', 'manifeste pourboires'], ['/taches', 'Tâches', 'todo'], ['/telegram', 'Avis Telegram', 'notifications bot'],
        ['/log', 'Activité', 'journal historique'], ['/account', 'Mon compte', 'mot de passe profil']];
    foreach ($pages as [$p, $t, $kw]) if (search_hit($words, $t, $kw) && search_can($u, $p)) $out['Pages'][] = ['t' => $t, 's' => '', 'h' => $p];
    // Réservations (clients, références, lieux, logements, excursions)
    if (search_can($u, '/reservations')) {
        $cl = []; $pr = [];
        foreach ($words as $w) { $cl[] = '(LOWER(ref) LIKE ? OR LOWER(code) LIKE ? OR LOWER(customer_name) LIKE ? OR LOWER(email) LIKE ? OR phone LIKE ? OR LOWER(item_label) LIKE ? OR LOWER(details) LIKE ?)';
            $l = '%' . str_replace(['%', '_'], ['\%', '\_'], $w) . '%'; array_push($pr, $l, $l, $l, $l, $l, $l, $l); }
        $rows = q('SELECT ref, kind, customer_name, item_label, starts_on FROM bookings WHERE ' . SV_SQL_REAL . ' AND ' . implode(' AND ', $cl) . ' ORDER BY id DESC LIMIT 8', $pr)->fetchAll();
        foreach ($rows as $r) $out['Réservations'][] = ['t' => $r['customer_name'] . ' · ' . $r['ref'], 's' => trim($r['item_label'] . ($r['starts_on'] ? ' · ' . search_day($r['starts_on']) : '')), 'h' => '/reservations/' . $r['ref']];
        if (count($rows) >= 8) $out['Réservations'][] = ['t' => 'Voir toutes les réservations', 's' => '', 'h' => '/reservations?q=' . rawurlencode($q)];
    }
    // Clients
    if (search_can($u, '/clients') && !empty($out['Réservations'])) $out['Clients'][] = ['t' => 'Chercher « ' . $q . ' » dans les clients', 's' => '', 'h' => '/clients?q=' . rawurlencode($q)];
    // Logements et excursions (le contenu n'est ouvert qu'à qui voit la page Contenu ; la réception ne reçoit que les logements)
    if (search_can($u, '/contenu')) {
        $docs = doc_all();
        foreach ($docs['acc'] ?? [] as $a) {
            $un = implode(' ', array_map(fn($x) => (string)($x['n'] ?? ''), $a['units'] ?? []));
            if (search_hit($words, (string)($a['name'] ?? ''), (string)($a['loc'] ?? ''), $un)) $out['Logements'][] = ['t' => (string)$a['name'], 's' => (string)($a['loc'] ?? ''), 'h' => '/contenu'];
        }
        if (($u['role'] ?? '') !== 'reception') foreach ($docs['exc'] ?? [] as $e) if (search_hit($words, (string)($e['n'] ?? ''), (string)($e['w'] ?? ''), (string)($e['s'] ?? ''))) $out['Excursions'][] = ['t' => (string)$e['n'], 's' => (string)($e['w'] ?? ''), 'h' => '/contenu'];
    }
    // Équipe (chauffeurs et comptes)
    if (search_can($u, '/users')) {
        foreach (q('SELECT username, name, role FROM users ORDER BY username')->fetchAll() as $r) if (search_hit($words, (string)$r['username'], (string)$r['name'])) $out['Équipe'][] = ['t' => trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username'], 's' => (string)$r['role'], 'h' => '/users'];
    }
    return $out;
}
function search_page(array $u): never {
    $q = trim((string)($_GET['q'] ?? ''));
    if (preg_match('/^SV-[A-Z0-9]{7}$/i', $q) && search_can($u, '/reservations/' . strtoupper($q)) && q('SELECT 1 FROM bookings WHERE ref=?', [strtoupper($q)])->fetch()) {
        header('Location: /reservations/' . strtoupper($q), true, 303); exit;
    }
    $res = $q === '' ? [] : search_run($u, $q);
    $html = '<h1>Recherche</h1><form class="rs-flt" action="/recherche" method="get" role="search"><input class="q" type="search" name="q" value="' . h($q) . '" placeholder="Un nom, une référence, un lieu, un logement, une page…" autofocus autocomplete="off"><button class="sv-btn">Chercher</button></form>';
    if ($q !== '' && !$res) $html .= '<p>Aucun résultat pour « ' . h($q) . ' ».</p>';
    foreach ($res as $g => $items) {
        $html .= '<h2>' . h($g) . '</h2><div class="sr-l">';
        foreach ($items as $i) $html .= '<a class="sr-r" href="' . h($i['h']) . '"><b>' . h($i['t']) . '</b>' . ($i['s'] !== '' ? '<span>' . h($i['s']) . '</span>' : '') . '</a>';
        $html .= '</div>';
    }
    shell($u, '', 'Recherche', $html);
}
