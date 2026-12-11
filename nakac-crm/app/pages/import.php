<?php
need('edit');
// Import z CSV (z Google tabuľky: Súbor → Stiahnuť → CSV). Najprv skúšobný prechod (nič sa neuloží), potom ostrý import.
$TYPY = [
  'klienti' => ['Klienti (VŠ, fakulty, firmy, inštitúcie)', ['nazov' => 'Názov*', 'typ' => 'Typ', 'nadradena' => 'Patrí pod', 'ico' => 'IČO', 'dic' => 'DIČ', 'ic_dph' => 'IČ DPH', 'ulica' => 'Ulica', 'psc' => 'PSČ', 'mesto' => 'Mesto', 'web' => 'Web', 'vystavovatelia' => 'Počet vystavovateľov', 'kontakt' => 'Kontaktná osoba', 'funkcia' => 'Funkcia', 'email' => 'E‑mail(y)', 'telefon' => 'Telefón(y)', 'suhlas' => 'Súhlas s novinkami']],
  'skoly' => ['Stredné školy', ['kraj' => 'Kraj*', 'mesto' => 'Mesto*', 'nazov' => 'Názov školy*', 'kontakt' => 'Kontaktná osoba', 'email' => 'E‑mail(y)', 'telefon' => 'Telefón(y)']],
  'ucasti' => ['Účasť škôl na Kam na vysokú', ['nazov' => 'Názov školy*', 'mesto' => 'Mesto', 'zastavka' => 'Zastávka*', 'rocnik' => 'Ročník', 'datum' => 'Dátum', 'ucast' => 'Účasť* (organizovane / iba študenti / neboli)', 'pocet' => 'Počet']],
  'cennik' => ['Cenník', ['projekt' => 'Projekt*', 'rocnik' => 'Ročník*', 'nazov' => 'Položka*', 'jednotka' => 'Jednotka (m² = cena za 1 m², stánok = celý stánok)', 'velkost' => 'Veľkosť stánku m²', 'cena' => 'Cena bez DPH*', 'dph' => 'DPH %', 'platne_do' => 'Platné do (RRRR-MM-DD)', 'podujatie' => 'Len pre podujatie (inak celý ročník)']],
  'objednavky' => ['Objednávky (aj história)', ['projekt' => 'Projekt*', 'rocnik' => 'Ročník*', 'podujatie' => 'Podujatie*', 'datum' => 'Dátum podujatia', 'mesto' => 'Mesto podujatia', 'kraj' => 'Kraj podujatia', 'druh' => 'Druh (podujatie / číslo časopisu)', 'klient' => 'Klient*', 'typ' => 'Typ klienta', 'ico' => 'IČO', 'dic' => 'DIČ', 'ic_dph' => 'IČ DPH', 'ulica' => 'Adresa', 'kontakt' => 'Kontaktná osoba', 'email' => 'E‑mail', 'telefon' => 'Telefón', 'datum_obj' => 'Dátum objednávky', 'polozka' => 'Položka*', 'velkost' => 'Veľkosť stánku m²', 'mnozstvo' => 'Množstvo', 'cena' => 'Cena bez DPH*', 'dph' => 'DPH %', 'vystavovatelia' => 'Počet vystavovateľov', 'stanok' => 'Stánok', 'stav' => 'Stav', 'faktura' => 'Faktúra č.', 'zaplatene_dna' => 'Zaplatené dňa', 'poznamka' => 'Poznámka']],
  'naklady' => ['Náklady podujatí a čísel časopisu', ['podujatie' => 'Podujatie / číslo*', 'rocnik' => 'Ročník', 'polozka' => 'Položka*', 'kategoria' => 'Kategória', 'cena' => 'Cena bez DPH*', 'dph' => 'DPH %', 'dodavatel' => 'Dodávateľ', 'doklad' => 'Doklad', 'zaplatene' => 'Zaplatené (áno/nie)']],
];
$SYN = ['nazov' => ['nazov', 'polozka', 'sluzba', 'nazov skoly', 'nazov strednej skoly', 'skola', 'organizacia', 'firma', 'nazov organizacie', 'vystavovatel'], 'typ' => ['typ'], 'nadradena' => ['patri pod', 'univerzita', 'nadradena'],
  'ico' => ['ico'], 'dic' => ['dic'], 'ic_dph' => ['ic dph', 'icdph'], 'ulica' => ['ulica', 'adresa'], 'psc' => ['psc'], 'mesto' => ['mesto', 'obec'], 'web' => ['web', 'www'], 'kraj' => ['kraj'],
  'vystavovatelia' => ['pocet vystavovatelov', 'vystavovatelia', 'gaudeamus'], 'kontakt' => ['kontaktna osoba', 'kontakt', 'meno'], 'funkcia' => ['funkcia', 'pozicia'],
  'email' => ['email', 'e-mail', 'emaily', 'e-maily', 'mail'], 'telefon' => ['telefon', 'telefony', 'tel', 'mobil'], 'suhlas' => ['suhlas', 'suhlas s novinkami', 'gdpr'],
  'zastavka' => ['zastavka', 'podujatie', 'mesto zastavky'], 'rocnik' => ['rocnik', 'rok'], 'datum' => ['datum', 'datum podujatia'], 'ucast' => ['ucast', 'typ ucasti'], 'pocet' => ['pocet', 'pocet studentov', 'pocet tried'],
  'projekt' => ['projekt'], 'jednotka' => ['jednotka', 'mj'], 'cena' => ['cena bez dph', 'cena', 'suma bez dph', 'jednotkova cena'], 'dph' => ['dph', 'dph %', 'sadzba dph'],
  'podujatie' => ['podujatie', 'zastavka', 'cislo casopisu'], 'klient' => ['klient', 'organizacia', 'vystavovatel', 'firma', 'nazov'], 'polozka' => ['polozka', 'sluzba'], 'mnozstvo' => ['mnozstvo', 'pocet ks', 'ks'], 'stanok' => ['stanok', 'cislo stanku'], 'druh' => ['druh'], 'dic' => ['dic'], 'ic_dph' => ['ic dph', 'icdph'], 'telefon' => ['telefon', 'telefony', 'tel', 'mobil'], 'datum_obj' => ['datum objednavky'], 'faktura' => ['faktura', 'faktura c', 'cislo faktury'], 'zaplatene_dna' => ['zaplatene dna', 'datum uhrady', 'datum platby'], 'poznamka' => ['poznamka'], 'kategoria' => ['kategoria'], 'dodavatel' => ['dodavatel'], 'doklad' => ['doklad'], 'zaplatene' => ['zaplatene'], 'velkost' => ['velkost', 'velkost stanku', 'm2', 'plocha', 'velkost m2', 'velkost stanku m2', 'velkost stanku m', 'velkost m'], 'platne_do' => ['platne do', 'platnost do', 'plati do'], 'stav' => ['stav']];
