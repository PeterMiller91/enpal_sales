# Baubarkeits-Check

Web-App fürs Handy zur Prüfung der Baubarkeit beim Kunden vor Ort. Sie führt durch 6 Schritte:

1. Jeder Heizkörper – 2 Fotos (Gesamtansicht & Hahnblock) + Maße
2. Zählerschrank geöffnet (+ 20 cm Umfeld)
3. Heizraum 360°-Video
4. Video vom Heizraum bis zur Haustür, Engstellen mit Zollstock-Foto + Breite
5. Jede Hausseite mit Abstand zu Nachbarfenster und Grenze
6. Bauplan, Gas-/Öl- und Stromrechnung

Fotos und Videos kommen direkt aus der Kamera oder aus der Galerie, inklusive Uhrzeit und GPS-Position.
Am Ende erstellt der Server einen **PDF-Bericht** mit allen Fotos und Maßen und legt ihn im Kundenordner ab.

Läuft auf normalem PHP-Webspace (getestet für Netcup Webhosting / Plesk), ohne Datenbank und ohne Composer.

---

## Einrichtung bei Netcup (Plesk) – einmalig

### 1. Subdomain anlegen
Plesk → *Websites & Domains* → *Subdomain hinzufügen*, z. B. `check.meine-domain.de`.
Dokumentstamm z. B. `/check.meine-domain.de` (so schlägt Plesk ihn vor).

### 2. SSL aktivieren
Bei der Subdomain → *SSL/TLS-Zertifikate* → **Let's Encrypt** → Zertifikat holen.
HTTPS ist Pflicht: ohne HTTPS gibt es am Handy kein GPS und keinen Offline-Modus.

### 3. Git-Deployment einrichten
Bei der Subdomain → *Git* → Repository hinzufügen:
- Remote-Repository: `https://github.com/PeterMiller91/enpal_sales.git`
  (privates Repo: SSH-URL `git@github.com:PeterMiller91/enpal_sales.git` nehmen und den von Plesk angezeigten
  SSH-Schlüssel bei GitHub unter *Settings → Deploy keys* eintragen)
- Branch: `main`
- Bereitstellungsmodus: **automatisch** oder **manuell** („Pull Updates“ + „Deploy now“)
- Pfad für die Bereitstellung: der **Dokumentstamm der Subdomain** (`/check.meine-domain.de`)

### 4. `config.php` anlegen
Im Dateimanager (oder per FTP) im Dokumentstamm `config.sample.php` kopieren nach **`config.php`** und anpassen:

```php
'users' => ['peter' => 'ein-gutes-passwort', 'kollege' => '…'],
'secret' => '…langer Zufallswert…',
'company_name' => 'Meine Firma GmbH',
'min_width_cm' => 80,
```

`config.php` steht in `.gitignore`. Ein späteres `git pull` überschreibt sie also nie.

### 5. PHP-Version
Bei der Subdomain → *PHP* → **PHP 8.1 oder neuer** (FPM). Die Datei `.user.ini` setzt die nötigen Limits selbst.

Fertig: `https://check.meine-domain.de` aufrufen, anmelden und am Handy „Zum Startbildschirm hinzufügen“ wählen.

---

## Wo liegen die Daten? (FTP)

Im Web-Verzeichnis der Subdomain im Ordner **`daten/kunden`**. Per FTP sieht man ihn, über die Webseite ist er gesperrt
(`.htaccess`: „Require all denied“). Bei Netcup darf PHP nur innerhalb von `httpdocs` schreiben (open_basedir),
deshalb liegt der Ordner dort.

