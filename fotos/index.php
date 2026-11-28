<?php
/*
 * Foto-Upload für Endkunden (ohne Login). Aufruf: /fotos/?t=<Token>[&p=<route>]
 * Der Berater erstellt den Link in der Bau-App (Kundendaten → „Fotos vom Kunden anfordern“).
 * Fotos und Videos landen direkt im Baubarkeits-Check des Kunden (gleiche Schritte, gleicher Kundenordner).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/lib/util.php';
require dirname(__DIR__) . '/lib/db.php';

const ID_RE = '/^[A-Za-z0-9_-]{6,64}$/';
const STEP_IDS = ['heizkoerper', 'zaehler', 'heizraum', 'weg', 'hausseiten', 'unterlagen'];
const CHUNK_MAX = 16 * 1024 * 1024;
const SIDES = ['nord', 'ost', 'sued', 'west'];
const DOCS = ['bauplan', 'gas_oel', 'strom'];

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = (string)($_GET['t'] ?? '');
$route = trim((string)($_GET['p'] ?? ''), '/');
$parts = $route === '' ? [] : explode('/', $route);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function fail_page(int $status, string $msg): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $m = htmlspecialchars($msg, ENT_QUOTES);
    echo "<!doctype html><html lang=\"de\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><title>Fotos hochladen</title>
    <style>body{margin:0;font:16px/1.5 Inter,system-ui,sans-serif;background:#F4F6F5;color:#14201D}header{background:#0A2A5C;border-bottom:3px solid #FFD200;color:#fff;padding:18px 16px}
    main{max-width:560px;margin:32px auto;padding:0 16px}.card{background:#fff;border:1px solid #D5DDDA;border-radius:12px;padding:18px}</style></head>
    <body><header><b style=\"color:#FFD200;font-size:12px;letter-spacing:.06em\">FOTOS FÜR IHRE WÄRMEPUMPE</b></header><main><div class=\"card\"><h1 style=\"font-size:20px;margin:0 0 6px\">Link nicht verfügbar</h1><p style=\"margin:0\">$m Bitte melden Sie sich bei Ihrem Berater, dann bekommen Sie einen neuen Link.</p></div></main></body></html>";
    exit;
}

try {
    $config = load_config();
    $store = new Store($config['data_dir']);
    $db = new Db($store);
    $ctx = $db->customerLinkForToken($token, $route === '');
} catch (HttpError $e) {
    if ($route === '') fail_page($e->status, $e->getMessage());
    json_out(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('[fotos] ' . $e);
    if ($route === '') fail_page(500, 'Der Server ist gerade nicht erreichbar.');
    json_out(['error' => 'Serverfehler'], 500);
}
$link = $ctx['link'];
$checkId = $ctx['check']['id'];

/** Ids of media that are really on the server (uploaded, not removed). */
function uploaded_ids(Db $db, string $checkId): array
{
    return array_keys($db->activeMedia($checkId));
}

/** What the customer sees per step (only files that are on the server). */
function customer_state(Db $db, string $checkId): array
{
    $doc = $db->getCheck($checkId)['doc'];
    $ok = array_flip(uploaded_ids($db, $checkId));
    $f = fn($ids) => array_values(array_filter(is_array($ids) ? $ids : [], fn($x) => is_string($x) && isset($ok[$x])));
    $one = fn($x) => is_string($x) && isset($ok[$x]) ? $x : null;
    $st = $doc['steps'] ?? [];
    return [
        'heizkoerper' => array_map(fn($it) => ['id' => $it['id'], 'room' => $it['room'] ?? '', 'gesamt' => $one($it['photos']['gesamt'] ?? null), 'hahnblock' => $one($it['photos']['hahnblock'] ?? null)],
            array_values(array_filter($st['heizkoerper']['items'] ?? [], fn($it) => is_array($it) && isset($it['id'])))),
        'zaehler' => $f($st['zaehler']['photos'] ?? []),
        'heizraum' => array_merge($f($st['heizraum']['videos'] ?? []), $f($st['heizraum']['photos'] ?? [])),
        'weg' => $f($st['weg']['videos'] ?? []),
        'engstellen' => array_map(fn($it) => ['id' => $it['id'], 'label' => $it['label'] ?? '', 'widthCm' => $it['widthCm'] ?? '', 'photos' => $f($it['photos'] ?? [])],
            array_values(array_filter($st['weg']['items'] ?? [], fn($it) => is_array($it) && isset($it['id'])))),
        'seiten' => array_combine(SIDES, array_map(fn($k) => $f($st['hausseiten']['sides'][$k]['photos'] ?? []), SIDES)),
        'unterlagen' => array_combine(DOCS, array_map(fn($k) => $f($st['unterlagen'][$k] ?? []), DOCS)),
    ];
}

