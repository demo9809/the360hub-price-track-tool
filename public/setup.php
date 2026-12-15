<?php

/*
 * One-time setup page for hosting without a terminal (for example Hostinger shared hosting).
 * It checks the server, writes the .env file, creates the database tables and the first administrator,
 * then locks itself. Delete this file afterwards. Not used by the Docker package.
 */

declare(strict_types=1);

const SETUP_ROOT = __DIR__.'/..';

/** @return array<int,array{0:string,1:bool,2:string}> label, ok, hint */
function setup_checks(): array
{
    $c = [];
    $c[] = ['PHP 8.3 or newer (this server runs '.PHP_VERSION.')', version_compare(PHP_VERSION, '8.3.0', '>='), 'In hPanel open Advanced, PHP Configuration and choose PHP 8.3 or newer.'];
    foreach (['mbstring', 'openssl', 'pdo_mysql', 'zip', 'xml', 'dom', 'xmlreader', 'xmlwriter', 'curl', 'fileinfo', 'tokenizer', 'ctype'] as $e) {
        $c[] = ["PHP extension {$e}", extension_loaded($e), 'In hPanel, PHP Configuration, Extensions: tick '.$e.'.'];
    }
    $c[] = ['PHP libraries are present (vendor folder)', is_file(SETUP_ROOT.'/vendor/autoload.php'), 'Upload the complete release, including the vendor folder.'];
    foreach (['storage', 'storage/logs', 'storage/framework', 'bootstrap/cache'] as $d) {
        $c[] = ["Folder {$d} is writable", is_dir(SETUP_ROOT.'/'.$d) && is_writable(SETUP_ROOT.'/'.$d), 'Set the folder permission to 755 (or 775) in the File Manager.'];
    }
    $c[] = ['The root .htaccess file is in place (keeps private files private)', is_file(SETUP_ROOT.'/.htaccess'), 'Upload the .htaccess file that is in the release root. Turn on "show hidden files" in the File Manager.'];

    return $c;
}

function setup_env_value(string $v): string
{
    return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $v).'"';
}

/**
 * Writes .env, builds the tables and creates the administrator.
 *
 * @param  array<string,string>  $in
 * @return string a message for the screen
 */