```
/bau.meine-domain.de/httpdocs/            ← App (aus Git)
└── daten/kunden/                         ← Kundenordner (wird automatisch angelegt)
    └── K-2026-0412_Familie_Beispiel/     ← Kunden-Nr. + Name
        └── 2026-11-17/                   ← Termin-Datum
            ├── check.json                ← alle Daten & Maße
            ├── 1_heizkoerper/Familie_Beispiel_2026-11-17_14-32_HK1_Wohnzimmer_Gesamt_ab12cd34.jpg
            ├── 3_heizraum/Familie_Beispiel_2026-11-17_14-40_Heizraum_360_….mp4  (+ _vorschau.jpg)
            ├── 4_weg/Familie_Beispiel_2026-11-17_14-45_Engstelle1_Kellertuer_….jpg
            ├── 5_hausseiten/Familie_Beispiel_2026-11-17_15-02_Hausseite_Ost_….jpg
            ├── 6_unterlagen/Familie_Beispiel_2026-11-17_15-10_Bauplan_….jpg
            └── Bericht_K-2026-0412_Familie_Beispiel_2026-11-17.pdf
```

Dateinamen: `<Kunde>_<Datum>_<Uhrzeit der Aufnahme>_<Bezeichnung>_<ID>`. So bleiben Fotos auch nach dem Herauskopieren eindeutig zuzuordnen.

`daten/` steht in `.gitignore`. Ein Git-Pull rührt die Kundendaten also nicht an.

**Wichtig:** In Plesk unter *Apache & nginx* die Option „Statische Dateien direkt durch nginx verarbeiten“ **ausgeschaltet** lassen.
Sonst greift die Sperre per `.htaccess` für Fotos nicht.

Einen anderen Ort stellt man in `config.php` mit `data_dir` ein. Liegt er außerhalb des für PHP erlaubten Bereichs,
nimmt die App automatisch `daten/kunden`. Ist der Ordner nicht nutzbar, zeigt die App nach dem Login den genauen Grund an.

## Fotos vom Kunden (`/fotos/?t=…`)

Der Kunde lädt die Fotos für den Baubarkeits-Check selbst hoch – ohne Login, Schritt für Schritt mit Anleitung.

- **Berater:** Kundendaten → „Fotos vom Kunden anfordern“ → Link erstellen (7/14/30/60 Tage). Fertige Nachricht
  mit Anleitung (Unterschrift einstellbar) per WhatsApp (Nummer aus den Kundendaten), SMS, E-Mail oder Kopieren.
  Übersicht: geöffnet, Anzahl hochgeladener Dateien, „Kunde fertig“; Link sperren.
- **Kunde:** Begrüßung mit Dauer und Material, dann 6 Schritte (Heizkörper mit Raum und 2 Fotos, Zählerschrank,
  Heizraum-Video, Weg + Engstellen mit Breite, Hausseiten, Unterlagen als Foto oder PDF), Fortschritt pro Datei,
  eigene Uploads wieder entfernbar, jederzeit unterbrechen und weitermachen.
- Die Dateien landen direkt im Check des Kunden (gleiche Schritte, Kundenordner, Dateinamen mit `Kunde_`), die
  Berater-App zeigt sie nach dem nächsten Abgleich. Links in `customer_links` (SQLite), Uploads per Link in `customer_uploads`.

## Baustellen-Fotos (`/baustelle`)

Fotos von Baustellen geordnet hochladen, gleiche Anmeldung wie die Bau-App; alle Benutzer sehen alle Baustellen.
`/Baustelle` leitet hierher weiter.

- Baustelle anlegen (Name, Adresse, Kunde – Vorschläge aus dem Baubarkeits-Check), archivieren.
- Fotos per Kamera oder aus der Galerie, mehrere auf einmal, mit Kategorie (Vorher, Außengerät & Fundament,
  Hydraulik & Heizraum, Elektrik & Zählerschrank, Leitungen & Kernbohrung, PV & Dach, Inbetriebnahme,
  Nachher & Abnahme, Mängel & Schäden, Lieferscheine & Dokumente, Sonstiges) und optionaler Notiz.
  Aufnahmezeit und GPS werden übernommen, Fotos auf max. 3000 px verkleinert. Ohne Netz warten sie auf dem Gerät.
- Galerie nach Tag und Kategorie, Filter, Großansicht mit Wischen, Kategorie/Notiz ändern, Entfernen, ZIP-Download.
- Ablage (per FTP sichtbar, im Web gesperrt):
  `daten/baustellen/<Baustelle>/<JJJJ-MM-TT>/<NN_Kategorie>/<Baustelle>_<Datum_Uhrzeit>_<Kategorie>_<ID>.jpg`,
  dazu `baustelle.txt` mit den Angaben; entfernte Fotos liegen in `<Baustelle>/_entfernt/`.
