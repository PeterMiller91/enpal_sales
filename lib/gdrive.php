<?php
/*
 * Google-Drive-Spiegel: kopiert die Ordner vom Server mit gleicher Struktur nach Google Drive.
 *   Drive: <Bau-App>/Baustellen/<Baustelle>/<Datum>/<NN_Kategorie>/…   (daten/baustellen)
 *          <Bau-App>/Kunden/<Kundenordner>/…                            (daten/kunden, optional)
 * Nur neue oder geänderte Dateien werden übertragen; was auf dem Server entfernt wurde, kommt in Drive in den Papierkorb.
 * Zugriff nur auf selbst angelegte Dateien (Scope drive.file). Zugangsdaten liegen in daten/.gdrive (per .htaccess gesperrt).
 */
declare(strict_types=1);

final class GDrive
{
    private const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    private const FOLDER = 'application/vnd.google-apps.folder';
    public const SOURCES = ['baustellen' => 'Baustellen', 'kunden' => 'Kunden'];

    private PDO $pdo;
    private string $dir;
    private array $ep;
    private array $roots;
    private ?string $token = null;

    /** @param array $roots source key => local directory */
    public function __construct(string $dataRoot, array $roots, array $endpoints = [])
    {
        if (!function_exists('curl_init')) throw new HttpError(500, 'PHP-Erweiterung „curl“ fehlt – bitte in Plesk unter PHP-Einstellungen aktivieren.');
        $this->dir = rtrim($dataRoot, '/') . '/.gdrive';
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true)) throw new HttpError(500, 'Ordner für Google Drive kann nicht angelegt werden');
        if (!is_file("{$this->dir}/.htaccess")) @file_put_contents("{$this->dir}/.htaccess", "Require all denied\n");
        $this->roots = $roots;
        $this->ep = $endpoints + [
            'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'api' => 'https://www.googleapis.com/drive/v3',
            'upload' => 'https://www.googleapis.com/upload/drive/v3',
        ];
        $this->pdo = new PDO("sqlite:{$this->dir}/gdrive.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA busy_timeout = 10000; PRAGMA journal_mode = WAL;');
        $this->pdo->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT);
            CREATE TABLE IF NOT EXISTS folders (rel TEXT PRIMARY KEY, drive_id TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS files (rel TEXT PRIMARY KEY, drive_id TEXT NOT NULL, size INTEGER, mtime INTEGER, synced_at TEXT);
        SQL);
        @chmod("{$this->dir}/gdrive.sqlite", 0660);
    }

    // ---------------------------------------------------------------- settings

    public function get(string $k): ?string
    {
        $st = $this->pdo->prepare('SELECT v FROM meta WHERE k = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public function set(string $k, ?string $v): void
    {
        if ($v === null) $this->pdo->prepare('DELETE FROM meta WHERE k = ?')->execute([$k]);
        else $this->pdo->prepare('INSERT INTO meta (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')->execute([$k, $v]);
    }

    public function sources(): array
    {
        $s = json_decode((string)$this->get('sources'), true);
        return is_array($s) ? array_values(array_intersect($s, array_keys(self::SOURCES))) : ['baustellen', 'kunden'];
    }

    public function setup(array $b): void
    {
        if (isset($b['clientId'])) {
            $id = trim((string)$b['clientId']);
            if ($id !== '' && !preg_match('/^[\w.-]+\.apps\.googleusercontent\.com$/', $id)) throw new HttpError(400, 'Die Client-ID endet auf „.apps.googleusercontent.com“ – bitte vollständig kopieren.');
            if ($id !== '') $this->set('client_id', $id);
        }
        if (isset($b['clientSecret']) && trim((string)$b['clientSecret']) !== '') $this->set('client_secret', trim((string)$b['clientSecret']));
        if (isset($b['sources']) && is_array($b['sources'])) {
            $s = array_values(array_intersect(array_map('strval', $b['sources']), array_keys(self::SOURCES)));
            $this->set('sources', json_encode($s));
        }
        if (isset($b['folderName'])) {
            $n = trim(mb_substr((string)$b['folderName'], 0, 80));
            if ($n !== '' && $n !== $this->folderName()) { $this->set('folder_name', $n); $this->renameRoot($n); }
        }
        if (isset($b['auto'])) $this->set('auto', $b['auto'] ? '1' : '0');
    }

    public function folderName(): string
    {
        return $this->get('folder_name') ?: 'Bau-App';
    }

    public function cronKey(): string
    {
        $k = $this->get('cron_key');
        if (!$k) { $k = bin2hex(random_bytes(16)); $this->set('cron_key', $k); }
        return $k;
    }

    public function status(): array
    {
        $configured = (bool)$this->get('client_id') && (bool)$this->get('client_secret');
        $connected = (bool)$this->get('refresh_token');
        $out = [
            'configured' => $configured, 'connected' => $connected, 'email' => $this->get('email'),
            'sources' => $this->sources(), 'folderName' => $this->folderName(), 'auto' => $this->get('auto') !== '0',
            'lastRun' => $this->get('last_run'), 'lastError' => $this->get('last_error'), 'clientId' => $this->get('client_id'),
            'rootLink' => ($r = $this->get('root_id')) ? "https://drive.google.com/drive/folders/$r" : null,
        ];
        if ($connected) {
            $p = $this->plan();
            $out += ['total' => $p['total'], 'pending' => count($p['upload']), 'pendingBytes' => array_sum(array_column($p['upload'], 'size')), 'toTrash' => count($p['trash'])];
        }
        return $out;
    }

    // ---------------------------------------------------------------- OAuth

    public function authUrl(string $redirect, string $state): string
    {
        if (!$this->get('client_id')) throw new HttpError(400, 'Zuerst Client-ID und Client-Secret eintragen');
        return $this->ep['auth'] . '?' . http_build_query([
            'client_id' => $this->get('client_id'), 'redirect_uri' => $redirect, 'response_type' => 'code',
            'scope' => self::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $state,
        ]);
    }

    public function finishAuth(string $code, string $redirect): void
    {
        [$st, $body] = $this->http('POST', $this->ep['token'], ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'code' => $code, 'client_id' => $this->get('client_id'), 'client_secret' => $this->get('client_secret'),
            'redirect_uri' => $redirect, 'grant_type' => 'authorization_code',
        ]));
        $j = json_decode($body, true) ?: [];
        if ($st !== 200 || empty($j['access_token'])) throw new HttpError(400, 'Google hat die Anmeldung abgelehnt: ' . ($j['error_description'] ?? $j['error'] ?? "HTTP $st"));
        if (empty($j['refresh_token'])) throw new HttpError(400, 'Google hat keinen dauerhaften Zugang erteilt. Bitte unter myaccount.google.com/permissions den Zugriff der App entfernen und erneut verbinden.');
        $this->token = $j['access_token'];
        $this->set('refresh_token', $j['refresh_token']);
        $about = $this->api('GET', '/about?fields=user(emailAddress,displayName)');
        $email = (string)($about['user']['emailAddress'] ?? '');
        // another Google account: the stored Drive ids belong to the old one
        if ($this->get('mapped_email') !== null && $this->get('mapped_email') !== $email) $this->resetMapping();
        $this->set('email', $email);
        $this->set('mapped_email', $email);
        $this->set('last_error', null);
    }

    public function disconnect(): void
    {
        $rt = $this->get('refresh_token');
        if ($rt) { try { $this->http('POST', 'https://oauth2.googleapis.com/revoke', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => $rt])); } catch (Throwable $e) { /* offline: forget anyway */ } }
        $this->set('refresh_token', null);
        $this->set('email', null);
    }

    private function resetMapping(): void
    {
        $this->pdo->exec('DELETE FROM folders; DELETE FROM files;');
        $this->set('root_id', null);
    }

    private function accessToken(bool $fresh = false): string
    {
        if ($this->token && !$fresh) return $this->token;
        $rt = $this->get('refresh_token');
        if (!$rt) throw new HttpError(409, 'Google Drive ist nicht verbunden');
        [$st, $body] = $this->http('POST', $this->ep['token'], ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'client_id' => $this->get('client_id'), 'client_secret' => $this->get('client_secret'), 'refresh_token' => $rt, 'grant_type' => 'refresh_token',
        ]));
        $j = json_decode($body, true) ?: [];
        if ($st !== 200 || empty($j['access_token'])) {
            if (($j['error'] ?? '') === 'invalid_grant') {
                $this->set('refresh_token', null);
                throw new HttpError(409, 'Der Google-Zugang ist abgelaufen oder wurde entzogen – bitte neu verbinden.');
            }
            throw new HttpError(502, 'Google-Anmeldung fehlgeschlagen: ' . ($j['error_description'] ?? $j['error'] ?? "HTTP $st"));
        }
        return $this->token = $j['access_token'];
    }

    // ---------------------------------------------------------------- HTTP

    /** @return array{0:int,1:string,2:array} status, body, headers (lower-case) */
    private function http(string $method, string $url, array $headers = [], $body = null, ?string $file = null): array
    {
        $ch = curl_init($url);
        $resp = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120,
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$resp) { $p = explode(':', $h, 2); if (count($p) === 2) $resp[strtolower(trim($p[0]))] = trim($p[1]); return strlen($h); },
        ]);
        $fh = null;
        if ($file !== null) {
            $fh = fopen($file, 'rb');
            curl_setopt_array($ch, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => filesize($file), CURLOPT_CUSTOMREQUEST => $method]);
        } elseif ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $out = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($fh) fclose($fh);
        if ($out === false) throw new HttpError(502, 'Google Drive nicht erreichbar: ' . $err);
        return [$status, (string)$out, $resp];
    }

    /** Drive API call with JSON; retries once with a fresh token. */
    private function api(string $method, string $path, ?array $json = null, bool $upload = false): array
    {
        for ($try = 0; $try < 2; $try++) {
            $h = ['Authorization: Bearer ' . $this->accessToken($try > 0)];
            if ($json !== null) $h[] = 'Content-Type: application/json; charset=UTF-8';
            [$st, $body] = $this->http($method, ($upload ? $this->ep['upload'] : $this->ep['api']) . $path, $h, $json !== null ? json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null);
            if ($st === 401 && $try === 0) continue;
            $j = json_decode($body, true) ?: [];
            if ($st >= 400) throw new DriveError($st, $j['error']['message'] ?? "HTTP $st");
            return $j;
        }
        throw new DriveError(401, 'Keine Berechtigung');
    }

    /** Upload (new file in $parent, or new content for $fileId) via resumable session, streamed from disk. */
    private function uploadFile(string $abs, string $name, ?string $parent, ?string $fileId): string
    {
        $mime = @mime_content_type($abs) ?: 'application/octet-stream';
        $meta = $fileId ? ['modifiedTime' => gmdate('Y-m-d\TH:i:s\Z', (int)filemtime($abs))]
            : ['name' => $name, 'parents' => [$parent], 'modifiedTime' => gmdate('Y-m-d\TH:i:s\Z', (int)filemtime($abs))];
        for ($try = 0; $try < 2; $try++) {
            $h = ['Authorization: Bearer ' . $this->accessToken($try > 0), 'Content-Type: application/json; charset=UTF-8',
                  'X-Upload-Content-Type: ' . $mime, 'X-Upload-Content-Length: ' . filesize($abs)];
            [$st, $body, $hd] = $this->http($fileId ? 'PATCH' : 'POST', $this->ep['upload'] . '/files' . ($fileId ? '/' . rawurlencode($fileId) : '') . '?uploadType=resumable&fields=id',
                $h, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if ($st === 401 && $try === 0) continue;
            if ($st >= 400 || empty($hd['location'])) { $j = json_decode($body, true) ?: []; throw new DriveError($st ?: 502, $j['error']['message'] ?? "Upload nicht gestartet (HTTP $st)"); }
            [$st2, $body2] = $this->http('PUT', $hd['location'], ['Content-Type: ' . $mime], null, $abs);
            $j = json_decode($body2, true) ?: [];
            if ($st2 >= 400 || empty($j['id'])) throw new DriveError($st2 ?: 502, $j['error']['message'] ?? "Upload fehlgeschlagen (HTTP $st2)");
            return $j['id'];
        }
        throw new DriveError(401, 'Keine Berechtigung');
    }

    // ---------------------------------------------------------------- mirror

    /** Local files: rel path ("Baustellen/<Baustelle>/…") => [abs, size, mtime] */
    private function scan(): array
    {
        $out = [];
        foreach ($this->sources() as $src) {
            $base = $this->roots[$src] ?? null;
            if (!$base || !is_dir($base)) continue;
            $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
                function (SplFileInfo $f) {
                    $n = $f->getFilename();
                    if ($n[0] === '.' || $n === '_entfernt') return false;  // db, temp, previews, removed photos
                    return $f->isDir() || !preg_match('/\.(part|tmp)$/i', $n);
                }
            ));
            foreach ($it as $f) {
                if (!$f->isFile()) continue;
                $rel = self::SOURCES[$src] . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen(rtrim($base, '/')) + 1));
                $out[$rel] = [$f->getPathname(), $f->getSize(), $f->getMTime()];
            }
        }
        ksort($out);
        return $out;
    }

    private function plan(): array
    {
        $local = $this->scan();
        $known = [];
        foreach ($this->pdo->query('SELECT rel, drive_id, size, mtime FROM files') as $r) $known[$r['rel']] = $r;
        $upload = [];
        foreach ($local as $rel => [$abs, $size, $mtime]) {
            $k = $known[$rel] ?? null;
            if (!$k || (int)$k['size'] !== $size || (int)$k['mtime'] !== $mtime) $upload[] = ['rel' => $rel, 'abs' => $abs, 'size' => $size, 'mtime' => $mtime, 'id' => $k['drive_id'] ?? null];
        }
        // photos first (oldest folders first), then texts/PDFs that change often
        usort($upload, fn($a, $b) => strcmp($a['rel'], $b['rel']));
        $trash = array_values(array_diff_key($known, $local));
        return ['total' => count($local), 'upload' => $upload, 'trash' => $trash];
    }

    private function rootId(): string
    {
        $id = $this->get('root_id');
        if ($id) return $id;
        $f = $this->api('POST', '/files?fields=id', ['name' => $this->folderName(), 'mimeType' => self::FOLDER]);
        $this->set('root_id', $f['id']);
        return $f['id'];
    }

    private function renameRoot(string $name): void
    {
        $id = $this->get('root_id');
        if (!$id || !$this->get('refresh_token')) return;
        try { $this->api('PATCH', '/files/' . rawurlencode($id) . '?fields=id', ['name' => $name]); } catch (Throwable $e) { /* next sync */ }
    }

    private function folderId(string $relDir): string
    {
        if ($relDir === '' || $relDir === '.') return $this->rootId();
        $st = $this->pdo->prepare('SELECT drive_id FROM folders WHERE rel = ?');
        $st->execute([$relDir]);
        if ($id = $st->fetchColumn()) return $id;
        $parent = $this->folderId(dirname($relDir) === '.' ? '' : dirname($relDir));
        $f = $this->api('POST', '/files?fields=id', ['name' => basename($relDir), 'mimeType' => self::FOLDER, 'parents' => [$parent]]);
        $this->pdo->prepare('INSERT OR REPLACE INTO folders (rel, drive_id) VALUES (?, ?)')->execute([$relDir, $f['id']]);
        return $f['id'];
    }

    /** A folder was deleted in Drive: forget it and everything below, so it is created again. */
    private function forgetTree(string $relDir): void
    {
        if ($relDir === '' || $relDir === '.') { $this->resetMapping(); return; }
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $relDir) . '/%';
        $this->pdo->prepare("DELETE FROM folders WHERE rel = ? OR rel LIKE ? ESCAPE '\\'")->execute([$relDir, $like]);
        $this->pdo->prepare("DELETE FROM files WHERE rel LIKE ? ESCAPE '\\'")->execute([$like]);
    }

    private function gone(string $id): bool
    {
        try {
            $f = $this->api('GET', '/files/' . rawurlencode($id) . '?fields=id,trashed');
            return !empty($f['trashed']);
        } catch (DriveError $e) {
            if ($e->status === 404) return true;
            throw $e;
        }
    }

    /** Find the highest folder of $relDir that was deleted or trashed in Drive and forget it. */
    private function repairTree(string $relDir): void
    {
        $parts = explode('/', $relDir);
        $st = $this->pdo->prepare('SELECT drive_id FROM folders WHERE rel = ?');
        for ($i = 1; $i <= count($parts); $i++) {
            $prefix = implode('/', array_slice($parts, 0, $i));
            $st->execute([$prefix]);
            $id = $st->fetchColumn();
            if ($id && $this->gone($id)) { $this->forgetTree($prefix); return; }
        }
        $this->forgetTree($relDir);
    }

    /**
     * Transfer for up to $seconds; safe to call again and again (resumes where it stopped).
     * @return array{uploaded:int, trashed:int, pending:int, total:int, done:bool, errors:array}
     */
    public function step(float $seconds): array
    {
        $lock = fopen("{$this->dir}/sync.lock", 'c');
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            $p = $this->plan();
            return ['uploaded' => 0, 'trashed' => 0, 'pending' => count($p['upload']), 'total' => $p['total'], 'done' => false, 'busy' => true, 'errors' => []];
        }
        $t0 = microtime(true);
        $up = 0; $tr = 0; $errors = [];
        try {
            // whole folder deleted or trashed in Drive: start over (otherwise files would land in the bin)
            if (($root = $this->get('root_id')) && $this->gone($root)) $this->resetMapping();
            $p = $this->plan();
            foreach ($p['upload'] as $f) {
                if (microtime(true) - $t0 > $seconds) break;
                if (!is_file($f['abs'])) continue;
                $dir = dirname($f['rel']);
                for ($attempt = 0; $attempt < 2; $attempt++) {
                    try {
                        $id = $f['id'] ? $this->uploadFile($f['abs'], basename($f['rel']), null, $f['id'])
                            : $this->uploadFile($f['abs'], basename($f['rel']), $this->folderId($dir), null);
                        $this->pdo->prepare('INSERT OR REPLACE INTO files (rel, drive_id, size, mtime, synced_at) VALUES (?,?,?,?,?)')
                            ->execute([$f['rel'], $id, $f['size'], $f['mtime'], gmdate('c')]);
                        $up++;
                        break;
                    } catch (DriveError $e) {
                        if ($e->status === 404 && $attempt === 0) {
                            // file or folder was deleted in Drive: upload again as a new file
                            if ($f['id']) $f['id'] = null; else $this->repairTree($dir);
                            $this->pdo->prepare('DELETE FROM files WHERE rel = ?')->execute([$f['rel']]);
                            continue;
                        }
                        if (in_array($e->status, [403, 429], true) && preg_match('/rate|quota|limit/i', $e->getMessage())) throw $e; // stop, retry later
                        if (in_array($e->status, [403], true) && preg_match('/storage/i', $e->getMessage())) throw new HttpError(507, 'Google Drive ist voll.');
                        $errors[] = $f['rel'] . ': ' . $e->getMessage();
                        break;
                    }
                }
                if (count($errors) >= 5) break;
            }
            if (microtime(true) - $t0 <= $seconds) {
                foreach ($p['trash'] as $r) {
                    if (microtime(true) - $t0 > $seconds) break;
                    try { $this->api('PATCH', '/files/' . rawurlencode($r['drive_id']) . '?fields=id', ['trashed' => true]); } catch (DriveError $e) { if ($e->status !== 404) { $errors[] = $r['rel'] . ': ' . $e->getMessage(); continue; } }
                    $this->pdo->prepare('DELETE FROM files WHERE rel = ?')->execute([$r['rel']]);
                    $tr++;
                }
            }
            $after = $this->plan();
            $done = !$after['upload'] && !$after['trash'];
            $this->set('last_run', gmdate('c'));
            $this->set('last_error', $errors ? implode("\n", array_slice($errors, 0, 5)) : null);
            return ['uploaded' => $up, 'trashed' => $tr, 'pending' => count($after['upload']), 'pendingBytes' => array_sum(array_column($after['upload'], 'size')),
                    'total' => $after['total'], 'done' => $done, 'errors' => $errors];
        } catch (DriveError $e) {
            $this->set('last_error', $e->getMessage());
            throw new HttpError($e->status === 429 || $e->status === 403 ? 429 : 502, 'Google Drive: ' . $e->getMessage() . ' – wird später fortgesetzt.');
        } catch (HttpError $e) {
            $this->set('last_error', $e->getMessage());
            throw $e;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

final class DriveError extends Exception
{
    public int $status;

    public function __construct(int $status, string $message)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}
