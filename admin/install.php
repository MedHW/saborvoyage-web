<?php
declare(strict_types=1);
/* Instalador de una sola vez. Se bloquea solo en cuanto existe config.local.php. */
require __DIR__ . '/src/lib.php';
require __DIR__ . '/src/views.php';
require __DIR__ . '/src/booking.php';
if (is_file(conf_file())) { http_response_code(403); page('Installation', '<div class="sv-login"><div class="sv-card"><h1>Déjà installé</h1><p>Pour réinstaller, supprimez config.local.php dans le Gestionnaire de fichiers.</p><a class="sv-back" href="/">Aller à la connexion</a></div></div>'); }
if (!extension_loaded('pdo_mysql') && !extension_loaded('pdo_sqlite')) page('Installation', '<p>PHP sans PDO.</p>');

$err = ''; $v = $_POST + ['host' => 'localhost', 'name' => '', 'dbuser' => '', 'user' => 'admin'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!preg_match('/^[a-z0-9._-]{3,40}$/', mb_strtolower($v['user']))) throw new Exception('Utilisateur : 3 à 40 caractères (lettres, chiffres, . _ -).');
        if ($v['pass'] !== $v['pass2']) throw new Exception('Les deux mots de passe sont différents.');
        if ($e = pw_strong((string)$v['pass'])) throw new Exception($e);
        /* Seguridad: mientras no este instalado, cualquiera puede abrir esta pagina. Solo se acepta la base MySQL
           del propio hosting (localhost); asi nadie de fuera puede instalar con SU base y quedarse con el admin.
           SQLite (pruebas) solo desde el propio ordenador. */
        $loop = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if ($v['host'] === 'sqlite' ? !$loop : !in_array(strtolower(trim((string)$v['host'])), ['localhost', '127.0.0.1'], true))
            throw new Exception('Serveur : utilisez « localhost » (la base MySQL de cet hébergement).');
        $dsn = ($v['host'] === 'sqlite') ? 'sqlite:' . __DIR__ . '/storage/test.sqlite' : 'mysql:host=' . $v['host'] . ';dbname=' . $v['name'] . ';charset=utf8mb4';
        $c = ['dsn' => $dsn, 'user' => $v['dbuser'], 'pass' => $v['dbpass'] ?? '',
              'public_url' => 'https://saborvoyage.com/', 'media_url' => (is_https() ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/uploads/',
              'cors' => 'https://saborvoyage.com,https://www.saborvoyage.com',
              'secret' => bin2hex(random_bytes(32)),
              // Paiements : 'none' (fermé) | 'sandbox' (simulé, pour tester) | 'payzone'. Voir LISEZMOI.md
              'payments' => ['gateway' => 'none', 'currency' => 'MAD']];
        if (!empty($v['public_url'])) $c['public_url'] = rtrim($v['public_url'], '/') . '/';
        if (essai_host() && (stripos($v['name'], 'essai') === false || stripos($v['dbuser'], 'essai') === false)) throw new Exception('Entorno de pruebas : la base y el usuario deben llevar « essai » en el nombre (protege la base real).');
        // prueba de conexion antes de escribir nada
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo = null;
        $f = conf_file();
        $php = "<?php\nreturn " . var_export($c, true) . ";\n";
        if (file_put_contents($f, $php, LOCK_EX) === false) throw new Exception("Impossible d'écrire config.local.php (droits du dossier).");
        @chmod($f, 0600);
        try {
            create_schema();
            if ((int)q('SELECT COUNT(*) c FROM users')->fetch()['c'] > 0) throw new Exception('La base contient déjà des utilisateurs.');
            q('INSERT INTO users (username,name,role,pass_hash,created_at) VALUES (?,?,?,?,?)', [mb_strtolower($v['user']), 'Propriétaire', 'owner', pw_hash((string)$v['pass']), gmdate('Y-m-d H:i:s')]);
            $seed = json_decode(file_get_contents(__DIR__ . '/src/seed.json'), true);
            foreach (['acc', 'exc', 'fleet', 'loc', 'tarif'] as $k) foreach ($seed[$k] ?? [] as $i => $d) { $id = $d['id']; unset($d['id']); $d['o'] = $i; doc_put($k, $id, $d, 'install'); }
            doc_put('site', 'main', $seed['site'] ?? [], 'install');
            mad_mark(); // le contenu de départ est déjà en dirhams
            audit('installation', ['id' => null, 'username' => $v['user']]);
        } catch (Throwable $e) { @unlink($f); throw $e; }
        header('Location: /login'); exit;
    } catch (Throwable $e) { $err = $e->getMessage(); }
}
page('Installation', '<div class="sv-login"><form class="sv-card" method="post"><img src="/assets/logo-v2.png" alt="Sabor Voyage" width="170" height="88"><h1>Installation</h1>'
  . ($err ? '<p class="sv-err" role="alert" style="background:#fdeee8;padding:12px;border-radius:10px">' . h($err) . '</p>' : '')
  . '<p class="hint">Base de données MySQL créée dans hPanel (Bases de données → Gestion). Serveur : localhost.</p>'
  . field('Serveur', 'host', 'text', 'required', $v['host']) . field('Nom de la base', 'name', 'text', 'required', $v['name']) . field('Utilisateur de la base', 'dbuser', 'text', 'required autocomplete="off"', $v['dbuser']) . field('Mot de passe de la base', 'dbpass', 'password', 'autocomplete="off"')
  . '<hr><p class="hint">Compte propriétaire de l\'administration.</p>'
  . field('Utilisateur', 'user', 'text', 'required autocapitalize="none"', $v['user']) . field('Mot de passe (4 caractères minimum)', 'pass', 'password', 'required autocomplete="new-password"') . field('Répéter le mot de passe', 'pass2', 'password', 'required autocomplete="new-password"')
  . '<button class="sv-btn">Installer</button></form></div>');
