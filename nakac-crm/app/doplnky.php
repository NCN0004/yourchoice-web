<?php
// Doplnky: aktualizácia databázy, nastavenia, automatické úlohy, upozornenia, e-maily

const DB_VERZIA = 22;

function nast(string $k, string $def = ''): string {
  static $c = null;
  if ($c === null) $c = q('SELECT kluc, hodnota FROM nastavenie')->fetchAll(PDO::FETCH_KEY_PAIR);
  return array_key_exists($k, $c) ? (string)$c[$k] : $def;
}
function nast_uloz(string $k, string $v): void {
  q('INSERT INTO nastavenie (kluc,hodnota) VALUES (?,?) ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota)', [$k, $v]);
}

// jednorazová úprava databázy pri novej verzii programu
function migruj(): void {
  $v = (int)(q('SELECT hodnota FROM nastavenie WHERE kluc="db_verzia"')->fetchColumn() ?: 1);
  if ($v >= DB_VERZIA) return;
  if ($v < 2) {
    db()->exec('ALTER TABLE uloha ADD COLUMN IF NOT EXISTS kluc VARCHAR(80) NULL, ADD COLUMN IF NOT EXISTS poznamka TEXT NULL, ADD COLUMN IF NOT EXISTS vytvorene DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
    try { db()->exec('ALTER TABLE uloha ADD UNIQUE KEY uloha_kluc (kluc)'); } catch (Throwable $e) {}
    db()->exec('ALTER TABLE cennik_polozka ADD COLUMN IF NOT EXISTS podujatie_id INT NULL');
    foreach (['emaily_zapnute' => '0', 'smtp_host' => '', 'smtp_port' => '465', 'smtp_user' => 'crm@nakac.sk', 'smtp_heslo' => '', 'prijem_kluc' => bin2hex(random_bytes(16)), 'cron_kluc' => bin2hex(random_bytes(12)), 'ranny_prehlad' => '0'] as $k => $d)
      q('INSERT IGNORE INTO nastavenie (kluc,hodnota) VALUES (?,?)', [$k, $d]);
  }
  if ($v < 3) {
    db()->exec('ALTER TABLE kontakt ADD COLUMN IF NOT EXISTS se_odoslane DATETIME NULL');
    foreach (['se_user' => '', 'se_kluc' => '', 'se_zoznam' => '', 'se_zoznamy' => '[]', 'se_auto' => '0'] as $k => $d) q('INSERT IGNORE INTO nastavenie (kluc,hodnota) VALUES (?,?)', [$k, $d]);
  }
  if ($v < 4) foreach (['report_komu' => 'igor@nakac.sk, miro@nakac.sk', 'report_zapnuty' => '1', 'report_posledny' => date('o-W')] as $k => $d) q('INSERT IGNORE INTO nastavenie (kluc,hodnota) VALUES (?,?)', [$k, $d]); // prvý report až budúci pondelok
  if ($v < 5) { // upratanie histórie: staré roky (podujatia do 2024) a minulé objednávky za 0 € = vybavené
    $rok = "COALESCE(YEAR(p.datum), CAST(RIGHT(TRIM(p.nazov),4) AS UNSIGNED))";
    $suma = "COALESCE((SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id),0)";
    $a = q("UPDATE faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN podujatie p ON p.id=o.podujatie_id SET f.zaplatena=COALESCE(f.splatnost,f.vystavena,p.datum,CONCAT($rok,'-12-31')) WHERE f.zaplatena IS NULL AND $rok <= 2024")->rowCount();
    $b = q("UPDATE objednavka o JOIN podujatie p ON p.id=o.podujatie_id SET o.stav='zaplatena' WHERE o.stav IN ('nova','potvrdena','fakturovana') AND $rok <= 2024")->rowCount();
    $c = q("UPDATE objednavka o JOIN podujatie p ON p.id=o.podujatie_id SET o.stav='zaplatena' WHERE o.stav IN ('nova','potvrdena') AND $suma = 0 AND COALESCE(p.datum, CONCAT($rok,'-06-30')) < CURDATE()")->rowCount();
    q("INSERT INTO aktivita (objekt,objekt_id,akcia,detail) VALUES ('system',0,'upratanie histórie',?)", ["objednávky do 2024 → zaplatená: $b, faktúry do 2024 → uhradené: $a, minulé objednávky za 0 € → zaplatená: $c"]);
  }
  if ($v < 6) { // faktúry: nulové (okrem budúcich podujatí) a celý rok 2025 = uhradené
    $rok = "COALESCE(YEAR(p.datum), CAST(RIGHT(TRIM(p.nazov),4) AS UNSIGNED))";
    $kde = "f.zaplatena IS NULL AND (($rok = 2025) OR (COALESCE(f.suma_s_dph,0) = 0 AND COALESCE(p.datum, CONCAT($rok,'-06-30')) <= CURDATE()))";
    $ids = q("SELECT DISTINCT o.id FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN podujatie p ON p.id=o.podujatie_id WHERE f.zrusena IS NULL AND $kde")->fetchAll(PDO::FETCH_COLUMN);
    $a = q("UPDATE faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN podujatie p ON p.id=o.podujatie_id SET f.zaplatena=COALESCE(f.splatnost,f.vystavena,p.datum,CONCAT($rok,'-12-31')) WHERE $kde")->rowCount();
    $b = 0;
    foreach ($ids as $oid) if (!q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zaplatena IS NULL AND zrusena IS NULL', [$oid])->fetchColumn()) $b += q("UPDATE objednavka SET stav='zaplatena' WHERE id=? AND stav NOT IN ('zrusena','stornovana','nefakturovat','zaplatena')", [$oid])->rowCount();
    q("INSERT INTO aktivita (objekt,objekt_id,akcia,detail) VALUES ('system',0,'upratanie faktúr',?)", ["nulové a 2025 faktúry → uhradené: $a, objednávky → zaplatená: $b"]);
  }
  if ($v < 7) { // objednávky z roku 2025 bez faktúry = zaplatené
    $rok = "COALESCE(YEAR(p.datum), CAST(RIGHT(TRIM(p.nazov),4) AS UNSIGNED))";
    $a = q("UPDATE objednavka o JOIN podujatie p ON p.id=o.podujatie_id SET o.stav='zaplatena' WHERE o.stav IN ('nova','potvrdena','fakturovana') AND $rok = 2025")->rowCount();
    q("INSERT INTO aktivita (objekt,objekt_id,akcia,detail) VALUES ('system',0,'upratanie objednávok 2025',?)", ["objednávky 2025 → zaplatená: $a"]);
  }
  if ($v < 8) { // náklady časopisov 2023–2025 (z tabuliek Kalkulácie časopisy 2023 a Časopis 2024-25 zisk)
    $N = ['01/2023' => [0, 634.84, 105, 60], '03/2023' => [1440, 607.70, 279, 60], '09/2023' => [3414, 546.37, 225, 0], '01/2024' => [1740, 563.65, 340, 0],
          '03/2024' => [1330, 509.12, 350, 0], '09/2024' => [2025, 478.67, 400, 0], '01/2025' => [1870, 583, 495, 0], '03/2025' => [1165, 503.43, 330, 0]];
    $n = 0;
    foreach ($N as $c => [$t, $d, $g, $gr]) {
      $pid = (int)q('SELECT id FROM podujatie WHERE nazov=?', ["Kam po strednej $c"])->fetchColumn();
      if (!$pid || q('SELECT 1 FROM naklad WHERE podujatie_id=?', [$pid])->fetchColumn()) continue;
      foreach ([['Tlač časopisu', 'tlac', $t, null], ['Distribúcia časopisu', 'distribucia', $d, null], ['Grafik', 'ine', $g, 'Michal Kozelský'], ['Grafické práce', 'ine', $gr, null]] as [$pol, $kat, $sum, $dod])
        if ($sum > 0) { q('INSERT INTO naklad (podujatie_id,polozka,kategoria,cena_bez_dph,dodavatel,zaplatene) VALUES (?,?,?,?,?,1)', [$pid, $pol, $kat, $sum, $dod]); $n++; }
    }
    q("INSERT INTO aktivita (objekt,objekt_id,akcia,detail) VALUES ('system',0,'náklady časopisov',?)", ["pridané položky nákladov: $n"]);
  }
  if ($v < 9) { // náklady časopisov 03/2026 a 09/2026 (uhradené) + úloha pre Luciu na 09/2025 a 01/2026
    $N = ['03/2026' => [['Tlač časopisu', 'tlac', 1060, 5, '2ip Printing Solutions s.r.o.'], ['Distribúcia časopisu', 'distribucia', 525.94, 23, 'Mediaprint - Kapa Pressegrosso, a.s.']],
          '09/2026' => [['Tlač časopisu', 'tlac', 2395.00, 5, null], ['Rozosielanie časopisu', 'distribucia', 509.72, 23, null], ['Distribúcia časopisu', 'distribucia', 463.06, 23, 'Press Perego'], ['Grafik', 'ine', 675, 0, 'Michal Kozelský']]];
    $n = 0;
    foreach ($N as $c => $pol) {
      $pid = (int)q('SELECT id FROM podujatie WHERE nazov=?', ["Kam po strednej $c"])->fetchColumn();
      if (!$pid || q('SELECT 1 FROM naklad WHERE podujatie_id=?', [$pid])->fetchColumn()) continue;
      foreach ($pol as [$nz, $kat, $sum, $dph, $dod]) { q('INSERT INTO naklad (podujatie_id,polozka,kategoria,cena_bez_dph,sadzba_dph,dodavatel,zaplatene) VALUES (?,?,?,?,?,?,1)', [$pid, $nz, $kat, $sum, $dph, $dod]); $n++; }
    }
    $lu = q("SELECT id FROM pouzivatel WHERE meno LIKE 'Luci%' OR email LIKE 'luci%' ORDER BY id LIMIT 1")->fetchColumn() ?: null;
    foreach (['09/2025', '01/2026'] as $c) {
      $pid = (int)q('SELECT id FROM podujatie WHERE nazov=?', ["Kam po strednej $c"])->fetchColumn() ?: null;
      q('INSERT IGNORE INTO uloha (kluc,nazov,pouzivatel_id,podujatie_id,termin,poznamka) VALUES (?,?,?,?,?,?)', ["naklady-casopis-$c", ($lu ? '' : 'Lucia: ') . "Doplniť náklady časopisu Kam po strednej $c (tlač, distribúcia, grafik)", $lu, $pid, '2026-12-10', 'Otvorte podujatie → záložka Náklady → + Pridať náklad. Zdroj: faktúry od tlačiarne, distribúcie a grafika.']);
    }
    q("INSERT INTO aktivita (objekt,objekt_id,akcia,detail) VALUES ('system',0,'náklady časopisov 2026',?)", ["pridané položky nákladov: $n, úlohy pre Luciu: 2"]);
  }
  if ($v < 10) { // fakulta môže objednávať samostatne, aj keď patrí pod univerzitu
    if (!q("SHOW COLUMNS FROM organizacia LIKE 'samostatne'")->fetch()) q('ALTER TABLE organizacia ADD samostatne TINYINT(1) NOT NULL DEFAULT 0 AFTER nadradena_id');
  }
  if ($v < 11) { // rektoráty pod svoju univerzitu (ak univerzita v CRM nie je, vytvorí sa)
    $skr = ['uk' => 'univerzita komenskeho v bratislave', 'ukba' => 'univerzita komenskeho v bratislave', 'stu' => 'slovenska technicka univerzita v bratislave', 'vut' => 'vysoke uceni technicke v brne', 'muni' => 'masarykova univerzita', 'utb' => 'univerzita tomase bati ve zline', 'upjs' => 'univerzita pavla jozefa safarika v kosiciach', 'uniza' => 'zilinska univerzita v ziline', 'tuzvo' => 'technicka univerzita vo zvolene', 'ukf' => 'univerzita konstantina filozofa v nitre', 'umb' => 'univerzita mateja bela v banskej bystrici'];
    $plne = ['vysoke uceni technicke v brne' => 'Vysoké učení technické v Brně', 'univerzita komenskeho v bratislave' => 'Univerzita Komenského v Bratislave', 'slovenska technicka univerzita v bratislave' => 'Slovenská technická univerzita v Bratislave', 'masarykova univerzita' => 'Masarykova univerzita'];
    $uni = q("SELECT g.id, g.nazov, (SELECT COUNT(*) FROM objednavka WHERE organizacia_id=g.id) obj FROM organizacia g WHERE g.typ='vysoka_skola' AND g.nadradena_id IS NULL AND g.nazov NOT LIKE '%rektor%' AND g.nazov NOT LIKE '%fakult%'")->fetchAll();
    $rek = q("SELECT id, nazov, mesto, stat, kraj_id FROM organizacia WHERE nazov LIKE '%rektor%' AND nadradena_id IS NULL")->fetchAll();
    $log = [];
    foreach ($rek as $r) {
      $k = trim(preg_replace('~\b(rektorat|brno|praha|bratislava)\b~', ' ', nazov_kluc($r['nazov']))); $k = trim(preg_replace('~\s+~', ' ', $k));
      foreach (explode(' ', $k) as $t) if (isset($skr[$t])) { $k = $skr[$t]; break; }
      $k = $skr[$k] ?? $k; if ($k === '') continue;
      $best = null;
      foreach ($uni as $u) { $uk = nazov_kluc($u['nazov']); if ($uk === $k || str_starts_with($uk, $k . ' ') || str_starts_with($k, $uk . ' ')) if (!$best || $u['obj'] > $best['obj']) $best = $u; }
      if (!$best) {
        $nm = $plne[$k] ?? trim(preg_replace('~[\s,–-]*rektor[áa]t[\s,–-]*~iu', ' ', $r['nazov']));
        q("INSERT INTO organizacia (nazov,typ,mesto,stat,kraj_id) VALUES (?,'vysoka_skola',?,?,?)", [$nm, $r['mesto'], $r['stat'] ?: 'SK', $r['kraj_id']]);
        $best = ['id' => (int)db()->lastInsertId(), 'nazov' => $nm, 'obj' => 0]; $uni[] = $best; $log[] = "nová univerzita: $nm";
      }
      q("UPDATE organizacia SET nadradena_id=?, typ='fakulta' WHERE id=?", [$best['id'], $r['id']]);
      $log[] = $r['nazov'] . ' → ' . $best['nazov'];
    }
    q("INSERT INTO aktivita (objekt,objekt_id,akcia,detail) VALUES ('system',0,'rektoráty pod univerzitu',?)", [implode('; ', $log) ?: 'nič']);
  }
  if ($v < 12) { // pozvánky do CRM – používateľ si heslo nastaví sám cez jednorazový odkaz
    if (!q("SHOW COLUMNS FROM pouzivatel LIKE 'pozvanka_token'")->fetch()) q('ALTER TABLE pouzivatel ADD pozvanka_token CHAR(64) NULL, ADD pozvanka_do DATETIME NULL');
  }
  if ($v < 13) { // rola „Všetko vidí, nič nemení“ (napr. spoločník)
    q("ALTER TABLE pouzivatel MODIFY rola ENUM('admin','obchod','prehliadanie','citatel') NOT NULL DEFAULT 'prehliadanie'");
  }
  if ($v < 14) { // úloha môže mať zoznam konkrétnych kariet na prejdenie (klienti, objednávky, nezaplatené faktúry)
    db()->exec('ALTER TABLE uloha ADD COLUMN IF NOT EXISTS zoznam TEXT NULL');
  }
  if ($v < 15) { // číslo časopisu: počet strán
    db()->exec('ALTER TABLE podujatie ADD COLUMN IF NOT EXISTS pocet_stran INT NULL');
  }
  if ($v < 22) { // úlohy: stav, pripomienka, poznámky · faktúry: čiastočná úhrada a suma dokladu v SuperFaktúre
    db()->exec("ALTER TABLE uloha ADD COLUMN IF NOT EXISTS stav VARCHAR(20) NOT NULL DEFAULT 'nova', ADD COLUMN IF NOT EXISTS pripomenut DATETIME NULL");
    db()->exec("UPDATE uloha SET stav='hotovo' WHERE hotovo IS NOT NULL");
    db()->exec("CREATE TABLE IF NOT EXISTS uloha_poznamka (id INT AUTO_INCREMENT PRIMARY KEY, uloha_id INT NOT NULL, pouzivatel_id INT NULL, text TEXT NOT NULL, vytvorene DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (uloha_id), FOREIGN KEY (uloha_id) REFERENCES uloha(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci");
    db()->exec("ALTER TABLE faktura ADD COLUMN IF NOT EXISTS zostava DECIMAL(10,2) NULL, ADD COLUMN IF NOT EXISTS sf_suma DECIMAL(10,2) NULL");
  }
  if ($v < 21) { // „Záujem / rezervácia“ – nerráta sa do tržieb, kým klient nepošle objednávku
    db()->exec("ALTER TABLE objednavka MODIFY stav ENUM('nova','potvrdena','fakturovana','zaujem','zaplatena','zrusena','stornovana','nefakturovat') NOT NULL DEFAULT 'nova'");
    try { db()->exec("CREATE OR REPLACE VIEW vysledok_podujatia AS SELECT p.id, p.nazov, p.rocnik, p.projekt_id, p.kapacita, COALESCE(pr.prijmy,0) AS prijmy, COALESCE(n.naklady,0) AS naklady, COALESCE(pr.prijmy,0) - COALESCE(n.naklady,0) AS zisk, COALESCE(pr.predane,0) AS predane FROM podujatie p LEFT JOIN (SELECT o.podujatie_id, COUNT(DISTINCT o.id) predane, SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) prijmy FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.stav NOT IN ('zrusena','stornovana','zaujem') GROUP BY o.podujatie_id) pr ON pr.podujatie_id=p.id LEFT JOIN (SELECT podujatie_id, SUM(cena_bez_dph) naklady FROM naklad WHERE plan=0 GROUP BY podujatie_id) n ON n.podujatie_id=p.id"); } catch (Throwable $e) { error_log('CRM view: ' . $e->getMessage()); }
  }
  if ($v < 20) { // hromadná objednávka (balík miest): jedna objednávka klienta na viac podujatí, jedna faktúra
    db()->exec("CREATE TABLE IF NOT EXISTS balik (id INT AUTO_INCREMENT PRIMARY KEY, cislo VARCHAR(20) NULL, organizacia_id INT NOT NULL, nazov VARCHAR(190) NOT NULL, vytvorene DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci");
    db()->exec("ALTER TABLE objednavka ADD COLUMN IF NOT EXISTS balik_id INT NULL, ADD INDEX IF NOT EXISTS (balik_id)");
  }
  if ($v < 19) db()->exec("ALTER TABLE objednavka MODIFY stav ENUM('nova','potvrdena','fakturovana','zaplatena','zrusena','stornovana','nefakturovat') NOT NULL DEFAULT 'nova'"); // „Nefakturuje sa“ (napr. partner, barter, 0 €)
  if ($v < 18) { // skutočný dátum prijatia objednávky (pri importe z tabuľky sa doteraz dopĺňal dátum podujatia)
    db()->exec("ALTER TABLE objednavka ADD COLUMN IF NOT EXISTS prijata DATE NULL");
    db()->exec("UPDATE objednavka SET prijata=DATE(vytvorene) WHERE prijata IS NULL AND zdroj IN ('nakac','rucne')");
    db()->exec("UPDATE objednavka o JOIN podujatie p ON p.id=o.podujatie_id SET o.prijata=DATE(o.vytvorene) WHERE o.prijata IS NULL AND o.zdroj='import' AND DATE(o.vytvorene)<>COALESCE(p.datum,'1900-01-01') AND DATE(o.vytvorene)<=CURDATE() AND TIME(o.vytvorene)<>'12:00:00'");
    foreach (q("SELECT id, poznamka FROM objednavka WHERE poznamka LIKE '%formulára nakac.sk%'")->fetchAll() as $x) // „Objednávka z formulára nakac.sk 3. 12. 2026 …“ = deň, keď objednávka prišla
      if (preg_match('~nakac\.sk\D{0,5}(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})~u', $x['poznamka'], $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) q('UPDATE objednavka SET prijata=? WHERE id=?', [sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]), $x['id']]);
  }
  if ($v < 17) { // faktúra zmazaná/stornovaná v SuperFaktúre + objednávka „stornovaná – nefakturuje sa“
    db()->exec("ALTER TABLE faktura ADD COLUMN IF NOT EXISTS zrusena DATETIME NULL, ADD COLUMN IF NOT EXISTS zrusena_dovod VARCHAR(60) NULL");
    db()->exec("ALTER TABLE objednavka MODIFY stav ENUM('nova','potvrdena','fakturovana','zaplatena','zrusena','stornovana') NOT NULL DEFAULT 'nova'");
  }
  if ($v < 16) { // doklady zo SuperFaktúry: druh dokladu, odkaz na PDF, odoslanie klientovi, väzba daňového dokladu na zálohovú
    db()->exec("ALTER TABLE faktura ADD COLUMN IF NOT EXISTS typ VARCHAR(20) NOT NULL DEFAULT 'faktura', ADD COLUMN IF NOT EXISTS sf_token VARCHAR(64) NULL, ADD COLUMN IF NOT EXISTS odoslana DATETIME NULL, ADD COLUMN IF NOT EXISTS zaloha_id INT NULL");
    db()->exec("UPDATE faktura SET typ='zalohova' WHERE cislo LIKE 'ZAL%'");
  }
  nast_uloz('db_verzia', (string)DB_VERZIA);
}

// automatické úlohy – vytvoria sa iba raz (podľa kľúča)
function uloha_auto(string $kluc, string $nazov, ?string $termin, array $vaz = []): void {
  q('INSERT IGNORE INTO uloha (kluc,nazov,termin,automaticka,objednavka_id,podujatie_id,organizacia_id) VALUES (?,?,?,1,?,?,?)',
    [$kluc, mb_substr($nazov, 0, 255), $termin, $vaz['obj'] ?? null, $vaz['pod'] ?? null, $vaz['org'] ?? null]);
}
function ulohy_generuj(): void {
  if (($_SESSION['ulohy_gen'] ?? 0) > time() - 600) return; // najviac raz za 10 minút
  $_SESSION['ulohy_gen'] = time();
  // vybavené automatické úlohy sa uzavrú samy
  q("UPDATE uloha u JOIN objednavka o ON o.id=u.objednavka_id SET u.hotovo=NOW() WHERE u.hotovo IS NULL AND u.kluc LIKE 'potvrdit-%' AND o.stav<>'nova'");
  q("UPDATE uloha u JOIN faktura f ON u.kluc=CONCAT('upomienka-', f.id) SET u.hotovo=NOW() WHERE u.hotovo IS NULL AND (f.zaplatena IS NOT NULL OR f.zrusena IS NOT NULL)");
  // 14 dní pred uzávierkou podujatia / čísla časopisu
  foreach (q("SELECT id, nazov, uzavierka FROM podujatie WHERE uzavierka IS NOT NULL AND uzavierka BETWEEN CURDATE() AND CURDATE() + INTERVAL 14 DAY")->fetchAll() as $p)
    uloha_auto('uzavierka-' . $p['id'], 'Uzávierka ' . $p['nazov'] . ' – pripomenúť klientom podklady', $p['uzavierka'], ['pod' => $p['id']]);
  // 3 dni pred podujatím: skontrolovať prípravu
  foreach (q("SELECT id, nazov, datum FROM podujatie WHERE druh='podujatie' AND datum BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY")->fetchAll() as $p)
    uloha_auto('priprava-' . $p['id'], 'Pripraviť ' . $p['nazov'] . ' – plán stánkov, menovky, brigádnici', date('Y-m-d', strtotime($p['datum'] . ' -3 days')), ['pod' => $p['id']]);
  // nové objednávky čakajúce na potvrdenie
  foreach (q("SELECT o.id, o.cislo, g.nazov, o.organizacia_id FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.stav='nova' AND o.zdroj='nakac'")->fetchAll() as $o)
    uloha_auto('potvrdit-' . $o['id'], 'Potvrdiť objednávku ' . $o['cislo'] . ' – ' . $o['nazov'], date('Y-m-d'), ['obj' => $o['id'], 'org' => $o['organizacia_id']]);
  // faktúry po splatnosti
  foreach (q("SELECT f.id, f.cislo, f.objednavka_id, g.nazov, o.organizacia_id FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id WHERE f.zrusena IS NULL AND f.zaplatena IS NULL AND f.splatnost < CURDATE()")->fetchAll() as $f)
    uloha_auto('upomienka-' . $f['id'], 'Upomienka – faktúra ' . ($f['cislo'] ?: '') . ' – ' . $f['nazov'], date('Y-m-d'), ['obj' => $f['objednavka_id'], 'org' => $f['organizacia_id']]);
  report_ak_treba();
  se_auto();
}

// počty pre zvonček v hlavičke
function upozornenia(): array {
  $u = user();
  return [
    'nove' => (int)q("SELECT COUNT(*) FROM objednavka WHERE stav='nova'")->fetchColumn(),
    'po_splatnosti' => (int)q('SELECT COUNT(*) FROM faktura WHERE zrusena IS NULL AND zaplatena IS NULL AND splatnost < CURDATE()')->fetchColumn(),
    'ulohy' => (int)q('SELECT COUNT(*) FROM uloha WHERE hotovo IS NULL AND (termin <= CURDATE() OR pripomenut <= NOW()) AND (pouzivatel_id IS NULL OR pouzivatel_id=?)', [$u['id'] ?? 0])->fetchColumn(),
  ];
}

// jednoduché odoslanie e-mailu cez SMTP (SSL, port 465) – iba ak je to v Nastaveniach zapnuté
function posli_email(string $komu, string $predmet, string $text, string $html = ''): bool {
  if (nast('emaily_zapnute') !== '1' || nast('smtp_host') === '' || nast('smtp_heslo') === '') return false;
  $host = nast('smtp_host'); $port = (int)nast('smtp_port', '465'); $user = nast('smtp_user', 'crm@nakac.sk');
  $s = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port, $en, $es, 15);
  if (!$s) { error_log("CRM e-mail: $es"); return false; }
  $r = function () use ($s) { $o = ''; while (($l = fgets($s, 515)) !== false) { $o .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $o; };
  $w = function (string $c) use ($s, $r) { fwrite($s, $c . "\r\n"); return $r(); };
  $r(); $w('EHLO crm.nakac.sk');
  if ($port === 587) { $w('STARTTLS'); stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT); $w('EHLO crm.nakac.sk'); }
  $w('AUTH LOGIN'); $w(base64_encode($user)); $ok = $w(base64_encode(nast('smtp_heslo')));
  if (strpos($ok, '235') !== 0) { error_log('CRM e-mail: prihlásenie zlyhalo'); fclose($s); return false; }
  $adr = array_values(array_filter(array_map('trim', preg_split('~[,;]~', $komu)), fn($a) => filter_var($a, FILTER_VALIDATE_EMAIL)));
  if (!$adr) { fclose($s); return false; }
  $w("MAIL FROM:<$user>"); foreach ($adr as $a) $w("RCPT TO:<$a>"); $w('DATA');
  $h = "From: CRM NAKAC <$user>\r\nTo: " . implode(', ', array_map(fn($a) => "<$a>", $adr)) . "\r\nSubject: =?UTF-8?B?" . base64_encode($predmet) . "?=\r\nMIME-Version: 1.0\r\nDate: " . date('r') . "\r\n";
  if ($html !== '') { $b = 'b' . bin2hex(random_bytes(8));
    $body = "Content-Type: multipart/alternative; boundary=\"$b\"\r\n\r\n--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--\r\n";
  } else $body = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
  $res = $w($h . $body . "\r\n.");
  $w('QUIT'); fclose($s);
  return strpos($res, '250') === 0;
}
function upozorni(string $predmet, string $text): void { posli_email(nast('notif_komu', 'info@nakac.sk'), $predmet, $text); }