$op = fn(array $o) => $o + ['opId' => bin2hex(random_bytes(12)), 'checkId' => $checkId];

try {
    if ($route === 'data') json_out(page_data($db, $ctx, $link, $checkId));

    if (($parts[0] ?? '') === 'thumb' && isset($parts[1]) && preg_match(ID_RE, $parts[1])) {
        $m = $db->media($parts[1]);
        if (!$m || $m['check_id'] !== $checkId || !$m['path'] || $m['deleted_at']) throw new HttpError(404, 'Nicht gefunden');
        $t = $store->thumbnail($checkId, $m['id'], $store->path($ctx['check']['folder'], $m['poster'] ?: $m['path']));
        if (!$t) throw new HttpError(404, 'Keine Vorschau');
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($t));
        header('Cache-Control: private, max-age=2592000, immutable'); // a media id never changes its picture
        readfile($t);
        exit;
    }

    if ($route === 'chunk' && $method === 'POST') {
        $fid = (string)($_GET['fid'] ?? '');
        if (!preg_match(ID_RE, $fid)) throw new HttpError(400, 'Ungültige ID');
        $part = ($_GET['part'] ?? 'file') === 'poster' ? 'poster' : 'file';
        json_out(['ok' => true, 'size' => $store->appendChunk($checkId, $fid, $part, (int)($_GET['offset'] ?? 0), (int)$config['max_upload_mb'])]);
    }

    // finish an upload and put it into the right step of the check
    if ($route === 'complete' && $method === 'POST') {
        $b = json_body();
        $fid = (string)($b['fid'] ?? '');
        $slot = is_array($b['slot'] ?? null) ? $b['slot'] : [];
        if (!preg_match(ID_RE, $fid)) throw new HttpError(400, 'Ungültige ID');
        $type = (string)($slot['type'] ?? '');
        $video = str_starts_with((string)($b['mime'] ?? ''), 'video/');
        $doc = $db->getCheck($checkId)['doc'];
        $ops = [];
        switch ($type) {
            case 'hk':
                $itemId = (string)($slot['itemId'] ?? '');
                $which = ($slot['which'] ?? '') === 'hahnblock' ? 'hahnblock' : 'gesamt';
                if (!preg_match(ID_RE, $itemId)) throw new HttpError(400, 'Ungültiger Heizkörper');
                $items = $doc['steps']['heizkoerper']['items'] ?? [];
                $idx = array_search($itemId, array_column($items, 'id'), true);
                $room = trim(mb_substr((string)($slot['room'] ?? ''), 0, 60));
                if ($idx === false) {
                    $ops[] = $op(['type' => 'addItem', 'path' => ['steps', 'heizkoerper', 'items'], 'item' => ['id' => $itemId, 'room' => $room, 'width' => '', 'height' => '', 'depth' => '', 'type' => '', 'note' => '', 'photos' => ['gesamt' => null, 'hahnblock' => null]]]);
                    $idx = count($items);
                }
                $ops[] = $op(['type' => 'setMedia', 'path' => ['steps', 'heizkoerper', 'items', ['id' => $itemId], 'photos', $which], 'mediaId' => $fid]);
                $step = 'heizkoerper';
                $label = 'Kunde_HK' . ($idx + 1) . ($room !== '' ? "_$room" : '') . '_' . ($which === 'gesamt' ? 'Gesamt' : 'Hahnblock');
                break;
            case 'zaehler':
                $ops[] = $op(['type' => 'addMedia', 'path' => ['steps', 'zaehler', 'photos'], 'mediaId' => $fid]);
                $step = 'zaehler'; $label = 'Kunde_Zaehlerschrank';
                break;
            case 'heizraum':
                $ops[] = $op(['type' => 'addMedia', 'path' => ['steps', 'heizraum', $video ? 'videos' : 'photos'], 'mediaId' => $fid]);
                $step = 'heizraum'; $label = $video ? 'Kunde_Heizraum_360' : 'Kunde_Heizraum_Foto';
                break;
            case 'weg':
                $ops[] = $op(['type' => 'addMedia', 'path' => ['steps', 'weg', 'videos'], 'mediaId' => $fid]);
                $step = 'weg'; $label = 'Kunde_Weg_Heizraum_Haustuer';
                break;
            case 'engstelle':
                $itemId = (string)($slot['itemId'] ?? '');
                if (!preg_match(ID_RE, $itemId)) throw new HttpError(400, 'Ungültige Engstelle');
                $items = $doc['steps']['weg']['items'] ?? [];
                $name = trim(mb_substr((string)($slot['label'] ?? ''), 0, 60));
                $width = trim(mb_substr((string)($slot['widthCm'] ?? ''), 0, 10));
                if (!in_array($itemId, array_column($items, 'id'), true)) {
                    $ops[] = $op(['type' => 'addItem', 'path' => ['steps', 'weg', 'items'], 'item' => ['id' => $itemId, 'label' => $name, 'widthCm' => $width, 'photos' => []]]);
                }
                $ops[] = $op(['type' => 'addMedia', 'path' => ['steps', 'weg', 'items', ['id' => $itemId], 'photos'], 'mediaId' => $fid]);
                $step = 'weg'; $label = 'Kunde_Engstelle' . ($name !== '' ? "_$name" : '');
                break;
            case 'seite':
                $side = (string)($slot['side'] ?? '');
                if (!in_array($side, SIDES, true)) throw new HttpError(400, 'Ungültige Hausseite');
                $ops[] = $op(['type' => 'addMedia', 'path' => ['steps', 'hausseiten', 'sides', $side, 'photos'], 'mediaId' => $fid]);
                $step = 'hausseiten'; $label = 'Kunde_Hausseite_' . ['nord' => 'Nord', 'ost' => 'Ost', 'sued' => 'Sued', 'west' => 'West'][$side];
                break;
            case 'doc':
                $kind = (string)($slot['kind'] ?? '');
                if (!in_array($kind, DOCS, true)) throw new HttpError(400, 'Ungültige Unterlage');
                $ops[] = $op(['type' => 'addMedia', 'path' => ['steps', 'unterlagen', $kind], 'mediaId' => $fid]);
                $step = 'unterlagen'; $label = 'Kunde_' . ['bauplan' => 'Bauplan', 'gas_oel' => 'Gas_Oel_Rechnung', 'strom' => 'Stromrechnung'][$kind];
                break;
            default:
                throw new HttpError(400, 'Unbekannter Schritt');
        }
        $res = $store->completeUpload($db, $checkId, $fid, $step, [
            'label' => $label, 'name' => (string)($b['name'] ?? ''), 'mime' => (string)($b['mime'] ?? ''),
            'size' => (int)($b['size'] ?? -1), 'meta' => is_array($b['meta'] ?? null) ? $b['meta'] : [],
        ]);
        $db->sync('kunde', 'kundenlink', $ops, PHP_INT_MAX);
        $db->noteCustomerUpload($link['id'], $fid);
        json_out(['ok' => true, 'state' => customer_state($db, $checkId), 'mine' => $db->customerUploads($link['id'])] + $res);
    }

    // rename a radiator / narrow spot the customer created
    if ($route === 'item' && $method === 'POST') {
        $b = json_body();
        $itemId = (string)($b['itemId'] ?? '');
        if (!preg_match(ID_RE, $itemId)) throw new HttpError(400, 'Ungültige ID');
        $ops = [];
        if (($b['kind'] ?? '') === 'hk') {
            $ops[] = $op(['type' => 'set', 'path' => ['steps', 'heizkoerper', 'items', ['id' => $itemId], 'room'], 'value' => trim(mb_substr((string)($b['room'] ?? ''), 0, 60))]);
        } else {
            $ops[] = $op(['type' => 'set', 'path' => ['steps', 'weg', 'items', ['id' => $itemId], 'label'], 'value' => trim(mb_substr((string)($b['label'] ?? ''), 0, 60))]);
            $ops[] = $op(['type' => 'set', 'path' => ['steps', 'weg', 'items', ['id' => $itemId], 'widthCm'], 'value' => trim(mb_substr((string)($b['widthCm'] ?? ''), 0, 10))]);
        }
        $db->sync('kunde', 'kundenlink', $ops, PHP_INT_MAX);
        json_out(['ok' => true]);
    }

    // the customer may remove only what they uploaded themselves
    if ($route === 'remove' && $method === 'POST') {
        $b = json_body();
        $mid = (string)($b['mid'] ?? '');
        if (!in_array($mid, $db->customerUploads($link['id']), true)) throw new HttpError(403, 'Nur eigene Fotos können entfernt werden');
        $doc = $db->getCheck($checkId)['doc'];
        $path = find_media($doc, $mid);
        if ($path) $db->sync('kunde', 'kundenlink', [$op(['type' => 'removeMedia', 'path' => $path, 'mediaId' => $mid])], PHP_INT_MAX);
        json_out(['ok' => true, 'state' => customer_state($db, $checkId)]);
    }

    if ($route === 'done' && $method === 'POST') {
        $db->completeCustomerLink($link['id']);
        json_out(['ok' => true]);
    }

    if ($route !== '') throw new HttpError(404, 'Unbekannt');
} catch (HttpError $e) {
    json_out(['error' => $e->getMessage()], $e->status);
}

