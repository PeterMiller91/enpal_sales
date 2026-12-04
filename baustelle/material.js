/*
 * Schnellauswahl fürs Bauprotokoll: handelsübliches Elektro-Material und Wärmepumpen-Teile.
 * [Bezeichnung, Standard-Einheit]. Eigene Artikel merkt sich die App automatisch („Zuletzt verwendet“).
 */
window.MATERIAL = [
  { group: 'Mantelleitung NYM-J', items: [
    ['NYM-J 3×1,5 mm²', 'm'], ['NYM-J 3×2,5 mm²', 'm'], ['NYM-J 5×1,5 mm²', 'm'], ['NYM-J 5×2,5 mm²', 'm'],
    ['NYM-J 5×4 mm²', 'm'], ['NYM-J 5×6 mm²', 'm'], ['NYM-J 5×10 mm²', 'm'], ['NYM-J 5×16 mm²', 'm'],
    ['NYM-J 7×1,5 mm²', 'm'], ['NYM-O 2×1,5 mm²', 'm'], ['NYM-J 4×1,5 mm²', 'm'], ['NYM-J 4×2,5 mm²', 'm'],
  ] },
  { group: 'Erdkabel NYY-J', items: [
    ['NYY-J 3×1,5 mm²', 'm'], ['NYY-J 3×2,5 mm²', 'm'], ['NYY-J 5×1,5 mm²', 'm'], ['NYY-J 5×2,5 mm²', 'm'],
    ['NYY-J 5×4 mm²', 'm'], ['NYY-J 5×6 mm²', 'm'], ['NYY-J 5×10 mm²', 'm'], ['NYY-J 5×16 mm²', 'm'], ['NYY-J 5×25 mm²', 'm'],
  ] },
  { group: 'Gummi- & Steuerleitungen', items: [
    ['H07RN-F 3G1,5 mm²', 'm'], ['H07RN-F 3G2,5 mm²', 'm'], ['H07RN-F 5G1,5 mm²', 'm'], ['H07RN-F 5G2,5 mm²', 'm'],
    ['H07RN-F 5G4 mm²', 'm'], ['H07RN-F 5G6 mm²', 'm'], ['H05VV-F 3G1,5 mm²', 'm'],
    ['ÖLFLEX Classic 110 3G1,5 mm²', 'm'], ['ÖLFLEX Classic 110 5G1,5 mm²', 'm'], ['ÖLFLEX Classic 110 7G1,5 mm²', 'm'],
    ['LiYCY 2×0,75 mm²', 'm'], ['LiYCY 3×0,75 mm²', 'm'], ['LiYCY 4×0,75 mm²', 'm'], ['LiYY 2×0,75 mm²', 'm'], ['LiYY 4×0,5 mm²', 'm'],
  ] },
  { group: 'Fernmelde, Daten & Bus', items: [
    ['J-Y(St)Y 2×2×0,8', 'm'], ['J-Y(St)Y 4×2×0,8', 'm'], ['J-Y(St)Y 10×2×0,8', 'm'], ['A-2Y(L)2Y Erdkabel 2×2×0,8', 'm'],
    ['Verlegekabel Cat.7 S/FTP', 'm'], ['Patchkabel Cat.6', 'Stk'], ['Modbus-Leitung (2×2×0,5 geschirmt)', 'm'], ['KNX-Busleitung J-Y(St)Y 2×2×0,8', 'm'],
    ['Netzwerkdose Cat.6 AP', 'Stk'], ['RJ45-Stecker feldkonfektionierbar', 'Stk'],
  ] },
  { group: 'Einzeladern & Potenzialausgleich', items: [
    ['H07V-K 1×6 mm² grün-gelb', 'm'], ['H07V-K 1×10 mm² grün-gelb', 'm'], ['H07V-K 1×16 mm² grün-gelb', 'm'], ['H07V-K 1×25 mm² grün-gelb', 'm'],
    ['H07V-K 1×2,5 mm² (Verdrahtung)', 'm'], ['H07V-K 1×10 mm² schwarz/blau', 'm'], ['H07V-U 1×4 mm²', 'm'],
    ['Potenzialausgleichsschiene', 'Stk'], ['Erdungsschelle (Rohr)', 'Stk'], ['Erdungsbandschelle', 'Stk'], ['Banderder verzinkt 30×3,5', 'm'], ['Runderder 10 mm', 'm'],
  ] },
  { group: 'Leitungsschutzschalter (LS)', items: [
    ['LS-Schalter B10 1-polig', 'Stk'], ['LS-Schalter B13 1-polig', 'Stk'], ['LS-Schalter B16 1-polig', 'Stk'], ['LS-Schalter B20 1-polig', 'Stk'],
    ['LS-Schalter C16 1-polig', 'Stk'], ['LS-Schalter B16 3-polig', 'Stk'], ['LS-Schalter B20 3-polig', 'Stk'], ['LS-Schalter B25 3-polig', 'Stk'],
    ['LS-Schalter B32 3-polig', 'Stk'], ['LS-Schalter C16 3-polig', 'Stk'], ['LS-Schalter C20 3-polig', 'Stk'], ['LS-Schalter C25 3-polig', 'Stk'],
    ['LS-Schalter C32 3-polig', 'Stk'], ['LS-Schalter B40 3-polig', 'Stk'], ['LS-Schalter 1+N B16', 'Stk'], ['Hilfsschalter für LS', 'Stk'],
  ] },
  { group: 'FI-Schutzschalter (RCD)', items: [
    ['FI 40 A / 30 mA Typ A 4-polig', 'Stk'], ['FI 63 A / 30 mA Typ A 4-polig', 'Stk'], ['FI 40 A / 30 mA Typ F 4-polig', 'Stk'],
    ['FI 40 A / 30 mA Typ B 4-polig', 'Stk'], ['FI 63 A / 30 mA Typ B 4-polig', 'Stk'], ['FI 25 A / 30 mA Typ A 2-polig', 'Stk'],
    ['FI 40 A / 300 mA Typ A 4-polig', 'Stk'], ['FI/LS B16 30 mA Typ A 1+N', 'Stk'], ['FI/LS C16 30 mA Typ A 1+N', 'Stk'], ['FI/LS B16 30 mA 3+N', 'Stk'],
    ['AFDD Brandschutzschalter B16', 'Stk'],
  ] },
  { group: 'Überspannungsschutz', items: [
    ['Kombiableiter Typ 1+2 (3+NPE)', 'Stk'], ['Überspannungsableiter Typ 2 (3+NPE)', 'Stk'], ['Überspannungsableiter Typ 3 (Endgerät)', 'Stk'],
    ['Überspannungsschutz PV DC Typ 2', 'Stk'], ['Überspannungsschutz Datenleitung', 'Stk'],
  ] },
  { group: 'Sicherungen & Trenner', items: [
    ['Hauptschalter / Lasttrennschalter 3-polig 63 A', 'Stk'], ['Lasttrennschalter 3-polig 40 A', 'Stk'], ['Reparaturschalter 3-polig AP IP65', 'Stk'],
    ['Revisionsschalter 4-polig AP IP65', 'Stk'], ['NEOZED D02 Sicherungssockel 3-polig', 'Stk'], ['NEOZED Schmelzeinsatz D02 35 A', 'Stk'],
    ['NEOZED Schmelzeinsatz D02 50 A', 'Stk'], ['NEOZED Schmelzeinsatz D02 63 A', 'Stk'], ['SLS-Schalter selektiv 35 A 3-polig', 'Stk'],
    ['SLS-Schalter selektiv 50 A 3-polig', 'Stk'], ['SLS-Schalter selektiv 63 A 3-polig', 'Stk'], ['NH00 Sicherungseinsatz 63 A', 'Stk'],
    ['NH-Trennleiste NH00', 'Stk'], ['Hauptleitungsabzweigklemme', 'Stk'],
  ] },
  { group: 'Zählerschrank & Verteiler', items: [
    ['Zählerschrank komplett (1 Zählerplatz)', 'Stk'], ['Zählerschrank komplett (2 Zählerplätze)', 'Stk'], ['Zählerplatz eHZ (3.HZ-Steckklemme)', 'Stk'],
    ['Zählerplatz Dreipunkt', 'Stk'], ['APZ-Feld (Raum für Zusatzanwendungen)', 'Stk'], ['RfZ-Feld / Verteilerfeld', 'Stk'],
    ['Unterverteilung AP 1-reihig', 'Stk'], ['Unterverteilung AP 2-reihig', 'Stk'], ['Unterverteilung AP 3-reihig', 'Stk'], ['Unterverteilung AP 4-reihig', 'Stk'],
    ['Kleinverteiler AP IP65 (8 TE)', 'Stk'], ['Kleinverteiler AP IP65 (12 TE)', 'Stk'], ['Hutschiene 35 mm', 'm'],
    ['Phasenschiene 3-polig (12 TE)', 'Stk'], ['Phasenschiene 3-polig Meterware', 'm'], ['Phasenschiene 1-polig', 'Stk'], ['Phasenschienen-Endkappe', 'Stk'],
    ['N-Klemmenblock', 'Stk'], ['PE-Klemmenblock', 'Stk'], ['Abdeckstreifen 12 TE', 'Stk'], ['Hauptleitungsklemme 35 mm²', 'Stk'],
    ['Plombierkappe / Plombe', 'Stk'], ['Berührungsschutz (Zählerplatz)', 'Stk'],
  ] },
  { group: 'Schütze, Relais & Steuerung', items: [
    ['Installationsschütz 25 A 2S2Ö', 'Stk'], ['Installationsschütz 25 A 4S', 'Stk'], ['Installationsschütz 40 A 4S', 'Stk'], ['Installationsschütz 63 A 4S', 'Stk'],
    ['Koppelrelais 230 V', 'Stk'], ['Koppelrelais 24 V', 'Stk'], ['Hutschienen-Netzteil 24 V', 'Stk'], ['Zeitrelais', 'Stk'], ['Treppenlichtautomat', 'Stk'],
    ['Rundsteuerempfänger / Steuerbox (§14a)', 'Stk'], ['EVU-Sperrschütz', 'Stk'], ['SG-Ready Relais', 'Stk'], ['Fernwirkklemme / Kommunikationsklemme', 'Stk'],
  ] },
  { group: 'Zähler & Messen', items: [
    ['Energiezähler MID 3-phasig direkt 65 A', 'Stk'], ['Energiezähler MID 1-phasig', 'Stk'], ['Wärmepumpen-Zähler (separat)', 'Stk'],
    ['Smart Meter / Energiemanager (Hutschiene)', 'Stk'], ['Stromwandler 100/5 A', 'Stk'], ['Modbus-Zähler 3-phasig', 'Stk'],
  ] },
  { group: 'Klemmen & Verbinder', items: [
    ['WAGO 221-412 (2-Leiter)', 'Stk'], ['WAGO 221-413 (3-Leiter)', 'Stk'], ['WAGO 221-415 (5-Leiter)', 'Stk'], ['WAGO 221-612 (6 mm²)', 'Stk'],
    ['WAGO 2273-204 Steckklemme', 'Stk'], ['Reihenklemme 2,5 mm²', 'Stk'], ['Reihenklemme 4 mm²', 'Stk'], ['Reihenklemme 6 mm²', 'Stk'],
    ['Reihenklemme 10 mm²', 'Stk'], ['Reihenklemme 16 mm²', 'Stk'], ['Schutzleiterklemme 2,5 mm²', 'Stk'], ['Schutzleiterklemme 10 mm²', 'Stk'],
    ['Endwinkel / Endhalter', 'Stk'], ['Aderendhülsen Sortiment', 'Pkg'], ['Aderendhülse 2,5 mm²', 'Stk'], ['Aderendhülse 10 mm²', 'Stk'],
    ['Kabelschuh Cu 10 mm² M8', 'Stk'], ['Kabelschuh Cu 16 mm² M8', 'Stk'], ['Kabelschuh Cu 25 mm² M10', 'Stk'], ['Stoßverbinder', 'Stk'],
    ['Lüsterklemme', 'Stk'], ['Gießharz-Muffe (Erdkabel)', 'Stk'],
  ] },
  { group: 'Dosen & Verschraubungen', items: [
    ['Abzweigdose AP IP65 (100×100)', 'Stk'], ['Abzweigdose AP IP65 (150×110)', 'Stk'], ['Feuchtraum-Abzweigdose mit Klemmen', 'Stk'],
    ['Unterputzdose', 'Stk'], ['Hohlwanddose', 'Stk'], ['Geräteverbindungsdose', 'Stk'],
    ['Kabelverschraubung M16', 'Stk'], ['Kabelverschraubung M20', 'Stk'], ['Kabelverschraubung M25', 'Stk'], ['Kabelverschraubung M32', 'Stk'],
    ['Gegenmutter M20', 'Stk'], ['Gegenmutter M25', 'Stk'], ['Blindstopfen', 'Stk'],
  ] },
  { group: 'Verlegung & Befestigung', items: [
    ['Installationsrohr starr M20', 'm'], ['Installationsrohr starr M25', 'm'], ['Installationsrohr starr M32', 'm'],
    ['Wellrohr flexibel M20', 'm'], ['Wellrohr flexibel M25', 'm'], ['Wellrohr flexibel M32', 'm'], ['Kabelschutzrohr Erdverlegung DN50', 'm'],
    ['Kabelschutzrohr Erdverlegung DN63', 'm'], ['Kabelkanal 15×15', 'm'], ['Kabelkanal 40×60', 'm'], ['Kabelkanal 60×110', 'm'],
    ['Kabelrinne / Gitterrinne', 'm'], ['Rohrschelle / Klemmschelle M20', 'Stk'], ['Rohrschelle / Klemmschelle M25', 'Stk'], ['Nagelschelle', 'Stk'],
    ['Kabelschelle verzinkt', 'Stk'], ['Kabelbinder UV-beständig', 'Pkg'], ['Sammelhalter / Kabelhalter', 'Stk'],
    ['Dübel & Schrauben', 'Pkg'], ['Gewindestange / Montageschiene', 'm'], ['Kabelmarkierer / Beschriftung', 'Pkg'],
  ] },
  { group: 'Wand- & Brandschutz', items: [
    ['Wanddurchführung DN 100', 'Stk'], ['Wanddurchführung DN 125', 'Stk'], ['Mauerkragen / Rohrmanschette', 'Stk'], ['Kernbohrung', 'Stk'],
    ['Brandschutzmanschette', 'Stk'], ['Brandschutzschott / -kitt', 'Stk'], ['Brandschutzschaum', 'Stk'], ['PU-Schaum', 'Stk'],
    ['Silikon / Dichtmasse', 'Stk'], ['Gips / Mörtel zum Verschließen', 'kg'],
  ] },
  { group: 'Schalter & Steckdosen', items: [
    ['Schuko-Steckdose AP IP44', 'Stk'], ['Schuko-Steckdose UP', 'Stk'], ['Doppelsteckdose AP IP44', 'Stk'], ['CEE-Steckdose 16 A 5-polig', 'Stk'],
    ['CEE-Steckdose 32 A 5-polig', 'Stk'], ['CEE-Stecker 16 A 5-polig', 'Stk'], ['Ausschalter AP IP44', 'Stk'], ['Wechselschalter AP IP44', 'Stk'],
    ['Kontrollschalter', 'Stk'], ['Feuchtraum-Wannenleuchte LED', 'Stk'],
  ] },
  { group: 'Kleinmaterial & Verbrauch', items: [
    ['Isolierband', 'Rolle'], ['Schrumpfschlauch Sortiment', 'Pkg'], ['Schrumpfschlauch 12/4', 'm'], ['Spiralband', 'm'],
    ['Warnband Erdkabel', 'm'], ['Kabelsand', 'm³'], ['Kontaktspray', 'Stk'], ['Montagematerial pauschal', 'pauschal'], ['Kleinmaterial pauschal', 'pauschal'],
  ] },
  { group: 'Wärmepumpe & Hydraulik', items: [
    ['Außeneinheit Wärmepumpe', 'Stk'], ['Inneneinheit / Hydrobox', 'Stk'], ['Warmwasserspeicher', 'Stk'], ['Pufferspeicher', 'Stk'],
    ['Kältemittelleitung 1/4" + 1/2"', 'm'], ['Kältemittelleitung 3/8" + 5/8"', 'm'], ['Kondensatleitung', 'm'], ['Kondensatpumpe', 'Stk'],
    ['Sockel / Fundament', 'Stk'], ['Wandkonsole Außeneinheit', 'Stk'], ['Schwingungsdämpfer', 'Satz'], ['Hydraulikleitung (Verbundrohr)', 'm'],
    ['Heizungsrohr Kupfer 22 mm', 'm'], ['Heizungsrohr Kupfer 28 mm', 'm'], ['Rohrisolierung', 'm'], ['Umwälzpumpe', 'Stk'],
    ['Ausdehnungsgefäß', 'Stk'], ['Schmutzfänger / Magnetitabscheider', 'Stk'], ['Kugelhahn', 'Stk'], ['Sicherheitsgruppe', 'Stk'],
    ['Heizungswasser / Füllwasser aufbereitet', 'l'], ['Außentemperaturfühler', 'Stk'], ['Vorlauffühler', 'Stk'], ['Kältemittel nachgefüllt', 'kg'],
  ] },
];