// text ranného prehľadu (pre e-mail aj náhľad v Nastaveniach)
function ranny_prehlad_text(): string {
  $n = q("SELECT o.cislo, g.nazov, p.nazov pod FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.zdroj<>'import' AND o.vytvorene >= NOW() - INTERVAL 1 DAY ORDER BY o.vytvorene")->fetchAll();
  $f = q("SELECT f.cislo, g.nazov, COALESCE(f.zostava, f.suma_s_dph) suma_s_dph, f.splatnost FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id WHERE f.zrusena IS NULL AND f.zaplatena IS NULL AND f.splatnost < CURDATE() ORDER BY f.splatnost LIMIT 15")->fetchAll();
  $u = q("SELECT x.nazov, x.termin, p.meno FROM uloha x LEFT JOIN pouzivatel p ON p.id=x.pouzivatel_id WHERE x.hotovo IS NULL AND x.termin <= CURDATE() ORDER BY x.termin")->fetchAll();
  $t = "Dobré ráno,\n\nprehľad z CRM NAKAC na " . date('j. n. Y') . ":\n\n";
  $t .= "NOVÉ OBJEDNÁVKY ZA POSLEDNÝ DEŇ (" . count($n) . ")\n" . ($n ? implode("\n", array_map(fn($x) => "– {$x['cislo']} · {$x['nazov']} · {$x['pod']}", $n)) : '– žiadne') . "\n\n";
  $t .= "FAKTÚRY PO SPLATNOSTI (" . count($f) . ")\n" . ($f ? implode("\n", array_map(fn($x) => "– {$x['cislo']} · {$x['nazov']} · " . eur($x['suma_s_dph']) . ' · splatná ' . datum($x['splatnost']), $f)) : '– žiadne') . "\n\n";
  $t .= "ÚLOHY NA DNES (" . count($u) . ")\n" . ($u ? implode("\n", array_map(fn($x) => "– {$x['nazov']}" . ($x['meno'] ? " · {$x['meno']}" : ''), $u)) : '– žiadne') . "\n\nCRM: https://crm.nakac.sk\n";
  return $t;
}

