<?php
/*
 * Termine & Anrufe – Schnittstelle. Aufruf: termine/api.php?p=<route>
 * Anmeldung: dieselbe wie bei der Bau-App (Cookie), jeder Benutzer sieht nur seine eigenen Termine.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/lib/util.php';
require dirname(__DIR__) . '/lib/termine.php';

const ID_RE = '/^[A-Za-z0-9_-]{6,64}$/';

set_exception_handler(function (Throwable $e) {
    $status = $e instanceof HttpError ? $e->status : 500;
    if ($status >= 500) error_log('[termine] ' . $e);
    json_out(['error' => $status >= 500 && !($e instanceof HttpError) ? 'Serverfehler' : $e->getMessage()], $status);
});

$config = load_config();
$user = current_user($config);
if (!$user) throw new HttpError(401, 'Anmeldung erforderlich');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = trim((string)($_GET['p'] ?? ''), '/');
$parts = $route === '' ? [] : explode('/', $route);

// Data lives next to the customer folders (daten/termine), blocked for web visitors.
$book = new Appointments(dirname(rtrim($config['data_dir'], '/')) . '/termine', $user);

if ($route === 'state' && $method === 'GET') {
    json_out(['user' => $user, 'appointments' => $book->all()]);
}

if (($parts[0] ?? '') === 'appointments') {
    $id = $parts[1] ?? '';
    if ($id === '' && $method === 'POST') {
        json_out($book->save(json_body()));
    }
    if (!preg_match(ID_RE, $id)) throw new HttpError(400, 'Ungültige ID');
    if (($parts[2] ?? '') === 'delete' && $method === 'POST') {
        $book->delete($id);
        json_out(['ok' => true]);
    }
    if (($parts[2] ?? '') === 'ics' && $method === 'GET') {
        $a = $book->get($id);
        if (!$a) throw new HttpError(404, 'Termin nicht gefunden');
        $name = 'Termin_' . safe_segment($a['name'], 'Kunde') . '_' . $a['date'] . '.ics';
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Cache-Control: no-store');
        header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($name));
        echo appointment_ics($a);
        exit;
    }
}

throw new HttpError(404, 'Unbekannte Route');
