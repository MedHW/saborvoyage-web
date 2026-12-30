<?php
declare(strict_types=1);
/* Editores de «Bureaucratie» con vista previa en vivo: Facture et société (PDF) y E-mails.
   Reglas de seguridad:
   - La vista previa no escribe nada: aplica el borrador en memoria ($GLOBALS['__bc']) durante una sola peticion.
   - Los textos editables son texto plano: solo se admiten las {variables} de MAIL_VARS (sustitucion cerrada, sin codigo).
   - Todo se escapa al imprimir; la vista previa del PDF es un SVG mostrado como imagen (no puede ejecutar nada) y la del correo va en un iframe sandbox sin scripts. */

/** Marco comun: formulario a la izquierda, vista previa fija a la derecha (en movil: pestañas Modifier / Aperçu). */
function bu_ed_frame(string $kind, string $bar, string $form, string $legend): string {
    $legendH = '<ul class="ed-leg"><li><i class="k-v"></i> Bleu : ce qui change à chaque réservation (nom du client, montants, dates…)</li><li><i class="k-e"></i> Orange : vos textes, que vous modifiez ici</li><li><i class="k-f"></i> Noir : texte fixe, traduit automatiquement</li></ul>';
    return '<div class="ed" data-kind="' . $kind . '" data-live="/bureaucratie/apercu-live" data-csrf="' . h(csrf()) . '">'
      . '<div class="ed-tabs" role="tablist"><button type="button" class="on" data-pane="form">Modifier</button><button type="button" data-pane="view">Aperçu</button></div>'
      . '<div class="ed-grid"><div class="ed-form" data-pane-el="form">' . $form . '</div>'
      . '<aside class="ed-view" data-pane-el="view"><div class="ed-bar">' . $bar . '</div><div class="ed-stage" aria-live="polite"><p class="ed-load">Chargement de l\'aperçu…</p></div>'
      . '<label class="chk ed-hl"><input type="checkbox" id="ed-hl" checked> Surligner les couleurs</label>' . $legendH . $legend . '</aside></div>'
      . '<div class="ed-save" hidden><span>Modifications non enregistrées</span><button type="submit" form="ed-form" class="sv-btn">Enregistrer</button></div></div>'
      . '<script src="/assets/bu-editor.js?v=' . av('bu-editor.js') . '"></script>';
}
function bu_lang_sel(string $cur = 'fr'): string {
    return '<label class="ed-sel">Langue <select id="ed-lang">' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '"' . ($k === $cur ? ' selected' : '') . '>' . $v . '</option>', ['fr', 'en', 'es'], ['Français', 'English', 'Español'])) . '</select></label>';
}

