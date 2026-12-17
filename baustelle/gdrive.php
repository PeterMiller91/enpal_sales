<?php
/*
 * Google Drive – Verbindung und Abgleich. Aufruf: baustelle/gdrive.php?p=<route>
 *   status, setup (POST), connect (Weiterleitung zu Google), step (POST, ~20 s), disconnect (POST)
 *   Rückkehr von Google: gdrive.php?code=…&state=…  (diese Adresse ist die "Weiterleitungs-URI")
 *   Automatisch (Plesk → Geplante Aufgaben → URL abrufen): gdrive.php?cron=<Schlüssel>
 */
declare(strict_types=1);

require dirname(__DIR__) . '/lib/util.php';
require dirname(__DIR__) . '/lib/gdrive.php';

set_exception_handler(function (Throwable $e) {
    $status = $e instanceof HttpError ? $e->status : 500;
    if ($status >= 500) error_log('[gdrive] ' . $e);
    json_out(['error' => $status >= 500 && !($e instanceof HttpError) ? 'Serverfehler' : $e->getMessage()], $status);
});

$config = load_config();
$dataRoot = dirname(rtrim($config['data_dir'], '/'));
$gd = new GDrive($dataRoot, ['baustellen' => "$dataRoot/baustellen", 'kunden' => $config['data_dir']], (array)($config['gdrive_endpoints'] ?? []));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = (string)($_GET['p'] ?? '');

function redirect_uri(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/baustelle/gdrive.php')), '/');
    $host = strtolower(preg_replace('/:443$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    // Google compares letter by letter: always https on the real domain (only local tests use http)
    $local = (bool)preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host);
    return ($local && !is_https() ? 'http' : 'https') . "://$host$dir/gdrive.php";
}

// ---------------------------------------------------------------- scheduled task (no login, secret key)
if (isset($_GET['cron'])) {
    header('Content-Type: text/plain; charset=utf-8');
    if (!hash_equals($gd->cronKey(), (string)$_GET['cron'])) { http_response_code(403); exit("Falscher Schlüssel\n"); }
    if (!$gd->get('refresh_token')) exit("Google Drive ist nicht verbunden\n");
    @set_time_limit(300);
    try {
        $r = $gd->step(240);
        echo "Übertragen: {$r['uploaded']}, in den Papierkorb: {$r['trashed']}, noch offen: {$r['pending']} von {$r['total']}\n";
        foreach ($r['errors'] as $e) echo "Fehler: $e\n";
    } catch (HttpError $e) {
        echo $e->getMessage() . "\n";
    }
    exit;
}

$user = current_user($config);

// ---------------------------------------------------------------- back from Google
if (isset($_GET['code']) || isset($_GET['error'])) {
    $back = function (string $msg) { header('Location: ./#/drive?msg=' . rawurlencode($msg)); exit; };
    if (!$user) $back('Bitte zuerst in der App anmelden und dann erneut verbinden.');
    if (isset($_GET['error'])) $back($_GET['error'] === 'access_denied' ? 'Verbindung abgebrochen.' : 'Google meldet: ' . $_GET['error']);
    [$ts, $mac] = array_pad(explode('.', (string)($_GET['state'] ?? ''), 2), 2, '');
    if (!hash_equals(hash_hmac('sha256', "gdrive|$user|$ts", $config['secret']), $mac) || time() - (int)$ts > 1800) $back('Sicherheitsprüfung fehlgeschlagen – bitte erneut verbinden.');
    try {
        $gd->finishAuth((string)$_GET['code'], redirect_uri());
        $back('ok');
    } catch (HttpError $e) {
        $back($e->getMessage());
    }
}

if (!$user) throw new HttpError(401, 'Anmeldung erforderlich');

if ($route === 'status' && $method === 'GET') {
    json_out($gd->status() + ['redirectUri' => redirect_uri(), 'cronUrl' => redirect_uri() . '?cron=' . $gd->cronKey()]);
}
if ($route === 'setup' && $method === 'POST') {
    $gd->setup(json_body());
    json_out($gd->status() + ['redirectUri' => redirect_uri(), 'cronUrl' => redirect_uri() . '?cron=' . $gd->cronKey()]);
}
if ($route === 'connect' && $method === 'GET') {
    $ts = (string)time();
    header('Location: ' . $gd->authUrl(redirect_uri(), $ts . '.' . hash_hmac('sha256', "gdrive|$user|$ts", $config['secret'])));
    exit;
}
if ($route === 'step' && $method === 'POST') {
    if (!$gd->get('refresh_token')) json_out(['connected' => false]);
    $b = json_body();
    if (!empty($b['auto']) && $gd->get('auto') === '0') json_out(['skipped' => true]);
    @set_time_limit(120);
    json_out($gd->step(max(3, min(60, (float)($b['seconds'] ?? 20)))));
}
if ($route === 'disconnect' && $method === 'POST') {
    $gd->disconnect();
    json_out($gd->status());
}

throw new HttpError(404, 'Unbekannte Route');
