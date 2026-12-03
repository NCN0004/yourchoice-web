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
$o = $in['organizacia'] ?? []; $k = $in['kontakt'] ?? [];
if ($t($o['nazov'] ?? '') === '') $odp(422, ['ok' => false, 'chyba' => 'Chýba názov organizácie.']);
$pod = isset($in['podujatie_id']) ? q('SELECT id FROM podujatie WHERE id=?', [(int)$in['podujatie_id']])->fetchColumn() : q('SELECT id FROM podujatie WHERE nazov=? ORDER BY datum DESC LIMIT 1', [$t($in['podujatie'] ?? '')])->fetchColumn();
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
    else $chyby[] = "„{$n}“ – nie je v cenníku";
  }
  if ($chyby) q('UPDATE objednavka SET poznamka=CONCAT(COALESCE(poznamka,""), ?) WHERE id=?', ["\n[Skontrolovať: " . implode('; ', $chyby) . ']', $oid]);
  q("INSERT INTO aktivita (pouzivatel_id,objekt,objekt_id,akcia,detail) VALUES (NULL,'objednavka',?,'objednávka z nakac.sk',?)", [$oid, $c]);
  uloha_auto('potvrdit-' . $oid, 'Potvrdiť objednávku ' . $c . ' – ' . $t($o['nazov']), date('Y-m-d'), ['obj' => $oid, 'org' => $gid]);
  db()->commit();
} catch (Throwable $e) { db()->rollBack(); error_log('CRM príjem: ' . $e->getMessage()); $odp(500, ['ok' => false, 'chyba' => 'Objednávku sa nepodarilo uložiť.']); }
se_auto();
upozorni('Nová objednávka ' . $c . ' – ' . $t($o['nazov']), "Z webu nakac.sk prišla nová objednávka.\n\nKlient: " . $t($o['nazov']) . "\nČíslo: $c\n" . ($chyby ? "Skontrolovať: " . implode('; ', $chyby) . "\n" : '') . "\nPotvrdiť: https://crm.nakac.sk/?p=objednavka&id=$oid\n");
$odp(200, ['ok' => true, 'cislo' => $c]);
