<?php
// Príjem objednávok z formulára na nakac.sk (JSON, POST). Bez kľúča nič neprijme.
require dirname(__DIR__) . '/app/bootstrap.php';
migruj();
header('Content-Type: application/json; charset=utf-8');
$odp = function (int $kod, array $d) { http_response_code($kod); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $odp(405, ['ok' => false, 'chyba' => 'Použite POST.']);
$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$kluc = nast('prijem_kluc');
if ($kluc === '' || !hash_equals($kluc, (string)($in['kluc'] ?? ''))) $odp(403, ['ok' => false, 'chyba' => 'Neplatný kľúč.']);
$t = fn($v, int $n = 190) => mb_substr(trim((string)($v ?? '')), 0, $n);
// e-mail z formulára nakac.sk (predmet „Objednávka: …“ + text) → štruktúrované údaje
if (isset($in['text']) && !isset($in['organizacia'])) {
  $raw = (string)$in['text'];
  $raw = preg_replace('~<\s*(br|/p|/div|/tr|/li|/h\d)\b[^>]*>~i', "\n", $raw);
  $tx = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $tx = str_replace(["\r", '*'], ['', ''], $tx);
  $pole = function (string $n) use ($tx) { return preg_match('~^\s*' . preg_quote($n, '~') . '\s*:[ \t]*(.*)$~mu', $tx, $m) ? trim($m[1]) : ''; };
  $num = fn($v) => (float)str_replace([' ', ','], ['', '.'], preg_replace('~[^0-9,. ]~u', '', (string)$v));
  $hash = substr(md5(preg_replace('~\s+~', ' ', $tx)), 0, 12);
  if (q('SELECT 1 FROM objednavka WHERE poznamka LIKE ?', ['%[web ' . $hash . ']%'])->fetchColumn()) $odp(200, ['ok' => true, 'duplicita' => true]);
  $univ = $pole('Univerzita'); $fak = $pole('Fakulta'); if ($fak === '-') $fak = '';
  $adr = $pole('Adresa'); $ulica = $adr; $psc = ''; $mesto = '';
  if (preg_match('~^(.*?),?\s*(\d{3}\s?\d{2})[, ]+\s*(.+)$~u', $adr, $m)) { $ulica = trim($m[1], ' ,'); $psc = str_replace(' ', '', $m[2]); $mesto = trim($m[3]); }
  $nazov = $fak !== '' && $univ !== '' ? $fak . ', ' . $univ : ($univ ?: $fak);
  $ico = $pole('IČO');
  if ($nazov === '') $nazov = (string)(q("SELECT nazov FROM organizacia WHERE REPLACE(ico,' ','')=? LIMIT 1", [preg_replace('~\D~', '', $ico)])->fetchColumn() ?: 'NEIDENTIFIKOVATEĽNÉ (IČO ' . $ico . ')');
  $in['organizacia'] = ['nazov' => $nazov, 'typ' => $univ !== '' ? ($fak !== '' ? 'fakulta' : 'vysoka_skola') : 'firma', 'ico' => $ico, 'dic' => $pole('DIČ'), 'ic_dph' => preg_match('~^[A-Z]{2}\d~', $pole('IČ DPH')) ? $pole('IČ DPH') : '', 'ulica' => $ulica, 'psc' => $psc, 'mesto' => $mesto];
  $in['kontakt'] = ['meno' => $pole('Meno a priezvisko'), 'email' => $pole('Email'), 'telefon' => $pole('Telefón')];
  $kedy = preg_match('~(\d{4}-\d\d-\d\d),?\s*(\d\d?:\d\d)~', $tx, $m) ? $m[1] . ' ' . $m[2] : '';
  $suma = $num($pole('Cena bez DPH'));
  $pozn = $pole('Poznámka');
  $in['polozky'] = [];
  $predmet = (string)($in['predmet'] ?? '');
  if (preg_match('~časopis~iu', $predmet . ' ' . $tx) && preg_match('~Číslo časopisu:\s*([^\d,]+)\s+(\d{4})~u', $tx, $m)) {
    $mes = ['január' => 1, 'február' => 2, 'marec' => 3, 'apríl' => 4, 'máj' => 5, 'jún' => 6, 'júl' => 7, 'august' => 8, 'september' => 9, 'október' => 10, 'november' => 11, 'december' => 12][mb_strtolower(trim($m[1]))] ?? 0;
    $in['podujatie'] = sprintf('Kam po strednej %02d/%s', $mes, $m[2]);
    preg_match_all('~^\s*\d+\)\s*(.+)$~mu', $tx, $mm); $popis = [];
    foreach ($mm[1] as $r) { $st = preg_match('~Počet strán:\s*([^,]+)~u', $r, $x) ? trim($x[1]) : ''; $ty = preg_match('~Typ inzercie:\s*([^,;]+)~u', $r, $x) ? trim($x[1]) : 'inzercia'; $popis[] = $ty . ($st !== '' ? ' (' . str_replace('strana', ' strana', $st) . ')' : ''); }
    $in['polozky'][] = ['nazov' => 'Inzercia: ' . ($popis ? implode(' + ', $popis) : 'časopis'), 'mnozstvo' => 1, 'cena' => $suma];
  } else {
    $mestoP = preg_match('~Objednávka:\s*Kam na vysokú\s+(.+)$~u', $predmet, $m) ? trim($m[1]) : '';
    $rok = preg_match('~Kam na vysokú\s+(\d{4})~u', $tx, $m) ? $m[1] : '';
    $in['podujatie'] = trim('Kam na vysokú ' . $mestoP . ' ' . $rok);
    $in['velkost_m2'] = $num($pole('Veľkosť výstavnej plochy (m2)'));
    foreach (['Extra káva (počet)' => 'Extra káva', 'Extra obed mäso (počet)' => 'Obed mäso', 'Extra obed vege (počet)' => 'Obed vege', 'Parkovanie (počet miest)' => 'Parkovanie'] as $k => $n) {
      $v = $pole($k); if (preg_match('~^(\d+)\s*\(([\d.,]+)~u', $v, $x) && (int)$x[1] > 0) $in['polozky'][] = ['nazov' => $n, 'mnozstvo' => (int)$x[1], 'cena' => $num($x[2])]; }
    foreach (['Plagáty a bannery mimo stánku', 'Prezentácia na pódiu', 'Rozdávanie letákov mimo stánku'] as $n) {
      $v = $pole($n); if (preg_match('~^Áno\s*\(([\d.,]+)~iu', $v, $x)) $in['polozky'][] = ['nazov' => $n, 'mnozstvo' => 1, 'cena' => $num($x[1])]; }
  }
  $in['poznamka'] = 'Objednávka z formulára nakac.sk' . ($kedy ? ' ' . $kedy : '') . ' – objednal ' . trim($in['kontakt']['meno'] . ', ' . $in['kontakt']['email'] . ', ' . $in['kontakt']['telefon'], ', ') . ($pozn !== '' ? "\nPoznámka klienta: " . $pozn : '') . "\nSuma podľa webu: " . number_format($suma, 2, ',', ' ') . " € bez DPH [web $hash]";
  $in['suma_web'] = $suma;
}
$o = $in['organizacia'] ?? []; $k = $in['kontakt'] ?? [];
if ($t($o['nazov'] ?? '') === '') $odp(422, ['ok' => false, 'chyba' => 'Chýba názov organizácie.']);
$pod = isset($in['podujatie_id']) ? q('SELECT id FROM podujatie WHERE id=?', [(int)$in['podujatie_id']])->fetchColumn() : q('SELECT id FROM podujatie WHERE nazov=? ORDER BY datum DESC LIMIT 1', [$t($in['podujatie'] ?? '')])->fetchColumn();
if (!$pod && ($in['podujatie'] ?? '') !== '') $pod = q('SELECT id FROM podujatie WHERE nazov LIKE ? ORDER BY rocnik DESC, datum DESC LIMIT 1', ['%' . $t($in['podujatie']) . '%'])->fetchColumn();
if (!$pod) $odp(422, ['ok' => false, 'chyba' => 'Neznáme podujatie.']);
$pod = (int)$pod;
db()->beginTransaction();
try {
  // organizácia: podľa IČO, inak podľa presného názvu
  $ico = preg_replace('~\D~', '', (string)($o['ico'] ?? ''));
  $gid = $ico !== '' ? q("SELECT id FROM organizacia WHERE REPLACE(REPLACE(ico,' ',''),'_','')=? LIMIT 1", [$ico])->fetchColumn() : false;
  if (!$gid) $gid = q('SELECT id FROM organizacia WHERE nazov=? LIMIT 1', [$t($o['nazov'], 255)])->fetchColumn();
  if (!$gid) {
    $typ = in_array($o['typ'] ?? '', array_keys(TYPY_ORG), true) ? $o['typ'] : 'ina';
    q('INSERT INTO organizacia (nazov,typ,ico,dic,ic_dph,ulica,psc,mesto) VALUES (?,?,?,?,?,?,?,?)', [$t($o['nazov'], 255), $typ, $t($o['ico'] ?? '', 20) ?: null, $t($o['dic'] ?? '', 20) ?: null, $t($o['ic_dph'] ?? '', 20) ?: null, $t($o['ulica'] ?? '') ?: null, $t($o['psc'] ?? '', 10) ?: null, $t($o['mesto'] ?? '', 120) ?: null]);
    $gid = db()->lastInsertId();
  }
  $gid = (int)$gid; $kid = null;
  if ($t($k['meno'] ?? '') !== '' || $t($k['email'] ?? '') !== '') {
    $mail = mb_strtolower($t($k['email'] ?? ''));
    $kid = $mail !== '' ? q("SELECT kontakt_id FROM kontakt_udaj WHERE organizacia_id=? AND druh='email' AND hodnota=? AND kontakt_id IS NOT NULL LIMIT 1", [$gid, $mail])->fetchColumn() : false;
    if (!$kid) {
      $s = !empty($k['suhlas_novinky']);
      q('INSERT INTO kontakt (organizacia_id,meno,funkcia,suhlas_novinky,suhlas_datum) VALUES (?,?,?,?,?)', [$gid, $t($k['meno'] ?? '') ?: $mail, $t($k['funkcia'] ?? '') ?: null, $s ? 1 : 0, $s ? date('Y-m-d') : null]);
      $kid = (int)db()->lastInsertId();
      if ($mail !== '') q("INSERT INTO kontakt_udaj (organizacia_id,kontakt_id,druh,hodnota) VALUES (?,?,'email',?)", [$gid, $kid, $mail]);
      if ($t($k['telefon'] ?? '') !== '') q("INSERT INTO kontakt_udaj (organizacia_id,kontakt_id,druh,hodnota) VALUES (?,?,'telefon',?)", [$gid, $kid, $t($k['telefon'])]);
    }
  }
  q("INSERT INTO objednavka (cislo,organizacia_id,kontakt_id,podujatie_id,zdroj,stav,poznamka) VALUES (?,?,?,?,'nakac','nova',?)", [$c = nove_cislo(), $gid, $kid ?: null, $pod, $t($in['poznamka'] ?? '', 5000) ?: null]);
  $oid = (int)db()->lastInsertId();
  pridaj_povinne($oid, $pod);
  $v = (float)str_replace(',', '.', (string)($in['velkost_m2'] ?? 0)); $chyby = [];
  if ($v > 0) {
    $f = cena_stanku($pod, $v);
    if ($f) vloz($oid, (int)$f['id'], $f['nazov'], 1, $v, (float)$f['cena_bez_dph'], (float)$f['sadzba_dph']);
    elseif ($r = cena_m2($pod)) vloz($oid, (int)$r['id'], 'Stánok ' . m2txt($v) . ' m²', $v, $v, (float)$r['cena_bez_dph'], (float)$r['sadzba_dph']);
    else $chyby[] = "stánok $v m² – chýba cena v cenníku";
  }
  foreach ((array)($in['polozky'] ?? []) as $p) {
    $n = $t($p['nazov'] ?? ''); $mn = max(0, (float)str_replace(',', '.', (string)($p['mnozstvo'] ?? 1)));
    if ($n === '' || $mn <= 0) continue;
    $cp = q('SELECT c.* ' . cen_sql("c.povinna=0 AND c.jednotka NOT IN ('m²','m2','stánok') AND c.nazov=?"), [$pod, $n])->fetch();
    if ($cp) vloz($oid, (int)$cp['id'], $cp['nazov'], $mn, null, (float)$cp['cena_bez_dph'], (float)$cp['sadzba_dph']);
    elseif (isset($p['cena'])) vloz($oid, null, $n, $mn, null, (float)$p['cena'], 23); // cena tak, ako ju videl klient na webe
    else $chyby[] = "„{$n}“ – nie je v cenníku";
  }
  if (isset($in['suma_web'])) { $crm = (float)q('SELECT COALESCE(SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)),0) FROM objednavka_polozka WHERE objednavka_id=?', [$oid])->fetchColumn();
    if (abs($crm - (float)$in['suma_web']) > 0.05) $chyby[] = 'suma na webe ' . number_format((float)$in['suma_web'], 2, ',', ' ') . ' €, v CRM ' . number_format($crm, 2, ',', ' ') . ' € bez DPH'; }
  if ($chyby) q('UPDATE objednavka SET poznamka=CONCAT(COALESCE(poznamka,""), ?) WHERE id=?', ["\n[Skontrolovať: " . implode('; ', $chyby) . ']', $oid]);
  q("INSERT INTO aktivita (pouzivatel_id,objekt,objekt_id,akcia,detail) VALUES (NULL,'objednavka',?,'objednávka z nakac.sk',?)", [$oid, $c]);
  uloha_auto('potvrdit-' . $oid, 'Potvrdiť objednávku ' . $c . ' – ' . $t($o['nazov']), date('Y-m-d'), ['obj' => $oid, 'org' => $gid]);
  db()->commit();
} catch (Throwable $e) { db()->rollBack(); error_log('CRM príjem: ' . $e->getMessage()); $odp(500, ['ok' => false, 'chyba' => 'Objednávku sa nepodarilo uložiť.']); }
se_auto();
upozorni('Nová objednávka ' . $c . ' – ' . $t($o['nazov']), "Z webu nakac.sk prišla nová objednávka.\n\nKlient: " . $t($o['nazov']) . "\nČíslo: $c\n" . ($chyby ? "Skontrolovať: " . implode('; ', $chyby) . "\n" : '') . "\nPotvrdiť: https://crm.nakac.sk/?p=objednavka&id=$oid\n");
$odp(200, ['ok' => true, 'cislo' => $c]);
