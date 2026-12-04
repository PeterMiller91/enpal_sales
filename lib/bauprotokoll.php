<?php
/*
 * Bauprotokoll als PDF: offene Punkte, Materialliste und Verlauf (mit Fotos) einer Baustelle.
 * Wird zusätzlich im Ordner der Baustelle abgelegt (Bauprotokoll_<Baustelle>.pdf).
 */
declare(strict_types=1);

require_once __DIR__ . '/report.php'; // FPDF + pdf_text()

final class SiteLogPdf extends FPDF
{
    public string $title = '';

    public function Footer(): void
    {
        $this->SetY(-34);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(82, 96, 92);
        $w = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $this->Cell($w * 0.7, 10, pdf_text($this->title));
        $this->Cell($w * 0.3, 10, pdf_text('Seite ' . $this->PageNo() . ' von {nb}'), 0, 0, 'R');
    }
}

/**
 * @param array $opt photos, material, open, internal (bool each)
 * @return string absolute path of the saved PDF
 */
function build_site_log_pdf(SitePhotos $sp, string $siteId, array $opt): string
{
    $ACCENT = [10, 42, 92];
    $MUTED = [82, 96, 92];
    $TEXT = [20, 32, 29];
    $LINE = [213, 221, 218];
    $KIND_RGB = ['work' => [23, 112, 58], 'mat' => [107, 86, 0], 'open' => [180, 83, 9], 'note' => [10, 42, 92], 'done' => [23, 112, 58]];

    $site = $sp->siteInfo($siteId);
    $entries = array_values(array_filter($sp->logEntries($siteId), fn($e) => !empty($opt['internal']) || !$e['internal']));
    $photoIds = array_column($sp->photos($siteId), 'id');
    $tz = new DateTimeZone('Europe/Berlin');
    $loc = fn(?string $iso, string $f) => $iso ? (new DateTime($iso))->setTimezone($tz)->format($f) : '';

    $pdf = new SiteLogPdf('P', 'pt', 'A4');
    $pdf->title = 'Bauprotokoll ' . $site['name'] . ' · Stand ' . $loc(gmdate('c'), 'd.m.Y H:i');
    $pdf->SetMargins(50, 50, 50);
    $pdf->SetAutoPageBreak(true, 56);
    $pdf->AliasNbPages();
    $pdf->SetTitle(pdf_text('Bauprotokoll ' . $site['name']));
    $pdf->AddPage();
    $L = 50.0;
    $W = $pdf->GetPageWidth() - 100;
    $ensure = function (float $h) use ($pdf) { if ($pdf->GetY() + $h > $pdf->GetPageHeight() - 60) $pdf->AddPage(); };
    $color = fn(array $rgb) => $pdf->SetTextColor(...$rgb);
    $heading = function (string $t) use ($pdf, $ensure, $color, $ACCENT, $TEXT, $LINE, $L, $W) {
        $ensure(70);
        $pdf->Ln(8);
        $pdf->SetFont('Helvetica', 'B', 13);
        $color($ACCENT);
        $pdf->SetX($L);
        $pdf->Cell($W, 18, pdf_text($t), 0, 1);
        $pdf->SetDrawColor(...$LINE);
        $pdf->SetLineWidth(0.5);
        $pdf->Line($L, $pdf->GetY() + 2, $L + $W, $pdf->GetY() + 2);
        $pdf->Ln(8);
        $color($TEXT);
    };

    // ---- title block
    $pdf->SetFillColor(...$ACCENT);
    $pdf->Rect(0, 0, $pdf->GetPageWidth(), 6, 'F');
    $pdf->SetFillColor(255, 210, 0);
    $pdf->Rect(0, 6, $pdf->GetPageWidth(), 2, 'F');
    $pdf->SetY(40);
    $pdf->SetFont('Helvetica', 'B', 9);
    $color($MUTED);
    $pdf->Cell($W, 12, 'BAUPROTOKOLL', 0, 1);
    $pdf->SetFont('Helvetica', 'B', 20);
    $color($ACCENT);
    $pdf->MultiCell($W, 24, pdf_text($site['name']), 0, 'L');
    $pdf->SetFont('Helvetica', '', 10);
    $color($TEXT);
    $meta = array_filter([$site['address'] ?? '', ($site['customer'] ?? '') !== '' ? 'Kunde: ' . $site['customer'] : '', 'Stand: ' . $loc(gmdate('c'), 'd.m.Y H:i') . ' Uhr']);
    $pdf->MultiCell($W, 14, pdf_text(implode("\n", $meta)), 0, 'L');
    $done = count(array_filter($entries, fn($e) => $e['kind'] === 'work' || ($e['kind'] === 'open' && $e['doneAt'])));
    $open = array_values(array_filter($entries, fn($e) => $e['kind'] === 'open' && !$e['doneAt']));
    $mats = SitePhotos::materialSummary($entries);
    $pdf->Ln(6);
    $boxW = ($W - 16) / 3;
    $y = $pdf->GetY();
    foreach ([[$done, 'erledigt', [226, 243, 232], [23, 112, 58]], [count($open), 'offen', [253, 235, 221], [138, 58, 6]], [count($mats), 'Material-Positionen', [255, 246, 204], [107, 86, 0]]] as $i => [$n, $lab, $bg, $fg]) {
        $x = $L + $i * ($boxW + 8);
        $pdf->SetFillColor(...$bg);
        $pdf->Rect($x, $y, $boxW, 42, 'F');
        $pdf->SetXY($x, $y + 6);
        $pdf->SetFont('Helvetica', 'B', 16);
        $color($fg);
        $pdf->Cell($boxW, 18, (string)$n, 0, 2, 'C');
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->Cell($boxW, 12, pdf_text($lab), 0, 0, 'C');
    }
    $pdf->SetXY($L, $y + 50);
    $color($TEXT);

    // ---- open points
    if (!empty($opt['open'])) {
        $heading('Offene Punkte (' . count($open) . ')');
        if (!$open) { $pdf->SetFont('Helvetica', '', 10); $pdf->Cell($W, 14, pdf_text('Keine offenen Punkte.'), 0, 1); }
        foreach ($open as $e) {
            $ensure(30);
            $y = $pdf->GetY();
            $pdf->SetDrawColor(...$MUTED);
            $pdf->Rect($L, $y + 2, 9, 9);
            $pdf->SetXY($L + 16, $y);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->MultiCell($W - 16, 13, pdf_text($e['text']), 0, 'L');
            $sub = array_filter([$e['assignee'], $e['due'] ? 'bis ' . date('d.m.Y', strtotime($e['due'])) : '', 'seit ' . $loc($e['at'], 'd.m.Y'), $e['note']]);
            $pdf->SetX($L + 16);
            $pdf->SetFont('Helvetica', '', 9);
            $color($MUTED);
            $pdf->MultiCell($W - 16, 12, pdf_text(implode(' · ', $sub)), 0, 'L');
            $color($TEXT);
            $pdf->Ln(4);
        }
    }

    // ---- material
    if (!empty($opt['material'])) {
        $heading('Verbautes Material');
        if (!$mats) { $pdf->SetFont('Helvetica', '', 10); $pdf->Cell($W, 14, pdf_text('Noch kein Material eingetragen.'), 0, 1); }
        foreach ($mats as $i => $m) {
            $ensure(22);
            $y = $pdf->GetY();
            if ($i % 2 === 0) { $pdf->SetFillColor(244, 246, 245); }
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->SetXY($L, $y);
            $pdf->Cell(80, 16, pdf_text(SitePhotos::fmtQty($m['qty'], $m['unit']) ?: '-'), 0, 0, 'R', $i % 2 === 0);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->SetX($L + 80);
            $txt = '  ' . $m['text'] . ($m['serials'] ? '   SN ' . implode(', ', $m['serials']) : '');
            $pdf->MultiCell($W - 80, 16, pdf_text($txt), 0, 'L', $i % 2 === 0);
        }
    }

    // ---- history by day
    $heading('Verlauf');
    $events = [];
    foreach ($entries as $e) {
        $events[] = ['at' => $e['at'], 'e' => $e, 'done' => false];
        if ($e['kind'] === 'open' && $e['doneAt']) $events[] = ['at' => $e['doneAt'], 'e' => $e, 'done' => true];
    }
    usort($events, fn($a, $b) => strcmp($a['at'], $b['at']));
    if (!$events) { $pdf->SetFont('Helvetica', '', 10); $pdf->Cell($W, 14, pdf_text('Noch keine Einträge.'), 0, 1); }
    $day = '';
    $labels = ['work' => 'Arbeit', 'mat' => 'Material', 'open' => 'Offen', 'note' => 'Notiz', 'done' => 'Erledigt'];
    foreach ($events as $ev) {
        $e = $ev['e'];
        $d = $loc($ev['at'], 'Y-m-d');
        if ($d !== $day) {
            $ensure(60);
            $day = $d;
            $pdf->Ln(4);
            $pdf->SetFont('Helvetica', 'B', 11);
            $color($ACCENT);
            $wd = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'][(int)$loc($ev['at'], 'w')];
            $pdf->Cell($W, 16, pdf_text($wd . ', ' . $loc($ev['at'], 'd.m.Y')), 0, 1);
            $color($TEXT);
        }
        $kind = $ev['done'] ? 'done' : $e['kind'];
        $ensure(34);
        $y = $pdf->GetY();
        $pdf->SetFont('Helvetica', '', 9);
        $color($MUTED);
        $pdf->SetXY($L, $y);
        $pdf->Cell(34, 13, $loc($ev['at'], 'H:i'));
        $pdf->SetFont('Helvetica', 'B', 8);
        $color($KIND_RGB[$kind]);
        $pdf->Cell(86, 13, pdf_text(mb_strtoupper($labels[$kind]) . ($e['internal'] ? ' · INTERN' : '')));
        $pdf->SetFont('Helvetica', 'B', 10);
        $color($TEXT);
        $line = $e['text'];
        if (!$ev['done'] && $e['kind'] === 'mat' && $e['qty'] !== null) $line .= ' - ' . SitePhotos::fmtQty($e['qty'], $e['unit']);
        $pdf->MultiCell($W - 120, 13, pdf_text($line), 0, 'L');
        if (!$ev['done']) {
            $sub = array_filter([$e['serial'] ? 'SN ' . $e['serial'] : '', $e['kind'] === 'open' ? $e['assignee'] : '', $e['kind'] === 'open' && $e['due'] ? 'bis ' . date('d.m.Y', strtotime($e['due'])) : '', $e['note']]);
            if ($sub) {
                $pdf->SetX($L + 120);
                $pdf->SetFont('Helvetica', '', 9);
                $color($MUTED);
                $pdf->MultiCell($W - 120, 12, pdf_text(implode(' · ', $sub)), 0, 'L');
                $color($TEXT);
            }
            if (!empty($opt['photos'])) {
                $ids = array_values(array_filter($e['photoIds'], fn($id) => in_array($id, $photoIds, true)));
                $cols = 4;
                $tw = ($W - 120 - ($cols - 1) * 6) / $cols;
                foreach (array_chunk($ids, $cols) as $row) {
                    $ensure($tw * 0.75 + 8);
                    $y = $pdf->GetY() + 4;
                    foreach ($row as $i => $pid) {
                        $t = $sp->thumbnail($pid);
                        if (!$t) continue;
                        $info = @getimagesize($t);
                        if (!$info) continue;
                        $h = $tw * 0.75;
                        $s = min($tw / $info[0], $h / $info[1]);
                        $x = $L + 120 + $i * ($tw + 6);
                        $pdf->SetFillColor(233, 238, 247);
                        $pdf->Rect($x, $y, $tw, $h, 'F');
                        $pdf->Image($t, $x + ($tw - $info[0] * $s) / 2, $y + ($h - $info[1] * $s) / 2, $info[0] * $s, $info[1] * $s, 'JPG');
                    }
                    $pdf->SetY($y + $tw * 0.75 + 2);
                }
            }
        }
        $pdf->Ln(5);
    }

    $file = $sp->sitePath($site['folder'], 'Bauprotokoll_' . safe_segment($site['name'], 'Baustelle') . '.pdf');
    $pdf->Output('F', $file);
    return $file;
}
