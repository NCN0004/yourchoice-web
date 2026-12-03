<?php
$id = (int)($_GET['id'] ?? 0);
$o = $id ? q('SELECT o.*, g.nazov org, p.nazov pod, p.rocnik, p.projekt_id FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.id=?', [$id])->fetch() : null;
if ($id && !$o) go('objednavky');
const VELKOSTI = [4, 8, 12];
function nove_cislo(): string { $y = date('y'); $n = (int)q("SELECT COUNT(*) FROM objednavka WHERE cislo LIKE ?", ["O-$y%"])->fetchColumn() + 1; do { $c = sprintf('O-%s%04d', $y, $n++); } while (q('SELECT 1 FROM objednavka WHERE cislo=?', [$c])->fetchColumn()); return $c; }
function m2txt(float $v): string { return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ','); }
function cena_stanku(int $pod, float $v, ?string $d = null): ?array { return q("SELECT c.* FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik WHERE p.id=? AND c.aktivna=1 AND c.jednotka='stánok' AND c.velkost_m2=? AND (c.platne_do IS NULL OR c.platne_do>=?) ORDER BY c.platne_do IS NULL, c.platne_do, c.id LIMIT 1", [$pod, $v, $d ?? date('Y-m-d')])->fetch() ?: null; }
function velkosti(int $pod): array { $v = array_map('floatval', VELKOSTI); foreach (q("SELECT DISTINCT c.velkost_m2 FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik WHERE p.id=? AND c.aktivna=1 AND c.jednotka='stánok' AND c.velkost_m2 IS NOT NULL", [$pod])->fetchAll(PDO::FETCH_COLUMN) as $x) $v[] = (float)$x; $v = array_unique($v); sort($v); return $v; }
function cena_m2(int $pod): ?array { return q("SELECT c.* FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik WHERE p.id=? AND c.aktivna=1 AND c.jednotka IN ('m²','m2') ORDER BY c.id LIMIT 1", [$pod])->fetch() ?: null; }
function vloz(int $oid, ?int $cp, string $n, float $mn, ?float $vel, float $cena, float $s, float $zl = 0, ?int $pv = null): void {
  q('INSERT INTO objednavka_polozka (objednavka_id,cennik_polozka_id,nazov,mnozstvo,velkost_m2,cena_bez_dph,sadzba_dph,zlava_pct,pocet_vystavovatelov) VALUES (?,?,?,?,?,?,?,?,?)', [$oid, $cp, $n, $mn, $vel, $cena, $s, $zl, $pv]);
  log_akcia('objednavka', $oid, 'položka pridaná', $n);
}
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
function pridaj_povinne(int $oid, int $pod): void {
  foreach (q('SELECT c.* FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik WHERE p.id=? AND c.aktivna=1 AND c.povinna=1', [$pod])->fetchAll() as $c)
    if (!q('SELECT 1 FROM objednavka_polozka WHERE objednavka_id=? AND cennik_polozka_id=?', [$oid, $c['id']])->fetchColumn()) vloz($oid, (int)$c['id'], $c['nazov'], 1, null, (float)$c['cena_bez_dph'], (float)$c['sadzba_dph']);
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
  if ($a === 'stav' && $id && isset(STAVY[post('stav')])) { q('UPDATE objednavka SET stav=? WHERE id=?', [post('stav'), $id]); log_akcia('objednavka', $id, 'zmena stavu', STAVY[$o['stav']] . ' → ' . STAVY[post('stav')]); flash('Stav zmenený.'); }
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
  $cen = $selPod ? q('SELECT c.id, CONCAT(c.nazov," – ",REPLACE(FORMAT(c.cena_bez_dph,2),",",""), " € bez DPH") n FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik WHERE p.id=? AND c.aktivna=1 AND c.povinna=0 AND c.jednotka NOT IN ("m²","m2","stánok") ORDER BY c.nazov', [$selPod])->fetchAll(PDO::FETCH_KEY_PAIR) : [];
  $pov = $selPod ? q('SELECT c.nazov, c.cena_bez_dph FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik WHERE p.id=? AND c.aktivna=1 AND c.povinna=1', [$selPod])->fetchAll() : [];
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
<?php $bezSt = !cena_m2($selPod) && !q("SELECT 1 FROM cennik_polozka c JOIN podujatie p ON p.projekt_id=c.projekt_id AND p.rocnik=c.rocnik WHERE p.id=? AND c.aktivna=1 AND c.jednotka='stánok' LIMIT 1", [$selPod])->fetchColumn(); if ($selPod && ($bezSt || !$pov)): ?><p class="muted">V cenníku tohto ročníka ešte chýba <?= $bezSt ? 'cena stánku' : '' ?><?= $bezSt && !$pov ? ' a ' : '' ?><?= !$pov ? 'registračný poplatok' : '' ?>. <a href="<?= url('cennik') ?>">Doplniť cenník</a></p><?php endif; endif;
  card_end(); layout_bottom(); return;
}
$pol = q('SELECT * FROM objednavka_polozka WHERE objednavka_id=? ORDER BY id', [$id])->fetchAll();
$cen = q('SELECT id, CONCAT(nazov," – ",REPLACE(FORMAT(cena_bez_dph,2),",","")," €") n FROM cennik_polozka WHERE projekt_id=? AND rocnik=? AND aktivna=1 AND jednotka NOT IN ("m²","m2","stánok") ORDER BY nazov', [$o['projekt_id'], $o['rocnik']])->fetchAll(PDO::FETCH_KEY_PAIR);
$kont = q('SELECT id,meno FROM kontakt WHERE organizacia_id=?', [$o['organizacia_id']])->fetchAll(PDO::FETCH_KEY_PAIR);
layout_top('Objednávka ' . $o['cislo'], 'objednavky', '<a href="' . url('objednavky') . '">Objednávky</a> / <a href="' . url('klient', ['id' => $o['organizacia_id']]) . '">' . e($o['org']) . '</a> · <a href="' . url('podujatie', ['id' => $o['podujatie_id']]) . '">' . e($o['pod']) . '</a>');
?><div class="cols"><div class="w2"><?php card_start('Položky'); ?>
<div class="tw"><table><tr><th>Položka</th><th class="r">Množ.</th><th class="r">Cena</th><th class="r">Zľava</th><th class="r">Vyst.</th><th class="r">Spolu bez DPH</th><th></th></tr>
<?php $bez = 0; $dph = 0; foreach ($pol as $x): $s = $x['mnozstvo'] * $x['cena_bez_dph'] * (1 - $x['zlava_pct'] / 100); $bez += $s; $dph += round($s * $x['sadzba_dph'] / 100, 2); $m2 = $x['velkost_m2'] !== null && (float)$x['mnozstvo'] === (float)$x['velkost_m2']; ?>
<tr><td><?= e($x['nazov']) ?></td><td class="r"><?= e(m2txt((float)$x['mnozstvo'])) ?><?= $m2 ? ' m²' : '' ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?><?= $m2 ? ' / m²' : '' ?></td><td class="r"><?= e((float)$x['zlava_pct']) ?> %</td><td class="r"><?= e($x['pocet_vystavovatelov']) ?></td><td class="r"><?= eur($s) ?></td>
<td><?php if (can('edit')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_polozku"><input type="hidden" name="pid" value="<?= $x['id'] ?>"><button class="btn sm" aria-label="Zmazať položku">×</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div>
<div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;margin:14px 0"><span>Spolu bez DPH <b><?= eur($bez) ?></b></span><span class="muted">DPH <?= eur($dph) ?></span><span style="font-size:17px">S DPH <b><?= eur($bez + $dph) ?></b></span></div>
<?php if (can('edit')): ?><details><summary class="btn sm">+ Pridať stánok</summary><form method="post" class="f" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="stanok"><?= stanok_polia(cena_m2((int)$o['podujatie_id']), (int)$o['podujatie_id']) ?><button class="btn pri">Pridať stánok</button></form></details>
<details style="margin-top:8px"><summary class="btn sm">+ Pridať inú položku</summary><form method="post" class="f" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="polozka">
<label class="fl">Z cenníka <?= e($o['rocnik']) ?><select name="cennik_id"><option value="">– vlastná –</option><?= select_opts($cen, '') ?></select></label><label class="fl">Množstvo<input name="mnozstvo" value="1"></label>
<label class="fl">Vlastná položka<input name="vlastna"></label><label class="fl">Cena bez DPH<input name="vlastna_cena"></label><label class="fl">DPH %<input name="vlastna_dph" value="23"></label><button class="btn pri">Pridať</button></form></details><?php endif;
card_end(); card_start('História');
foreach (q("SELECT a.*, u.meno FROM aktivita a LEFT JOIN pouzivatel u ON u.id=a.pouzivatel_id WHERE a.objekt='objednavka' AND a.objekt_id=? ORDER BY a.cas DESC", [$id])->fetchAll() as $a)
  echo '<div style="padding:7px 0;border-bottom:1px solid #EEF1F6">' . e($a['akcia']) . ($a['detail'] ? ' – ' . e($a['detail']) : '') . '<div class="muted">' . e($a['meno'] ?: 'systém') . ' · ' . date('j. n. Y H:i', strtotime($a['cas'])) . '</div></div>';
card_end(); ?></div><div><?php card_start('Stav'); ?>
<p><?= chip($o['stav']) ?> <span class="muted">· zdroj: <?= e($o['zdroj']) ?> · <?= datum($o['vytvorene']) ?></span></p>
<?php if (can('edit')): ?><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><label class="fl">Zmeniť stav<select name="stav"><?= select_opts(STAVY, $o['stav']) ?></select></label><div style="display:flex;align-items:flex-end"><button class="btn pri">Uložiť stav</button></div></form>
<p class="muted">Vystavenie faktúry v SuperFaktúre pribudne v ďalšej etape. Nič sa nevystaví ani neodošle samo.</p><?php endif; card_end();
card_start('Údaje'); ?><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="udaje">
<label class="fl w">Kontakt<select name="kontakt_id"<?= can('edit') ? '' : ' disabled' ?>><option value="">–</option><?= select_opts($kont, $o['kontakt_id']) ?></select></label><label class="fl w">Číslo stánku<input name="stanok" value="<?= e($o['stanok']) ?>"></label>
<label class="fl w">Poznámka<textarea name="poznamka"><?= e($o['poznamka']) ?></textarea></label><?php if (can('edit')): ?><button class="btn pri">Uložiť</button><?php endif; ?></form><?php card_end(); ?></div></div>
<?php layout_bottom();