function setup_run(array $in, string $driver = 'mysql'): string
{
    $pending = SETUP_ROOT.'/storage/app/setup-pending';
    @mkdir(SETUP_ROOT.'/storage/app', 0755, true);
    file_put_contents($pending, date('c'));

    $template = is_file(SETUP_ROOT.'/.env.production.example') ? file_get_contents(SETUP_ROOT.'/.env.production.example') : '';
    $values = [
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'APP_URL' => rtrim($in['url'], '/'),
        'LOG_CHANNEL' => 'single',
        'DB_CONNECTION' => $driver,
        'DB_HOST' => $in['db_host'],
        'DB_DATABASE' => $in['db_name'],
        'DB_USERNAME' => $in['db_user'],
        'DB_PASSWORD' => $in['db_pass'],
        'SESSION_SECURE_COOKIE' => str_starts_with($in['url'], 'https://') ? 'true' : 'false',
        'QUEUE_VIA_SCHEDULER' => 'true',
    ];
    $lines = [];
    $seen = [];
    foreach (preg_split('/\R/', $template) as $line) {
        if (preg_match('/^([A-Z_]+)=/', $line, $m) && array_key_exists($m[1], $values)) {
            $lines[] = $m[1].'='.setup_env_value($values[$m[1]]);
            $seen[$m[1]] = true;
        } else {
            $lines[] = $line;
        }
    }
    foreach ($values as $k => $v) {
        if (! isset($seen[$k])) {
            $lines[] = $k.'='.setup_env_value($v);
        }
    }
    $envPath = SETUP_ROOT.'/.env';
    file_put_contents($envPath, implode("\n", $lines)."\n");
    @chmod($envPath, 0600);

    require SETUP_ROOT.'/vendor/autoload.php';
    $app = require SETUP_ROOT.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    foreach ([
        ['migrate', ['--force' => true]],
        ['db:seed', ['--force' => true]],
        ['app:create-admin', ['email' => $in['email'], '--name' => $in['name'], '--password' => $in['password']]],
    ] as [$cmd, $args]) {
        $code = $kernel->call($cmd, $args);
        if ($code !== 0) {
            throw new RuntimeException("Step \"{$cmd}\" failed: ".trim($kernel->output()));
        }
    }

    file_put_contents(SETUP_ROOT.'/storage/app/installed.lock', date('c'));
    @unlink($pending);

    return 'done';
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// Run as a web page only. (Tests include this file and call the functions above.)
if (PHP_SAPI === 'cli' || defined('SETUP_AS_LIBRARY')) {
    return;
}

session_start();
header('X-Robots-Tag: noindex');

$installed = is_file(SETUP_ROOT.'/storage/app/installed.lock');
$envKey = is_file(SETUP_ROOT.'/.env') && preg_match('/^APP_KEY=\S+/m', (string) file_get_contents(SETUP_ROOT.'/.env'));
$pending = is_file(SETUP_ROOT.'/storage/app/setup-pending');
if ($installed || ($envKey && ! $pending)) {
    http_response_code(404);
    echo '<!doctype html><title>Not found</title><p>Setup is finished or not available. Delete public/setup.php.</p>';
    exit;
}

$error = null;
$checks = setup_checks();
$ready = ! in_array(false, array_column($checks, 1), true);
$https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$defaultUrl = ($https ? 'https://' : 'http://').($_SERVER['HTTP_HOST'] ?? 'localhost');
$in = ['url' => $defaultUrl, 'db_host' => 'localhost', 'db_name' => '', 'db_user' => '', 'db_pass' => '', 'email' => '', 'name' => 'Administrator', 'password' => ''];
$_SESSION['t'] ??= bin2hex(random_bytes(16));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    foreach ($in as $k => $_) {
        $in[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $in['db_pass'] = (string) ($_POST['db_pass'] ?? '');
    $in['password'] = (string) ($_POST['password'] ?? '');
    try {
        if (! hash_equals($_SESSION['t'], (string) ($_POST['t'] ?? ''))) {
            throw new RuntimeException('The page expired. Reload it and try again.');
        }
        if (! preg_match('#^https?://[^\s/]+$#', $in['url'])) {
            throw new RuntimeException('The website address must look like https://example.com with nothing after it.');
        }
        if (! filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address for your login.');
        }
        if (strlen($in['password']) < 10) {
            throw new RuntimeException('Choose a password of at least 10 characters.');
        }
        if ($in['password'] !== (string) ($_POST['password2'] ?? '')) {
            throw new RuntimeException('The two passwords do not match.');
        }
        if ($in['db_name'] === '' || $in['db_user'] === '') {
            throw new RuntimeException('Enter the database name and database user from hPanel.');
        }
        try {
            new PDO("mysql:host={$in['db_host']};dbname={$in['db_name']};charset=utf8mb4", $in['db_user'], $in['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
        } catch (PDOException $e) {
            throw new RuntimeException('Could not connect to the database. Check the name, user and password you created in hPanel under Databases. ('.$e->getMessage().')');
        }
        setup_run($in);
        $done = true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$cron = 'cd '.realpath(SETUP_ROOT).' && /usr/bin/php artisan schedule:run >> /dev/null 2>&1';
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Set up Price Intelligence</title>
<style>body{font:15px/1.5 system-ui,Arial,sans-serif;background:#f6f7f9;color:#16181d;margin:0}main{max-width:680px;margin:30px auto;padding:0 16px}
.card{background:#fff;border:1px solid #e4e7ec;border-radius:10px;padding:20px;margin-bottom:16px}h1{margin:0 0 6px}label{display:block;margin:12px 0 4px;font-weight:600}
input{width:100%;box-sizing:border-box;padding:9px;border:1px solid #cdd3dc;border-radius:6px;font:inherit}button{margin-top:18px;background:#2f5d9a;color:#fff;border:0;border-radius:6px;padding:11px 20px;font:inherit;cursor:pointer}
.ok{color:#177a46}.bad{color:#b42318}.err{background:#fdecea;border:1px solid #f5c2c0;padding:10px;border-radius:6px;color:#8a1f17}small{color:#6a7280}code{background:#eef1f5;padding:2px 5px;border-radius:4px;word-break:break-all}</style></head>
<body><main>
<h1>Set up The360Hub Price Intelligence</h1>
<?php if (! empty($done)) { ?>
<div class="card">
<h2 class="ok">Installed</h2>
<p>Your administrator login is <b><?= h($in['email']) ?></b>. <a href="/login">Open the login page</a>.</p>
<p><b>Two things left, both in hPanel:</b></p>
<ol>
<li><b>Delete the file <code>public/setup.php</code></b> in the File Manager (it has locked itself, but remove it anyway).</li>
<li><b>Add a cron job</b> (hPanel, Advanced, Cron Jobs), custom, every minute (all stars <code>* * * * *</code>), with this command:<br><code><?= h($cron) ?></code><br>
<small>This is what makes competitor prices get checked. If your PHP path differs, hPanel shows the right one next to the command box.</small></li>
</ol>
</div>
<?php } else { ?>
<div class="card"><b>Server check</b><ul style="list-style:none;padding:0;margin:8px 0 0">
<?php foreach ($checks as [$label, $ok, $hint]) { ?>
<li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? 'OK' : 'FIX' ?>: <?= h($label) ?><?= $ok ? '' : ' <small>'.h($hint).'</small>' ?></li>
<?php } ?></ul></div>
<?php if ($error) { ?><div class="err"><?= h($error) ?></div><br><?php } ?>
<?php if ($ready) { ?>
<form method="post" class="card" autocomplete="off">
<input type="hidden" name="t" value="<?= h($_SESSION['t']) ?>">
<b>1. Database</b> <small>Create it first in hPanel under Databases, MySQL Databases.</small>
<label>Database name</label><input name="db_name" value="<?= h($in['db_name']) ?>" required>
<label>Database user</label><input name="db_user" value="<?= h($in['db_user']) ?>" required>
<label>Database password</label><input name="db_pass" type="password" autocomplete="new-password">
<label>Database host <small>(almost always "localhost")</small></label><input name="db_host" value="<?= h($in['db_host']) ?>" required>
<br><br><b>2. Website address</b>
<label>Address of this site</label><input name="url" value="<?= h($in['url']) ?>" required>
<br><br><b>3. Your administrator login</b>
<label>Name</label><input name="name" value="<?= h($in['name']) ?>" required>
<label>Email</label><input name="email" type="email" value="<?= h($in['email']) ?>" required>
<label>Password <small>(at least 10 characters)</small></label><input name="password" type="password" autocomplete="new-password" required>
<label>Repeat password</label><input name="password2" type="password" autocomplete="new-password" required>
<button>Install</button> <small>This takes about 10 seconds.</small>
</form>
<?php } ?>
<?php } ?>
</main></body></html>
