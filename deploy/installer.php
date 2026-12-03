<?php
/**
 * Installateur / agent de déploiement QR Resto pour hébergement mutualisé sans shell (LWS…).
 *
 * Déposé avec qr-resto.zip (et éventuellement qr-resto-base.sql) dans le dossier du sous-domaine,
 * il fait sur le serveur ce que des commandes feraient :
 *   - extraire le zip par lots (pas de délai dépassé, même avec ~9 000 fichiers) ;
 *   - installer le .htaccess qui renvoie tout vers public/ ;
 *   - importer les tables qrr_… (refuse toute instruction visant une autre table) ;
 *   - lancer les migrations, ou régénérer le menu de démo d'un restaurant (liste fermée de commandes) ;
 *   - supprimer une ancienne installation mise de côté, puis se supprimer lui-même.
 *
 * Utilisation à la main : https://votre-sous-domaine/installer.php?cle=LA_CLE (page avec boutons et vérifications).
 * Utilisation par deploy/deployer-lws.sh : POST cle=…&action=…&format=json.
 * La clé (32 caractères min.) est insérée par le script : sans elle, la page répond 404.
 */
const CLE = '__CLE__';
const ZIP = 'qr-resto.zip';
const SQL = 'qr-resto-base.sql';
const PREFIXE_ZIP = 'qr-resto/';
const BUDGET_SECONDES = 20;
// Même contenu que deploy/htaccess-racine.txt : tout passe par public/, fichiers sensibles bloqués.
const HTACCESS = <<<'HT'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/(installer|_qr-[a-f0-9]+)\.php$
    RewriteRule ^((?!public/).*)$ /public/$1 [L,QSA]
</IfModule>
<FilesMatch "^(\.env.*|composer\.(json|lock)|artisan|package(-lock)?\.json|.*\.sql)$">
    Require all denied
</FilesMatch>
HT;

$cle = (string) ($_POST['cle'] ?? $_GET['cle'] ?? '');
if (strlen(CLE) < 32 || ! hash_equals(CLE, $cle)) {
    http_response_code(404);
    exit('Not found');
}

@set_time_limit(300);
$debut = microtime(true);
$dir = __DIR__;
$action = $_POST['action'] ?? null;
$json = ($_POST['format'] ?? $_GET['format'] ?? '') === 'json';
$messages = [];
$reponse = [];

function lireEnv(string $dir): array
{
    $env = [];
    foreach (is_file("$dir/.env") ? file("$dir/.env", FILE_IGNORE_NEW_LINES) : [] as $line) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/', $line, $m)) {
            $env[$m[1]] = trim($m[2], "\"'");
        }
    }

    return $env;
}

function connexion(array $env): PDO
{
    return new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? 'localhost', $env['DB_PORT'] ?? '3306', $env['DB_DATABASE'] ?? ''),
        $env['DB_USERNAME'] ?? '', $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
}

function tablesPrefixees(PDO $pdo, string $prefix): int
{
    return count($pdo->query("SHOW TABLES LIKE '".str_replace('_', '\_', $prefix)."%'")->fetchAll());
}

function supprimerDossier(string $path, float $debut): bool
{
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        if (microtime(true) - $debut > BUDGET_SECONDES) {
            return false;
        }
    }

    return @rmdir($path);
}

$env = lireEnv($dir);
$prefix = $env['DB_PREFIX'] ?? '';