// ---- ceny (spoločné pre objednávky v CRM aj objednávky z webu) ----
const VELKOSTI = [4, 8, 12];
// položka cenníka platí pre celý projekt a ročník, alebo len pre jedno podujatie (napr. Bratislava);
// ak má podujatie vlastné ceny danej jednotky, všeobecné sa pre ne nepoužijú
function cen_sql(string $jedn): string {
  return "FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik
    WHERE p.id=? AND c.aktivna=1 AND $jedn AND (c.podujatie_id=p.id OR (c.podujatie_id IS NULL AND NOT EXISTS
      (SELECT 1 FROM cennik_polozka c2 WHERE c2.podujatie_id=p.id AND c2.aktivna=1 AND c2.jednotka=c.jednotka AND c2.povinna=c.povinna)))";
}
function nove_cislo(): string { $y = date('y'); $n = (int)q("SELECT COUNT(*) FROM objednavka WHERE cislo LIKE ?", ["O-$y%"])->fetchColumn() + 1; do { $c = sprintf('O-%s%04d', $y, $n++); } while (q('SELECT 1 FROM objednavka WHERE cislo=?', [$c])->fetchColumn()); return $c; }
function m2txt(float $v): string { return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ','); }
function cena_stanku(int $pod, float $v, ?string $d = null): ?array { return q('SELECT c.* ' . cen_sql("c.jednotka='stánok' AND c.velkost_m2=? AND (c.platne_do IS NULL OR c.platne_do>=?)") . ' ORDER BY c.platne_do IS NULL, c.platne_do, c.id LIMIT 1', [$pod, $v, $d ?? date('Y-m-d')])->fetch() ?: null; }
function velkosti(int $pod): array {
  $x = array_map('floatval', q('SELECT DISTINCT c.velkost_m2 ' . cen_sql("c.jednotka='stánok' AND c.velkost_m2 IS NOT NULL"), [$pod])->fetchAll(PDO::FETCH_COLUMN));
  if (!$x) $x = array_map('floatval', VELKOSTI); $x = array_unique($x); sort($x); return $x;
}
function cena_m2(int $pod): ?array { return q('SELECT c.* ' . cen_sql("c.jednotka IN ('m²','m2')") . ' ORDER BY c.id LIMIT 1', [$pod])->fetch() ?: null; }
function vloz(int $oid, ?int $cp, string $n, float $mn, ?float $vel, float $cena, float $s, float $zl = 0, ?int $pv = null): void {
  q('INSERT INTO objednavka_polozka (objednavka_id,cennik_polozka_id,nazov,mnozstvo,velkost_m2,cena_bez_dph,sadzba_dph,zlava_pct,pocet_vystavovatelov) VALUES (?,?,?,?,?,?,?,?,?)', [$oid, $cp, $n, $mn, $vel, $cena, $s, $zl, $pv]);
  log_akcia('objednavka', $oid, 'položka pridaná', $n);
}
function pridaj_povinne(int $oid, int $pod): void {
  foreach (q('SELECT c.* ' . cen_sql('c.povinna=1'), [$pod])->fetchAll() as $c)
    if (!q('SELECT 1 FROM objednavka_polozka WHERE objednavka_id=? AND cennik_polozka_id=?', [$oid, $c['id']])->fetchColumn()) vloz($oid, (int)$c['id'], $c['nazov'], 1, null, (float)$c['cena_bez_dph'], (float)$c['sadzba_dph']);
}

// ---- SuperFaktúra (API) – kľúč je len v databáze (Nastavenia), nikdy na GitHube ----
function sf_api(string $metoda, string $cesta, ?array $telo = null, ?string $firma = null): array {
  $m = nast('sf_email'); $k = nast('sf_kluc'); $f = $firma ?? nast('sf_firma');
  if ($m === '' || $k === '') return ['ok' => false, 'kod' => 0, 'data' => null, 'chyba' => 'Chýba e-mail alebo API kľúč.'];
  $auth = 'Authorization: SFAPI ' . http_build_query(array_filter(['email' => $m, 'apikey' => $k, 'company_id' => $f, 'module' => 'CRM NAKAC'], fn($v) => $v !== ''));
  $url = 'https://moja.superfaktura.sk/' . ltrim($cesta, '/');
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $metoda, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => [$auth, 'Accept: application/json']]);
  if ($telo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, 'data=' . urlencode(json_encode($telo, JSON_UNESCAPED_UNICODE)));
  $r = curl_exec($ch); $kod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
  $d = is_string($r) ? json_decode($r, true) : null;
  $chyba = $err ?: (is_array($d) && !empty($d['error']) ? (string)($d['error_message'] ?? $d['message'] ?? 'chyba') : '');
  return ['ok' => $kod >= 200 && $kod < 300 && $chyba === '' && is_array($d), 'kod' => $kod, 'data' => $d, 'chyba' => $chyba];
}
// overenie kľúča: načíta firmy, ku ktorým má účet prístup
function sf_firmy_nacitaj(): array {
  $r = sf_api('GET', 'users/getUserCompaniesData/1', null, '');
  if (!$r['ok']) return $r;
  $z = [];
  foreach ((array)($r['data']['data'] ?? []) as $fid => $x) { if (!is_array($x)) continue; $u = $x['UserProfile'] ?? $x['Company'] ?? [];
    $z[(string)($u['company_id'] ?? $fid)] = trim((string)($u['company_name'] ?? $u['name'] ?? ('Firma ' . $fid)) . (!empty($u['ico']) ? ' · IČO ' . $u['ico'] : '')); }
  nast_uloz('sf_firmy', json_encode($z, JSON_UNESCAPED_UNICODE));
  if (count($z) === 1 && nast('sf_firma') === '') nast_uloz('sf_firma', (string)array_key_first($z));
  return ['ok' => true, 'firmy' => $z];
}