/* ---------- Facture et societe ---------- */
function bu_fiscal_clean(array $F, array $post): array {
    $in = fn($k, $n = 160) => mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B-\x1F]+/u', ' ', (string)($post[$k] ?? ''))), 0, $n);
    $new = $F;
    foreach (['raison', 'forme', 'capital', 'adresse', 'ville', 'pays', 'tel', 'email', 'site', 'ice', 'if', 'rc', 'rc_ville', 'patente', 'cnss', 'licence'] as $k) $new[$k] = $in($k);
    foreach (['vat_note', 'payment_note', 'footer_extra'] as $k) $new[$k] = $in($k, 400);
    foreach (['vat_acc', 'vat_exc', 'vat_transfer', 'vat_chauf', 'vat_rent', 'tourist_tax'] as $k) $new[$k] = max(0.0, min(100.0, (float)str_replace(',', '.', (string)($post[$k] ?? '0'))));
    $new['vat_ok'] = !empty($post['vat_ok']);
    $nb = ['prefix_fa' => strtoupper($in('prefix_fa', 5)), 'prefix_av' => strtoupper($in('prefix_av', 5)), 'digits' => max(3, min(9, (int)($post['digits'] ?? 6)))];
    return [$new, $nb];
}
function bu_fiscal(array $u): never {
    $err = ''; $msg = ''; $F = bureau_get('fiscal'); $N = bureau_get('numbering');
    if (($g = bu_post($u, true)) !== null) {
        if ($g !== '') $err = $g;
        else {
            [$new, $nb] = bu_fiscal_clean($F, $_POST);
            if ($new['ice'] !== '' && !preg_match('/^\d{15}$/', $new['ice'])) $err = 'L\'ICE comporte 15 chiffres.';
            elseif ($new['email'] !== '' && !filter_var($new['email'], FILTER_VALIDATE_EMAIL)) $err = 'Adresse e-mail invalide.';
            elseif (!preg_match('/^[A-Z]{1,5}$/', $nb['prefix_fa']) || !preg_match('/^[A-Z]{1,5}$/', $nb['prefix_av']) || $nb['prefix_fa'] === $nb['prefix_av']) $err = 'Préfixes : 1 à 5 lettres, différents pour les factures et les avoirs.';
            elseif ((int)q('SELECT COUNT(*) c FROM invoices WHERE test=0')->fetch()['c'] > 0 && ($nb['prefix_fa'] !== $N['prefix_fa'] || $nb['prefix_av'] !== $N['prefix_av'] || $nb['digits'] !== (int)$N['digits'])) $err = 'La numérotation ne peut plus changer : des factures ont déjà été émises.';
            else {
                $before = $F; bureau_put('fiscal', $new, $u['username']); bureau_put('numbering', $nb, $u['username']);
                audit('bureau_fiscal', $u, 'bureau', 'fiscal', diff_summary($before, $new)); $msg = 'Enregistré. Les prochaines factures utiliseront ces données ; celles déjà émises ne changent pas.'; $F = bureau_get('fiscal'); $N = bureau_get('numbering');
            }
            if ($err) { $F = $new; }
        }
    }
    $ro = $u['role'] !== 'owner' ? ' disabled' : '';
    $tx = fn($l, $k, $hint = '', $extra = '') => str_replace('class="sv-f"', 'class="sv-f ed-e"', bu_in($l, $k, (string)$F[$k], $extra . $ro, 'text', $hint));
    $pc = fn($k) => rtrim(rtrim(number_format((float)$F[$k], 2, '.', ''), '0'), '.');
    $lock = (int)q('SELECT COUNT(*) c FROM invoices WHERE test=0')->fetch()['c'] > 0;
    $form = bu_msgs($err, $msg) . ($u['role'] !== 'owner' ? '<p class="hint">Lecture seule : seul le propriétaire modifie cette section.</p>' : '')
      . '<form method="post" id="ed-form" class="ed-fm" autocomplete="off"><input type="hidden" name="csrf" value="' . h(csrf()) . '">'
      . '<section class="ed-sec"><h2><b>1</b> La société <small>en haut de la facture</small></h2>'
      . $tx('Raison sociale', 'raison') . $tx('Forme juridique', 'forme', 'Ex. SARL, SARL AU') . $tx('Capital', 'capital', 'Ex. 100 000 MAD') . $tx('Adresse', 'adresse') . $tx('Ville', 'ville') . $tx('Pays', 'pays')
      . $tx('Téléphone', 'tel') . $tx('E-mail de contact', 'email') . $tx('Site', 'site') . '</section>'
      . '<section class="ed-sec"><h2><b>2</b> Identifiants légaux <small>en pied de page, obligatoires au Maroc</small></h2>'
      . $tx('ICE (15 chiffres)', 'ice', '', 'inputmode="numeric" maxlength="15"') . $tx('Identifiant fiscal (IF)', 'if') . $tx('Registre du commerce (RC)', 'rc') . $tx('Tribunal / ville du RC', 'rc_ville')
      . $tx('Taxe professionnelle (patente)', 'patente') . $tx('CNSS', 'cnss') . $tx('Licence d\'agence de tourisme et de transport', 'licence') . '</section>'
      . '<section class="ed-sec"><h2><b>3</b> Textes sous les totaux <small>facultatifs</small></h2>'
      . $tx('Mention de TVA', 'vat_note', 'Ex. « Régime de la marge bénéficiaire, TVA non récupérable ».') . $tx('Conditions de paiement', 'payment_note', 'Ex. « Payable à réception. »') . $tx('Ligne en pied de page', 'footer_extra', 'Ex. coordonnées bancaires ou pénalités de retard.') . '</section>'
      . '<section class="ed-sec"><h2><b>4</b> TVA et taxe de séjour <small>calcul des montants</small></h2><p class="hint">Les prix du site sont <b>toutes taxes comprises</b> : la facture en déduit le hors taxe. Demandez à votre comptable le taux de chaque activité.</p>'
      . '<div class="g3">' . bu_in('TVA hébergement (%)', 'vat_acc', $pc('vat_acc'), 'inputmode="decimal"' . $ro) . bu_in('TVA excursions (%)', 'vat_exc', $pc('vat_exc'), 'inputmode="decimal"' . $ro) . bu_in('TVA transferts (%)', 'vat_transfer', $pc('vat_transfer'), 'inputmode="decimal"' . $ro) . bu_in('TVA chauffeur privé (%)', 'vat_chauf', $pc('vat_chauf') . bu_in('TVA location de voitures (%)', 'vat_rent', $pc('vat_rent'), 'inputmode="decimal"' . $ro), 'inputmode="decimal"' . $ro) . '</div>'
      . bu_in('Taxe de séjour (MAD / personne / nuit, 0 = aucune)', 'tourist_tax', $pc('tourist_tax'), 'inputmode="decimal"' . $ro, 'text', 'Incluse dans le prix payé : montrée à part, hors TVA.')
      . '<label class="chk"><input type="checkbox" name="vat_ok" value="1"' . (!empty($F['vat_ok']) ? ' checked' : '') . $ro . '> Ces taux ont été validés par mon comptable</label></section>'
      . '<section class="ed-sec"><h2><b>5</b> Numérotation ' . ($lock ? '<span class="bd bd-paid">verrouillée</span>' : '') . '</h2><p class="hint">Séquentielle et sans trou, par année : <b>' . h($N['prefix_fa']) . '-' . (new DateTime('now', new DateTimeZone('Africa/Casablanca')))->format('Y') . '-' . str_pad('1', (int)$N['digits'], '0', STR_PAD_LEFT) . '</b>. Elle se verrouille à la première facture réelle : une facture émise ne se modifie jamais, on la corrige par un avoir.</p>'
      . '<div class="g3">' . bu_in('Préfixe des factures', 'prefix_fa', (string)$N['prefix_fa'], 'maxlength="5"' . $ro) . bu_in('Préfixe des avoirs', 'prefix_av', (string)$N['prefix_av'], 'maxlength="5"' . $ro) . bu_in('Nombre de chiffres', 'digits', (string)$N['digits'], 'type="number" min="3" max="9"' . $ro) . '</div></section>'
      . ($u['role'] === 'owner' ? '<button class="sv-btn">Enregistrer</button>' : '') . '</form>';
    $bar = bu_lang_sel() . '<label class="ed-sel">Document <select id="ed-t"><option value="FA">Facture</option><option value="AV">Avoir</option></select></label>';
    $leg = '<p class="hint ed-note">Aperçu fidèle au PDF : même mise en page, mêmes polices. Les valeurs en bleu sont un exemple. <a href="/bureaucratie/apercu-facture.pdf" id="ed-pdf" target="_blank" rel="noopener">Ouvrir le vrai PDF enregistré</a></p>';
    bu_shell($u, 'fiscal', 'Facture et société', bu_ed_frame('pdf', $bar, $form, $leg));
}