function page_data(Db $db, array $ctx, array $link, string $checkId): array
{
    $c = $ctx['check']['doc']['customer'] ?? [];
    return [
        'customer' => ['name' => $c['name'] ?? '', 'address' => $c['address'] ?? ''],
        'expiresAt' => $link['expiresAt'], 'completedAt' => $link['completedAt'],
        'state' => customer_state($db, $checkId), 'mine' => $db->customerUploads($link['id']),
    ];
}

/** Op path of the slot holding $mid (list items addressed by id). */
function find_media(array $doc, string $mid): ?array
{
    $st = $doc['steps'] ?? [];
    foreach ($st['heizkoerper']['items'] ?? [] as $it) {
        foreach (['gesamt', 'hahnblock'] as $w) if (($it['photos'][$w] ?? null) === $mid) return ['steps', 'heizkoerper', 'items', ['id' => $it['id']], 'photos', $w];
    }
    foreach ([['zaehler', 'photos'], ['heizraum', 'videos'], ['heizraum', 'photos'], ['weg', 'videos']] as [$s, $k]) {
        if (in_array($mid, $st[$s][$k] ?? [], true)) return ['steps', $s, $k];
    }
    foreach ($st['weg']['items'] ?? [] as $it) if (in_array($mid, $it['photos'] ?? [], true)) return ['steps', 'weg', 'items', ['id' => $it['id']], 'photos'];
    foreach (SIDES as $k) if (in_array($mid, $st['hausseiten']['sides'][$k]['photos'] ?? [], true)) return ['steps', 'hausseiten', 'sides', $k, 'photos'];
    foreach (DOCS as $k) if (in_array($mid, $st['unterlagen'][$k] ?? [], true)) return ['steps', 'unterlagen', $k];
    return null;
}

// ---------------------------------------------------------------- page
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
// the page carries its data, so the customer sees everything without a second request
$json = json_encode(page_data($db, $ctx, $link, $checkId), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
echo str_replace('<script>', "<script>window.__DATA__ = $json;</script>\n<script>", file_get_contents(__DIR__ . '/app.html'));