- **Auswählen:** „Auswählen“ oder Foto lange drücken → Fotos antippen, ganzen Tag oder alle wählen →
  **Löschen** (nach `_entfernt/`) oder **Teilen**: als Dateien (Teilen-Menü des Handys: WhatsApp, Mail …), als ZIP
  oder als Link nur für die ausgewählten Fotos. Einzelne Fotos auch in der Großansicht über „Teilen“.
- **Warteschlange** (`#/queue`, Link erscheint, sobald etwas wartet): jedes wartende Foto mit Vorschau, Größe,
  Fortschrittsbalken; Gesamtfortschritt; Pausieren/Fortsetzen, „Jetzt hochladen“, erneut versuchen, entfernen.
  Vom Server abgelehnte Fotos (z. B. zu groß) bleiben mit Fehlermeldung stehen.
- **Nichts geht verloren:** Nach der Auswahl kommen alle Fotos sofort unverändert in die Warteschlange (IndexedDB);
  Verkleinern und Hochladen laufen danach im Hintergrund weiter. Wird die Seite verlassen oder geschlossen, geht es
  beim nächsten Öffnen dort weiter. Nur in den Sekunden des Speicherns warnt der Browser vor dem Verlassen.
- **Foto-Größe & Qualität** (pro Gerät): Original, Groß 3000 px/88 %, Mittel 2000 px/80 %, Klein 1280 px/70 % oder
  eigene Werte (800–6000 px, 40–100 %), mit geschätzter Dateigröße. Der Server nimmt Dateien bis `post_max_size` (16 MB) an.
- **Teilen mit Beobachtern:** In der Baustelle „Teilen“ → Link für eine Person erstellen (7/30/90 Tage oder
  unbegrenzt). Der Link (`baustelle/share.php?t=…`) zeigt nur diese Baustelle, ohne Login, schreibgeschützt,
  ohne Notizen und Benutzernamen, mit ZIP-Download. Aufrufe werden gezählt, Links lassen sich jederzeit sperren.
- **Bauprotokoll** (Reiter „Protokoll“ je Baustelle): fortlaufende Einträge – Arbeit erledigt, Material verbaut
  (Menge, Einheit, Seriennummer; Schnellauswahl mit handelsüblichem Elektro-Material in `baustelle/material.js`
  plus „Zuletzt verwendet“), offene Punkte (zuständig, Frist, abhaken) und Notizen; Fotos verknüpfbar.
  Einträge können als „intern“ markiert werden. Funktioniert auch ohne Netz (wird nachgeschoben).
  Nichts wird endgültig gelöscht, jede Änderung steht im Änderungsverlauf. Materialliste wird summiert.
  PDF „Bauprotokoll_<Baustelle>.pdf“ und immer aktuell `Bauprotokoll.txt` im Ordner der Baustelle.
  Beobachter-Links können das Protokoll mitzeigen (ohne interne Einträge und Namen).

### Google Drive (`/baustelle/#/drive`, Knopf „Drive“)

Spiegelt die Ordner vom Server mit gleicher Struktur nach Google Drive: `<Hauptordner>/Baustellen/<Baustelle>/<Datum>/<Kategorie>/…`,
optional auch `<Hauptordner>/Kunden/…` (Baubarkeits-Check). Nur neue/geänderte Dateien werden übertragen, auf dem Server
entfernte kommen in Drive in den Papierkorb; `_entfernt/` und interne Ordner werden nicht kopiert.

- Einrichtung einmalig in der App (Schritt-für-Schritt-Anleitung): Google-Cloud-Projekt, Drive API aktivieren,
  OAuth-Client „Webanwendung“ mit Weiterleitungs-URI `https://<domain>/baustelle/gdrive.php`, App „In Produktion“ setzen,
  Client-ID und -Schlüssel in der App eintragen, „Mit Google verbinden“. Zugriff nur auf selbst angelegte Dateien (`drive.file`).