// načíta faktúry zo SuperFaktúry a uhradené označí v CRM (párovanie podľa čísla faktúry, potom variabilného symbolu)
function sf_cislo(?string $c): string { return strtoupper(preg_replace('~[^0-9A-Za-z]~', '', (string)$c)); }
// z políčka „číslo faktúry“ vyberie všetky čísla: „2026174 2026190“, „2026154 až 2026160“, „ZAL12026028“, „2026139 - fa za KNV2026“
function sf_cisla_z_textu(?string $t): array {
  $t = (string)$t; $c = [];
  if (preg_match_all('~\b(\d{6,10})\s*(?:až|-|–|—)\s*-?\s*(\d{6,10})\b~u', $t, $m, PREG_SET_ORDER))
    foreach ($m as $r) if (strlen($r[1]) === strlen($r[2]) && (int)$r[2] > (int)$r[1] && (int)$r[2] - (int)$r[1] <= 30) { for ($i = (int)$r[1]; $i <= (int)$r[2]; $i++) $c[] = (string)$i; $t = str_replace($r[0], ' ', $t); }
  preg_match_all('~\b([A-Za-z]{2,4}\d{6,12}|\d{6,12})\b~u', $t, $m);
  foreach ($m[1] as $x) $c[] = sf_cislo($x);
  return array_values(array_unique($c));
}
function sf_nacitaj_platby(): array {
  if (nast('sf_kluc') === '') return ['ok' => false, 'chyba' => 'SuperFaktúra nie je napojená – zadajte API kľúč v Nastaveniach.'];
  $sf = []; $vs = []; $ids = []; $storno = []; $strana = 1; $stran = 1; $kompletne = false;
  do {
    $r = sf_api('GET', 'invoices/index.json/listinfo:1/per_page:200/page:' . $strana . '/type:regular%7Cproforma%7Ccancel/created:3/created_since:2020-01-01/created_to:' . date('Y-m-d') . '/sort:created/direction:DESC');
    if (!$r['ok']) return ['ok' => false, 'chyba' => 'SuperFaktúra neodpovedala (' . ($r['chyba'] ?: $r['kod']) . ').'];
    $d = $r['data']; $polozky = $d['items'] ?? (isset($d[0]) ? $d : []);
    $stran = (int)($d['pageCount'] ?? $d['page_count'] ?? $stran);
    foreach ($polozky as $it) {
      $i = $it['Invoice'] ?? null; if (!$i) continue;
      $ids[(string)$i['id']] = 1;
      if (($i['type'] ?? '') === 'cancel') { if (!empty($i['parent_id'])) $storno[(string)$i['parent_id']] = (string)($i['invoice_no_formatted'] ?? ''); continue; } // dobropis/storno k faktúre
      $spolu = (float)($it[0]['total'] ?? $i['amount'] ?? 0); $doplatit = isset($it[0]['to_pay']) ? (float)$it[0]['to_pay'] : $spolu - (float)($i['amount_paid'] ?? 0);
      $x = ['id' => (string)$i['id'], 'token' => (string)($i['token'] ?? ''), 'typ' => ($i['type'] ?? '') === 'proforma' ? 'zalohova' : (!empty($i['tax_document']) ? 'danovy_doklad' : 'faktura'), 'cislo' => (string)($i['invoice_no_formatted'] ?? ''), 'suma' => $spolu, 'zostava' => $doplatit, 'zaplatena' => (string)($i['status'] ?? '') === '3' || ($spolu > 0 && $doplatit <= 0.009),
        'datum_platby' => substr((string)($i['paydate'] ?? ''), 0, 10), 'vystavena' => substr((string)($i['created'] ?? ''), 0, 10), 'splatnost' => substr((string)($i['due'] ?? ''), 0, 10)];
      if ($x['cislo'] !== '') $sf[sf_cislo($x['cislo'])] = $x;
      if (!empty($i['variable'])) $vs[sf_cislo($i['variable'])] = $x;
    }
    $strana++;
    if (!$polozky || $strana > $stran) $kompletne = true;
  } while ($polozky && $strana <= $stran && $strana <= 60);
  $sparovane = 0; $uhradene = 0; $nesparovane = []; $bezCisla = []; $obj = [];
  // SuperFaktúra je pánom faktúr: čo v nej už nie je (zmazané) alebo má storno doklad, v CRM sa skryje; keď sa znova objaví, vráti sa
  $zmiz = []; $vratit = [];
  $pocCis = q('SELECT cislo, COUNT(*) FROM faktura WHERE cislo IS NOT NULL AND zrusena IS NULL GROUP BY cislo')->fetchAll(PDO::FETCH_KEY_PAIR);
  foreach (q('SELECT f.id, f.objednavka_id, f.cislo, f.zaplatena, f.zrusena, f.superfaktura_id, f.vystavena, f.suma_s_dph, f.typ ftyp, g.nazov FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id WHERE f.cislo IS NOT NULL')->fetchAll() as $f) {
    $cisla = sf_cisla_z_textu($f['cislo']);
    if (!$cisla) { if (!$f['zaplatena'] && !$f['zrusena']) $bezCisla[] = ['o' => (int)$f['objednavka_id'], 'k' => $f['nazov'], 't' => $f['cislo']]; continue; }
    $najd = []; foreach ($cisla as $c) if ($x = $sf[$c] ?? $vs[$c] ?? null) $najd[] = $x;
    $stary = $f['vystavena'] && $f['vystavena'] < '2020-01-01'; // staršie SuperFaktúra v zozname nevracia
    if ($f['superfaktura_id'] && isset($storno[$f['superfaktura_id']])) { if (!$f['zrusena']) $zmiz[$f['id']] = [$f, 'stornovaná v SuperFaktúre (' . $storno[$f['superfaktura_id']] . ')']; continue; }
    if (!$najd || ($f['superfaktura_id'] && !isset($ids[$f['superfaktura_id']]))) {
      if (!$stary && !$f['zrusena'] && ($f['superfaktura_id'] || !$f['zaplatena'])) $zmiz[$f['id']] = [$f, $f['superfaktura_id'] ? 'zmazaná v SuperFaktúre' : 'číslo sa v SuperFaktúre nenašlo'];
      if (!$najd) continue;
    }
    if ($f['zrusena']) $vratit[] = $f;
    $sparovane++; $x = $najd[0]; $jedna = count($cisla) === 1;
    if ($jedna) { q("UPDATE faktura SET sf_token=COALESCE(sf_token,?), typ=IF(typ='faktura',?,typ) WHERE id=?", [$x['token'] ?: null, $x['typ'], $f['id']]);
      // na úhradu zostáva menej, než ukazuje CRM: klient zaplatil časť, alebo je doklad v SuperFaktúre len na doplatok (napr. doobjednaný obed)
      $cast = !$x['zaplatena'] && ($pocCis[$f['cislo']] ?? 1) <= 1 && $x['zostava'] > 0.009 && $x['zostava'] < (float)$f['suma_s_dph'] - 0.009;
      if ($f['ftyp'] === 'vyuctovacia') q('UPDATE faktura SET sf_suma=? WHERE id=?', [$x['suma'] > 0 ? round($x['suma'], 2) : null, $f['id']]); // zostatok vyúčtovania si CRM drží samo
      else q('UPDATE faktura SET sf_suma=?, zostava=? WHERE id=?', [$x['suma'] > 0 ? round($x['suma'], 2) : null, $cast ? round($x['zostava'], 2) : null, $f['id']]); }
    q('UPDATE faktura SET superfaktura_id=COALESCE(superfaktura_id,?), vystavena=COALESCE(vystavena,?), splatnost=COALESCE(splatnost,?) WHERE id=?',
      [$jedna ? $x['id'] : null, preg_match('~^\d{4}-\d\d-\d\d$~', $x['vystavena']) ? $x['vystavena'] : null, preg_match('~^\d{4}-\d\d-\d\d$~', $x['splatnost']) ? $x['splatnost'] : null, $f['id']]);
    $vsetky = count($najd) === count($cisla) && !array_filter($najd, fn($y) => !$y['zaplatena']);
    if (!$f['zaplatena'] && $vsetky) {
      $dni = array_filter(array_column($najd, 'datum_platby'), fn($d) => preg_match('~^\d{4}-\d\d-\d\d$~', $d) && $d > '2000-01-01');
      $dna = $dni ? max($dni) : date('Y-m-d');
      q('UPDATE faktura SET zaplatena=? WHERE id=?', [$dna, $f['id']]); $uhradene++; $obj[(int)$f['objednavka_id']] = 1;
      log_akcia('objednavka', (int)$f['objednavka_id'], 'faktúra uhradená (SuperFaktúra)', $f['cislo'] . ' · ' . datum($dna));
    }
  }
  // poistka: ak by naraz zmizla viac ako štvrtina faktúr, niečo je zle (napr. SuperFaktúra vrátila neúplný zoznam) – nič neskrývať
  $skryte = 0; $poistka = !$kompletne || count($sf) < 50 || count($zmiz) > max(10, (int)(count($sf) * 0.25));
  if (!$poistka) foreach ($zmiz as [$f, $dovod]) {
    q('UPDATE faktura SET zrusena=NOW(), zrusena_dovod=? WHERE id=? AND zrusena IS NULL', [$dovod, $f['id']]); $skryte++;
    log_akcia('objednavka', (int)$f['objednavka_id'], 'faktúra ' . $dovod . ' – v CRM skrytá', (string)$f['cislo']);
    $oid = (int)$f['objednavka_id']; // objednávka bez platnej faktúry sa vráti medzi „Pripravené na fakturáciu“
    if (!q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zrusena IS NULL', [$oid])->fetchColumn()) q("UPDATE objednavka SET stav='potvrdena' WHERE id=? AND stav IN ('fakturovana','zaplatena')", [$oid]);
    $obj[$oid] = 1;
  }
  foreach ($vratit as $f) { q('UPDATE faktura SET zrusena=NULL, zrusena_dovod=NULL WHERE id=?', [$f['id']]); q("UPDATE objednavka SET stav='fakturovana' WHERE id=? AND stav='potvrdena'", [$f['objednavka_id']]); log_akcia('objednavka', (int)$f['objednavka_id'], 'faktúra je znova v SuperFaktúre', (string)$f['cislo']); $obj[(int)$f['objednavka_id']] = 1; }
  foreach (array_keys($obj) as $oid) if (q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zrusena IS NULL', [$oid])->fetchColumn() && !q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zaplatena IS NULL AND zrusena IS NULL', [$oid])->fetchColumn()) q("UPDATE objednavka SET stav='zaplatena' WHERE id=? AND stav NOT IN ('zrusena','stornovana','nefakturovat')", [$oid]);
  $v = ['ok' => true, 'skryte' => $skryte, 'vratene' => count($vratit), 'poistka' => $poistka && $zmiz ? count($zmiz) : 0, 'v_sf' => count($sf), 'sparovane' => $sparovane, 'uhradene' => $uhradene, 'nesparovane' => $nesparovane, 'bez_cisla' => $bezCisla, 'cas' => date('Y-m-d H:i')];
  nast_uloz('sf_sync', json_encode($v, JSON_UNESCAPED_UNICODE)); nast_uloz('sf_sync_ts', (string)time());
  return $v;
}
// objednávka sa nebude fakturovať → rovnaká zmena aj v SuperFaktúre:
// nezaplatená zálohová faktúra sa zmaže (nie je to účtovný doklad), k ostrej faktúre / daňovému dokladu sa vystaví dobropis (storno doklad);
// zaplatené doklady sa nemenia automaticky (treba vrátiť peniaze) – len upozorníme
function sf_zrus_doklady(int $oid, array $spolu = []): array {
  $ok = []; $nie = []; $spolu = array_unique(array_merge([$oid], array_map('intval', $spolu)));
  if (nast('sf_kluc') === '') return ['ok' => [], 'nie' => ['SuperFaktúra nie je napojená – doklady treba zrušiť ručne.']];
  foreach (q('SELECT * FROM faktura WHERE objednavka_id=? AND zrusena IS NULL ORDER BY id DESC', [$oid])->fetchAll() as $f) {
    $c = (string)$f['cislo'];
    if (!$f['superfaktura_id']) { $nie[] = $c . ' nie je prepojená so SuperFaktúrou – zrušte ju tam ručne'; continue; }
    if ($f['zaplatena']) { $nie[] = $c . ' je zaplatená – v SuperFaktúre som ju nemenil (treba vrátiť peniaze a vystaviť dobropis ručne)'; continue; }
    $id = (int)$f['superfaktura_id'];
    if (q('SELECT 1 FROM faktura WHERE superfaktura_id=? AND zrusena IS NULL AND objednavka_id NOT IN (' . implode(',', $spolu) . ')', [$f['superfaktura_id']])->fetchColumn()) { $nie[] = $c . ' je spoločná faktúra balíka aj pre ďalšie mestá – v SuperFaktúre som ju nemenil (opravte ju tam ručne dobropisom len na toto mesto)'; continue; }
    if (q('SELECT 1 FROM faktura WHERE superfaktura_id=? AND zrusena IS NOT NULL', [$f['superfaktura_id']])->fetchColumn()) { q("UPDATE faktura SET zrusena=NOW(), zrusena_dovod=(SELECT d FROM (SELECT zrusena_dovod d FROM faktura WHERE superfaktura_id=? AND zrusena IS NOT NULL LIMIT 1) t) WHERE id=?", [$f['superfaktura_id'], $f['id']]); continue; } // už zrušená pri inom meste balíka
    if ($f['typ'] === 'zalohova') {
      $r = sf_api('GET', 'invoices/delete/' . $id);
      if ($r['ok']) { q("UPDATE faktura SET zrusena=NOW(), zrusena_dovod='zmazaná v SuperFaktúre (z CRM)' WHERE superfaktura_id=? AND zrusena IS NULL", [$f['superfaktura_id']]); $ok[] = 'zálohová faktúra ' . $c . ' zmazaná'; log_akcia('objednavka', $oid, 'zálohová faktúra zmazaná v SuperFaktúre', $c); }
      else $nie[] = $c . ': SuperFaktúra ju nezmazala (' . ($r['chyba'] ?: $r['kod']) . ')';
      continue;
    }
    $v = sf_api('GET', 'invoices/view/' . $id . '.json');
    $inv = $v['data']['Invoice'] ?? null; $pol = $v['data']['InvoiceItem'] ?? []; $kl = $v['data']['Client'] ?? [];
    if (!$v['ok'] || !$inv) { $nie[] = $c . ': nepodarilo sa načítať zo SuperFaktúry'; continue; }
    $items = [];
    foreach ($pol as $x) $items[] = array_filter(['name' => $x['name'] ?? '', 'description' => $x['description'] ?? null, 'quantity' => -1 * (float)($x['quantity'] ?? 1), 'unit' => $x['unit'] ?? null, 'unit_price' => (float)($x['unit_price'] ?? 0), 'tax' => (float)($x['tax'] ?? 0), 'discount' => (float)($x['discount'] ?? 0)], fn($y) => $y !== null && $y !== '');
    $cli = array_filter(['name' => $kl['name'] ?? null, 'ico' => $kl['ico'] ?? null, 'dic' => $kl['dic'] ?? null, 'ic_dph' => $kl['ic_dph'] ?? null, 'address' => $kl['address'] ?? null, 'city' => $kl['city'] ?? null, 'zip' => $kl['zip'] ?? null, 'country_iso_id' => $kl['country_iso_id'] ?? null, 'email' => $kl['email'] ?? null], fn($y) => $y !== null && $y !== '');
    $r = sf_api('POST', 'invoices/create', ['Invoice' => ['type' => 'cancel', 'parent_id' => $id, 'name' => 'Dobropis k faktúre ' . $c, 'created' => date('Y-m-d'), 'delivery' => date('Y-m-d'), 'comment' => 'Storno objednávky v CRM'], 'InvoiceItem' => $items, 'Client' => $cli]);
    $d = $r['data']['data']['Invoice'] ?? null;
    if ($r['ok'] && $d) { $dc = (string)($d['invoice_no_formatted'] ?? ''); q('UPDATE faktura SET zrusena=NOW(), zrusena_dovod=? WHERE superfaktura_id=? AND zrusena IS NULL', ['stornovaná v SuperFaktúre (' . $dc . ')', $f['superfaktura_id']]); $ok[] = 'k faktúre ' . $c . ' vystavený dobropis ' . $dc; log_akcia('objednavka', $oid, 'dobropis vystavený v SuperFaktúre', $c . ' → ' . $dc); }
    else $nie[] = $c . ': SuperFaktúra dobropis nevystavila (' . ($r['chyba'] ?: $r['kod']) . ')';
  }
  return ['ok' => $ok, 'nie' => $nie];
}
function sf_zrus_sprava(array $r): string { return ($r['ok'] ? ' SuperFaktúra: ' . implode(', ', $r['ok']) . '.' : '') . ($r['nie'] ? ' POZOR: ' . implode('; ', $r['nie']) . '.' : ''); }
// ---- Hromadná objednávka (balík miest) ----
// návrhy: rovnaký klient, rovnaký projekt a ročník, objednávky ešte nefakturované a mimo balíka
function balik_navrhy(): array {
  return q("SELECT o.organizacia_id, g.nazov org, pr.nazov projekt, p.rocnik, COUNT(*) n, GROUP_CONCAT(o.id ORDER BY p.datum, o.id) ids, GROUP_CONCAT(REPLACE(REPLACE(p.nazov,'Kam na vysokú ',''),'JobSpoT ','') ORDER BY p.datum, o.id SEPARATOR ', ') miesta,
    SUM((SELECT COALESCE(SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)),0) FROM objednavka_polozka WHERE objednavka_id=o.id)) suma
    FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id JOIN organizacia g ON g.id=o.organizacia_id
    WHERE o.balik_id IS NULL AND o.stav IN ('nova','potvrdena') AND NOT EXISTS (SELECT 1 FROM faktura WHERE objednavka_id=o.id AND zrusena IS NULL)
    GROUP BY o.organizacia_id, pr.id, p.rocnik HAVING COUNT(*) >= 2 ORDER BY suma DESC")->fetchAll();
}
function balik_vytvor(array $oids): int {
  $oids = array_values(array_unique(array_filter(array_map('intval', $oids)))); if (count($oids) < 2) return 0;
  $r = q('SELECT o.organizacia_id, g.nazov, pr.nazov projekt, p.rocnik FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id WHERE o.id IN (' . implode(',', $oids) . ')')->fetchAll();
  if (count($r) !== count($oids) || count(array_unique(array_column($r, 'organizacia_id'))) !== 1) return 0;
  $proj = array_unique(array_column($r, 'projekt'));
  q('INSERT INTO balik (organizacia_id,nazov) VALUES (?,?)', [$r[0]['organizacia_id'], $r[0]['nazov'] . ' – ' . implode(' + ', $proj) . ' ' . $r[0]['rocnik']]);
  $bid = (int)db()->lastInsertId(); q('UPDATE balik SET cislo=? WHERE id=?', ['B-' . $bid, $bid]);
  q('UPDATE objednavka SET balik_id=? WHERE id IN (' . implode(',', $oids) . ')', [$bid]);
  foreach ($oids as $i0) log_akcia('objednavka', $i0, 'spojená do hromadnej objednávky', 'B-' . $bid);
  return $bid;
}
function balik_uprac(int $bid): void { if ($bid && (int)q('SELECT COUNT(*) FROM objednavka WHERE balik_id=?', [$bid])->fetchColumn() < 2) { q('UPDATE objednavka SET balik_id=NULL WHERE balik_id=?', [$bid]); q('DELETE FROM balik WHERE id=?', [$bid]); } }
// každú hodinu: platby zo SuperFaktúry sa načítajú samy (po odoslaní stránky, nikoho nezdrží)
function sf_auto_hodina(): void {
  if (nast('sf_kluc') === '' || time() - (int)nast('sf_sync_ts', '0') < 3600) return;
  nast_uloz('sf_sync_ts', (string)time());
  register_shutdown_function(function () { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); ignore_user_abort(true); try { sf_nacitaj_platby(); } catch (Throwable $e) { error_log('CRM SF hodina: ' . $e->getMessage()); } });
}

