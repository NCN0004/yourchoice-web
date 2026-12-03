<?php
// Doplnky: aktualizácia databázy, nastavenia, automatické úlohy, upozornenia, e-maily

const DB_VERZIA = 3;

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
  q("UPDATE uloha u JOIN faktura f ON u.kluc=CONCAT('upomienka-', f.id) SET u.hotovo=NOW() WHERE u.hotovo IS NULL AND f.zaplatena IS NOT NULL");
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
  foreach (q("SELECT f.id, f.cislo, f.objednavka_id, g.nazov, o.organizacia_id FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id WHERE f.zaplatena IS NULL AND f.splatnost < CURDATE()")->fetchAll() as $f)
    uloha_auto('upomienka-' . $f['id'], 'Upomienka – faktúra ' . ($f['cislo'] ?: '') . ' – ' . $f['nazov'], date('Y-m-d'), ['obj' => $f['objednavka_id'], 'org' => $f['organizacia_id']]);
  se_auto();
}

// počty pre zvonček v hlavičke
function upozornenia(): array {
  $u = user();
  return [
    'nove' => (int)q("SELECT COUNT(*) FROM objednavka WHERE stav='nova'")->fetchColumn(),
    'po_splatnosti' => (int)q('SELECT COUNT(*) FROM faktura WHERE zaplatena IS NULL AND splatnost < CURDATE()')->fetchColumn(),
    'ulohy' => (int)q('SELECT COUNT(*) FROM uloha WHERE hotovo IS NULL AND termin <= CURDATE() AND (pouzivatel_id IS NULL OR pouzivatel_id=?)', [$u['id'] ?? 0])->fetchColumn(),
  ];
}

// jednoduché odoslanie e-mailu cez SMTP (SSL, port 465) – iba ak je to v Nastaveniach zapnuté
function posli_email(string $komu, string $predmet, string $text): bool {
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
  $w("MAIL FROM:<$user>"); $w("RCPT TO:<$komu>"); $w('DATA');
  $h = "From: CRM NAKAC <$user>\r\nTo: <$komu>\r\nSubject: =?UTF-8?B?" . base64_encode($predmet) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\nDate: " . date('r') . "\r\n\r\n";
  $res = $w($h . chunk_split(base64_encode($text)) . "\r\n.");
  $w('QUIT'); fclose($s);
  return strpos($res, '250') === 0;
}
function upozorni(string $predmet, string $text): void { posli_email(nast('notif_komu', 'info@nakac.sk'), $predmet, $text); }

// text ranného prehľadu (pre e-mail aj náhľad v Nastaveniach)
function ranny_prehlad_text(): string {
  $n = q("SELECT o.cislo, g.nazov, p.nazov pod FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.zdroj<>'import' AND o.vytvorene >= NOW() - INTERVAL 1 DAY ORDER BY o.vytvorene")->fetchAll();
  $f = q("SELECT f.cislo, g.nazov, f.suma_s_dph, f.splatnost FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id WHERE f.zaplatena IS NULL AND f.splatnost < CURDATE() ORDER BY f.splatnost LIMIT 15")->fetchAll();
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