// ---------- Actions ----------
try {
    if ($action === 'extraire') {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extension PHP « zip » absente : activez-la dans la configuration PHP de LWS.');
        }
        $zip = new ZipArchive();
        if (! is_file("$dir/".ZIP) || $zip->open("$dir/".ZIP) !== true) {
            throw new RuntimeException(ZIP.' introuvable ou incomplet : renvoyez-le.');
        }
        $i = max(0, (int) ($_POST['depuis'] ?? 0));
        $errors = 0;
        for (; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $relative = str_starts_with($name, PREFIXE_ZIP) ? substr($name, strlen(PREFIXE_ZIP)) : $name;
            if ($relative === '' || preg_match('#(^|/)\.\.(/|$)#', $relative)) {
                continue;
            }
            // Mise à jour : les fichiers publics (logos, photos) du site en ligne correspondent à SA base, on n'y touche pas.
            if (! empty($_POST['garder_fichiers_publics']) && str_starts_with($relative, 'public/storage/')) {
                continue;
            }
            $target = "$dir/$relative";
            if (str_ends_with($relative, '/')) {
                is_dir($target) || @mkdir($target, 0755, true);
            } else {
                is_dir(dirname($target)) || @mkdir(dirname($target), 0755, true);
                $data = $zip->getFromIndex($i);
                if ($data === false || @file_put_contents($target, $data) === false) {
                    $errors++;
                }
            }
            if (microtime(true) - $debut > BUDGET_SECONDES) {
                $i++;
                break;
            }
        }
        $total = $zip->numFiles;
        $zip->close();
        $fini = $i >= $total;
        if ($fini) {
            foreach (['storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache', 'public/storage'] as $d) {
                is_dir("$dir/$d") || @mkdir("$dir/$d", 0755, true);
            }
        }
        $reponse = ['suivant' => $i, 'total' => $total, 'fini' => $fini, 'erreurs' => $errors];
        $messages[] = [$errors ? 'err' : 'ok', "$i / $total fichiers extraits".($errors ? ", $errors en erreur" : '').($fini ? '.' : ' : cliquez à nouveau pour continuer.')];
    }

    if ($action === 'htaccess') {
        if (is_file("$dir/.htaccess") && ! is_file("$dir/.htaccess.avant-qr-resto")) {
            @copy("$dir/.htaccess", "$dir/.htaccess.avant-qr-resto");
        }
        if (@file_put_contents("$dir/.htaccess", HTACCESS."\n") === false) {
            throw new RuntimeException('Impossible d’écrire .htaccess (droits du dossier ?).');
        }
        // Chez LWS, une cible relative (« index.php ») dans public/.htaccess part en boucle : chemin absolu.
        $public = (string) @file_get_contents("$dir/public/.htaccess");
        if ($public !== '') {
            @file_put_contents("$dir/public/.htaccess", str_replace('RewriteRule ^ index.php [L]', 'RewriteRule ^ /public/index.php [L]', $public));
        }
        $reponse = ['fini' => true];
        $messages[] = ['ok', '.htaccess installé : toutes les adresses passent par public/.'];
    }

    if ($action === 'importer') {
        if ($prefix === '') {
            throw new RuntimeException('DB_PREFIX vide dans .env : import refusé (il protège les tables de l’autre application).');
        }
        if (! is_file("$dir/".SQL)) {
            throw new RuntimeException(SQL.' introuvable.');
        }
        $pdo = connexion($env);
        $avant = tablesPrefixees($pdo, $prefix);
        if ($avant > 0 && empty($_POST['remplacer'])) {
            throw new RuntimeException("$avant table(s) {$prefix}… existent déjà : import annulé pour ne pas écraser les données.");
        }
        $statements = preg_split('/;\s*\n/', (string) file_get_contents("$dir/".SQL));
        $done = 0;
        foreach ($statements as $statement) {
            $sql = trim(preg_replace('/^--.*$/m', '', $statement));
            if ($sql === '') {
                continue;
            }
            if (preg_match('/^(DROP TABLE(?: IF EXISTS)?|CREATE TABLE|INSERT INTO|ALTER TABLE|LOCK TABLES|TRUNCATE(?: TABLE)?)\s+`?([A-Za-z0-9_]+)/i', $sql, $m)
                && ! str_starts_with($m[2], $prefix)) {
                throw new RuntimeException("Instruction refusée : elle vise la table « {$m[2]} », hors préfixe $prefix.");
            }
            if (preg_match('/^(DROP|TRUNCATE)\s+(DATABASE|SCHEMA)/i', $sql)) {
                throw new RuntimeException('Instruction refusée : suppression de base.');
            }
            $pdo->exec($sql);
            $done++;
        }
        $reponse = ['instructions' => $done, 'tables' => tablesPrefixees($pdo, $prefix), 'fini' => true];
        $messages[] = ['ok', "Import terminé : {$reponse['tables']} tables {$prefix}…"];
    }

    if ($action === 'supprimer-ancien') {
        $nom = (string) ($_POST['dossier'] ?? '');
        if (! preg_match('/^_ancien-[A-Za-z0-9-]+$/', $nom) || ! is_dir("$dir/$nom")) {
            throw new RuntimeException('Dossier à supprimer invalide (seuls les dossiers « _ancien-… » sont acceptés).');
        }
        $fini = supprimerDossier("$dir/$nom", $debut);
        $reponse = ['fini' => $fini];
        $messages[] = ['ok', $fini ? "$nom supprimé." : "Suppression de $nom en cours : relancez."];
    }

    // Commandes Laravel autorisées (liste fermée) : migrations, et menus de démo d'un restaurant à la fois.
    if ($action === 'migrer' || $action === 'menus-demo') {
        if ($prefix === '') {
            throw new RuntimeException('DB_PREFIX vide dans .env : commande refusée.');
        }
        if ($action === 'menus-demo' && ! preg_match('/^[a-z0-9-]+$/', $slug = (string) ($_POST['slug'] ?? ''))) {
            throw new RuntimeException('Restaurant invalide.');
        }
        require "$dir/vendor/autoload.php";
        $app = require "$dir/bootstrap/app.php";
        $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $code = $action === 'migrer'
            ? $kernel->call('migrate', ['--force' => true])
            : $kernel->call('demo:menus', ['slugs' => [$slug]]);
        $sortie = trim($kernel->output());
        if ($code !== 0) {
            throw new RuntimeException("Échec ($code) : ".mb_substr($sortie, -600));
        }
        $reponse = ['fini' => true, 'sortie' => $sortie];
        $messages[] = ['ok', $sortie ?: 'Terminé.'];
    }

    if ($action === 'vider-cache') {
        foreach (array_merge(glob("$dir/bootstrap/cache/*.php") ?: [], glob("$dir/storage/framework/views/*.php") ?: []) as $f) {
            @unlink($f);
        }
        $reponse = ['fini' => true];
        $messages[] = ['ok', 'Caches vidés.'];
    }

    if ($action === 'supprimer') {
        @unlink("$dir/".ZIP);
        @unlink("$dir/".SQL);
        @unlink(__FILE__);
        if ($json) {
            header('Content-Type: application/json');
            exit(json_encode(['fini' => true]));
        }
        exit('<meta charset="utf-8"><p style="font:16px system-ui;padding:2rem">Installateur, zip et SQL supprimés. <a href="/connexion">Ouvrir QR Resto</a></p>');
    }
} catch (Throwable $e) {
    if ($json) {
        http_response_code(422);
        header('Content-Type: application/json');
        exit(json_encode(['erreur' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
    }
    $messages[] = ['err', $e->getMessage()];
}

// ---------- Vérifications ----------
$env = lireEnv($dir);
$prefix = $env['DB_PREFIX'] ?? '';
$checks = [
    'php' => [version_compare(PHP_VERSION, '8.3.0', '>='), 'PHP 8.3 ou plus', 'Version actuelle : '.PHP_VERSION.' (LWS Panel → Configuration PHP)'],
];
foreach (['pdo_mysql', 'mbstring', 'gd', 'dom', 'fileinfo', 'openssl', 'zip'] as $ext) {
    $checks["ext_$ext"] = [extension_loaded($ext), "Extension $ext", ''];
}
$checks['vendor'] = [is_file("$dir/vendor/autoload.php"), 'Dossier vendor/ complet', 'Extraire le zip.'];
$checks['bootstrap'] = [is_file("$dir/bootstrap/app.php"), 'Dossier bootstrap/ présent', 'Extraire le zip.'];
$checks['public'] = [is_file("$dir/public/index.php"), 'Dossier public/ présent', 'Extraire le zip.'];
$checks['ecriture'] = [is_writable("$dir/storage") && is_writable("$dir/bootstrap/cache"), 'storage/ et bootstrap/cache/ inscriptibles', 'Droits 755 (ou 775) sur ces dossiers.'];
$checks['htaccess'] = [str_contains(is_file("$dir/.htaccess") ? (string) file_get_contents("$dir/.htaccess") : '', 'public/$1'), '.htaccess racine vers public/', 'Installer le .htaccess.'];
$checks['env'] = [$env !== [] && ($env['APP_KEY'] ?? '') !== '', 'Fichier .env présent avec APP_KEY', 'Créez .env avec le contenu de env-lws.txt.'];
$checks['identifiants'] = [isset($env['DB_DATABASE']) && ! in_array('A_COMPLETER', [$env['DB_HOST'] ?? '', $env['DB_DATABASE'] ?? '', $env['DB_USERNAME'] ?? '', $env['DB_PASSWORD'] ?? ''], true), 'Identifiants de base renseignés', 'Remplacez les A_COMPLETER du .env.'];
$checks['prefixe'] = [$prefix === 'qrr_', 'Préfixe des tables qrr_', 'DB_PREFIX=qrr_ est indispensable pour ne pas toucher à Presslink.'];
$tables = 0;
$dbError = '';
try {
    $tables = $checks['identifiants'][0] ? tablesPrefixees(connexion($env), $prefix ?: 'qrr_') : 0;
    $dbOk = $checks['identifiants'][0];
} catch (Throwable $e) {
    $dbOk = false;
    $dbError = $e->getMessage();
}
$checks['base'] = [$dbOk, 'Connexion à la base', $dbError ? 'Erreur : '.$dbError : ''];
$checks['tables'] = [$tables >= 20, 'Tables qrr_ importées', "$tables trouvée(s) : importez ".SQL.'.'];
$allOk = ! in_array(false, array_column($checks, 0), true);

if ($json) {
    header('Content-Type: application/json');
    exit(json_encode($reponse + ['php' => PHP_VERSION, 'tables' => $tables, 'pret' => $allOk,
        'manquant' => array_values(array_map(fn ($c) => $c[1].($c[2] ? ' — '.$c[2] : ''), array_filter($checks, fn ($c) => ! $c[0])))], JSON_UNESCAPED_UNICODE));
}

$log = '';
foreach (array_reverse(glob("$dir/storage/logs/*.log") ?: []) as $f) {
    $log = implode('', array_slice(file($f) ?: [], -15));
    break;
}
$h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$c = $h($cle);
$suivant = $reponse['fini'] ?? true ? null : ($reponse['suivant'] ?? null);
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Installation QR Resto</title>
<style>
  body{font:15px/1.5 system-ui,sans-serif;max-width:760px;margin:2rem auto;padding:0 16px;color:#1f2937;background:#f8fafc}
  h1{font-size:1.4rem} .card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px 20px;margin:16px 0}
  li{list-style:none;padding:4px 0} .y{color:#15803d} .n{color:#b91c1c} small{color:#6b7280;display:block;margin-left:1.6rem}
  button{font:inherit;padding:8px 14px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;margin:4px 4px 4px 0}
  button.p{background:#ea580c;color:#fff;border-color:#ea580c} .msg{padding:8px 12px;border-radius:8px;margin:6px 0}
  .ok{background:#dcfce7} .err{background:#fee2e2} pre{background:#111827;color:#e5e7eb;padding:12px;border-radius:8px;overflow:auto;font-size:12px}
</style>
</head>
<body>
<h1>Installation de QR Resto</h1>
<p>Dossier : <code><?= $h($dir) ?></code></p>
<?php foreach ($messages as [$type, $text]): ?><div class="msg <?= $type ?>"><?= $h($text) ?></div><?php endforeach ?>

<div class="card">
  <form method="post" action="?cle=<?= $c ?>" id="actions">
    <input type="hidden" name="depuis" value="<?= (int) $suivant ?>">
    <button class="p" name="action" value="extraire"><?= $suivant ? 'Continuer l’extraction' : '1. Extraire le zip' ?></button>
    <button name="action" value="htaccess">2. Installer le .htaccess</button>
    <button name="action" value="importer">3. Importer les tables</button>
    <button name="action" value="vider-cache">Vider les caches</button>
  </form>
  <small style="margin:0">L’extraction remplace les fichiers du site mais garde votre .env et les logos/photos ajoutés. L’import refuse de s’exécuter si les tables existent déjà.</small>
</div>
<?php if ($suivant): ?><script>setTimeout(() => document.querySelector('#actions button.p').click(), 300)</script><?php endif ?>

<div class="card">
  <ul style="padding:0;margin:0">
  <?php foreach ($checks as [$pass, $label, $detail]): ?>
    <li><span class="<?= $pass ? 'y' : 'n' ?>"><?= $pass ? '✔' : '✘' ?></span> <?= $h($label) ?><?php if (! $pass && $detail): ?><small><?= $h($detail) ?></small><?php endif ?></li>
  <?php endforeach ?>
  </ul>
</div>

<?php if ($allOk): ?>
<div class="card">
  <p><strong>Tout est prêt.</strong> <a href="/connexion" target="_blank">Ouvrir QR Resto</a></p>
  <form method="post" action="?cle=<?= $c ?>"><button class="p" name="action" value="supprimer">Terminer : supprimer l’installateur, le zip et le SQL</button></form>
</div>
<?php endif ?>

<?php if ($log): ?><div class="card"><strong>Dernières lignes du journal Laravel</strong><pre><?= $h($log) ?></pre></div><?php endif ?>
</body>
</html>
