<?php
/*
 * Termine & Anrufe (SQLite, eigene Datei im Datenordner, je Benutzer getrennt).
 *
 * Ein Termin wird als JSON-Dokument gespeichert. Das Gerät schickt immer den ganzen Termin mit seinem
 * Änderungszeitpunkt (updatedAt); der Server behält die neuere Fassung. So können Einträge auch ohne Netz
 * gemacht und später nachgeschoben werden.
 */
declare(strict_types=1);

final class Appointments
{
    private PDO $pdo;
    private string $user;

    public const STATUS = ['offen', 'bestaetigt', 'nicht', 'verschoben', 'abgesagt'];
    public const RESULTS = ['', 'abschluss', 'folge', 'kein', 'ausgefallen'];

    public function __construct(string $dir, string $user)
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) throw new HttpError(500, 'PHP-Erweiterung pdo_sqlite fehlt.');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new HttpError(500, 'Ordner für die Termine kann nicht angelegt werden.');
        if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
        $this->user = $user;
        $this->pdo = new PDO("sqlite:$dir/termine.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA busy_timeout = 10000; PRAGMA journal_mode = WAL;');
        $this->pdo->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS appointments (
                id TEXT PRIMARY KEY,
                user TEXT NOT NULL,
                data TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                deleted_at TEXT
            );
            CREATE INDEX IF NOT EXISTS appt_user ON appointments(user);
        SQL);
    }

    /** All appointments of this user (without deleted ones). */
    public function all(): array
    {
        $st = $this->pdo->prepare('SELECT data FROM appointments WHERE user = ? AND deleted_at IS NULL');
        $st->execute([$this->user]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $d = json_decode((string)$json, true);
            if (is_array($d)) $out[] = $d;
        }
        usort($out, fn($a, $b) => strcmp($a['date'] . $a['time'], $b['date'] . $b['time']));
        return $out;
    }

    public function get(string $id): ?array
    {
        $st = $this->pdo->prepare('SELECT data FROM appointments WHERE id = ? AND user = ? AND deleted_at IS NULL');
        $st->execute([$id, $this->user]);
        $json = $st->fetchColumn();
        $d = $json ? json_decode((string)$json, true) : null;
        return is_array($d) ? $d : null;
    }

    /** Insert or update; an older version than the stored one is ignored (returns the stored one). */
    public function save(array $in): array
    {
        $a = self::clean($in);
        $st = $this->pdo->prepare('SELECT user, data, deleted_at FROM appointments WHERE id = ?');
        $st->execute([$a['id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if ($row['user'] !== $this->user) throw new HttpError(403, 'Kein Zugriff');
            if ($row['deleted_at'] !== null) return ['deleted' => true, 'id' => $a['id']];
            $old = json_decode((string)$row['data'], true) ?: [];
            if (strcmp((string)($old['updatedAt'] ?? ''), $a['updatedAt']) > 0) return $old;
            $a['createdAt'] = $old['createdAt'] ?? $a['createdAt'];
            $st = $this->pdo->prepare('UPDATE appointments SET data = ?, updated_at = ? WHERE id = ?');
            $st->execute([self::enc($a), $a['updatedAt'], $a['id']]);
        } else {
            $st = $this->pdo->prepare('INSERT INTO appointments (id, user, data, updated_at) VALUES (?,?,?,?)');
            $st->execute([$a['id'], $this->user, self::enc($a), $a['updatedAt']]);
        }
        return $a;
    }

    public function delete(string $id): void
    {
        $st = $this->pdo->prepare('UPDATE appointments SET deleted_at = ? WHERE id = ? AND user = ?');
        $st->execute([gmdate('c'), $id, $this->user]);
    }

    // ---------------------------------------------------------------- validation

    private static function enc(array $a): string
    {
        return json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function str($v, int $max): string
    {
        $s = trim(str_replace(["\r", "\0"], '', (string)$v));
        return mb_substr($s, 0, $max);
    }

    private static function date($v): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
    }

    private static function time($v): string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$v) ? (string)$v : '';
    }

    private static function ts($v): string
    {
        $s = (string)$v;
        return preg_match('/^\d{4}-\d{2}-\d{2}T[\d:.]+(Z|[+-]\d{2}:?\d{2})?$/', $s) ? substr($s, 0, 40) : gmdate('c');
    }

    public static function clean(array $in): array
    {
        $id = (string)($in['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{6,64}$/', $id)) throw new HttpError(400, 'Ungültige ID');
        $a = [
            'id' => $id,
            'name' => self::str($in['name'] ?? '', 120),
            'phone' => self::str($in['phone'] ?? '', 40),
            'address' => self::str($in['address'] ?? '', 200),
            'date' => self::date($in['date'] ?? ''),
            'time' => self::time($in['time'] ?? ''),
            'km' => is_numeric($in['km'] ?? null) ? max(0, min(2000, round((float)$in['km'], 1))) : null,
            'note' => self::str($in['note'] ?? '', 2000),
            'status' => in_array($in['status'] ?? '', self::STATUS, true) ? $in['status'] : 'offen',
            'result' => in_array($in['result'] ?? '', self::RESULTS, true) ? $in['result'] : '',
            'resultNote' => self::str($in['resultNote'] ?? '', 4000),
            'calls' => [],
            'tasks' => [],
            'createdAt' => self::ts($in['createdAt'] ?? ''),
            'updatedAt' => self::ts($in['updatedAt'] ?? ''),
        ];
        if ($a['name'] === '') throw new HttpError(400, 'Bitte den Kundennamen eintragen');
        if ($a['date'] === '') throw new HttpError(400, 'Bitte das Datum eintragen');
        foreach (array_slice(is_array($in['calls'] ?? null) ? $in['calls'] : [], 0, 50) as $c) {
            if (!is_array($c)) continue;
            $a['calls'][] = ['at' => self::ts($c['at'] ?? ''), 'status' => in_array($c['status'] ?? '', self::STATUS, true) ? $c['status'] : 'offen'];
        }
        foreach (array_slice(is_array($in['tasks'] ?? null) ? $in['tasks'] : [], 0, 40) as $t) {
            if (!is_array($t) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string)($t['id'] ?? ''))) continue;
            $a['tasks'][] = [
                'id' => (string)$t['id'],
                'label' => self::str($t['label'] ?? '', 200),
                'kind' => preg_match('/^[a-z]{1,20}$/', (string)($t['kind'] ?? '')) ? $t['kind'] : '',
                'due' => self::date($t['due'] ?? ''),
                'done' => !empty($t['done']),
            ];
        }
        return $a;
    }
}