/* ---------- Correos ---------- */
function bu_mail_fields(): array {
    return [
        ['t' => 'voucher', 'h' => 'Confirmation de réservation', 'sub' => 'Envoyé juste après le paiement, avec la facture en PDF.', 'k' => ['voucher_title' => 'Titre', 'voucher_intro' => 'Texte']],
        ['t' => 'invoice', 'h' => 'Envoi d\'une facture', 'sub' => 'Facture de solde ou renvoi depuis l\'administration.', 'k' => ['invoice_title' => 'Titre', 'invoice_intro' => 'Texte']],
        ['t' => 'credit', 'h' => 'Avoir (remboursement)', 'sub' => 'Envoyé quand un remboursement est enregistré.', 'k' => ['credit_title' => 'Titre', 'credit_intro' => 'Texte']],
        ['t' => 'voucher', 'h' => 'Fin et signature', 'sub' => 'Commun à tous les e-mails.', 'k' => ['closing' => 'Phrase de fin', 'footer_note' => 'Signature du pied']],
    ];
}
function bu_mail_clean(array $post): array {
    $new = [];
    foreach (['fr', 'en', 'es'] as $l) foreach (bu_mail_fields() as $g) foreach ($g['k'] as $k => $_) {
        $v = mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B-\x1F]+/u', ' ', (string)($post['m'][$l][$k] ?? ''))), 0, 600);
        if ($v !== '' && $v !== bu_default_text($l, $k)) $new[$l][$k] = $v;
    }
    return $new;
}
function bu_default_text(string $lang, string $k): string { return mail_texts($lang, true)[$k] ?? ''; }
function bu_emails(array $u): never {
    $err = ''; $msg = ''; $M = bureau_get('mail');
    if (($g = bu_post($u, false)) !== null) {
        if ($g !== '') $err = $g;
        elseif (($_POST['do'] ?? '') === 'save_review') {
            $u2 = trim((string)($_POST['google'] ?? ''));
            if ($u2 !== '' && !review_url_ok($u2)) $err = 'Lien invalide : il doit commencer par https:// (copiez-le depuis Google Maps > Demander des avis).';
            else { bureau_put('review', ['google' => $u2], $u['username']); $msg = $u2 === '' ? 'Lien d\'avis supprimé.' : 'Lien d\'avis enregistré.'; audit('review_link', $u, 'bureau', 'emails', $u2); }
        }
        elseif (($_POST['do'] ?? '') === 'test_review') {
            $to = trim((string)($_POST['to'] ?? '')); $lang = in_array($_POST['lang'] ?? '', ['fr', 'en', 'es', 'ar'], true) ? $_POST['lang'] : 'fr';
            $src = in_array($_POST['src'] ?? '', ['google', 'booking', 'airbnb'], true) ? $_POST['src'] : 'google';
            $url = $src === 'google' ? review_google_url() : 'https://www.' . $src . '.com/';
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $err = 'Adresse de test invalide.';
            elseif ($url === '') $err = 'Aucun lien d\'avis Google enregistré : ajoutez-le dans « Lien d\'avis Google Maps » (ci-dessus), puis relancez le test.';
            else { [$subj, $html, $text] = review_mail_build($lang, $src, $url, 'Camille');
                $ok = mailer_send($to, '[TEST] ' . $subj, $text, $html);
                $ok ? $msg = 'E-mail d\'avis de test envoyé à ' . $to . '. Rien n\'est envoyé aux clients.' : $err = 'Envoi impossible : ' . mail_error();
                audit('email_test_review', $u, 'bureau', 'emails', $to . ' ' . $src . ($ok ? '' : ' : ' . mail_error())); }
        } elseif (($_POST['do'] ?? '') === 'test') {
            $to = trim((string)($_POST['to'] ?? '')); $lang = in_array($_POST['lang'] ?? '', ['fr', 'en', 'es'], true) ? $_POST['lang'] : 'fr';
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $err = 'Adresse de test invalide.';
            else { [$title, $html, $text] = bu_sample_mail($lang, 'voucher');
                $ok = mailer_send($to, '[TEST] ' . $title, $text, $html, ['attach' => [['facture-exemple.pdf', 'application/pdf', invoice_pdf(bu_sample($lang))]]]);
                $ok ? $msg = 'E-mail de test envoyé à ' . $to . ' (avec une facture d\'exemple). ' . (!empty(cfg()['smtp']['host']) ? '' : ' Envoi par mail() : « accepté » veut dire que le serveur l\'a pris, pas qu\'il est arrivé. Si rien n\'arrive, configurez le SMTP (voir LISEZMOI).') . ' Regardez aussi les courriers indésirables.' : $err = 'Envoi impossible : ' . mail_error() . (isset(cfg()['smtp']) ? '' : ' (le serveur utilise mail(); pour plus de fiabilité, ajoutez la section smtp dans config.local.php : voir LISEZMOI.md)');
                audit('email_test', $u, 'bureau', 'emails', $to . ($ok ? '' : ' : ' . mail_error())); }
        } else {
            $new = bu_mail_clean($_POST); $bad = [];
            foreach ($new as $l => $a) foreach ($a as $k => $v) foreach (mail_unknown_vars($v) as $x) $bad[$x] = 1;
            if ($bad) $err = 'Variable inconnue : {' . implode('}, {', array_keys($bad)) . '}. Utilisez uniquement les boutons de variables.';
            else { bureau_put('mail', $new, $u['username']); audit('bureau_emails', $u, 'bureau', 'emails', 'Modèles d\'e-mail modifiés'); $msg = 'Enregistré. Les prochains e-mails utilisent ces textes.'; $M = bureau_get('mail'); }
        }
    }
    $ro = can_edit($u) ? '' : ' disabled'; $panels = '';
    foreach (['fr' => 'Français', 'en' => 'English', 'es' => 'Español'] as $l => $ln) {
        $x = '';
        foreach (bu_mail_fields() as $g) {
            $x .= '<section class="ed-sec" data-t="' . $g['t'] . '"><h2>' . h($g['h']) . ' <small>' . h($g['sub']) . '</small></h2>';
            foreach ($g['k'] as $k => $lab) {
                $cur = mail_texts($l)[$k]; $def = bu_default_text($l, $k);
                $x .= '<div class="sv-f ed-e"><span>' . h($lab) . '</span><div class="tx"><div class="tx-bd" aria-hidden="true"></div><textarea name="m[' . $l . '][' . $k . ']" rows="' . (str_ends_with($k, '_title') || $k === 'footer_note' ? 1 : 3) . '" maxlength="600" data-def="' . h($def) . '"' . $ro . '>' . h($cur) . '</textarea></div>'
                    . '<button type="button" class="ed-reset" hidden>Rétablir le texte d\'origine</button></div>';
            }
            $x .= '</section>';
        }
        $panels .= '<div class="ed-lang" data-lang="' . $l . '"' . ($l === 'fr' ? '' : ' hidden') . '>' . $x . '</div>';
    }
    $chips = ''; foreach (MAIL_VARS as $k => $v) $chips .= '<button type="button" class="ed-chip" data-var="' . $k . '" title="' . h($v['fr']) . ' (ex. ' . h($v['ex']) . ')">{' . $k . '}</button>';
    $smtp = !empty(cfg()['smtp']['host']) ? '<span class="bd bd-paid">SMTP actif (' . h(cfg()['smtp']['host']) . ')</span>' : '<span class="bd bd-pending">envoi par mail() du serveur</span>';
    $form = bu_msgs($err, $msg) . '<p class="hint">Chaque client reçoit le message dans la langue de sa réservation. Envoi : ' . $smtp . ' · expéditeur ' . h(mail_from_addr()) . '.</p>'
      . '<form method="post" id="ed-form" class="ed-fm" autocomplete="off"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="save">'
      . '<div class="ed-chips" role="group" aria-label="Variables"><p class="hint">Cliquez dans un texte, puis sur une variable pour l\'insérer. Elle sera remplacée par la vraie valeur de chaque réservation.</p>' . $chips . '</div>'
      . $panels . (can_edit($u) ? '<button class="sv-btn">Enregistrer les textes</button>' : '') . '</form>'
      . (can_edit($u) ? '<form method="post" class="ed-test"><h2>Envoyer un e-mail de test</h2><p class="hint">Reçu comme un vrai client, avec une facture d\'exemple en pièce jointe.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="test">'
        . bu_in('Votre adresse e-mail', 'to', '', 'type="email" required', 'email') . '<label class="sv-f"><span>Langue</span><select name="lang"><option value="fr">Français</option><option value="en">English</option><option value="es">Español</option></select></label><button class="sv-btn ghost">Envoyer le test</button></form>'
        . '<form method="post" class="ed-test"><h2>Lien d\'avis Google Maps</h2><p class="hint">Le bouton « Google » de l\'e-mail d\'avis mène ici. Dans Google Maps, ouvrez votre fiche > « Demander des avis » > copiez le lien.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="save_review">'
        . bu_in('Lien d\'avis Google Maps', 'google', (string)(bureau_get('review')['google'] ?? ''), 'placeholder="https://g.page/r/…/review" maxlength="500"', 'url') . ((bureau_get('review')['google'] ?? '') === '' && review_google_url() === '' ? '<p class="sv-err">Aucun lien enregistré : le test Google ne peut pas partir.</p>' : '') . '<button class="sv-btn">Enregistrer le lien</button></form>'
        . '<form method="post" class="ed-test"><h2>Tester l\'e-mail d\'avis (après le séjour)</h2><p class="hint">Message court avec un bouton vers Google, Booking ou Airbnb. Aucun envoi automatique n\'est actif : seulement ce test.</p><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="do" value="test_review">'
        . bu_in('Votre adresse e-mail', 'to', '', 'type="email" required', 'email') . '<label class="sv-f"><span>Langue</span><select name="lang"><option value="fr">Français</option><option value="en">English</option><option value="es">Español</option><option value="ar">العربية</option></select></label><label class="sv-f"><span>Plateforme</span><select name="src"><option value="google">Google Maps (réservation sur le site)</option><option value="booking">Booking</option><option value="airbnb">Airbnb</option></select></label><button class="sv-btn ghost">Envoyer le test d\'avis</button></form>' : '');
    $bar = bu_lang_sel() . '<label class="ed-sel">E-mail <select id="ed-t"><option value="voucher">Confirmation</option><option value="invoice">Facture</option><option value="credit">Avoir</option></select></label>';
    bu_shell($u, 'emails', 'E-mails', bu_ed_frame('mail', $bar, $form, '<p class="hint ed-note">Aperçu fidèle de l\'e-mail reçu par le client. Les adresses, logo et identifiants viennent de « Facture et société ».</p>'));
}