- Abgleich per Knopf (läuft in Etappen, setzt nach Abbruch fort), automatisch nach jedem Foto-Upload und optional stündlich
  per Plesk „Geplante Aufgaben → URL abrufen“ mit der in der App angezeigten Adresse (`gdrive.php?cron=<Schlüssel>`).
- Zugangsdaten und Zuordnung liegen in `daten/.gdrive/` (per `.htaccess` gesperrt). Benötigt die PHP-Erweiterung curl.

## Fahrtenbuch (`/fahrtenbuch`)

Persönliches digitales Fahrtenbuch, gleiche Anmeldung wie die Bau-App, jeder Benutzer hat sein eigenes.
Daten in `daten/fahrtenbuch/fahrtenbuch.sqlite` (per `.htaccess` gesperrt, per FTP sicherbar).

- **Erfassung:** Fahrt starten/beenden am Handy (optional mit GPS-Aufzeichnung, solange die Seite offen ist),
  Fahrt nachtragen, Strecke aus Start- und Zieladresse berechnen (OpenStreetMap: Nominatim + OSRM).
- **Finanzamt-tauglich:** Pflichtangaben je Fahrt (Datum, km-Stand Beginn/Ende, Ziel, Zweck, Geschäftspartner bei
  Dienstfahrten), keine Löschung, Korrektur/Storno nur als neue Version mit Grund und Zeitstempel, Lücken- und
  Überschneidungsprüfung der km-Stände, SHA-256-Prüfkette über alle Einträge (Manipulationen werden angezeigt).
- **Export:** PDF (A4 quer, mit km-Auswertung und Änderungsprotokoll) und CSV.
- Ohne Netz gespeicherte Fahrten werden später automatisch übertragen.

## Termine & Anrufe (`/termine`)

Selbstorganisation rund um den Kundentermin, gleiche Anmeldung wie die Bau-App, jeder Benutzer hat seine eigenen Termine.
Daten in `daten/termine/termine.sqlite` (per `.htaccess` gesperrt, per FTP sicherbar), zusätzlich auf dem Gerät – funktioniert auch ohne Netz.

- **Schnell-Eintrag** (ca. 30 Sek.): Kunde, Telefon, Tag und Uhrzeit per Knopf, Adresse, Entfernung (optional), Notiz.
  Termine kommen von Hand hinein, weil das CRM keinen Zugriff von außen erlaubt. Tipp: Mikrofon der Handy-Tastatur zum Diktieren.
- **Bestätigungsanruf am Vortag** (Sonntag → Samstag): Ab dem Vortag steht der Termin oben in „Heute“ als Pflicht vor der Fahrt.
  **Anruf-Modus** geht alle fälligen Anrufe nacheinander durch: Anrufen, Leitfaden (60 Sek.), Ergebnis
  *Bestätigt / Nicht erreicht / Verschoben / Abgesagt*. „Nicht erreicht“ bietet eine WhatsApp-/SMS-Vorlage an,
  „Verschoben“ öffnet direkt den neuen Termin, „Abgesagt“ zählt die gesparten Kilometer.
- **Handy-Kalender:** „In Handy-Kalender eintragen“ lädt eine `.ics`-Datei mit zwei Erinnerungen
  (Bestätigungsanruf am Vortag 16:00, Losfahren 1 Std. vorher).
- **Am Termin:** Fahrt starten (Fahrtenbuch mit Ziel, Zweck und Kunde vorbelegt), Baubarkeits-Check anlegen
  (Kundendaten vorbelegt), Checkliste, Wirtschaftlichkeit.
- **Nach dem Termin:** Ergebnis wählen (Abschluss, Folgetermin, Kein Interesse, Kunde nicht da) → passende To-dos
  mit Fälligkeit und Direkt-Link: Notiz, Ergebnis ins CRM, Kundenbericht (Checkliste), Fotos-Link, Check vervollständigen,
  Danke-Nachricht, Fahrtenbuch, Folgetermin, Nachfassen-Anruf. Eigene Aufgaben mit Datum möglich.
  Offene und fällige Aufgaben erscheinen in „Heute“ und im Hauptmenü der Bau-App.