// ---- Doklady do SuperFaktúry: zálohová faktúra, daňový doklad k prijatej platbe, ostrá faktúra ----
const DOKLADY = ['zalohova' => 'Zálohová faktúra', 'danovy_doklad' => 'Daňový doklad k prijatej platbe', 'faktura' => 'Faktúra', 'vyuctovacia' => 'Vyúčtovacia faktúra'];
function sf_pdf_url(array $f): string { return $f['superfaktura_id'] && $f['sf_token'] ? 'https://moja.superfaktura.sk/slo/invoices/pdf/' . (int)$f['superfaktura_id'] . '/token:' . rawurlencode($f['sf_token']) : ''; }
// $oids: jedna objednávka alebo všetky objednávky balíka (jedna faktúra, položky po podujatiach)
function sf_vystav(int|array $oids, string $typ, string $splatnost, string $dodanie, string $pozn = ''): array {
  if (!isset(DOKLADY[$typ]) || $typ === 'vyuctovacia') return ['ok' => false, 'chyba' => 'Neznámy druh dokladu.'];
  $oids = array_values(array_map('intval', (array)$oids)); $oid = $oids[0] ?? 0; $viac = count($oids) > 1;
  $o = q('SELECT o.*, p.nazov pod, p.datum pdatum FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.id=?', [$oid])->fetch();
  if (!$o) return ['ok' => false, 'chyba' => 'Objednávka neexistuje.'];
  $g = q('SELECT * FROM organizacia WHERE id=?', [$o['organizacia_id']])->fetch();
  $pol = []; $polObj = []; $cisla = [];
  foreach ($oids as $i0) {
    $oo = q('SELECT o.cislo, p.nazov pod, p.datum FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.id=?', [$i0])->fetch(); $cisla[] = $oo['cislo'];
    foreach (q('SELECT * FROM objednavka_polozka WHERE objednavka_id=? ORDER BY id', [$i0])->fetchAll() as $x) { if ($viac) $x['nazov'] = $oo['pod'] . ($oo['datum'] ? ' ' . date('j. n. Y', strtotime($oo['datum'])) : '') . ' – ' . $x['nazov']; $pol[] = $x; $polObj[$i0][] = $x; }
  }
  if (!$pol) return ['ok' => false, 'chyba' => 'Objednávka nemá položky.'];
  if ($viac && $o['balik_id']) $o['pod'] = (string)q('SELECT nazov FROM balik WHERE id=?', [$o['balik_id']])->fetchColumn() ?: $o['pod'];
  $mail = (string)q("SELECT hodnota FROM kontakt_udaj WHERE organizacia_id=? AND druh='email' ORDER BY kontakt_id<=>? DESC, id LIMIT 1", [$o['organizacia_id'], $o['kontakt_id'] ?: null])->fetchColumn();
  $inv = ['name' => $o['pod'], 'type' => $typ === 'zalohova' ? 'proforma' : 'regular', 'created' => date('Y-m-d'), 'delivery' => $dodanie ?: date('Y-m-d'), 'due' => $splatnost ?: date('Y-m-d', strtotime('+14 days')),
    'comment' => trim(($viac ? 'Objednávky ' . implode(', ', $cisla) : 'Objednávka ' . $o['cislo']) . ($pozn !== '' ? "\n" . $pozn : ''))];
  $zal = null;
  if ($typ === 'danovy_doklad') {
    $zal = q("SELECT * FROM faktura WHERE objednavka_id=? AND typ='zalohova' AND zrusena IS NULL AND zaplatena IS NOT NULL AND superfaktura_id IS NOT NULL ORDER BY id DESC LIMIT 1", [$oid])->fetch();
    if (!$zal) return ['ok' => false, 'chyba' => 'Daňový doklad sa vystavuje až po zaplatení zálohovej faktúry, ktorá je v SuperFaktúre.'];
    $inv += ['tax_document' => 1, 'proforma_id' => (int)$zal['superfaktura_id'], 'already_paid' => 1, 'paydate' => $zal['zaplatena'], 'delivery' => $zal['zaplatena']];
  }
  $items = [];
  foreach ($pol as $x) { $m2 = $x['velkost_m2'] !== null && (float)$x['mnozstvo'] === (float)$x['velkost_m2'];
    $items[] = ['name' => $x['nazov'], 'quantity' => (float)$x['mnozstvo'], 'unit' => $m2 ? 'm²' : 'ks', 'unit_price' => (float)$x['cena_bez_dph'], 'tax' => (float)$x['sadzba_dph'], 'discount' => (float)$x['zlava_pct']]; }
  $client = array_filter(['name' => $g['nazov'], 'ico' => $g['ico'], 'dic' => $g['dic'], 'ic_dph' => $g['ic_dph'], 'address' => $g['ulica'], 'city' => $g['mesto'], 'zip' => $g['psc'], 'country_iso_id' => $g['stat'] ?: 'SK', 'email' => $mail], fn($v) => $v !== null && $v !== '');
  $r = sf_api('POST', 'invoices/create', ['Invoice' => $inv, 'InvoiceItem' => $items, 'Client' => $client]);
  $i = $r['data']['data']['Invoice'] ?? null;
  if (!$r['ok'] || !$i) return ['ok' => false, 'chyba' => 'SuperFaktúra doklad nevystavila' . ($r['chyba'] !== '' ? ': ' . $r['chyba'] : ' (' . $r['kod'] . ')') . '.'];
  $fid = 0;
  foreach ($polObj as $i0 => $pp) { // každá objednávka dostane svoj riadok faktúry (rovnaké číslo a doklad v SuperFaktúre, suma za jej podujatie)
    $bez = 0; $s = 0; foreach ($pp as $x) { $b = $x['mnozstvo'] * $x['cena_bez_dph'] * (1 - $x['zlava_pct'] / 100); $bez += $b; $s += $b + round($b * $x['sadzba_dph'] / 100, 2); }
    $zr = $zal && $zal['objednavka_id'] != $i0 ? q("SELECT * FROM faktura WHERE objednavka_id=? AND superfaktura_id=? AND zrusena IS NULL LIMIT 1", [$i0, $zal['superfaktura_id']])->fetch() : $zal;
    q('INSERT INTO faktura (objednavka_id,superfaktura_id,cislo,suma_bez_dph,suma_s_dph,vystavena,splatnost,zaplatena,typ,sf_token,zaloha_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [$i0, (string)$i['id'], (string)($i['invoice_no_formatted'] ?? ''), round($bez, 2), round($s, 2), substr((string)($i['created'] ?? date('Y-m-d')), 0, 10), substr((string)($i['due'] ?? $inv['due']), 0, 10), $typ === 'danovy_doklad' ? $zal['zaplatena'] : null, $typ, (string)($i['token'] ?? '') ?: null, $zr ? (int)$zr['id'] : null]);
    if (!$fid) $fid = (int)db()->lastInsertId();
    q("UPDATE objednavka SET stav='fakturovana' WHERE id=? AND stav IN ('nova','potvrdena')", [$i0]);
    log_akcia('objednavka', $i0, DOKLADY[$typ] . ' vystavená v SuperFaktúre', (string)($i['invoice_no_formatted'] ?? '') . ($viac ? ' (balík)' : ''));
  }
  return ['ok' => true, 'fid' => $fid, 'cislo' => (string)($i['invoice_no_formatted'] ?? '')];
}
// Vyúčtovacia faktúra: po podujatí – všetky položky objednávok, odpočíta sa zaplatená záloha (daňový doklad). Na úhradu zvyčajne 0 €.
function sf_vyuctuj_info(int $danFid): array {
  $dan = q("SELECT * FROM faktura WHERE id=? AND typ='danovy_doklad' AND zrusena IS NULL AND superfaktura_id IS NOT NULL", [$danFid])->fetch();
  if (!$dan) return ['ok' => false, 'chyba' => 'Daňový doklad nie je v SuperFaktúre.'];
  $r = sf_api('GET', 'invoices/view/' . (int)$dan['superfaktura_id'] . '.json'); $i = $r['data']['Invoice'] ?? null;
  if (!$r['ok'] || !$i) return ['ok' => false, 'chyba' => 'Daňový doklad sa nepodarilo načítať zo SuperFaktúry.'];
  $zalc = ''; foreach ((array)($r['data']['RelatedItems'] ?? []) as $ri) if (($ri['Invoice']['id'] ?? '') == $i['proforma_id']) $zalc = (string)$ri['Invoice']['invoice_no_formatted'];
  return ['ok' => true, 'dan' => $dan, 'proforma_id' => (int)$i['proforma_id'], 'zaloha_cislo' => $zalc, 'zaloha' => round((float)($r['data'][0]['total'] ?? $i['total_amount'] ?? $i['deposit'] ?? 0), 2)];
}
function sf_vyuctuj(int $danFid, array $oids, string $dodanie, string $splatnost, string $pozn = ''): array {
  $inf = sf_vyuctuj_info($danFid); if (!$inf['ok']) return $inf;
  if (!$inf['proforma_id']) return ['ok' => false, 'chyba' => 'Daňový doklad nie je v SuperFaktúre naviazaný na zálohovú faktúru.'];
  $oids = array_values(array_unique(array_map('intval', $oids))); if (!$oids) return ['ok' => false, 'chyba' => 'Vyberte aspoň jednu objednávku.'];
  $o = q('SELECT o.*, p.nazov pod FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.id=?', [$oids[0]])->fetch();
  $g = q('SELECT * FROM organizacia WHERE id=?', [$o['organizacia_id']])->fetch();
  $pol = []; $polObj = []; $cisla = []; $viac = count($oids) > 1;
  foreach ($oids as $i0) {
    $oo = q('SELECT o.cislo, o.organizacia_id, p.nazov pod, p.datum FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.id=?', [$i0])->fetch();
    if (!$oo || $oo['organizacia_id'] != $o['organizacia_id']) return ['ok' => false, 'chyba' => 'Všetky objednávky musia byť toho istého klienta.'];
    $cisla[] = $oo['cislo']; $polObj[$i0] = [];
    foreach (q('SELECT * FROM objednavka_polozka WHERE objednavka_id=? ORDER BY id', [$i0])->fetchAll() as $x) { $x['nazov'] = $oo['pod'] . ($oo['datum'] ? ' ' . date('j. n. Y', strtotime($oo['datum'])) : '') . ' – ' . $x['nazov']; $pol[] = $x; $polObj[$i0][] = $x; }
  }
  if (!$pol) return ['ok' => false, 'chyba' => 'Objednávky nemajú položky.'];
  $mail = (string)q("SELECT hodnota FROM kontakt_udaj WHERE organizacia_id=? AND druh='email' ORDER BY kontakt_id<=>? DESC, id LIMIT 1", [$o['organizacia_id'], $o['kontakt_id'] ?: null])->fetchColumn();
  $inv = ['name' => 'Vyúčtovacia faktúra – ' . ($viac ? 'Kam na vysokú / ' . count($oids) . ' podujatí' : $o['pod']), 'type' => 'regular', 'proforma_id' => $inf['proforma_id'], 'created' => date('Y-m-d'),
    'delivery' => $dodanie ?: date('Y-m-d'), 'due' => $splatnost ?: date('Y-m-d', strtotime('+14 days')),
    'comment' => trim('Vyúčtovanie zálohy ' . $inf['zaloha_cislo'] . ' – daňový doklad k prijatej platbe ' . $inf['dan']['cislo'] . ".\n" . ($viac ? 'Objednávky ' . implode(', ', $cisla) : 'Objednávka ' . $o['cislo']) . ($pozn !== '' ? "\n" . $pozn : ''))];
  $items = []; $spolu = 0;
  foreach ($pol as $x) { $m2 = $x['velkost_m2'] !== null && (float)$x['mnozstvo'] === (float)$x['velkost_m2'];
    $items[] = ['name' => $x['nazov'], 'quantity' => (float)$x['mnozstvo'], 'unit' => $m2 ? 'm²' : 'ks', 'unit_price' => (float)$x['cena_bez_dph'], 'tax' => (float)$x['sadzba_dph'], 'discount' => (float)$x['zlava_pct']];
    $b = $x['mnozstvo'] * $x['cena_bez_dph'] * (1 - $x['zlava_pct'] / 100); $spolu += $b + $b * $x['sadzba_dph'] / 100; }
  $client = array_filter(['name' => $g['nazov'], 'ico' => $g['ico'], 'dic' => $g['dic'], 'ic_dph' => $g['ic_dph'], 'address' => $g['ulica'], 'city' => $g['mesto'], 'zip' => $g['psc'], 'country_iso_id' => $g['stat'] ?: 'SK', 'email' => $mail], fn($v) => $v !== null && $v !== '');
  $r = sf_api('POST', 'invoices/create', ['Invoice' => $inv, 'InvoiceItem' => $items, 'Client' => $client]);
  $i = $r['data']['data']['Invoice'] ?? null;
  if (!$r['ok'] || !$i) return ['ok' => false, 'chyba' => 'SuperFaktúra vyúčtovaciu faktúru nevystavila' . ($r['chyba'] !== '' ? ': ' . $r['chyba'] : ' (' . $r['kod'] . ')') . '.'];
  // kontrola: odpočítala SuperFaktúra zálohu? Ak nie, faktúru hneď zmažeme, nech nezostane zlý doklad.
  $v = sf_api('GET', 'invoices/view/' . (int)$i['id'] . '.json'); $tot = (float)($v['data'][0]['total'] ?? 0); $zost = (float)($v['data'][0]['to_pay'] ?? $tot);
  $ocak = max(0, round($tot - $inf['zaloha'], 2));
  if (!$v['ok'] || abs($zost - $ocak) > 0.05) {
    sf_api('GET', 'invoices/delete/' . (int)$i['id']);
    return ['ok' => false, 'chyba' => 'SuperFaktúra neodpočítala zálohu správne (faktúra ' . eur($tot) . ', na úhradu vyšlo ' . eur($zost) . ', čakali sme ' . eur($ocak) . '). Faktúru sme hneď zmazali – nič sa neodoslalo.'];
  }
  $cis = (string)($i['invoice_no_formatted'] ?? ''); $fid = 0; $prvy = true;
  foreach ($polObj as $i0 => $pp) {
    $bez = 0; $s = 0; foreach ($pp as $x) { $b = $x['mnozstvo'] * $x['cena_bez_dph'] * (1 - $x['zlava_pct'] / 100); $bez += $b; $s += $b + round($b * $x['sadzba_dph'] / 100, 2); }
    q('INSERT INTO faktura (objednavka_id,superfaktura_id,cislo,suma_bez_dph,suma_s_dph,vystavena,splatnost,zaplatena,typ,sf_token,zaloha_id,sf_suma,zostava) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$i0, (string)$i['id'], $cis, round($bez, 2), round($s, 2), substr((string)($i['created'] ?? date('Y-m-d')), 0, 10), substr((string)($i['due'] ?? $inv['due']), 0, 10), $zost <= 0.009 ? ($inf['dan']['zaplatena'] ?: date('Y-m-d')) : null, 'vyuctovacia', (string)($i['token'] ?? '') ?: null, (int)$inf['dan']['id'], round($tot, 2), $zost <= 0.009 ? null : ($prvy ? round($zost, 2) : 0)]);
    if (!$fid) $fid = (int)db()->lastInsertId(); $prvy = false;
    if ($zost <= 0.009) q("UPDATE objednavka SET stav='zaplatena' WHERE id=? AND stav IN ('nova','potvrdena','fakturovana')", [$i0]);
    else q("UPDATE objednavka SET stav='fakturovana' WHERE id=? AND stav IN ('nova','potvrdena')", [$i0]);
    log_akcia('objednavka', $i0, 'Vyúčtovacia faktúra vystavená v SuperFaktúre', $cis . ' · na úhradu ' . eur($zost));
  }
  return ['ok' => true, 'fid' => $fid, 'cislo' => $cis, 'zostava' => $zost, 'spolu' => $tot];
}
function sf_odosli(int $fid, string $komu): array {
  $f = q('SELECT * FROM faktura WHERE id=?', [$fid])->fetch();
  if (!$f || !$f['superfaktura_id']) return ['ok' => false, 'chyba' => 'Doklad nie je v SuperFaktúre.'];
  if (!filter_var($komu, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'chyba' => 'Neplatná e-mailová adresa.'];
  $r = sf_api('POST', 'invoices/send', ['Email' => ['invoice_id' => (int)$f['superfaktura_id'], 'to' => $komu, 'pdf_language' => 'slo']]);
  if (!$r['ok']) return ['ok' => false, 'chyba' => 'SuperFaktúra e-mail neodoslala' . ($r['chyba'] !== '' ? ': ' . $r['chyba'] : ' (' . $r['kod'] . ')') . '.'];
  q('UPDATE faktura SET odoslana=NOW() WHERE id=?', [$fid]);
  log_akcia('objednavka', (int)$f['objednavka_id'], 'doklad odoslaný klientovi', $f['cislo'] . ' → ' . $komu);
  return ['ok' => true];
}

// ---- SmartEmailing (API v3) ----
function se_api(string $metoda, string $cesta, ?array $telo = null): array {
  $u = nast('se_user'); $k = nast('se_kluc');
  if ($u === '' || $k === '') return ['ok' => false, 'kod' => 0, 'data' => null, 'chyba' => 'Chýba meno alebo API kľúč.'];
  $url = 'https://app.smartemailing.cz/api/v3/' . ltrim($cesta, '/');
  if (!function_exists('curl_init')) { // náhradný spôsob bez cURL
    $ctx = stream_context_create(['http' => ['method' => $metoda, 'ignore_errors' => true, 'timeout' => 30, 'header' => "Authorization: Basic " . base64_encode("$u:$k") . "\r\nContent-Type: application/json\r\nAccept: application/json\r\n", 'content' => $telo !== null ? json_encode($telo, JSON_UNESCAPED_UNICODE) : '']]);
    $r = @file_get_contents($url, false, $ctx); $kod = isset($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $mm) ? (int)$mm[1] : 0;
    $d = is_string($r) ? json_decode($r, true) : null;
    return ['ok' => $kod >= 200 && $kod < 300, 'kod' => $kod, 'data' => $d, 'chyba' => is_array($d) ? ($d['message'] ?? '') : ''];
  }
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $metoda, CURLOPT_USERPWD => $u . ':' . $k, CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json']]);
  if ($telo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($telo, JSON_UNESCAPED_UNICODE));
  $r = curl_exec($ch); $kod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
  $d = is_string($r) ? json_decode($r, true) : null;
  return ['ok' => $kod >= 200 && $kod < 300, 'kod' => $kod, 'data' => $d, 'chyba' => $err ?: (is_array($d) ? ($d['message'] ?? '') : '')];
}
function se_zoznamy_nacitaj(): array {
  $r = se_api('GET', 'contactlists?limit=500');
  if (!$r['ok']) return $r;
  $z = []; foreach ((array)($r['data']['data'] ?? []) as $x) $z[(string)$x['id']] = (string)($x['name'] ?? ('Zoznam ' . $x['id']));
  nast_uloz('se_zoznamy', json_encode($z, JSON_UNESCAPED_UNICODE)); return ['ok' => true, 'zoznamy' => $z];
}
// kontakty so súhlasom s novinkami a s e-mailom, ktoré ešte neboli odoslané
function se_cakajuce(int $limit = 500): array {
  return q("SELECT k.id, k.meno, g.nazov firma,
      (SELECT hodnota FROM kontakt_udaj WHERE kontakt_id=k.id AND druh='email' ORDER BY id LIMIT 1) email,
      (SELECT hodnota FROM kontakt_udaj WHERE kontakt_id=k.id AND druh='telefon' ORDER BY id LIMIT 1) tel
    FROM kontakt k JOIN organizacia g ON g.id=k.organizacia_id
    WHERE k.suhlas_novinky=1 AND k.se_odoslane IS NULL AND EXISTS (SELECT 1 FROM kontakt_udaj WHERE kontakt_id=k.id AND druh='email')
    ORDER BY k.id LIMIT " . max(1, $limit))->fetchAll();
}
// pošle kontakty do zvoleného zoznamu; odhlásených nechá odhlásených
function se_odosli(int $limit = 500): array {
  $zoz = nast('se_zoznam'); if ($zoz === '') return ['ok' => false, 'pocet' => 0, 'chyba' => 'Nie je vybraný zoznam v SmartEmailingu.'];
  $k = se_cakajuce($limit); if (!$k) return ['ok' => true, 'pocet' => 0, 'chyba' => ''];
  $data = [];
  foreach ($k as $x) {
    $m = preg_split('~\s+~u', trim((string)$x['meno'])); $m = array_values(array_filter($m, fn($s) => !preg_match('~\.$~u', $s))); // bez titulov (Mgr., Ing.)
    $data[] = array_filter(['emailaddress' => mb_strtolower(trim((string)$x['email'])), 'name' => $m[0] ?? '', 'surname' => implode(' ', array_slice($m, 1)), 'company' => (string)$x['firma'], 'phone' => (string)($x['tel'] ?? ''),
      'contactlists' => [['id' => (int)$zoz, 'status' => 'confirmed']]], fn($v) => $v !== '' && $v !== null);
  }
  $r = se_api('POST', 'import', ['settings' => ['update' => true, 'preserve_unsubscribed' => true, 'skip_invalid_emails' => true], 'data' => $data]);
  if (!$r['ok']) return ['ok' => false, 'pocet' => 0, 'chyba' => 'SmartEmailing odpovedal chybou ' . $r['kod'] . ($r['chyba'] ? ': ' . $r['chyba'] : '')];
  $ids = array_column($k, 'id'); q('UPDATE kontakt SET se_odoslane=NOW() WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
  return ['ok' => true, 'pocet' => count($ids), 'chyba' => ''];
}
function se_auto(): void { if (nast('se_auto') === '1' && nast('se_zoznam') !== '') { $r = se_odosli(200); if (!$r['ok']) error_log('CRM SmartEmailing: ' . $r['chyba']); } }

// ---- Týždenný report (pondelok 8:00) ----
function report_data(): array {
  $r = rocnik_aktualny();
  $sumaObj = "(SELECT SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) FROM objednavka_polozka op WHERE op.objednavka_id=o.id)";
  $k = q("SELECT COALESCE(SUM(v.prijmy),0) prijmy, COALESCE(SUM(v.naklady),0) naklady FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id WHERE p.rocnik=?", [$r])->fetch();
  $nf = q("SELECT COUNT(*) n, COALESCE(SUM(COALESCE(zostava, suma_s_dph)),0) s FROM faktura WHERE zaplatena IS NULL AND zrusena IS NULL AND typ<>'danovy_doklad'")->fetch();
  $tyzden = (float)q("SELECT COALESCE(SUM($sumaObj),0) FROM objednavka o WHERE o.zdroj<>'import' AND o.stav NOT IN ('zrusena','stornovana','zaujem') AND o.vytvorene >= NOW() - INTERVAL 7 DAY")->fetchColumn();
  $proj = [];
  foreach (q("SELECT id, nazov, skratka, farba FROM projekt ORDER BY id")->fetchAll() as $pr) {
    // najbližšie podujatie / číslo časopisu (časopis: mesiac z názvu, napr. 01/2027)
    $dalsie = q("SELECT * FROM (SELECT p.*, COALESCE(p.datum, IF(p.nazov REGEXP '[0-9]{2}/[0-9]{4}', STR_TO_DATE(CONCAT('01/', REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}')), '%d/%m/%Y'), NULL)) kedy FROM podujatie p WHERE p.projekt_id=?) t
      WHERE (t.datum IS NOT NULL AND t.datum >= CURDATE()) OR (t.datum IS NULL AND t.kedy >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) ORDER BY t.kedy LIMIT 4", [$pr['id']])->fetchAll();
    if (!$dalsie) continue; // projekt bez naplánovanej aktivity (napr. JobSpoT po veľtrhu) sa v reporte nezobrazí
    $akt = [];
    foreach ($dalsie as $d) {
      $v = q("SELECT v.prijmy, v.naklady, v.zisk, (SELECT COUNT(DISTINCT o.organizacia_id) FROM objednavka o WHERE o.podujatie_id=v.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')) kto,
        (SELECT COALESCE(SUM(op.velkost_m2),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=v.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')) m2,
        (SELECT COUNT(*) FROM objednavka o WHERE o.podujatie_id=v.id AND o.zdroj<>'import' AND o.vytvorene >= NOW() - INTERVAL 7 DAY) nove,
        (SELECT COALESCE(SUM($sumaObj),0) FROM objednavka o WHERE o.podujatie_id=v.id AND o.zdroj<>'import' AND o.stav NOT IN ('zrusena','stornovana','zaujem') AND o.vytvorene >= NOW() - INTERVAL 7 DAY) nove_suma
        FROM vysledok_podujatia v WHERE v.id=?", [$d['id']])->fetch();
      $vlani = null;
      if ($d['mesto'] && $d['druh'] === 'podujatie') { [$y] = explode('/', $d['rocnik']);
        $vid = q("SELECT id FROM podujatie WHERE projekt_id=? AND mesto=? AND rocnik=? ORDER BY datum DESC LIMIT 1", [$pr['id'], $d['mesto'], ((int)$y - 1) . '/' . substr((string)$y, 2)])->fetchColumn();
        if ($vid) $vlani = q("SELECT v.prijmy, (SELECT COUNT(DISTINCT o.organizacia_id) FROM objednavka o WHERE o.podujatie_id=v.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')) kto,
          (SELECT COALESCE(SUM(op.velkost_m2),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=v.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')) m2 FROM vysledok_podujatia v WHERE v.id=?", [$vid])->fetch(); }
      $akt[] = $d + ['v' => $v, 'vlani' => $vlani];
    }
    $rok = q("SELECT COALESCE(SUM(v.prijmy),0) prijmy, COALESCE(SUM(v.naklady),0) naklady, COUNT(*) n FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id WHERE p.rocnik=? AND p.projekt_id=?", [$r, $pr['id']])->fetch();
    $proj[] = $pr + ['akt' => $akt, 'rok' => $rok];
  }
  // čo treba tento týždeň (najviac 4 body)
  $treba = [];
  foreach ($proj as $p) foreach ($p['akt'] as $a) { $dni = (int)floor((strtotime($a['kedy']) - strtotime(date('Y-m-d'))) / 86400);
    if ($a['druh'] === 'podujatie' && $dni <= 60 && (float)$a['v']['naklady'] == 0) $treba[] = $a['nazov'] . ': o ' . $dni . ' dní, zatiaľ nie sú zapísané náklady';
    if ($a['uzavierka'] && $a['uzavierka'] >= date('Y-m-d') && $a['uzavierka'] <= date('Y-m-d', strtotime('+14 days'))) $treba[] = $a['nazov'] . ': uzávierka ' . datum($a['uzavierka']); }
  $nevyf = (int)q("SELECT COUNT(*) FROM objednavka o WHERE o.stav='potvrdena' AND NOT EXISTS (SELECT 1 FROM faktura WHERE objednavka_id=o.id AND zrusena IS NULL)")->fetchColumn();
  if ($nevyf) $treba[] = 'Vyfakturovať potvrdené objednávky: ' . $nevyf;
  $po = (int)q('SELECT COUNT(*) FROM faktura WHERE zrusena IS NULL AND zaplatena IS NULL AND splatnost < CURDATE()')->fetchColumn();
  if ($po) $treba[] = 'Faktúry po splatnosti: ' . $po . ' – poslať upomienky';
  $ul = (int)q('SELECT COUNT(*) FROM uloha WHERE hotovo IS NULL AND termin <= CURDATE() + INTERVAL 7 DAY')->fetchColumn();
  if ($ul) $treba[] = 'Otvorené úlohy na tento týždeň: ' . $ul;
  return ['rocnik' => $r, 'k' => $k, 'nf' => $nf, 'tyzden' => $tyzden, 'proj' => $proj, 'treba' => array_slice($treba, 0, 4)];
}
function report_html(array $d): string {
  $E = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $eu = fn($v) => number_format((float)$v, 0, ',', ' ') . ' €';
  $od = date('j. n.', strtotime('-7 days')); $do = date('j. n.', strtotime('-1 day'));
  $TYP = ['KNV' => 'Roadshow', 'KPS' => 'Časopis', 'JS' => 'JobSpoT', 'ID' => 'Interview Day', 'KNS' => 'Kam na strednú'];
  $h = '<div style="background:#F4F6F9;padding:20px 0;font-family:Arial,Helvetica,sans-serif;color:#1A2433"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;margin:0 auto;background:#fff;border:1px solid #E1E6EE;border-radius:12px;border-collapse:separate;overflow:hidden">';
  $h .= '<tr><td style="background:#0F2A5C;padding:16px 20px;border-radius:12px 12px 0 0"><div style="color:#fff;font-size:18px;font-weight:bold">Týždenný report NAKAC</div><div style="color:#A8B6CC;font-size:13px">' . $E(date('j. n. Y')) . ' · týždeň ' . $od . ' – ' . $do . ' · ročník ' . $E($d['rocnik']) . '</div></td></tr><tr><td style="padding:16px 20px">';
  $h .= '<p style="margin:0 0 12px;font-size:14px;color:#556173">Dobré ráno, toto je stav projektov. Všetky sumy sú bez DPH.</p>';
  $kp = fn($l, $v, $s, $c = '#1A2433') => '<td width="33%" style="background:#F4F6F9;border-radius:8px;padding:10px 12px;vertical-align:top"><div style="font-size:12px;color:#556173">' . $l . '</div><div style="font-size:20px;font-weight:bold;color:' . $c . '">' . $v . '</div><div style="font-size:12px;color:#556173">' . $s . '</div></td>';
  $h .= '<table role="presentation" width="100%" cellspacing="8" cellpadding="0" style="margin:0 -8px 6px"><tr>' . $kp('Tržby ročníka', $eu($d['k']['prijmy']), '+ ' . $eu($d['tyzden']) . ' za týždeň') . $kp('Zisk ročníka', $eu($d['k']['prijmy'] - $d['k']['naklady']), 'náklady ' . $eu($d['k']['naklady']), '#174FBF') . $kp('Nezaplatené faktúry', (int)$d['nf']['n'], $eu($d['nf']['s']) . ' s DPH') . '</tr></table>';
  if ($d['treba']) { $h .= '<div style="background:#FFF4DE;border:1px solid #F2D08A;border-radius:8px;padding:10px 12px;margin-bottom:16px;font-size:13px;line-height:1.6;color:#7A5410"><b>Tento týždeň treba</b><br>'; foreach ($d['treba'] as $i => $t) $h .= ($i + 1) . '. ' . $E($t) . '<br>'; $h .= '</div>'; }
  foreach ($d['proj'] as $p) {
    $h .= '<div style="border-top:1px solid #E1E6EE;padding-top:12px;margin-bottom:14px"><div style="margin-bottom:6px"><span style="background:' . $E($p['farba']) . '22;color:' . $E($p['farba']) . ';font-size:12px;font-weight:bold;padding:2px 9px;border-radius:99px">' . $E($TYP[$p['skratka']] ?? $p['skratka']) . '</span> <span style="font-size:15px;font-weight:bold">' . $E($p['nazov']) . '</span></div>';
    $prv = $p['akt'][0]; $cas = $prv['druh'] === 'cislo_casopisu' || $p['skratka'] === 'KPS';
    $dni = (int)floor((strtotime($prv['kedy']) - strtotime(date('Y-m-d'))) / 86400);
    $h .= '<div style="font-size:13px;color:#556173;margin-bottom:6px">Najbližšie: ' . $E($prv['nazov']) . ' · ' . ($cas ? 'vychádza ' . date('n/Y', strtotime($prv['kedy'])) : $E(datum($prv['kedy'])) . ' · o ' . $dni . ' dní') . '</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px">';
    $row = fn($a, $b, $c = '', $cc = '#556173') => '<tr><td style="padding:4px 0;color:#556173">' . $a . '</td><td align="right" style="padding:4px 0">' . $b . '</td><td align="right" width="170" style="padding:4px 0;color:' . $cc . '">' . $c . '</td></tr>';
    if ($cas) { foreach ($p['akt'] as $a) $h .= $row('Číslo ' . $E(preg_replace('~^.*?(\d{2}/\d{4}).*$~', '$1', $a['nazov'])), (int)$a['v']['kto'] . ' inzer.', $eu($a['v']['prijmy']), '#1A2433');
      $h .= $row('Nové inzeráty za týždeň', array_sum(array_map(fn($a) => (int)$a['v']['nove'], $p['akt'])), $eu(array_sum(array_map(fn($a) => (float)$a['v']['nove_suma'], $p['akt']))));
    } else { $v = $prv['v']; $vl = $prv['vlani']; $rozd = fn($a, $b) => ($a - $b >= 0 ? '+' : '−') . abs(round($a - $b));
      $h .= $row('Vystavovatelia', (int)$v['kto'], $vl ? 'vlani ' . (int)$vl['kto'] . ' (' . $rozd($v['kto'], $vl['kto']) . ')' : '');
      $h .= $row('Predaná plocha', round((float)$v['m2']) . ' m²', $vl ? 'vlani ' . round((float)$vl['m2']) . ' m² (' . $rozd($v['m2'], $vl['m2']) . ')' : '');
      $pct = $vl && $vl['prijmy'] > 0 ? round(($v['prijmy'] - $vl['prijmy']) / $vl['prijmy'] * 100) : null;
      $h .= $row('Tržby ' . $E($prv['mesto'] ?: ''), $eu($v['prijmy']), $vl ? 'vlani ' . $eu($vl['prijmy']) . ($pct !== null ? ' (' . ($pct >= 0 ? '+' : '−') . abs($pct) . ' %)' : '') : '', $pct !== null && $pct >= 0 ? '#22663E' : '#556173');
      $h .= $row('Nové objednávky za týždeň', (int)$v['nove'], $eu($v['nove_suma']));
      foreach (array_slice($p['akt'], 1) as $a) $h .= $row('Ďalej: ' . $E($a['nazov']), (int)$a['v']['kto'] . ' vyst.', $eu($a['v']['prijmy']), '#1A2433'); }
    $h .= $row('Celý ročník', $eu($p['rok']['prijmy']), 'zisk ' . $eu($p['rok']['prijmy'] - $p['rok']['naklady']));
    $h .= '</table></div>';
  }
  $h .= '<div style="border-top:1px solid #E1E6EE;padding-top:10px;font-size:12px;color:#8592A6">Odoslané z crm@nakac.sk · podrobnosti v CRM: <a href="https://crm.nakac.sk" style="color:#174FBF">crm.nakac.sk</a></div></td></tr></table></div>';
  return $h;
}
function report_text(array $d): string {
  $eu = fn($v) => number_format((float)$v, 0, ',', ' ') . ' €';
  $t = "Týždenný report NAKAC – " . date('j. n. Y') . "\n\nTržby ročníka: " . $eu($d['k']['prijmy']) . "\nZisk ročníka: " . $eu($d['k']['prijmy'] - $d['k']['naklady']) . "\nNezaplatené faktúry: " . (int)$d['nf']['n'] . "\n\n";
  if ($d['treba']) $t .= "TENTO TÝŽDEŇ TREBA\n" . implode("\n", array_map(fn($x) => "– $x", $d['treba'])) . "\n\n";
  foreach ($d['proj'] as $p) { $t .= mb_strtoupper($p['nazov']) . "\n"; foreach ($p['akt'] as $a) $t .= "– {$a['nazov']}: " . (int)$a['v']['kto'] . ' · ' . $eu($a['v']['prijmy']) . "\n"; $t .= "\n"; }
  return $t . "CRM: https://crm.nakac.sk\n";
}
function report_posli(): bool {
  $d = report_data();
  return posli_email(nast('report_komu', 'igor@nakac.sk, miro@nakac.sk'), 'Týždenný report NAKAC – ' . date('j. n. Y'), report_text($d), report_html($d));
}
// odošle sa v pondelok od 8:00 (alebo pri prvom otvorení CRM po tomto čase), najviac raz za týždeň
function report_ak_treba(): void {
  if (nast('report_zapnuty') !== '1') return;
  $tyzden = date('o-W');
  if (nast('report_posledny') === $tyzden) return;
  $pondelok8 = strtotime('monday this week 08:00');
  if (time() < $pondelok8) return;
  nast_uloz('report_posledny', $tyzden); // zapísať vopred, aby neodišiel dvakrát
  if (!report_posli()) { nast_uloz('report_posledny', ''); error_log('CRM: týždenný report sa neodoslal'); }
}

// štítok druhu aktivity podľa projektu (Výstava / Veľtrh práce / Časopis / Interview Day)
// veľkosť inzerátu v stranách z názvu položky (napr. „plošná inzercia 1/2“, „Inzercia (0,5 str.)“, „celá“)
function inzerat_strany(string $nazov, $velkost = null): ?float {
  $n = mb_strtolower($nazov);
  if (preg_match('~\b1\s*/\s*(2|3|4|8)\b~u', $n, $m)) return 1 / (int)$m[1]; // „1/2 strany“ = pol strany (zlomok skôr ako „2 str“)
  if (preg_match('~(\d+(?:[.,]\d+)?)\s*str~u', $n, $m)) return (float)str_replace(',', '.', $m[1]);
  if (preg_match('~dvojstr|2\s*strany~u', $n)) return 2.0;
  if (preg_match('~cel[áýé]|celostr|a4\b~u', $n)) return $velkost !== null && (float)$velkost > 1 && (float)$velkost <= 4 ? (float)$velkost : 1.0; // „celá“ × 3 strany (napr. VUT 3x A4)
  return $velkost !== null && (float)$velkost > 0 && (float)$velkost <= 4 ? (float)$velkost : null;
}
function inzerat_format(float $s): string {
  foreach ([[1, 'A4'], [0.5, 'A4/2'], [1 / 3, 'A4/3'], [0.25, 'A4/4'], [0.125, 'A4/8']] as [$k, $t]) if (abs($s - $k) < 0.01) return $t;
  if ($s >= 2 && floor($s) == $s) return (int)$s . 'x A4';
  return rtrim(rtrim(number_format($s, 2, ',', ''), '0'), ',') . ' str.';
}
// formát a počet strán inzercie jednej objednávky časopisu (napr. „2x A4“, 2.0)
function inz_riadok(int $oid): array {
  $f = []; $sp = 0.0;
  foreach (q('SELECT nazov, mnozstvo, velkost_m2 FROM objednavka_polozka WHERE objednavka_id=?', [$oid])->fetchAll() as $r) {
    $s = inzerat_strany((string)$r['nazov'], $r['velkost_m2']); if ($s === null) continue;
    $ks = max(1, (int)round((float)$r['mnozstvo'])); $sp += $s * $ks;
    $t = inzerat_format($s) . (mb_stripos($r['nazov'], 'profil') !== false ? ' profil' : ''); $f[] = [$ks, $t];
  }
  // vždy s počtom: „1x A4“, „3x A4“, „1x A4 + 1x A4/2“
  return [implode(' + ', array_map(fn($x) => $x[0] . 'x ' . $x[1], $f)), $sp];
}
function strany_text(float $s): string { $t = rtrim(rtrim(number_format($s, 2, ',', ' '), '0'), ','); return $t . ' ' . ($s == 1 ? 'strana' : (floor($s) != $s || ($s > 1 && $s < 5) ? 'strany' : 'strán')); }
function druh_stitok(?string $skratka, ?string $farba): string {
  $t = ['KNV' => 'Výstava', 'JS' => 'Veľtrh práce', 'KPS' => 'Časopis', 'ID' => 'Interview Day', 'KNS' => 'Výstava'][$skratka ?? ''] ?? ($skratka ?? '');
  $f = $farba ?: '#556173';
  return '<span class="chip" style="background:' . e($f) . '1F;color:' . e($f) . ';font-weight:700;white-space:nowrap">' . e($t) . '</span>';
}

// ---- zlúčenie klientov (duplikáty) ----
function zluc_klienta(int $zdroj, int $ciel): bool {
  if ($zdroj === $ciel) return false;
  $g = q('SELECT * FROM organizacia WHERE id=?', [$zdroj])->fetch(); $tg = q('SELECT * FROM organizacia WHERE id=?', [$ciel])->fetch();
  if (!$g || !$tg) return false;
  db()->beginTransaction();
  q('UPDATE objednavka SET organizacia_id=? WHERE organizacia_id=?', [$ciel, $zdroj]); q('UPDATE kontakt SET organizacia_id=? WHERE organizacia_id=?', [$ciel, $zdroj]);
  q('UPDATE kontakt_udaj SET organizacia_id=? WHERE organizacia_id=?', [$ciel, $zdroj]); q('UPDATE uloha SET organizacia_id=? WHERE organizacia_id=?', [$ciel, $zdroj]);
  q('UPDATE IGNORE ucast_skoly SET organizacia_id=? WHERE organizacia_id=?', [$ciel, $zdroj]); q('UPDATE organizacia SET nadradena_id=? WHERE nadradena_id=?', [$ciel, $zdroj]);
  foreach (['ico', 'dic', 'ic_dph', 'ulica', 'psc', 'mesto', 'web', 'kraj_id'] as $k) if (($tg[$k] ?? '') === '' || $tg[$k] === null) q("UPDATE organizacia SET $k=? WHERE id=?", [$g[$k], $ciel]);
  q('DELETE FROM organizacia WHERE id=?', [$zdroj]); db()->commit();
  log_akcia('organizacia', $ciel, 'zlúčený s klientom', $g['nazov']); return true;
}
function nazov_kluc(string $s): string {
  $s = mb_strtolower($s); $s = strtr($s, ['á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ŕ' => 'r', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z', '–' => ' ', '-' => ' ']);
  $s = preg_replace('~\((.*?)\)~', ' $1 ', $s);
  $s = preg_replace('~\b(s\.?\s?r\.?\s?o\.?|spol\.?|a\.?\s?s\.?|n\.?\s?o\.?|o\.?\s?z\.?|k\.?\s?s\.?|ok|se|gmbh|ltd|inc|slovakia|slovensko|sk|v\.?\s?o\.?\s?s\.?|z\.?\s?s\.?)\b~u', ' ', $s);
  $s = preg_replace('~[^a-z0-9 ]+~', ' ', $s); return trim(preg_replace('~\s+~', ' ', $s));
}

// ---------- Jednotný formát telefónov: 00421 / 00420 / 00xx ----------
function tel_cz_hint(string $txt): bool {
  return (bool)preg_match('~[ěřůĚŘŮ]|\b(Praha|Praze|Brno|Ostrava|Olomouc|Zlín|Opava|Plzeň|Pardubice|Liberec|Hradec|Jihlava|Karviná|Kladno|Třinec)\b|Česk|ČR\b|\bCZ\b~u', $txt);
}
function tel_jeden(string $s, bool $cz): array {
  // vráti [nová hodnota, stav]: stav = ok | odhad | nedá
  $s0 = $s; $s = preg_replace('~^[\s:(]+~u', '', $s); $s = preg_replace('~^\+(\d{3})\)~', '+$1', $s);
  if (!preg_match('~^\s*(\+?[\d][\d\s\-/().]*\d)(.*)$~u', $s, $m)) return [$s0, 'nedá'];
  $num = $m[1]; $rest = trim($m[2]); $plus = str_starts_with(ltrim($num), '+');
  $d = preg_replace('~\D~', '', $num);
  $cc = null; $nat = null; $st = 'ok';
  if ($plus || str_starts_with($d, '00')) {
    $x = $plus ? $d : substr($d, 2);
    if (str_starts_with($x, '421')) { $cc = '421'; $nat = ltrim(substr($x, 3), '0'); }
    elseif (str_starts_with($x, '420')) { $cc = '420'; $nat = substr($x, 3); }
    elseif (strlen($x) >= 8 && strlen($x) <= 15) { $g = trim(chunk_split($x, 3, ' ')); return ['00' . $g . ($rest !== '' ? ' – ' . ltrim($rest, " -–,:") : ''), 'ok']; }
  } elseif (preg_match('~^0?(421|420)(\d{9,10})$~', $d, $mm)) { $cc = $mm[1]; $nat = ltrim($mm[2], '0'); }
  elseif (strlen($d) === 10 && $d[0] === '0') { $cc = '421'; $nat = substr($d, 1); }
  elseif (strlen($d) === 9) {
    $nat = $d; $f = $d[0];
    if ($f === '9' || $f === '8') $cc = $cz ? '420' : '421';
    elseif ($f === '6' || $f === '7') $cc = '420';
    else { $cc = $cz ? '420' : '421'; $st = 'odhad'; }
  }
  if (!$cc || strlen((string)$nat) !== 9) return [$s0, 'nedá'];
  if ($cc === '421' && $nat[0] === '2') $g = substr($nat, 0, 1) . ' ' . substr($nat, 1, 4) . ' ' . substr($nat, 5);
  elseif ($cc === '421' && $nat[0] !== '9') $g = substr($nat, 0, 2) . ' ' . substr($nat, 2, 3) . ' ' . substr($nat, 5);
  else $g = substr($nat, 0, 3) . ' ' . substr($nat, 3, 3) . ' ' . substr($nat, 6, 3);
  $out = '00' . $cc . ' ' . $g;
  $rest = trim(ltrim($rest, " -–,:"));
  if ($rest !== '') { if (preg_match('~\d{6}~', preg_replace('~\D~', '', $rest))) $st = 'nedá'; else $out .= ' – ' . $rest; }
  return [$st === 'nedá' ? $s0 : $out, $st];
}
function tel_norm(string $s, bool $cz = false): string { return tel_jeden(trim($s), $cz)[0]; }