/* ---------- Ejemplos y vista previa ---------- */
function bu_sample(string $lang, string $type = 'FA'): array {
    $f = bureau_get('fiscal'); $cr = $type === 'AV'; $s = $cr ? -1 : 1;
    return ['v' => 1, 'type' => $cr ? 'AV' : 'FA', 'stage' => 'pay', 'lang' => $lang, 'currency' => 'MAD', 'number' => ($cr ? 'AV-' : 'FA-') . date('Y') . '-000000', 'issued_date' => today_ma(), 'issued_at' => now_utc(), 'test' => true,
        'credit_of' => $cr ? 'FA-' . date('Y') . '-000000' : null, 'reason' => $cr ? 'Remboursement du client' : '',
        'seller' => ['raison' => $f['raison'], 'forme' => $f['forme'], 'capital' => $f['capital'], 'adresse' => $f['adresse'], 'ville' => $f['ville'], 'pays' => $f['pays'], 'tel' => $f['tel'], 'email' => $f['email'], 'site' => $f['site'], 'ice' => $f['ice'], 'if' => $f['if'], 'rc' => $f['rc'], 'rc_ville' => $f['rc_ville'], 'patente' => $f['patente'], 'cnss' => $f['cnss'], 'licence' => $f['licence'], 'footer_extra' => $f['footer_extra']],
        'client' => ['name' => 'Camille Exemple', 'email' => 'client@example.com', 'phone' => '+33 6 12 34 56 78'],
        'booking' => ['ref' => 'SV-LEXEMPLE', 'code' => 'SV-LMR-MAJ1-' . code_date_part(today_ma(), bureau_get('codes')) . '-001', 'kind' => 'acc', 'label' => 'Anas Majorelle · Appartement 1 Chambre', 'starts' => today_ma(), 'ends' => date('Y-m-d', strtotime(today_ma() . ' +3 days')), 'city' => 'Marrakech', 'item' => 'acc:majorelle--u1', 'total_c' => 15000, 'paid_before_c' => 0],
        'lines' => [['desc' => il($lang, 'acc') . ' : Anas Majorelle · Appartement 1 Chambre (3 ' . il($lang, 'nights') . ')', 'qty' => 3, 'ht_c' => $s * 13636, 'rate' => 10.0]],
        'totals' => ['ht_c' => $s * 13636, 'vat_c' => $s * 1364, 'tourist_c' => 0, 'ttc_c' => $s * 15000], 'vat_note' => (string)$f['vat_note'], 'payment' => ['method' => 'card', 'tx' => 'EXEMPLE', 'paid_at' => now_utc(), 'note' => (string)$f['payment_note']], 'incomplete' => []];
}
function bu_sample_mail(string $lang, string $t, bool $hl = false): array {
    $T = mail_texts($lang); $V = mail_vars_sample(); $code = $V['code'] = 'SV-LMR-MAJ1-' . code_date_part(today_ma(), bureau_get('codes')) . '-001';
    $title = $t === 'credit' ? $T['credit_title'] : ($t === 'invoice' ? $T['invoice_title'] : $T['voucher_title']);
    $intro = $t === 'credit' ? $T['credit_intro'] : ($t === 'invoice' ? $T['invoice_intro'] : $T['voucher_intro']);
    $rows = $t === 'voucher' ? [[$T['ref'], $V['reference']], [il($lang, 'code'), $code], [il($lang, 'service'), $V['service']], [il($lang, 'FA'), $V['facture']]] : [[il($lang, $t === 'credit' ? 'AV' : 'FA'), $V['facture']], [$T['ref'], $V['reference']]];
    $hv = fn(string $x) => $hl ? '<span style="background:#dbe8ff;color:#0b3f9a;border-radius:3px;padding:0 2px">' . $x . '</span>' : $x;
    $inner = '<p style="margin:0 0 8px">' . h($T['hello']) . ' ' . $hv('Camille') . ',</p><p style="margin:0">' . mail_ed(mail_fill($intro, $V, $hl), $hl) . '</p>' . mail_table($rows, $hl) . '<p style="margin:14px 0 0"><a href="#" style="color:#1F6B4F">' . h($T['btn_policy']) . '</a></p>';
    return [mail_fill_text($title, $V), mail_layout($title, $inner, $lang, $V, $hl, mail_ed(mail_fill($title, $V, $hl), $hl)), $T['hello'] . " Camille,\n\n" . mail_fill_text($intro, $V) . "\n"];
}
function bu_mail_preview(): never {
    $lang = in_array($_GET['lang'] ?? '', ['fr', 'en', 'es'], true) ? $_GET['lang'] : 'fr'; $t = in_array($_GET['t'] ?? '', ['voucher', 'invoice', 'credit'], true) ? $_GET['t'] : 'voucher';
    header('Content-Type: text/html; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; img-src https: data:; style-src 'unsafe-inline'"); header('Cache-Control: no-store');
    echo bu_sample_mail($lang, $t)[1]; exit;
}
/** Vista previa en vivo: recibe el borrador del formulario, NO guarda nada. */
function bu_live(array $u): never {
    header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_ok($_POST['csrf'] ?? null)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit('Session expirée : rechargez la page.'); }
    $lang = in_array($_POST['lang'] ?? '', ['fr', 'en', 'es'], true) ? $_POST['lang'] : 'fr'; $hl = !empty($_POST['hl']);
    try {
        if (($_POST['kind'] ?? '') === 'mail') {
            $t = in_array($_POST['t'] ?? '', ['voucher', 'invoice', 'credit'], true) ? $_POST['t'] : 'voucher';
            if (can_edit($u)) { $d = bu_mail_clean($_POST); $GLOBALS['__bc']['mail'] = $d; }
            header('Content-Type: text/html; charset=utf-8'); echo bu_sample_mail($lang, $t, $hl)[1]; exit;
        }
        if ($u['role'] === 'owner') { [$fd, $nb] = bu_fiscal_clean(bureau_get('fiscal'), $_POST); $GLOBALS['__bc']['fiscal'] = $fd; }
        $type = ($_POST['t'] ?? '') === 'AV' ? 'AV' : 'FA';
        $snap = bu_sample($lang, $type); if ($hl) $snap['_hl'] = true;
        $d = invoice_draw($snap);
        header('Content-Type: image/svg+xml; charset=utf-8'); echo $d->svg(0); exit;
    } catch (Throwable $e) { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); exit('Aperçu indisponible.'); }
}