function norm(string $s): string { $s = mb_strtolower(trim($s)); $s = strtr($s, ['á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ŕ' => 'r', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z', '‑' => '-']); return trim(preg_replace('~[^a-z0-9%@.-]+~', ' ', $s)); }
function read_csv(string $f): array {
  $t = file_get_contents($f); $t = preg_replace('~^\xEF\xBB\xBF~', '', $t); if (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1250');
  $first = strtok($t, "\n"); $d = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
  $h = fopen('php://temp', 'r+'); fwrite($h, $t); rewind($h); $rows = []; while (($r = fgetcsv($h, 0, $d, '"', '')) !== false) if (array_filter($r, fn($x) => trim((string)$x) !== '')) $rows[] = $r; return $rows;
}
function split_vals(?string $s, bool $mail): array { if (!$s) return []; $p = preg_split($mail ? '~[,;\s/]+~' : '~[,;/\n]+~', $s); return array_values(array_unique(array_filter(array_map('trim', $p), fn($x) => $x !== '' && (!$mail || str_contains($x, '@'))))); }
function find_org(string $nazov, ?string $ico, ?string $mesto, ?string $typ = null): ?int {
  if ($ico) { $id = q('SELECT id FROM organizacia WHERE REPLACE(ico," ","")=?', [str_replace(' ', '', $ico)])->fetchColumn(); if ($id) return (int)$id; }
  $id = q('SELECT id FROM organizacia WHERE LOWER(TRIM(nazov))=LOWER(TRIM(?)) AND (? IS NULL OR mesto IS NULL OR LOWER(mesto)=LOWER(?)) AND (? IS NULL OR typ=?) LIMIT 1', [$nazov, $mesto ?: null, $mesto, $typ, $typ])->fetchColumn();
  return $id ? (int)$id : null;
}
function add_udaje(int $org, ?int $kid, ?string $em, ?string $tel): void {
  foreach (['email' => split_vals($em, true), 'telefon' => array_map('tel_norm', split_vals($tel, false))] as $druh => $vals) foreach ($vals as $v)
    if (!q('SELECT 1 FROM kontakt_udaj WHERE organizacia_id=? AND druh=? AND hodnota=?', [$org, $druh, $v])->fetchColumn()) q('INSERT INTO kontakt_udaj (organizacia_id,kontakt_id,druh,hodnota) VALUES (?,?,?,?)', [$org, $kid, $druh, $v]);
}
function add_kontakt(int $org, ?string $meno, ?string $fun = null, bool $suhlas = false): ?int {
  if (!$meno) return null; $k = q('SELECT id FROM kontakt WHERE organizacia_id=? AND LOWER(meno)=LOWER(?)', [$org, $meno])->fetchColumn();
  if ($k) return (int)$k; q('INSERT INTO kontakt (organizacia_id,meno,funkcia,suhlas_novinky,suhlas_datum) VALUES (?,?,?,?,?)', [$org, $meno, $fun, $suhlas ? 1 : 0, $suhlas ? date('Y-m-d') : null]); return (int)db()->lastInsertId();
}
function projekt_id(string $s): ?int { $n = norm($s); foreach (q('SELECT id,nazov,skratka FROM projekt')->fetchAll() as $p) if ($n === norm($p['nazov']) || $n === norm($p['skratka']) || str_contains($n, norm($p['nazov']))) return (int)$p['id']; return null; }
function datum_in(?string $s): ?string { if (!$s) return null; if (preg_match('~(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})~', $s, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]); $t = strtotime($s); return $t ? date('Y-m-d', $t) : null; }
function podujatie_id(int $proj, string $nazov, ?string $rocnik, ?string $datum): int {
  $id = q('SELECT id FROM podujatie WHERE LOWER(nazov)=LOWER(?) AND (? IS NULL OR rocnik=?)', [$nazov, $rocnik ?: null, $rocnik])->fetchColumn(); if ($id) return (int)$id;
  q('INSERT INTO podujatie (projekt_id,rocnik,nazov,datum) VALUES (?,?,?,?)', [$proj, $rocnik ?: rocnik_aktualny(), $nazov, datum_in($datum)]); return (int)db()->lastInsertId();
}

$tmpdir = APP_DIR . '/tmp'; @mkdir($tmpdir, 0700, true);
$typ = $_POST['typ'] ?? $_GET['typ'] ?? 'skoly'; if (!isset($TYPY[$typ])) $typ = 'skoly';
$stats = null; $errors = []; $preview = null; $map = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_FILES['subor']['tmp_name'])) {
  $tok = bin2hex(random_bytes(8)); move_uploaded_file($_FILES['subor']['tmp_name'], "$tmpdir/$tok.csv"); $_SESSION['imp'] = ['tok' => $tok, 'typ' => $typ, 'nazov' => $_FILES['subor']['name']];
}
$imp = $_SESSION['imp'] ?? null;
if ($imp && is_file("$tmpdir/{$imp['tok']}.csv")) {
  $typ = $imp['typ']; $rows = read_csv("$tmpdir/{$imp['tok']}.csv"); $head = array_shift($rows) ?: [];
  foreach ($TYPY[$typ][1] as $k => $lbl) { $map[$k] = null; foreach ($head as $i => $hname) if (in_array(norm($hname), $SYN[$k] ?? [$k], true)) { $map[$k] = $i; break; } }
  if (isset($_POST['map'])) foreach ($_POST['map'] as $k => $i) if (isset($map[$k]) || array_key_exists($k, $map)) $map[$k] = $i === '' ? null : (int)$i;
  $preview = ['head' => $head, 'rows' => array_slice($rows, 0, 8), 'count' => count($rows)];
  $run = post('beh');
  if ($run === 'skuska' || $run === 'ostry') {
    $LIM = ['ico' => 20, 'dic' => 20, 'ic_dph' => 20, 'psc' => 10, 'telefon' => 190, 'email' => 190, 'stanok' => 40, 'faktura' => 40, 'mesto' => 120, 'kontakt' => 190, 'funkcia' => 190];
    $g = function (array $r, string $k) use ($map, $LIM) { $v = ($map[$k] ?? null) !== null ? trim((string)($r[$map[$k]] ?? '')) : ''; return isset($LIM[$k]) ? mb_substr($v, 0, $LIM[$k]) : $v; };
    $kraje = []; foreach (q('SELECT id,nazov FROM kraj')->fetchAll() as $k) $kraje[norm($k['nazov'])] = (int)$k['id'];
    $stats = ['nove' => 0, 'existujuce' => 0, 'riadky' => 0, 'preskocene' => 0, 'objednavky' => 0];
    db()->beginTransaction();
    try {
      $orders = []; $fakt = [];
      foreach ($rows as $n => $r) {
        $stats['riadky']++; $line = $n + 2;
        if ($typ === 'klienti' || $typ === 'skoly') {
          $naz = $g($r, 'nazov'); if ($naz === '') { $stats['preskocene']++; $errors[] = "riadok $line: chýba názov"; continue; }
          $t = 'stredna_skola'; $kraj = null;
          if ($typ === 'skoly') { $kn = norm(str_replace(['kraj', 'samospravny'], '', norm($g($r, 'kraj')))); foreach ($kraje as $kk => $kid) if ($kn && str_starts_with($kk, mb_substr($kn, 0, 5))) $kraj = $kid; if (!$kraj) $errors[] = "riadok $line: neznámy kraj „" . $g($r, 'kraj') . '“'; }
          else { $tn = norm($g($r, 'typ')); $t = 'firma'; foreach (TYPY_ORG as $tk => $tl) if ($tn !== '' && (str_contains(norm($tl), $tn) || str_contains($tn, norm($tl)))) $t = $tk; if ($tn === '' && preg_match('~fakult~i', norm($naz))) $t = 'fakulta'; elseif ($tn === '' && preg_match('~univerzit|vysoka skola~', norm($naz))) $t = 'vysoka_skola'; }
          $org = find_org($naz, $g($r, 'ico') ?: null, $g($r, 'mesto') ?: null, $typ === 'skoly' ? 'stredna_skola' : null);
          if ($org) { $stats['existujuce']++; if ($kraj) q('UPDATE organizacia SET kraj_id=COALESCE(kraj_id,?) WHERE id=?', [$kraj, $org]); }
          else {
            $par = $g($r, 'nadradena') ? find_org($g($r, 'nadradena'), null, null) : null;
            q('INSERT INTO organizacia (nazov,typ,nadradena_id,ico,dic,ic_dph,ulica,psc,mesto,kraj_id,web,pocet_vystavovatelov) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
              [$naz, $t, $par, $g($r, 'ico') ?: null, $g($r, 'dic') ?: null, $g($r, 'ic_dph') ?: null, $g($r, 'ulica') ?: null, $g($r, 'psc') ?: null, $g($r, 'mesto') ?: null, $kraj, $g($r, 'web') ?: null, max(1, (int)$g($r, 'vystavovatelia'))]);
            $org = (int)db()->lastInsertId(); $stats['nove']++;
          }
          $kid = null; foreach (preg_split('~[;\n]+~', $g($r, 'kontakt')) as $meno) if (trim($meno) !== '') $kid = add_kontakt($org, trim($meno), $g($r, 'funkcia') ?: null, in_array(norm($g($r, 'suhlas')), ['ano', 'a', '1', 'yes', 'x'], true)) ?? $kid;
          add_udaje($org, $kid, $g($r, 'email'), $g($r, 'telefon'));
        }
        if ($typ === 'ucasti') {
          $u = norm($g($r, 'ucast')); $tt = str_starts_with($u, 'org') ? 'organizovane' : (str_contains($u, 'stud') || str_contains($u, 'iba') ? 'iba_studenti' : null);
          $org = find_org($g($r, 'nazov'), null, $g($r, 'mesto') ?: null, 'stredna_skola');
          if (!$org) { $stats['preskocene']++; $errors[] = "riadok $line: škola „" . $g($r, 'nazov') . '“ nie je v databáze (najprv importujte školy)'; continue; }
          if (!$tt) { $stats['existujuce']++; continue; } // neboli = bez záznamu
          $pid = podujatie_id(projekt_id('KNV'), $g($r, 'zastavka'), $g($r, 'rocnik') ?: null, $g($r, 'datum') ?: null);
          q('INSERT INTO ucast_skoly (organizacia_id,podujatie_id,typ,pocet) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE typ=VALUES(typ)', [$org, $pid, $tt, $g($r, 'pocet') === '' ? null : (int)$g($r, 'pocet')]); $stats['nove']++;
        }
        if ($typ === 'cennik') {
          $pj = projekt_id($g($r, 'projekt')); if (!$pj || $g($r, 'nazov') === '') { $stats['preskocene']++; $errors[] = "riadok $line: neznámy projekt alebo chýba položka"; continue; }
          $roc = $g($r, 'rocnik'); [$y] = explode('/', $roc . '/');
          $cpod = $g($r, 'podujatie') === '' ? null : (q('SELECT id FROM podujatie WHERE projekt_id=? AND rocnik=? AND nazov=?', [$pj, $roc, $g($r, 'podujatie')])->fetchColumn() ?: null);
          if ($g($r, 'podujatie') !== '' && !$cpod) { $stats['preskocene']++; $errors[] = "riadok $line: podujatie „" . $g($r, 'podujatie') . "“ v ročníku $roc neexistuje"; continue; }
          q('INSERT INTO cennik_polozka (projekt_id,rocnik,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,platne_od,platne_do,povinna,podujatie_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$pj, $roc, $g($r, 'nazov'), preg_match('~^m2$|^m²$|za m~i', $g($r, 'jednotka')) ? 'm²' : (preg_match('~^st[aá]nok~iu', $g($r, 'jednotka')) ? 'stánok' : ($g($r, 'jednotka') ?: 'ks')), $g($r, 'velkost') === '' ? null : num($g($r, 'velkost')), num($g($r, 'cena')), $g($r, 'dph') === '' ? 23 : num($g($r, 'dph')), ((int)$y ?: date('Y')) . '-09-01', (preg_match('~^\d{4}-\d{2}-\d{2}$~', $g($r, 'platne_do')) ? $g($r, 'platne_do') : ((int)$y ? (int)$y + 1 : date('Y') + 1) . '-08-31'), preg_match('~registra~i', $g($r, 'nazov')) ? 1 : 0, $cpod]); $stats['nove']++;
        }
        if ($typ === 'objednavky') {
          $pj = projekt_id($g($r, 'projekt')); $kl = $g($r, 'klient');
          if (!$pj || $kl === '' || $g($r, 'podujatie') === '') { $stats['preskocene']++; $errors[] = "riadok $line: chýba projekt, podujatie alebo klient"; continue; }
          $org = find_org($kl, $g($r, 'ico') ?: null, null);
          if (!$org) {
            $t = $g($r, 'typ'); if (!isset(TYPY_ORG[$t])) { $t = preg_match('~fakult~', norm($kl)) ? 'fakulta' : (preg_match('~univerzit|vysoka skola|akademia~', norm($kl)) ? 'vysoka_skola' : 'firma'); }
            q('INSERT INTO organizacia (nazov,typ,ico,dic,ic_dph,ulica) VALUES (?,?,?,?,?,?)', [$kl, $t, $g($r, 'ico') ?: null, $g($r, 'dic') ?: null, $g($r, 'ic_dph') ?: null, $g($r, 'ulica') ?: null]);
            $org = (int)db()->lastInsertId(); $stats['nove']++;
          } else {
            $stats['existujuce']++;
            q('UPDATE organizacia SET ico=COALESCE(ico,?), dic=COALESCE(dic,?), ic_dph=COALESCE(ic_dph,?), ulica=COALESCE(ulica,?) WHERE id=?', [$g($r, 'ico') ?: null, $g($r, 'dic') ?: null, $g($r, 'ic_dph') ?: null, $g($r, 'ulica') ?: null, $org]);
          }
          $kid = add_kontakt($org, $g($r, 'kontakt') ?: null); add_udaje($org, $kid, $g($r, 'email'), $g($r, 'telefon'));
          $pid = podujatie_id($pj, $g($r, 'podujatie'), $g($r, 'rocnik') ?: null, $g($r, 'datum') ?: null);
          if ($g($r, 'mesto') || $g($r, 'kraj') || $g($r, 'druh')) {
            $kr = null; $kn = norm($g($r, 'kraj')); foreach ($kraje as $kk => $kid2) if ($kn && str_starts_with($kk, mb_substr($kn, 0, 5))) $kr = $kid2;
            q('UPDATE podujatie SET mesto=COALESCE(mesto,?), kraj_id=COALESCE(kraj_id,?), druh=IF(?="cislo_casopisu","cislo_casopisu",druh) WHERE id=?', [$g($r, 'mesto') ?: null, $kr, $g($r, 'druh'), $pid]);
          }
          $key = "$pid-$org";
          if (!isset($orders[$key])) {
            $st = norm($g($r, 'stav')); $stav = 'zaplatena';
            if (isset(STAVY[$g($r, 'stav')])) $stav = $g($r, 'stav'); else foreach (STAVY as $sk => $sl) if ($st !== '' && str_starts_with(norm($sl), mb_substr($st, 0, 4))) $stav = $sk;
            $c = 'H-' . $pid . '-' . $org; $vyt = datum_in($g($r, 'datum_obj')) ?: (datum_in($g($r, 'datum')) ?: date('Y-m-d'));
            q('INSERT INTO objednavka (cislo,organizacia_id,kontakt_id,podujatie_id,stav,zdroj,stanok,poznamka,vytvorene,prijata) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)', [$c, $org, $kid, $pid, $stav, 'import', $g($r, 'stanok') ?: null, $g($r, 'poznamka') ?: null, $vyt . ' 12:00:00', datum_in($g($r, 'datum_obj')) ?: null]);
            $orders[$key] = (int)db()->lastInsertId(); $stats['objednavky']++;
            if ($g($r, 'faktura') !== '' || $g($r, 'zaplatene_dna') !== '') $fakt[$orders[$key]] = [$g($r, 'faktura'), datum_in($g($r, 'zaplatene_dna')), $stav];
          }
          if ($g($r, 'polozka') !== '') q('INSERT INTO objednavka_polozka (objednavka_id,nazov,mnozstvo,velkost_m2,cena_bez_dph,sadzba_dph,pocet_vystavovatelov) VALUES (?,?,?,?,?,?,?)', [$orders[$key], $g($r, 'polozka'), num($g($r, 'mnozstvo') ?: '1') ?: 1, $g($r, 'velkost') === '' ? null : num($g($r, 'velkost')), num($g($r, 'cena')), $g($r, 'dph') === '' ? 23 : num($g($r, 'dph')), $g($r, 'vystavovatelia') === '' ? null : (int)$g($r, 'vystavovatelia')]);
        }
        if ($typ === 'naklady') {
          $pod = q('SELECT id FROM podujatie WHERE LOWER(nazov)=LOWER(?) AND (?="" OR rocnik=?) ORDER BY id LIMIT 1', [$g($r, 'podujatie'), $g($r, 'rocnik'), $g($r, 'rocnik')])->fetchColumn();
          if (!$pod || $g($r, 'polozka') === '') { $stats['preskocene']++; $errors[] = "riadok $line: podujatie „" . $g($r, 'podujatie') . '“ neexistuje (najprv importujte objednávky) alebo chýba položka'; continue; }
          $k = norm($g($r, 'kategoria')); $kat = 'ine'; foreach (KAT_NAZOV as $kk => $kl2) if ($k !== '' && (norm($kl2) === $k || $kk === $k)) $kat = $kk;
          q('INSERT INTO naklad (podujatie_id,polozka,kategoria,cena_bez_dph,sadzba_dph,dodavatel,doklad,zaplatene) VALUES (?,?,?,?,?,?,?,?)', [(int)$pod, $g($r, 'polozka'), $kat, num($g($r, 'cena')), $g($r, 'dph') === '' ? 23 : num($g($r, 'dph')), $g($r, 'dodavatel') ?: null, $g($r, 'doklad') ?: null, in_array(norm($g($r, 'zaplatene')), ['ano', 'a', '1', 'x'], true) ? 1 : 0]);
          $stats['nove']++;
        }
      }
      foreach ($fakt ?? [] as $oid => [$cis, $zapl, $stv]) {
        $s = q('SELECT COALESCE(SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)),0) b, COALESCE(SUM(ROUND(mnozstvo*cena_bez_dph*(1-zlava_pct/100)*sadzba_dph/100,2)),0) d FROM objednavka_polozka WHERE objednavka_id=?', [$oid])->fetch();
        if (!q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zrusena IS NULL', [$oid])->fetchColumn())
          q('INSERT INTO faktura (objednavka_id,cislo,suma_bez_dph,suma_s_dph,zaplatena) VALUES (?,?,?,?,?)', [$oid, $cis ?: null, $s['b'], $s['b'] + $s['d'], $stv === 'zaplatena' ? ($zapl ?: null) : null]);
      }
      if ($run === 'ostry') { db()->commit(); log_akcia('import', 0, 'import ' . $typ, $imp['nazov'] . ': ' . json_encode($stats)); @unlink("$tmpdir/{$imp['tok']}.csv"); unset($_SESSION['imp']); }
      else db()->rollBack();
    } catch (Throwable $ex) { if (db()->inTransaction()) db()->rollBack(); $errors[] = 'Chyba: ' . $ex->getMessage(); }
  }
}
if (isset($_GET['zrusit'])) { unset($_SESSION['imp']); go('import'); }
layout_top('Import', 'import', 'Z Google tabuľky: Súbor → Stiahnuť → hodnoty oddelené čiarkou (.csv)');
if ($stats): ?><div class="<?= $errors ? 'err' : 'flash' ?>"><?= post('beh') === 'ostry' ? 'Import hotový' : 'Skúšobný prechod – nič sa neuložilo' ?>: <?= $stats['riadky'] ?> riadkov · nové záznamy <?= $stats['nove'] ?> · už existujúce <?= $stats['existujuce'] ?><?= $typ === 'objednavky' ? ' · objednávky ' . $stats['objednavky'] : '' ?> · preskočené <?= $stats['preskocene'] ?></div><?php endif;
if ($errors): ?><div class="err"><?= implode('<br>', array_map('e', array_slice($errors, 0, 30))) ?><?= count($errors) > 30 ? '<br>… a ďalších ' . (count($errors) - 30) : '' ?></div><?php endif;
if (!$imp || !$preview): card_start('1. Vyberte, čo importujete, a nahrajte súbor'); ?>
<form method="post" enctype="multipart/form-data" class="f"><?= csrf_field() ?><label class="fl">Čo importujete<select name="typ"><?= select_opts(array_map(fn($t) => $t[0], $TYPY), $typ) ?></select></label><label class="fl">Súbor CSV<input type="file" name="subor" accept=".csv,text/csv" required></label><div style="display:flex;align-items:flex-end"><button class="btn pri">Nahrať</button></div></form>
<h3 style="font-size:14px;margin:18px 0 6px">Odporúčané poradie</h3><ol class="muted" style="margin:0"><li>Cenník</li><li>Klienti</li><li>Stredné školy</li><li>Účasť škôl na Kam na vysokú</li><li>História objednávok</li></ol>
<h3 style="font-size:14px;margin:18px 0 6px">Stĺpce, ktoré CRM spozná samo</h3><?php foreach ($TYPY as $t) echo '<p class="muted"><b>' . e($t[0]) . ':</b> ' . e(implode(', ', $t[1])) . '</p>'; ?>
<p class="muted">* povinné. Viac e‑mailov alebo telefónov môže byť v jednej bunke, oddelených čiarkou alebo bodkočiarkou. Rovnaký klient (podľa IČO alebo názvu) sa nevytvorí dvakrát.</p>
<?php card_end(); else: card_start('2. Skontrolujte stĺpce – ' . $TYPY[$typ][0] . ' (' . $imp['nazov'] . ', ' . $preview['count'] . ' riadkov)', '<a class="btn sm" href="' . url('import', ['zrusit' => 1]) . '">Iný súbor</a>'); ?>
<form method="post" class="f"><?= csrf_field() ?>
<?php foreach ($TYPY[$typ][1] as $k => $lbl): ?><label class="fl"><?= e($lbl) ?><select name="map[<?= e($k) ?>]"><option value="">– nepoužiť –</option><?php foreach ($preview['head'] as $i => $h) echo '<option value="' . $i . '"' . ($map[$k] === $i ? ' selected' : '') . '>' . e($h) . '</option>'; ?></select></label><?php endforeach; ?>
<div style="flex-basis:100%;display:flex;gap:10px;flex-wrap:wrap"><button class="btn" name="beh" value="skuska">Skúšobný prechod (nič neuloží)</button><button class="btn pri" name="beh" value="ostry" onclick="return confirm('Naozaj importovať?')">Importovať</button></div></form>
<h3 style="font-size:14px;margin:18px 0 6px">Ukážka prvých riadkov</h3><div class="tw"><table><tr><?php foreach ($preview['head'] as $h) echo '<th>' . e($h) . '</th>'; ?></tr><?php foreach ($preview['rows'] as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>' . e($c) . '</td>'; echo '</tr>'; } ?></table></div>
<?php card_end(); endif; layout_bottom();