/** Calendar file (.ics) for one appointment, with a reminder for the confirmation call the day before. */
function appointment_ics(array $a, string $callTime = '16:00'): string
{
    $tz = new DateTimeZone('Europe/Berlin');
    $start = DateTime::createFromFormat('Y-m-d H:i', $a['date'] . ' ' . ($a['time'] ?: '09:00'), $tz) ?: new DateTime('now', $tz);
    $end = (clone $start)->modify('+90 minutes');
    $call = DateTime::createFromFormat('Y-m-d H:i', $a['date'] . ' ' . $callTime, $tz)->modify('-1 day');
    if ($call->format('N') === '7') $call->modify('-1 day'); // Sunday → Saturday
    $minutesBefore = max(0, (int)round(($start->getTimestamp() - $call->getTimestamp()) / 60));
    $utc = fn(DateTime $d) => (clone $d)->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $esc = fn(string $s) => str_replace(["\\", ';', ',', "\n"], ["\\\\", '\;', '\,', '\n'], $s);
    $desc = trim(($a['phone'] ? 'Tel. ' . $a['phone'] . "\n" : '') . $a['note'] . "\nVorher anrufen und Termin bestätigen!");
    $lines = [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Termine//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:' . $a['id'] . '@termine',
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $utc($start),
        'DTEND:' . $utc($end),
        'SUMMARY:' . $esc('Termin ' . $a['name']),
        'LOCATION:' . $esc($a['address']),
        'DESCRIPTION:' . $esc($desc),
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc('Bestätigungsanruf: ' . $a['name'] . ($a['phone'] ? ' ' . $a['phone'] : '')),
        'TRIGGER:-PT' . $minutesBefore . 'M', 'END:VALARM',
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc('Losfahren zu ' . $a['name']), 'TRIGGER:-PT60M', 'END:VALARM',
        'END:VEVENT', 'END:VCALENDAR',
    ];
    // fold long lines (RFC 5545: max. 75 octets)
    $out = '';
    foreach ($lines as $l) {
        while (strlen($l) > 74) {
            $cut = 74;
            while ($cut > 1 && (ord($l[$cut]) & 0xC0) === 0x80) $cut--; // do not split UTF-8
            $out .= substr($l, 0, $cut) . "\r\n";
            $l = ' ' . substr($l, $cut);
        }
        $out .= $l . "\r\n";
    }
    return $out;
}
