<?php
if (isset($_GET['sf_json']) && can('admin')) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(sf_api('GET', 'invoices/view/' . (int)$_GET['sf_json'] . '.json')['data'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); exit; }
$id = (int)($_GET['id'] ?? 0);
$o = $id ? q('SELECT o.*, g.nazov org, p.nazov pod, p.rocnik, p.projekt_id FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.id=?', [$id])->fetch() : null;
if ($id && !$o) go('objednavky');
// stánok: veľkosť × cena za 1 m² z cenníka, alebo dohodnutá suma
function pridaj_stanok(int $oid, int $pod): void {
  $v = post('velkost') === 'ina' ? num(post('velkost_ina')) : num(post('velkost'));
  if ($v <= 0) return;
  $zl = num(post('zlava', '0')); $pv = post('pocet_vyst') === '' ? null : (int)post('pocet_vyst');
  if (post('suma_stanku') !== '') { vloz($oid, null, 'Stánok ' . m2txt($v) . ' m² (dohodnutá cena)', 1, $v, num(post('suma_stanku')), 23, $zl, $pv); return; }
  $f = cena_stanku($pod, $v, q('SELECT DATE(vytvorene) FROM objednavka WHERE id=?', [$oid])->fetchColumn() ?: null);
  if ($f) { vloz($oid, (int)$f['id'], $f['nazov'], 1, $v, (float)$f['cena_bez_dph'], (float)$f['sadzba_dph'], $zl, $pv); return; }
  $r = cena_m2($pod);
  if (!$r) { flash('V cenníku tohto ročníka chýba cena stánku (pevná cena pre túto veľkosť ani cena za 1 m²). Stánok nebol pridaný.'); return; }
  vloz($oid, (int)$r['id'], 'Stánok ' . m2txt($v) . ' m²', $v, $v, (float)$r['cena_bez_dph'], (float)$r['sadzba_dph'], $zl, $pv);
}
function pridaj_dalsiu(int $oid): void {
  $mn = num(post('mnozstvo', '1')) ?: 1;
  if ((int)post('cennik_id')) { $c = q('SELECT * FROM cennik_polozka WHERE id=?', [(int)post('cennik_id')])->fetch(); if ($c) vloz($oid, (int)$c['id'], $c['nazov'], $mn, null, (float)$c['cena_bez_dph'], (float)$c['sadzba_dph']); }
  elseif (post('vlastna') !== '') vloz($oid, null, post('vlastna'), $mn, null, num(post('vlastna_cena')), num(post('vlastna_dph', '23')));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'nova') {
    $org = (int)post('organizacia_id'); $pod = (int)post('podujatie_id');
    if (!$org || !$pod) { flash('Vyberte klienta a podujatie.'); go('objednavka'); }
    q('INSERT INTO objednavka (cislo,organizacia_id,kontakt_id,podujatie_id,zdroj,stanok,poznamka,vytvoril_id) VALUES (?,?,?,?,?,?,?,?)', [nove_cislo(), $org, (int)post('kontakt_id') ?: null, $pod, 'rucne', post('stanok') ?: null, post('poznamka') ?: null, user()['id']]);
    $nid = (int)db()->lastInsertId(); log_akcia('objednavka', $nid, 'vytvorená', 'ručne');
    pridaj_povinne($nid, $pod); pridaj_stanok($nid, $pod); pridaj_dalsiu($nid);
    flash(flash() ?? 'Objednávka vytvorená.'); go('objednavka', ['id' => $nid]);
  }
  if ($a === 'stanok' && $id) { pridaj_stanok($id, (int)$o['podujatie_id']); flash(flash() ?? 'Stánok pridaný.'); }
  if ($a === 'polozka' && $id) { pridaj_dalsiu($id); flash('Položka pridaná.'); }
  if ($a === 'zmaz_polozku' && $id) { q('DELETE FROM objednavka_polozka WHERE id=? AND objednavka_id=?', [(int)post('pid'), $id]); log_akcia('objednavka', $id, 'položka zmazaná'); }
  if ($a === 'stav' && $id && isset(STAVY[post('stav')])) { $_POST['stav'] = post('stav') === 'potvrdena' && q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zrusena IS NULL', [$id])->fetchColumn() ? 'fakturovana' : post('stav'); $maF0 = (bool)q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zrusena IS NULL', [$id])->fetchColumn(); q('UPDATE objednavka SET stav=? WHERE id=?', [post('stav'), $id]); if ($maF0 && in_array(post('stav'), ['stornovana','nefakturovat','zrusena'], true)) $sfm0 = sf_zrus_sprava(sf_zrus_doklady($id)); log_akcia('objednavka', $id, 'zmena stavu', STAVY[$o['stav']] . ' → ' . STAVY[post('stav')]); flash('Stav zmenený.' . ($sfm0 ?? '')); }
  if ($a === 'zmaz_obj' && $id && can('admin')) {
    q('DELETE FROM faktura WHERE objednavka_id=?', [$id]); q('DELETE FROM objednavka_polozka WHERE objednavka_id=?', [$id]); q('UPDATE uloha SET objednavka_id=NULL WHERE objednavka_id=?', [$id]);
    q('DELETE FROM objednavka WHERE id=?', [$id]); log_akcia('objednavka', $id, 'objednávka zmazaná', $o['cislo'] . ' · ' . $o['org'] . ' · ' . $o['pod']); flash('Objednávka ' . $o['cislo'] . ' zmazaná.'); go('objednavky');
  }
  if ($a === 'presun' && $id && ($n = (int)post('organizacia_id')) && $n !== (int)$o['organizacia_id']) {
    $nn = (string)q('SELECT nazov FROM organizacia WHERE id=?', [$n])->fetchColumn();
    if ($nn !== '') { q('UPDATE objednavka SET organizacia_id=?, kontakt_id=NULL WHERE id=?', [$n, $id]); log_akcia('objednavka', $id, 'presunutá k inému klientovi', $o['org'] . ' → ' . $nn); flash('Objednávka presunutá ku klientovi „' . $nn . '“.'); }
  }
  if ($a === 'fakt_zaplatena' && $id) {
    $f = q('SELECT * FROM faktura WHERE id=? AND objednavka_id=?', [(int)post('fid'), $id])->fetch();
    $dna = preg_match('~^\d{4}-\d{2}-\d{2}$~', post('dna')) ? post('dna') : date('Y-m-d');
    if ($f) { q('UPDATE faktura SET zaplatena=? WHERE id=?', [$dna, $f['id']]); if (!q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zaplatena IS NULL AND zrusena IS NULL', [$id])->fetchColumn()) q("UPDATE objednavka SET stav='zaplatena' WHERE id=? AND stav NOT IN ('zrusena','stornovana','nefakturovat')", [$id]); log_akcia('objednavka', $id, 'faktúra uhradená', (string)$f['cislo'] . ' · ' . datum($dna)); flash('Faktúra ' . $f['cislo'] . ' označená ako zaplatená.'); }
  }
  if ($a === 'sf_vystav' && $id) {
    $r = sf_vystav($id, post('typ'), post('splatnost'), post('dodanie'), post('pozn'));
    flash($r['ok'] ? DOKLADY[post('typ')] . ' ' . $r['cislo'] . ' vystavená v SuperFaktúre. Teraz ju skontrolujte a odošlite klientovi.' : $r['chyba']);
    go('objednavka', ['id' => $id]);
  }
  if ($a === 'sf_vyuctuj' && $id) {
    $r = sf_vyuctuj((int)post('dan'), (array)($_POST['obj'] ?? []), post('dodanie'), post('splatnost'), post('pozn'));
    flash($r['ok'] ? 'Vyúčtovacia faktúra ' . $r['cislo'] . ' vystavená v SuperFaktúre (spolu ' . eur($r['spolu']) . ', na úhradu ' . eur($r['zostava']) . '). Skontrolujte ju a odošlite klientovi.' : $r['chyba']);
    go('objednavka', ['id' => $id]);
  }
  if ($a === 'sf_odosli' && $id) { $r = sf_odosli((int)post('fid'), trim(post('komu'))); flash($r['ok'] ? 'Doklad odoslaný na ' . post('komu') . '.' : $r['chyba']); go('objednavka', ['id' => $id]); }
  if ($a === 'prijata' && $id) { $d = post('prijata'); q('UPDATE objednavka SET prijata=? WHERE id=?', [preg_match('~^\d{4}-\d\d-\d\d$~', $d) ? $d : null, $id]); log_akcia('objednavka', $id, 'dátum prijatia objednávky', $d); flash('Dátum prijatia objednávky uložený.'); go('objednavka', ['id' => $id]); }
  if ($a === 'udaje' && $id) { q('UPDATE objednavka SET stanok=?, poznamka=?, kontakt_id=? WHERE id=?', [post('stanok') ?: null, post('poznamka') ?: null, (int)post('kontakt_id') ?: null, $id]); log_akcia('objednavka', $id, 'úprava údajov'); flash('Uložené.'); }
  go('objednavka', ['id' => $id]);
}
function stanok_polia(?array $r, int $pod = 0): string {
  $opts = '<option value="">bez stánku</option>'; foreach ($pod ? velkosti($pod) : VELKOSTI as $v) { $f = $pod ? cena_stanku($pod, (float)$v) : null; $c = $f ? (float)$f['cena_bez_dph'] : ($r ? $v * $r['cena_bez_dph'] : null); $opts .= '<option value="' . $v . '">' . m2txt((float)$v) . ' m²' . ($c !== null ? ' – ' . eur($c) . ($f ? ' (pevná cena)' : '') : '') . '</option>'; } $opts .= '<option value="ina">iná veľkosť…</option>';
  return '<label class="fl">Veľkosť stánku<select name="velkost">' . $opts . '</select></label><label class="fl">Iná veľkosť m²<input name="velkost_ina" inputmode="decimal" placeholder="napr. 6"></label>'
    . '<label class="fl">Dohodnutá suma za stánok bez DPH (nepovinné)<input name="suma_stanku" inputmode="decimal" placeholder="' . ($r ? 'inak ' . eur($r['cena_bez_dph']) . ' za 1 m²' : 'v cenníku chýba cena za m²') . '"></label>'
    . '<label class="fl">Zľava na stánok % <span style="font-weight:400">(viac miest: 2 → 6, 3 → 9, 4 → 12, 5 → 15, 6 → 18, 7 → 21, 8 → 24)</span><input name="zlava" value="0"></label><label class="fl">Počet vystavovateľov<input name="pocet_vyst" type="number" min="0"></label>';
}
if (!$id) {
  need('edit');
  $orgs = q("SELECT id,nazov FROM organizacia WHERE typ<>'stredna_skola' ORDER BY nazov")->fetchAll(PDO::FETCH_KEY_PAIR);
  $pods = q("SELECT p.id, CONCAT(p.nazov,' (',p.rocnik,')') n FROM podujatie p ORDER BY p.datum IS NULL, p.datum DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
  $selPod = (int)($_GET['pod'] ?? 0); $selOrg = (int)($_GET['org'] ?? 0);
  $cen = $selPod ? q('SELECT c.id, CONCAT(c.nazov," – ",REPLACE(FORMAT(c.cena_bez_dph,2),",",""), " € bez DPH") n FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik AND (c.podujatie_id IS NULL OR c.podujatie_id=p.id) WHERE p.id=? AND c.aktivna=1 AND c.povinna=0 AND c.jednotka NOT IN ("m²","m2","stánok") ORDER BY c.nazov', [$selPod])->fetchAll(PDO::FETCH_KEY_PAIR) : [];
  $pov = $selPod ? q('SELECT c.nazov, c.cena_bez_dph FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik AND (c.podujatie_id IS NULL OR c.podujatie_id=p.id) WHERE p.id=? AND c.aktivna=1 AND c.povinna=1', [$selPod])->fetchAll() : [];
  $kont = $selOrg ? q('SELECT id,meno FROM kontakt WHERE organizacia_id=?', [$selOrg])->fetchAll(PDO::FETCH_KEY_PAIR) : [];
  layout_top('Nová objednávka', 'objednavky', '<a href="' . url('objednavky') . '">Objednávky</a> / nová');
  card_start(); ?>
<form method="get" class="f" style="margin-bottom:16px"><input type="hidden" name="p" value="objednavka">
<label class="fl">1. Klient<select name="org" onchange="this.form.submit()"><option value="">vyberte…</option><?= select_opts($orgs, $selOrg) ?></select></label>
<label class="fl">2. Podujatie / číslo časopisu<select name="pod" onchange="this.form.submit()"><option value="">vyberte…</option><?= select_opts($pods, $selPod) ?></select></label></form>
<?php if ($selOrg && $selPod): ?><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="nova"><input type="hidden" name="organizacia_id" value="<?= $selOrg ?>"><input type="hidden" name="podujatie_id" value="<?= $selPod ?>">
<label class="fl">Kontakt<select name="kontakt_id"><option value="">–</option><?= select_opts($kont, '') ?></select></label><label class="fl">Číslo stánku<input name="stanok" placeholder="napr. B4"></label>
<p class="muted" style="flex-basis:100%;margin:6px 0 0"><b>3. Stánok</b><?= $pov ? ' · automaticky sa pridá: ' . e(implode(', ', array_map(fn($x) => $x['nazov'] . ' ' . eur($x['cena_bez_dph']), $pov))) : '' ?></p>
<?= stanok_polia(cena_m2($selPod), $selPod) ?>
<p class="muted" style="flex-basis:100%;margin:6px 0 0"><b>4. Ďalšia položka</b> (napr. káva navyše, inzercia)</p>
<label class="fl">Z cenníka<select name="cennik_id"><option value="">–</option><?= select_opts($cen, '') ?></select></label><label class="fl">Množstvo<input name="mnozstvo" value="1"></label>
<label class="fl">alebo vlastná položka<input name="vlastna"></label><label class="fl">Cena bez DPH<input name="vlastna_cena"></label>
<label class="fl w">Poznámka<textarea name="poznamka"></textarea></label><button class="btn pri">Vytvoriť objednávku</button></form>
<?php $bezSt = !cena_m2($selPod) && !q("SELECT 1 FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik AND (c.podujatie_id IS NULL OR c.podujatie_id=p.id) WHERE p.id=? AND c.aktivna=1 AND c.jednotka='stánok' LIMIT 1", [$selPod])->fetchColumn(); if ($selPod && ($bezSt || !$pov)): ?><p class="muted">V cenníku tohto ročníka ešte chýba <?= $bezSt ? 'cena stánku' : '' ?><?= $bezSt && !$pov ? ' a ' : '' ?><?= !$pov ? 'registračný poplatok' : '' ?>. <a href="<?= url('cennik') ?>">Doplniť cenník</a></p><?php endif; endif;
  card_end(); layout_bottom(); return;
}
$pol = q('SELECT * FROM objednavka_polozka WHERE objednavka_id=? ORDER BY id', [$id])->fetchAll();
$cen = q('SELECT id, CONCAT(nazov," – ",REPLACE(FORMAT(cena_bez_dph,2),",","")," €") n FROM cennik_polozka WHERE projekt_id=? AND rocnik=? AND (podujatie_id IS NULL OR podujatie_id=?) AND aktivna=1 AND jednotka NOT IN ("m²","m2","stánok") ORDER BY nazov', [$o['projekt_id'], $o['rocnik'], $o['podujatie_id']])->fetchAll(PDO::FETCH_KEY_PAIR);
$kont = q('SELECT id,meno FROM kontakt WHERE organizacia_id=?', [$o['organizacia_id']])->fetchAll(PDO::FETCH_KEY_PAIR);
$g = q('SELECT * FROM organizacia WHERE id=?', [$o['organizacia_id']])->fetch();
$pd = q('SELECT p.*, pr.nazov projekt, pr.skratka, pr.farba FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id WHERE p.id=?', [$o['podujatie_id']])->fetch();
$kid = $o['kontakt_id'] ?: (int)q('SELECT id FROM kontakt WHERE organizacia_id=? ORDER BY id LIMIT 1', [$o['organizacia_id']])->fetchColumn();
$k = $kid ? q('SELECT * FROM kontakt WHERE id=?', [$kid])->fetch() : null;
$kem = q("SELECT hodnota FROM kontakt_udaj WHERE organizacia_id=? AND druh='email' ORDER BY kontakt_id<=>? DESC, id LIMIT 1", [$o['organizacia_id'], $kid ?: null])->fetchColumn();
$ktel = q("SELECT hodnota FROM kontakt_udaj WHERE organizacia_id=? AND druh='telefon' ORDER BY kontakt_id<=>? DESC, id LIMIT 1", [$o['organizacia_id'], $kid ?: null])->fetchColumn();
$fakt = q('SELECT * FROM faktura WHERE objednavka_id=? AND zrusena IS NULL ORDER BY id', [$id])->fetchAll();
$fzr = q('SELECT * FROM faktura WHERE objednavka_id=? AND zrusena IS NOT NULL ORDER BY id', [$id])->fetchAll();
$hist = q("SELECT a.*, u.meno FROM aktivita a LEFT JOIN pouzivatel u ON u.id=a.pouzivatel_id WHERE a.objekt='objednavka' AND a.objekt_id=? ORDER BY a.cas DESC", [$id])->fetchAll();
$bez = 0; $dph = 0; foreach ($pol as $x) { $s = $x['mnozstvo'] * $x['cena_bez_dph'] * (1 - $x['zlava_pct'] / 100); $bez += $s; $dph += round($s * $x['sadzba_dph'] / 100, 2); }
$ini = function ($n) { $w = preg_split('~[\s,.\-–()]+~u', preg_replace('~\b(s\.?\s?r\.?\s?o|a\.?\s?s|spol|v|vo|na|a|z|s)\b\.?~iu', '', $n), -1, PREG_SPLIT_NO_EMPTY); return mb_strtoupper(mb_substr($w[0] ?? $n, 0, 1) . mb_substr($w[1] ?? '', 0, 1)); };
layout_top('Objednávka ' . $o['cislo'], 'objednavky', '<a href="' . url('objednavky') . '">Objednávky</a> / ' . e($o['cislo']), btn('Karta klienta', url('klient', ['id' => $o['organizacia_id']])) . btn('Podujatie', url('podujatie', ['id' => $o['podujatie_id']])));
$kroky = ['nova' => 'Nová', 'potvrdena' => 'Potvrdená', 'fakturovana' => 'Fakturovaná', 'zaplatena' => 'Zaplatená']; $ix = array_search($o['stav'], array_keys($kroky), true);
?>
<div class="ob-steps<?= $o['stav'] === 'zrusena' ? ' zrus' : '' ?>">
<?php $n = 0; foreach ($kroky as $sk => $st): $n++; $done = $ix !== false && $n - 1 < $ix; $now = $o['stav'] === $sk; ?>
<form method="post" class="ob-st<?= $done ? ' done' : '' ?><?= $now ? ' now' : '' ?>"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="<?= $sk ?>"><button <?= can('edit') && !$now ? '' : 'disabled' ?> title="<?= $now ? 'Aktuálny stav' : 'Zmeniť stav na ' . $st ?>"><span class="ob-n"><?= $done ? '✓' : $n ?></span><?= $st ?></button></form>
<?php if ($n < 4): ?><span class="ob-line<?= $done ? ' done' : '' ?>"></span><?php endif; endforeach; ?>
<span class="ob-meta"><?php if (in_array($o['stav'], ['zrusena','stornovana','nefakturovat','zaujem'], true)): ?><?= chip($o['stav']) ?> <?php endif; ?><?php $pr = $o['prijata'] ?: ($o['zdroj'] !== 'import' ? substr($o['vytvorene'], 0, 10) : ''); ?><span id="prijata">prijatá</span> <?php if (can('edit')): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="prijata"><input type="date" name="prijata" value="<?= e($pr) ?>" onchange="this.form.submit()" class="pr-in<?= $pr ? '' : ' chyba' ?>" title="Dátum, kedy sme objednávku dostali"></form><?php else: ?><?= $pr ? datum($pr) : '–' ?><?php endif; ?> · zdroj: <?= e(['import' => 'import z tabuľky', 'rucne' => 'zadaná ručne', 'nakac' => 'web nakac.sk'][$o['zdroj']] ?? $o['zdroj']) ?>
<?php if (can('edit') && $o['stav'] !== 'zrusena'): ?> · <form method="post" style="display:inline" onsubmit="return confirm('Zrušiť objednávku?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="zrusena"><button class="ob-link">zrušiť objednávku</button></form><?php endif; ?><?php if (can('edit') && !$fakt && in_array($o['stav'], ['nova','potvrdena'], true)): ?> · <form method="post" style="display:inline" onsubmit="return confirm('Objednávka je stornovaná a faktúra sa k nej robiť nebude?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="stornovana"><button class="ob-link st-link">stornovaná – nefakturovať</button></form> <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="nefakturovat"><button class="ob-link nf-link">nefakturovať</button></form><?php elseif (can('edit') && in_array($o['stav'], ['stornovana','nefakturovat'], true)): ?> · <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="potvrdena"><button class="ob-link">vrátiť na fakturáciu</button></form><?php endif; ?><?php if (can('admin')): ?> · <form method="post" style="display:inline" onsubmit="return confirm('Natrvalo zmazať objednávku aj s položkami a faktúrami? Nedá sa to vrátiť.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_obj"><button class="ob-link">zmazať</button></form><?php endif; ?></span>
</div>

<div class="ob-top">
<a class="ob-c" href="<?= url('klient', ['id' => $g['id']]) ?>"><span class="l">Klient</span><span class="ob-row"><span class="kc-kav" style="width:36px;height:36px;border-radius:10px"><?= e($ini($g['nazov'])) ?></span><span><b><?= e($g['nazov']) ?></b><small><?= e(TYPY_ORG[$g['typ']] ?? '') ?><?= $g['ico'] ? ' · IČO ' . e($g['ico']) : '' ?></small></span></span></a>
<div class="ob-c"><span class="l">Kontaktná osoba<?= !$o['kontakt_id'] && $k ? ' <span class="muted">(hlavný kontakt klienta)</span>' : '' ?></span><?php if ($k || $kem || $ktel): ?><?= !empty($k['meno']) ? '<b>' . e($k['meno']) . '</b>' : '<span class="muted" style="font-size:12.5px">meno nezadané</span>' ?><span class="kc-vl" style="margin-top:2px"><?php if ($kem): ?><a href="mailto:<?= e($kem) ?>"><span>✉</span><?= e($kem) ?></a><?php endif; ?><?php if ($ktel): ?><a href="tel:<?= e(preg_replace('~[^\d+]~', '', $ktel)) ?>" class="t"><span>☎</span><?= e($ktel) ?></a><?php endif; ?></span><?php else: ?><span class="muted">Klient nemá kontakt. <a href="<?= url('klient', ['id' => $g['id']]) ?>#novy-kontakt">Pridať</a></span><?php endif; ?></div>
<a class="ob-c" href="<?= url('podujatie', ['id' => $pd['id']]) ?>"><span class="l">Podujatie / aktivita</span><span><?= druh_stitok($pd['skratka'], $pd['farba']) ?> <b><?= e($pd['nazov']) ?></b></span><small><?= $pd['datum'] ? datum($pd['datum']) . ' · ' : '' ?><?= $pd['miesto'] ? e($pd['miesto']) . ' · ' : '' ?>ročník <?= e($pd['rocnik']) ?><?= $o['stanok'] ? ' · stánok ' . e($o['stanok']) : '' ?></small></a>
<div class="ob-c ob-sum"><span class="l">Suma objednávky</span><span class="v"><?= eur($bez + $dph) ?></span><small>s DPH · bez DPH <?= eur($bez) ?> · DPH <?= eur($dph) ?></small></div>
</div>

<div class="ob-grid"><div>
<section class="card" style="padding:0;overflow:hidden"><div class="ch" style="padding:12px 14px;margin:0;border-bottom:1px solid var(--line)"><h2>Položky <span class="muted" style="font-weight:400"><?= count($pol) ?></span></h2>
<?php if (can('edit')): ?><div style="display:flex;gap:6px"><button type="button" class="btn sm" onclick="obT('ob-st-f')">+ Stánok</button><button type="button" class="btn sm" onclick="obT('ob-po-f')">+ Iná položka</button></div><?php endif; ?></div>
<?php if (can('edit')): ?><form method="post" class="f ob-add" id="ob-st-f" hidden><?= csrf_field() ?><input type="hidden" name="akcia" value="stanok"><?= stanok_polia(cena_m2((int)$o['podujatie_id']), (int)$o['podujatie_id']) ?><div style="flex-basis:100%;display:flex;gap:8px"><button class="btn pri sm">Pridať stánok</button><button type="button" class="btn sm" onclick="obT('ob-st-f')">Zrušiť</button></div></form>
<form method="post" class="f ob-add" id="ob-po-f" hidden><?= csrf_field() ?><input type="hidden" name="akcia" value="polozka">
<label class="fl">Z cenníka <?= e($o['rocnik']) ?><select name="cennik_id"><option value="">– vlastná položka –</option><?= select_opts($cen, '') ?></select></label><label class="fl" style="flex:0 1 90px">Množstvo<input name="mnozstvo" value="1"></label>
<label class="fl">alebo vlastná položka<input name="vlastna" placeholder="napr. inzercia 1/2 strany"></label><label class="fl" style="flex:0 1 120px">Cena bez DPH<input name="vlastna_cena"></label><label class="fl" style="flex:0 1 80px">DPH %<input name="vlastna_dph" value="23"></label>
<div style="flex-basis:100%;display:flex;gap:8px"><button class="btn pri sm">Pridať položku</button><button type="button" class="btn sm" onclick="obT('ob-po-f')">Zrušiť</button></div></form><?php endif; ?>
<div class="tw" style="margin:0"><table class="ob-t"><tr><th>Položka</th><th class="r">Množstvo</th><th class="r">Cena</th><th class="r">Zľava</th><th class="r">Spolu bez DPH</th><th></th></tr>
<?php foreach ($pol as $x): $s = $x['mnozstvo'] * $x['cena_bez_dph'] * (1 - $x['zlava_pct'] / 100); $m2 = $x['velkost_m2'] !== null && (float)$x['mnozstvo'] === (float)$x['velkost_m2']; ?>
<tr><td><b style="font-weight:500"><?= e($x['nazov']) ?></b><?php if ($x['pocet_vystavovatelov'] > 1): ?> <span class="muted" style="font-size:12px">· <?= (int)$x['pocet_vystavovatelov'] ?> vystavovateľov</span><?php endif; ?></td><td class="r"><?= e(m2txt((float)$x['mnozstvo'])) ?><?= $m2 ? ' m²' : ' ks' ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?><?= $m2 ? ' / m²' : '' ?></td><td class="r"><?= (float)$x['zlava_pct'] ? e((float)$x['zlava_pct']) . ' %' : '<span class="muted">–</span>' ?></td><td class="r"><b><?= eur($s) ?></b></td>
<td class="r" style="width:40px"><?php if (can('edit')): ?><form method="post" onsubmit="return confirm('Zmazať položku <?= e(addslashes($x['nazov'])) ?>?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_polozku"><input type="hidden" name="pid" value="<?= $x['id'] ?>"><button class="ob-x" title="Zmazať položku">×</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$pol): ?><tr><td colspan="6" class="muted" style="padding:16px">Objednávka zatiaľ nemá položky – pridajte stánok alebo inú položku.</td></tr><?php endif; ?>
<tr class="ob-tot"><td colspan="4" class="r muted">Spolu bez DPH</td><td class="r"><?= eur($bez) ?></td><td></td></tr>
<tr class="ob-tot"><td colspan="4" class="r muted">DPH</td><td class="r muted"><?= eur($dph) ?></td><td></td></tr>
<tr class="ob-tot big"><td colspan="4" class="r">Spolu s DPH</td><td class="r"><?= eur($bez + $dph) ?></td><td></td></tr></table></div></section>
<?php // ---------- Doklady – SuperFaktúra ----------
$sfOn = nast('sf_kluc') !== '';
$zal = array_values(array_filter($fakt, fn($f) => $f['typ'] === 'zalohova'));
$zalPlat = array_values(array_filter($zal, fn($f) => $f['zaplatena']));
$maDan = (bool)array_filter($fakt, fn($f) => $f['typ'] === 'danovy_doklad');
$danDoc = array_values(array_filter($fakt, fn($f) => $f['typ'] === 'danovy_doklad' && $f['superfaktura_id']))[0] ?? null;
$maVyu = (bool)array_filter($fakt, fn($f) => $f['typ'] === 'vyuctovacia');
$volba = $_GET['doklad'] ?? '';
if (!isset(DOKLADY[$volba])) $volba = '';
$posl = $fakt ? end($fakt) : null;
$krok = $volba ? 2 : (!$fakt ? 1 : ($zalPlat && !$maDan ? 1 : (!$posl['odoslana'] && $posl['superfaktura_id'] && !$posl['zaplatena'] && $posl['vystavena'] >= '2026-12-11' ? 3 : 4)));
$KR = [1 => 'Vybrať doklad', 2 => 'Skontrolovať a vystaviť', 3 => 'Odoslať klientovi', 4 => 'Úhrada'];
?>
<?php if ($o['balik_id']): $bk = q('SELECT * FROM balik WHERE id=?', [$o['balik_id']])->fetch(); ?><section class="card" style="background:#EEF3FB;border-color:#C9D7EE"><b>Táto objednávka je súčasťou hromadnej objednávky <?= e($bk['cislo']) ?></b> – <?= e($bk['nazov']) ?>. Faktúra sa robí za celý balík naraz. <a class="btn pri sm" href="<?= url('balik', ['id' => $bk['id']]) ?>">Otvoriť hromadnú objednávku</a></section><?php endif; ?>
<section class="card" id="doklady"><div class="ch"><h2>Doklady – SuperFaktúra</h2><a class="btn sm" href="<?= url('faktury', ['pod' => $o['podujatie_id']]) ?>">Faktúry podujatia</a></div>
<div class="sf-steps"><?php foreach ($KR as $n => $t): ?><span class="<?= $n === $krok ? 'on' : ($n < $krok ? 'done' : '') ?>"><b><?= $n < $krok ? '✓' : $n ?></b><?= $t ?></span><?php endforeach; ?></div>

<?php foreach ($fakt as $f): $po = !$f['zaplatena'] && $f['splatnost'] && $f['splatnost'] < date('Y-m-d'); $pdf = sf_pdf_url($f); ?>
<div class="sf-doc">
<div class="sf-dh"><span class="sf-typ t-<?= e($f['typ']) ?>"><?= e(DOKLADY[$f['typ']] ?? 'Faktúra') ?></span>
<b><?= $f['superfaktura_id'] ? '<a href="https://moja.superfaktura.sk/invoices/view/' . (int)$f['superfaktura_id'] . '" target="_blank" rel="noopener">' . e($f['cislo'] ?: '–') . '</a>' : e($f['cislo'] ?: '–') ?></b>
<span class="muted">· <?= eur($f['suma_s_dph']) ?> s DPH<?= $f['splatnost'] ? ' · splatná ' . datum($f['splatnost']) : '' ?></span></div>
<div class="sf-chips">
<?= $f['zaplatena'] ? '<span class="sf-c ok">zaplatená ' . datum($f['zaplatena']) . '</span>' : ($f['zostava'] !== null ? '<span class="sf-c ct">podľa SuperFaktúry zostáva doplatiť <b>' . eur($f['zostava']) . '</b> (nie celých ' . eur($f['suma_s_dph']) . ')</span>' . ($po ? '<span class="sf-c po">doplatok po splatnosti</span>' : '') : '<span class="sf-c ' . ($po ? 'po' : 'wa') . '">' . ($po ? 'po splatnosti' : 'čaká na úhradu') . '</span>') ?>
<?= $f['sf_suma'] !== null && abs((float)$f['sf_suma'] - (float)$f['suma_s_dph']) > 0.01 ? '<span class="sf-c wa" title="Suma tohto dokladu v SuperFaktúre sa líši od sumy tejto objednávky – doklad je pravdepodobne spoločný pre viac objednávok alebo bol zmenený.">v SuperFaktúre je doklad na ' . eur($f['sf_suma']) . '</span>' : '' ?>
<?= $f['typ'] !== 'danovy_doklad' && ($f['odoslana'] || $f['vystavena'] >= '2026-12-11') ? ($f['odoslana'] ? '<span class="sf-c ok">odoslaná ' . date('j. n.', strtotime($f['odoslana'])) . '</span>' : '<span class="sf-c">zatiaľ neodoslaná</span>') : '' ?>
</div>
<?php if (can('edit')): ?><div class="sf-act">
<?php if ($pdf): ?><a class="btn sm" href="<?= e($pdf) ?>" target="_blank" rel="noopener">PDF</a><?php endif; ?>
<?php if ($sfOn && $f['superfaktura_id']): ?><details class="sf-send"><?php $nov = $f['vystavena'] >= '2026-12-11'; ?><summary class="btn sm<?= $nov && !$f['odoslana'] && !$f['zaplatena'] ? ' pri' : '' ?>"><?= $f['odoslana'] || !$nov ? 'Odoslať znova' : 'Odoslať klientovi' ?></summary>
<form method="post" class="f" onsubmit="return confirm('Odoslať doklad <?= e(addslashes((string)$f['cislo'])) ?> na zadaný e-mail?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="sf_odosli"><input type="hidden" name="fid" value="<?= $f['id'] ?>">
<label class="fl w">E-mail klienta<input type="email" name="komu" required value="<?= e($kem ?: '') ?>"></label><button class="btn pri sm">Odoslať zo SuperFaktúry</button></form></details><?php endif; ?>
<?php if (!$f['zaplatena']): ?><form method="post" class="sf-pay"><?= csrf_field() ?><input type="hidden" name="akcia" value="fakt_zaplatena"><input type="hidden" name="fid" value="<?= $f['id'] ?>"><input type="date" name="dna" value="<?= date('Y-m-d') ?>" aria-label="Dátum úhrady"><button class="btn sm">Uhradená</button></form><?php endif; ?>
</div><?php endif; ?>
</div>
<?php endforeach; ?>

<?php if ($o['stav'] === 'zaujem'): ?><p class="sf-empty" style="background:#FEF3C7;color:#EAB308">Predbežný záujem – klient ešte neposlal objednávku, do tržieb sa nerátá. <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="potvrdena"><button class="ob-link fa-link">Prišla objednávka</button></form></p><?php endif; ?>
<?php if ($o['stav'] === 'nefakturovat'): ?><p class="sf-empty" style="background:#FDEBD3;color:#8A4B08">Objednávka sa nefakturuje.</p><?php endif; ?>
<?php if ($o['stav'] === 'stornovana'): ?><p class="sf-empty" style="background:#F8F4FE;color:#5B3A92">Objednávka je stornovaná – faktúra sa k nej nerobí.</p><?php endif; ?>
<?php if (can('edit') && !$volba && !$o['balik_id'] && !in_array($o['stav'], ['zrusena','stornovana','nefakturovat','zaujem'], true)): ?>
<?php if ($danDoc && !$maVyu): ?>
<div class="sf-next"><b>Záloha je zaplatená a daňový doklad <?= e($danDoc['cislo']) ?> vystavený.</b> Po podujatí vystavte vyúčtovaciu faktúru – odpočíta sa v nej záloha, na úhradu zvyčajne zostane 0 €.
<a class="btn pri sm" href="<?= url('objednavka', ['id' => $id, 'doklad' => 'vyuctovacia']) ?>#doklady">Vystaviť vyúčtovaciu faktúru</a></div>
<?php elseif ($zalPlat && !$maDan): ?>
<div class="sf-next"><b>Záloha je zaplatená.</b> Ďalší krok: vystavte daňový doklad k prijatej platbe (zákonná povinnosť do 15 dní od prijatia platby).
<a class="btn pri sm" href="<?= url('objednavka', ['id' => $id, 'doklad' => 'danovy_doklad']) ?>#doklady">Vystaviť daňový doklad</a></div>
<?php elseif (!$fakt): ?>
<p class="sf-empty">Objednávka zatiaľ nemá žiadny doklad. Doklad vznikne až po kontrole a potvrdení – nič sa nevystaví ani neodošle samo.</p>
<div class="sf-pick">
<a href="<?= url('objednavka', ['id' => $id, 'doklad' => 'zalohova']) ?>#doklady"><b>1. Zálohová faktúra</b><span>Bežný postup – klient zaplatí vopred. Po úhrade vystavíte daňový doklad.</span></a>
<a href="<?= url('objednavka', ['id' => $id, 'doklad' => 'faktura']) ?>#doklady"><b>Ostrá faktúra</b><span>Ak klient nemôže platiť zálohovú faktúru (napr. VŠE Praha, niektoré úrady).</span></a>
</div>
<?php elseif (!$zal || !$zalPlat): ?><p class="muted" style="font-size:12.5px;margin:10px 0 0"><?= $zal ? 'Po zaplatení zálohovej faktúry tu ponúkneme daňový doklad. Platby sa zo SuperFaktúry načítavajú každú hodinu.' : 'Ďalší doklad: ' ?><?php if (!$zal): ?><a href="<?= url('objednavka', ['id' => $id, 'doklad' => 'zalohova']) ?>#doklady">zálohová faktúra</a> · <a href="<?= url('objednavka', ['id' => $id, 'doklad' => 'faktura']) ?>#doklady">ostrá faktúra</a><?php endif; ?></p><?php endif; ?>
<?php endif; ?>

<?php if ($volba === 'vyuctovacia' && can('edit') && $danDoc): $inf = sf_vyuctuj_info((int)$danDoc['id']);
  $kand = q("SELECT o.id, o.cislo, o.stav, p.nazov pod, p.datum, (SELECT COALESCE(SUM(ROUND(x.mnozstvo*x.cena_bez_dph*(1-x.zlava_pct/100)*(1+x.sadzba_dph/100),2)),0) FROM objednavka_polozka x WHERE x.objednavka_id=o.id) s,
    (SELECT COUNT(*) FROM faktura f WHERE f.objednavka_id=o.id AND f.zrusena IS NULL) nf FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id
    WHERE o.organizacia_id=? AND p.rocnik=? AND o.stav NOT IN ('zrusena','stornovana','nefakturovat','zaujem') AND NOT EXISTS (SELECT 1 FROM faktura f WHERE f.objednavka_id=o.id AND f.typ='vyuctovacia' AND f.zrusena IS NULL) ORDER BY p.datum, o.id", [$o['organizacia_id'], $o['rocnik']])->fetchAll(); ?>
<form method="post" class="sf-check" id="vyu" onsubmit="return confirm('Vystaviť vyúčtovaciu faktúru v SuperFaktúre? Klientovi sa zatiaľ nič neodošle.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="sf_vyuctuj"><input type="hidden" name="dan" value="<?= (int)$danDoc['id'] ?>">
<div class="sf-ct"><b>Vyúčtovacia faktúra</b> – záverečný účet po podujatí</div>
<?php if (!$inf['ok']): ?><div class="sf-warn"><?= e($inf['chyba']) ?></div><?php else: ?>
<p class="muted" style="margin:0 0 8px;font-size:13px">Ako pri dovolenke: záloha sa zaplatila vopred, teraz príde záverečný účet so všetkým, čo klient dostal, a odpočíta sa z neho zaplatená záloha. Zaškrtnite všetky objednávky, ktoré záloha <?= e($inf['zaloha_cislo']) ?> pokrývala.</p>
<div class="vyu-l"><?php foreach ($kand as $k): $on = $k['id'] == $id || (!$k['nf'] && $k['datum'] && $k['datum'] <= date('Y-m-d')); ?><label><input type="checkbox" name="obj[]" value="<?= $k['id'] ?>" data-s="<?= (float)$k['s'] ?>" data-d="<?= e($k['datum'] ?? '') ?>"<?= $on ? ' checked' : '' ?>><span><b><?= e($k['pod']) ?></b> <span class="muted"><?= e($k['cislo']) ?><?= $k['datum'] ? ' · ' . datum($k['datum']) : '' ?></span></span><b><?= eur($k['s']) ?></b></label><?php endforeach; ?></div>
<div class="vyu-s"><div><span>Spolu za vybrané</span><b id="vyu-sp">–</b></div><div><span>Odpočet zálohy (daňový doklad <?= e($danDoc['cislo']) ?>)</span><b>− <?= eur($inf['zaloha']) ?></b></div><div class="vyu-z"><span>Na úhradu</span><b id="vyu-zo">–</b></div></div>
<div class="sf-g">
<label class="fl">Dátum dodania (posledné podujatie)<input type="date" name="dodanie" id="vyu-dod" value="<?= e($pd['datum'] ?: date('Y-m-d')) ?>"></label>
<label class="fl">Splatnosť (ak vznikne doplatok)<input type="date" name="splatnost" value="<?= date('Y-m-d', strtotime('+14 days')) ?>"></label>
<label class="fl">Poznámka na doklade (nepovinné)<input name="pozn"></label></div>
<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><button class="btn pri" <?= $sfOn ? '' : 'disabled' ?>>Vystaviť v SuperFaktúre</button><a class="btn" href="<?= url('objednavka', ['id' => $id]) ?>#doklady">Späť</a>
<span class="muted" style="font-size:12px">CRM po vystavení skontroluje, či SuperFaktúra odpočítala zálohu. Ak nie, faktúru hneď zmaže. Klientovi sa nič neodošle, kým nekliknete „Odoslať klientovi“.</span></div>
<script>(function(){var f=document.getElementById('vyu'),z=<?= json_encode($inf['zaloha']) ?>,e=function(v){return v.toLocaleString('sk-SK',{minimumFractionDigits:2,maximumFractionDigits:2})+' €'};function p(){var s=0,d='';f.querySelectorAll('input[name="obj[]"]:checked').forEach(function(c){s+=+c.dataset.s;if(c.dataset.d>d)d=c.dataset.d});document.getElementById('vyu-sp').textContent=e(s);var r=Math.round((s-z)*100)/100;document.getElementById('vyu-zo').textContent=Math.abs(r)<=0.05?'0,00 €':(r>0?e(r)+' (doplatok)':e(-r)+' (preplatok – skontrolujte výber)');if(d)document.getElementById('vyu-dod').value=d}f.addEventListener('change',function(ev){if(ev.target.name==='obj[]')p()});p()})();</script>
<?php endif; ?></form>
<?php endif; ?>
<?php if ($volba && $volba !== 'vyuctovacia' && can('edit')): $chyb = array_filter(['IČO' => $g['ico'], 'adresa' => $g['ulica'], 'mesto' => $g['mesto'], 'PSČ' => $g['psc']], fn($v) => !$v); ?>
<form method="post" class="sf-check" onsubmit="return confirm('Vystaviť <?= e(DOKLADY[$volba]) ?> v SuperFaktúre?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="sf_vystav"><input type="hidden" name="typ" value="<?= e($volba) ?>">
<div class="sf-ct"><b><?= e(DOKLADY[$volba]) ?></b> – skontrolujte údaje pred vystavením</div>
<div class="sf-g">
<div><span class="l">Odberateľ</span><b><?= e($g['nazov']) ?></b><br><?= e(trim($g['ulica'] . ', ' . $g['psc'] . ' ' . $g['mesto'], ', ')) ?><br>IČO <?= e($g['ico'] ?: '–') ?> · DIČ <?= e($g['dic'] ?: '–') ?> · IČ DPH <?= e($g['ic_dph'] ?: '–') ?>
<?php if ($chyb): ?><div class="sf-warn">Chýba: <?= e(implode(', ', array_keys($chyb))) ?> · <a href="<?= url('klient', ['id' => $g['id']]) ?>">doplniť na karte klienta</a></div><?php endif; ?></div>
<div><span class="l">Suma</span><b style="font-size:18px"><?= eur($bez + $dph) ?></b> s DPH<br><span class="muted"><?= count($pol) ?> položiek · bez DPH <?= eur($bez) ?> · DPH <?= eur($dph) ?></span>
<?php if ($volba === 'danovy_doklad'): ?><div class="muted" style="margin-top:4px">Naviaže sa na zaplatenú zálohovú faktúru <?= e($zalPlat[0]['cislo'] ?? '') ?>.</div><?php endif; ?></div>
</div>
<div class="sf-g">
<?php if ($volba !== 'danovy_doklad'): ?><label class="fl">Splatnosť<input type="date" name="splatnost" value="<?= date('Y-m-d', strtotime('+14 days')) ?>"></label><?php endif; ?>
<?php if ($volba === 'faktura'): ?><label class="fl">Dátum dodania<input type="date" name="dodanie" value="<?= e($pd['datum'] ?: date('Y-m-d')) ?>"></label><?php endif; ?>
<label class="fl">Poznámka na doklade (nepovinné)<input name="pozn" placeholder="napr. číslo objednávky klienta"></label>
</div>
<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><button class="btn pri" <?= $sfOn ? '' : 'disabled' ?>>Vystaviť v SuperFaktúre</button><a class="btn" href="<?= url('objednavka', ['id' => $id]) ?>#doklady">Späť</a>
<span class="muted" style="font-size:12px">Doklad sa vystaví v SuperFaktúre. Klientovi sa nič neodošle, kým nekliknete „Odoslať klientovi“.</span></div>
</form>
<?php endif; ?>
<?php foreach ($fzr as $f): ?><div class="sf-doc" style="opacity:.65"><div class="sf-dh"><span class="sf-typ"><?= e(DOKLADY[$f['typ']] ?? 'Faktúra') ?></span><s><?= e($f['cislo']) ?></s><span class="muted">· <?= e($f['zrusena_dovod'] ?: 'nie je v SuperFaktúre') ?> · v CRM skrytá <?= datum(substr($f['zrusena'], 0, 10)) ?></span></div></div><?php endforeach; ?>
<?php if (can('edit') && !in_array($o['stav'], ['stornovana','nefakturovat'], true)): $vf = $fakt ? ' Zmena prebehne aj v SuperFaktúre (' . implode(', ', array_column($fakt, 'cislo')) . '): nezaplatená zálohová faktúra sa zmaže, k ostrej faktúre sa vystaví dobropis. Zaplatené doklady sa nemenia.' : ''; ?>
<div class="sf-moz"><span class="muted"><?= $o['stav'] === 'zrusena' ? 'Objednávka je zrušená – označte ju:' : 'Faktúra sa robiť nebude?' ?></span>
<form method="post" onsubmit="return confirm('Objednávka sa nebude fakturovať?<?= e(addslashes($vf)) ?>')"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="nefakturovat"><button class="ob-link nf-link">Nefakturovať</button></form>
<form method="post" onsubmit="return confirm('Objednávka je stornovaná a faktúra sa k nej robiť nebude?<?= e(addslashes($vf)) ?>')"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="stornovana"><button class="ob-link st-link">Stornovaná – nefakturovať</button></form></div>
<?php elseif (can('edit') && in_array($o['stav'], ['stornovana','nefakturovat'], true)): ?>
<div class="sf-moz"><span class="ok-x <?= $o['stav'] === 'stornovana' ? 'x' : 'nf' ?>">✕</span> <b><?= e(STAVY[$o['stav']]) ?></b>
<form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="stav" value="potvrdena"><button class="ob-link" style="color:var(--mut)">vrátiť na fakturáciu</button></form></div>
<?php endif; ?>
<details class="sf-help"><summary>Postup pre Luciu</summary><ol>
<li><b>Zálohová faktúra</b> – bežne pri každej objednávke. Skontrolujte odberateľa a sumu, vystavte a odošlite klientovi.</li>
<li><b>Daňový doklad k prijatej platbe</b> – keď klient zálohu zaplatí (CRM to zistí zo SuperFaktúry do hodiny a ukáže zelený pruh). Vystavte ho do 15 dní od platby a pošlite klientovi.</li>
<li><b>Ostrá faktúra</b> – iba ak klient nemôže platiť vopred (niektoré školy a úrady). Dátum dodania = dátum podujatia alebo vydania časopisu.</li>
</ol><p>Ako v obchode: zálohová faktúra je „rezervácia s platbou vopred“, daňový doklad je „bloček za prijaté peniaze“, ostrá faktúra je „účet po nákupe“.</p></details>
<?php if (!$sfOn): ?><p class="muted" style="font-size:12.5px">SuperFaktúra nie je napojená – <a href="<?= url('nastavenia') ?>">Nastavenia</a>.</p><?php endif; ?>
</section>
</div><div>

<section class="card"><div class="ch"><h2>Údaje objednávky</h2></div><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="udaje">
<label class="fl w">Kontaktná osoba<select name="kontakt_id"<?= can('edit') ? '' : ' disabled' ?>><option value=""><?= $kont ? '– hlavný kontakt klienta –' : '– klient nemá kontakty –' ?></option><?= select_opts($kont, $o['kontakt_id']) ?></select></label>
<label class="fl w">Číslo stánku<input name="stanok" value="<?= e($o['stanok']) ?>" placeholder="napr. B4"></label>
<label class="fl w">Poznámka<textarea name="poznamka" placeholder="napr. chcú stánok pri vchode"><?= e($o['poznamka']) ?></textarea></label><?php if (can('edit')): ?><button class="btn pri sm">Uložiť</button><?php endif; ?></form>
<?php if (can('edit')): $vsetkyOrg = q("SELECT id,nazov FROM organizacia WHERE typ<>'stredna_skola' ORDER BY nazov")->fetchAll(PDO::FETCH_KEY_PAIR); ?><details style="margin-top:10px;border-top:1px solid #EEF1F5;padding-top:8px"><summary class="muted" style="cursor:pointer;font-size:12.5px">Objednávka patrí inému klientovi?</summary>
<form method="post" class="f" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="akcia" value="presun"><label class="fl w">Presunúť ku klientovi<select name="organizacia_id" required><option value="">– vyberte –</option><?= select_opts($vsetkyOrg, '') ?></select></label><button class="btn sm" onclick="return confirm('Presunúť objednávku k vybranému klientovi?')">Presunúť</button></form></details><?php endif; ?></section>
<section class="card"><div class="ch"><h2>História</h2></div>
<?php foreach ($hist as $a) echo '<div class="ob-h"><i></i><span>' . e($a['akcia']) . ($a['detail'] ? ' – ' . e($a['detail']) : '') . '<small>' . e($a['meno'] ?: 'systém') . ' · ' . date('j. n. Y H:i', strtotime($a['cas'])) . '</small></span></div>'; ?>
<div class="ob-h"><i></i><span>Objednávka vytvorená<small><?= e(['import' => 'import z tabuľky', 'rucne' => 'zadaná ručne', 'nakac' => 'z webu nakac.sk'][$o['zdroj']] ?? $o['zdroj']) ?> · <?= datum($o['vytvorene']) ?></small></span></div></section>
</div></div>
<script>function obT(i){var f=document.getElementById(i);['ob-st-f','ob-po-f'].forEach(function(x){var e=document.getElementById(x);if(e&&x!==i)e.hidden=true});f.hidden=!f.hidden;if(!f.hidden){var q=f.querySelector('select,input:not([type=hidden])');if(q)q.focus()}}</script>
<?php layout_bottom();