- **Bilanz** pro Monat: gehaltene Termine, vorab erkannte Absagen, gesparte km, Leerfahrten.

## Datenbank & Synchronisation

Alle Kundendaten und Fotos stehen in einer **SQLite-Datenbank** (`daten/kunden/.db/baubarkeit.sqlite`, eine Datei, keine
Einrichtung in Plesk nötig – PHP-Erweiterung `pdo_sqlite` muss aktiv sein, bei Netcup Standard).

| Tabelle | Inhalt |
|---|---|
| `checks` | ein Eintrag pro Kunde: Kundenordner, alle Eingaben (JSON), Stand (`rev`), gelöscht am |
| `media` | ein Eintrag pro Foto/Video/Dokument: Kunde, Schritt, Datei im Ordner, Aufnahmezeit, GPS, entfernt am |
| `ops` | Protokoll jeder einzelnen Änderung: wer, welches Gerät, was, wann |

**Wie synchronisiert wird:** Die Geräte schicken keine kompletten Kunden mehr, sondern einzelne Änderungen
(„Breite von Heizkörper 2 = 120“, „Foto X zu Hausseite Ost hinzufügen“). Der Server wendet sie der Reihe nach an
und gibt jedem Gerät alles zurück, was sich seit seinem letzten Abgleich geändert hat. Dadurch

- überschreiben sich Änderungen von Handy und PC nicht gegenseitig, sondern werden zusammengeführt,
- bleiben Fotos und Daten auf demselben Stand: Ein Foto ist erst „da“, wenn die Datei auf dem Server liegt,
- wird ein in der App entferntes Foto im Kundenordner nach `_entfernt/` verschoben – der FTP-Ordner zeigt immer den aktuellen Stand,
- wird `check.json` im Kundenordner nach jeder Änderung neu geschrieben.

Ohne Netz sammelt das Gerät die Änderungen und schickt sie, sobald wieder Verbindung besteht.
Beim ersten Aufruf nach dem Update werden vorhandene Kundenordner (`check.json`) automatisch in die Datenbank übernommen.

**Sicherung:** Den Ordner `daten/` per FTP sichern (enthält Datenbank und alle Kundenordner).

## Updates

Neue Version auf GitHub `main` → in Plesk unter *Git* „Pull Updates“ (bei automatischer Bereitstellung passiert das von selbst).
`config.php` und die Kundendaten bleiben dabei unangetastet.

## Bedienung

- **Neuer Check** → Kundendaten → „Check starten“.
- Pro Schritt *Kamera* (öffnet direkt die Kamera) oder *Galerie/Datei wählen*. Mehrere Dateien gleichzeitig möglich.
- Vor der Aufnahme Raum bzw. Bezeichnung eintragen, dann steht er im Dateinamen.
- **Ohne Netz** wird alles auf dem Handy gespeichert und hochgeladen, sobald wieder Verbindung besteht.
  Große Videos gehen in 4-MB-Stücken hoch, abgebrochene Uploads werden fortgesetzt.
- **Abschluss** zeigt fehlende Punkte und den Upload-Stand und erstellt den Bericht.
  „Teilen / per E-Mail“ nutzt am Handy das Teilen-Menü (Mail, WhatsApp, …).

## Aufbau

| Datei | Zweck |
|---|---|
| `index.html`, `app.js`, `db.js`, `styles.css`, `sw.js` | App im Browser (ohne Build-Schritt), Offline-Speicher, Service Worker |
| `api.php` | Schnittstelle: Login, Speichern, Upload, Bericht |
| `lib/util.php` | Anmeldung, Ablage in Kundenordnern |
| `lib/report.php` | PDF-Bericht (mit [FPDF](http://www.fpdf.org), liegt in `lib/fpdf/`) |
| `config.sample.php` | Vorlage für `config.php` |
| `.htaccess`, `.user.ini` | Schutz, HTTPS-Weiterleitung, PHP-Limits |

Hinweis: Entfernt man eine Aufnahme in der App, verschwindet sie aus dem Bericht. Die Datei bleibt aber im Kundenordner liegen.
