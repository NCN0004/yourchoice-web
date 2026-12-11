<?php
$id = (int)($_GET['id'] ?? 0);
$g = $id ? q('SELECT * FROM organizacia WHERE id=?', [$id])->fetch() : null;
if ($id && !$g) go('klienti');
$F = ['nazov', 'typ', 'nadradena_id', 'samostatne', 'ico', 'dic', 'ic_dph', 'ulica', 'psc', 'mesto', 'stat', 'kraj_id', 'web', 'pocet_vystavovatelov', 'poznamka'];
if ($id && isset($_GET['gdpr'])) {
  need('edit'); log_akcia('organizacia', $id, 'GDPR export');
  $k = q('SELECT * FROM kontakt WHERE organizacia_id=?', [$id])->fetchAll();
  foreach ($k as &$x) $x['udaje'] = q('SELECT druh, hodnota FROM kontakt_udaj WHERE kontakt_id=?', [$x['id']])->fetchAll(); unset($x);
  $out = ['vygenerovane' => date('c'), 'spravca' => 'Národné kariérne centrum SK, s. r. o.', 'organizacia' => $g, 'kontakty' => $k,
    'udaje_organizacie' => q('SELECT druh, hodnota FROM kontakt_udaj WHERE organizacia_id=? AND kontakt_id IS NULL', [$id])->fetchAll(),
    'objednavky' => q('SELECT o.cislo, o.stav, o.vytvorene, p.nazov podujatie FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.organizacia_id=? ORDER BY o.vytvorene', [$id])->fetchAll(),
    'historia' => q("SELECT akcia, detail, cas FROM aktivita WHERE objekt='organizacia' AND objekt_id=? ORDER BY id", [$id])->fetchAll()];
  header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="gdpr-export-' . $id . '.json"');
  echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $akcia = post('akcia');
  if ($akcia === 'org') {
    $v = []; foreach ($F as $k) $v[$k] = post($k) === '' ? null : post($k);
    if (!$v['nazov'] || !isset(TYPY_ORG[$v['typ'] ?? ''])) { flash('Vyplňte názov a typ.'); go('klient', ['id' => $id]); }
    $v['samostatne'] = post('samostatne') ? 1 : 0; $v['stat'] = $v['stat'] ?: 'SK'; $v['pocet_vystavovatelov'] = (int)($v['pocet_vystavovatelov'] ?: 1);
    if ($id) { q('UPDATE organizacia SET ' . implode(',', array_map(fn($k) => "$k=?", $F)) . ' WHERE id=?', [...array_values($v), $id]); log_akcia('organizacia', $id, 'úprava'); }
    else { q('INSERT INTO organizacia (' . implode(',', $F) . ') VALUES (' . rtrim(str_repeat('?,', count($F)), ',') . ')', array_values($v)); $id = (int)db()->lastInsertId(); log_akcia('organizacia', $id, 'vytvorenie'); }
    flash('Uložené.'); go('klient', ['id' => $id]);
  }
  if ($akcia === 'kontakt' && $id) {
    $kid = (int)post('kid');
    $d = [post('meno'), post('funkcia') ?: null, post('suhlas') ? 1 : 0, post('suhlas') ? (post('suhlas_datum') ?: date('Y-m-d')) : null];
    if ($kid) q('UPDATE kontakt SET meno=?,funkcia=?,suhlas_novinky=?,suhlas_datum=? WHERE id=? AND organizacia_id=?', [...$d, $kid, $id]);
    else { q('INSERT INTO kontakt (meno,funkcia,suhlas_novinky,suhlas_datum,organizacia_id) VALUES (?,?,?,?,?)', [...$d, $id]); $kid = (int)db()->lastInsertId(); }
    q('DELETE FROM kontakt_udaj WHERE kontakt_id=?', [$kid]);
    foreach (['email' => post('emaily'), 'telefon' => post('telefony')] as $druh => $txt)
      foreach (preg_split('~[,;\n]+~', $txt) as $x) if (trim($x) !== '') q('INSERT INTO kontakt_udaj (organizacia_id,kontakt_id,druh,hodnota) VALUES (?,?,?,?)', [$id, $kid, $druh, $druh === 'telefon' ? tel_norm($x) : trim($x)]);
    log_akcia('organizacia', $id, 'kontakt uložený', post('meno')); flash('Kontakt uložený.'); go('klient', ['id' => $id]);
  }
  if ($akcia === 'zmaz' && $id) {
    $n = (int)q('SELECT COUNT(*) FROM objednavka WHERE organizacia_id=?', [$id])->fetchColumn();
    if ($n) { flash("Klient má $n objednávok, preto sa nedá zmazať. Ak je to duplikát, zlúčte ho s iným klientom (dole na karte)."); go('klient', ['id' => $id]); }
    q('UPDATE uloha SET organizacia_id=NULL WHERE organizacia_id=?', [$id]); q('UPDATE organizacia SET nadradena_id=NULL WHERE nadradena_id=?', [$id]);
    q('DELETE FROM organizacia WHERE id=?', [$id]); log_akcia('organizacia', $id, 'zmazaný', $g['nazov']); flash('Klient „' . $g['nazov'] . '“ zmazaný.'); go('klienti');
  }
  if ($akcia === 'zluc' && $id) {
    $t = (int)post('ciel'); $tg = $t && $t !== $id ? q('SELECT * FROM organizacia WHERE id=?', [$t])->fetch() : null;
    if (!$tg) { flash('Vyberte klienta, do ktorého sa má zlúčiť.'); go('klient', ['id' => $id]); }
    db()->beginTransaction();
    q('UPDATE objednavka SET organizacia_id=? WHERE organizacia_id=?', [$t, $id]); q('UPDATE kontakt SET organizacia_id=? WHERE organizacia_id=?', [$t, $id]);
    q('UPDATE kontakt_udaj SET organizacia_id=? WHERE organizacia_id=?', [$t, $id]); q('UPDATE uloha SET organizacia_id=? WHERE organizacia_id=?', [$t, $id]);
    q('UPDATE IGNORE ucast_skoly SET organizacia_id=? WHERE organizacia_id=?', [$t, $id]); q('UPDATE organizacia SET nadradena_id=? WHERE nadradena_id=?', [$t, $id]);
    foreach (['ico', 'dic', 'ic_dph', 'ulica', 'psc', 'mesto', 'web', 'kraj_id'] as $k) if (($tg[$k] ?? '') === '' || $tg[$k] === null) q("UPDATE organizacia SET $k=? WHERE id=?", [$g[$k], $t]);
    q('DELETE FROM organizacia WHERE id=?', [$id]); db()->commit();
    log_akcia('organizacia', $t, 'zlúčený s klientom', $g['nazov']); flash('„' . $g['nazov'] . '“ zlúčený do „' . $tg['nazov'] . '“ – objednávky aj kontakty sú teraz tu.'); go('klient', ['id' => $t]);
  }
  if ($akcia === 'zmaz_kontakt' && $id) { q('DELETE FROM kontakt WHERE id=? AND organizacia_id=?', [(int)post('kid'), $id]); log_akcia('organizacia', $id, 'kontakt zmazaný'); flash('Kontakt zmazaný.'); go('klient', ['id' => $id]); }
}
$g = $g ?: array_fill_keys($F, '') + ['typ' => 'fakulta', 'stat' => 'SK', 'pocet_vystavovatelov' => 1];
$kraje = q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR);
$parents = q("SELECT id,nazov FROM organizacia WHERE typ IN ('vysoka_skola','firma','institucia') AND id<>? ORDER BY nazov", [$id])->fetchAll(PDO::FETCH_KEY_PAIR);
$kraje = q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR);
$parents = q("SELECT id,nazov FROM organizacia WHERE typ IN ('vysoka_skola','firma','institucia') AND id<>? ORDER BY nazov", [$id])->fetchAll(PDO::FETCH_KEY_PAIR);
if (!$id) {
  layout_top('Nový klient', 'klienti', '<a href="' . url('klienti') . '">Klienti</a> / nový', '');
  $ro = ''; card_start('Údaje organizácie'); ?>
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="org">
<label class="fl w">Názov<input name="nazov" required value="<?= e($g['nazov']) ?>"<?= $ro ?>></label>
<label class="fl">Typ<select name="typ"<?= $ro ?>><?= select_opts(TYPY_ORG, $g['typ']) ?></select></label>
<label class="fl">Patrí pod<select name="nadradena_id"<?= $ro ?>><option value="">–</option><?= select_opts($parents, $g['nadradena_id']) ?></select></label>
<label style="display:flex;gap:6px;align-items:center;font-size:12.5px;align-self:end;padding-bottom:9px" title="Fakulta si objednáva sama – keď príde iba univerzita, fakulta sa ráta medzi Neprišli"><input type="checkbox" name="samostatne" value="1"<?= !empty($g['samostatne']) ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> objednáva samostatne</label>
<label class="fl">IČO<input name="ico" value="<?= e($g['ico']) ?>"<?= $ro ?>></label><label class="fl">DIČ<input name="dic" value="<?= e($g['dic']) ?>"<?= $ro ?>></label><label class="fl">IČ DPH<input name="ic_dph" value="<?= e($g['ic_dph']) ?>"<?= $ro ?>></label>
<label class="fl w">Ulica<input name="ulica" value="<?= e($g['ulica']) ?>"<?= $ro ?>></label><label class="fl">PSČ<input name="psc" value="<?= e($g['psc']) ?>"<?= $ro ?>></label><label class="fl">Mesto<input name="mesto" value="<?= e($g['mesto']) ?>"<?= $ro ?>></label>
<label class="fl">Štát<input name="stat" maxlength="2" value="<?= e($g['stat']) ?>"<?= $ro ?>></label><label class="fl">Kraj<select name="kraj_id"<?= $ro ?>><option value="">–</option><?= select_opts($kraje, $g['kraj_id']) ?></select></label>
<label class="fl">Web<input name="web" value="<?= e($g['web']) ?>"<?= $ro ?>></label><label class="fl">Počet vystavovateľov (Gaudeamus)<input type="number" min="1" name="pocet_vystavovatelov" value="<?= e($g['pocet_vystavovatelov']) ?>"<?= $ro ?>></label>
<label class="fl w">Poznámka<textarea name="poznamka"<?= $ro ?>><?= e($g['poznamka']) ?></textarea></label>
<?php if (can('edit')): ?><button class="btn pri">Uložiť</button><?php endif; ?></form>
<?php card_end(); layout_bottom(); return;
}
$ro = can('edit') ? '' : ' disabled';
$o = q("SELECT o.*, p.nazov pod, p.rocnik, p.datum, pr.skratka, pr.farba, pr.nazov projekt, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma, (SELECT GROUP_CONCAT(nazov SEPARATOR ', ') FROM objednavka_polozka WHERE objednavka_id=o.id) pol FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id WHERE o.organizacia_id=? ORDER BY p.rocnik DESC, p.datum DESC, o.id DESC", [$id])->fetchAll();
$cur = rocnik_aktualny(); $ok = array_filter($o, fn($x) => !in_array($x['stav'], ['zrusena','stornovana','zaujem'], true));
$spolu = array_sum(array_column($ok, 'suma')); $tento = array_sum(array_map(fn($x) => $x['rocnik'] === $cur ? (float)$x['suma'] : 0, $ok));
$zapl = count(array_filter($ok, fn($x) => $x['stav'] === 'zaplatena')); $rokyK = array_unique(array_column($ok, 'rocnik')); sort($rokyK);
[$cy] = explode('/', $cur); $roky5 = []; for ($y = (int)$cy - 4; $y <= (int)$cy; $y++) $roky5[] = $y . '/' . substr((string)($y + 1), 2);
$projO = []; foreach ($o as $x) $projO[$x['skratka']] = $x['projekt'];
$rocO = array_values(array_unique(array_column($o, 'rocnik')));
$kontakty = q('SELECT * FROM kontakt WHERE organizacia_id=? ORDER BY id', [$id])->fetchAll();
$parent = $g['nadradena_id'] ? q('SELECT id,nazov FROM organizacia WHERE id=?', [$g['nadradena_id']])->fetch() : null;
$deti = q("SELECT g.id, g.nazov, g.samostatne, COALESCE((SELECT SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.organizacia_id=g.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')),0) trzby,
  (SELECT GROUP_CONCAT(DISTINCT p.rocnik) FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.organizacia_id=g.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')) roky FROM organizacia g WHERE g.nadradena_id=? ORDER BY trzby DESC, g.nazov", [$id])->fetchAll();
$AV = ['vysoka_skola' => ['#E6EEF9', '#24508A'], 'fakulta' => ['#EEEDFE', '#3C3489'], 'firma' => ['#FBF1DC', '#7A5410'], 'institucia' => ['#E3F2E8', '#22663E'], 'ina' => ['#EEF0F1', '#55606A'], 'stredna_skola' => ['#EEF0F1', '#55606A']];
[$abg, $afg] = $AV[$g['typ']] ?? $AV['ina'];
$ini = function ($n) { $w = preg_split('~[\s,.\-–()]+~u', preg_replace('~\b(s\.?\s?r\.?\s?o|a\.?\s?s|spol|v|vo|na|a|z|s)\b\.?~iu', '', $n), -1, PREG_SPLIT_NO_EMPTY); return mb_strtoupper(mb_substr($w[0] ?? $n, 0, 1) . mb_substr($w[1] ?? '', 0, 1)); };
layout_top($g['nazov'], 'klienti', '<a href="' . url('klienti') . '">Klienti</a> / karta klienta', can('edit') ? btn('GDPR export', url('klient', ['id' => $id, 'gdpr' => 1])) . btn('+ Nová objednávka', url('objednavka', ['org' => $id]), true) : '');
?>
<div class="kc-hero"><span class="kc-av" style="background:<?= $abg ?>;color:<?= $afg ?>"><?= e($ini($g['nazov'])) ?></span>
<div class="kc-meta"><span class="chip" style="background:<?= $abg ?>;color:<?= $afg ?>"><?= e(TYPY_ORG[$g['typ']] ?? $g['typ']) ?></span>
<?php if ($parent): ?><span>patrí pod <a href="<?= url('klient', ['id' => $parent['id']]) ?>"><?= e($parent['nazov']) ?></a><?= !empty($g['samostatne']) ? ' · objednáva samostatne' : '' ?></span><?php endif; ?>
<?php if ($g['ico']): ?><span>IČO <?= e($g['ico']) ?></span><?php endif; ?>
<?php if ($g['ulica'] || $g['mesto']): ?><span><?= e(trim($g['ulica'] . ', ' . trim($g['psc'] . ' ' . $g['mesto']), ', ')) ?></span><?php endif; ?>
<?php if ($g['web']): ?><a href="<?= e(preg_match('~^https?://~', $g['web']) ? $g['web'] : 'https://' . $g['web']) ?>" target="_blank" rel="noopener"><?= e(preg_replace('~^https?://~', '', $g['web'])) ?></a><?php endif; ?>
<?php if (can('edit')): ?><a href="#udaje" onclick="document.getElementById('udaje').open=true" class="kc-edit">upraviť údaje</a><?php endif; ?></div></div>

<div class="kc-kpi">
<?php if (can('financie')): ?><div><span class="l">Tržby spolu</span><span class="v"><?= eur($spolu) ?></span><span class="s">bez DPH, za všetky roky</span></div>
<div><span class="l">Tento ročník <?= e($cur) ?></span><span class="v"><?= eur($tento) ?></span><span class="s"><?= $tento ? count(array_filter($ok, fn($x) => $x['rocnik'] === $cur)) . ' objednávok' : 'zatiaľ nič – oplatí sa ozvať' ?></span></div><?php endif; ?>
<div><span class="l">Objednávky</span><span class="v"><?= count($ok) ?></span><span class="s"><?= $zapl ?> zaplatených</span></div>
<div><span class="l">S nami od</span><span class="v"><?= e($rokyK[0] ?? '–') ?></span><span class="s"><?= count($rokyK) ?> <?= count($rokyK) === 1 ? 'ročník' : (count($rokyK) < 5 ? 'ročníky' : 'ročníkov') ?></span></div>
<div><span class="l">Bol s nami v ročníkoch</span><span class="rk-p" style="margin-top:6px"><?php foreach ($roky5 as $rk) echo '<i class="' . (in_array($rk, $rokyK, true) ? 'on' : '') . '" title="' . e($rk) . (in_array($rk, $rokyK, true) ? ' – bol' : ' – nebol') . '">' . e($rk) . '</i>'; ?></span><span class="s">zelená = mal objednávku, sivá = nebol</span></div>
</div>

<div class="kc-grid"><div>
<section class="card"><div class="ch"><h2>Kontakty</h2><div><?php if (can('edit')): ?><a href="#novy-kontakt" class="btn sm" onclick="document.getElementById('novy-kontakt').open=true">+ Pridať</a><?php endif; ?></div></div>
<?php if (!$kontakty): ?><p class="muted" style="margin:0 0 8px">Zatiaľ žiadny kontakt.</p><?php endif; ?>
<?php foreach ($kontakty as $k):
  $em = q("SELECT GROUP_CONCAT(hodnota SEPARATOR ', ') FROM kontakt_udaj WHERE kontakt_id=? AND druh='email'", [$k['id']])->fetchColumn();
  $tel = q("SELECT GROUP_CONCAT(hodnota SEPARATOR ', ') FROM kontakt_udaj WHERE kontakt_id=? AND druh='telefon'", [$k['id']])->fetchColumn(); ?>
<details class="kc-k"><summary class="kc-viz"><span class="kc-kav"><?= e($ini($k['meno'] ?: '?')) ?></span><span class="kc-kt"><b><?= e($k['meno']) ?></b><?php if ($k['funkcia']): ?><small><?= e($k['funkcia']) ?></small><?php endif; ?>
<span class="kc-vl"><?php foreach (array_filter(array_map('trim', explode(',', (string)$em))) as $x) echo '<a href="mailto:' . e($x) . '" onclick="event.stopPropagation()"><span>✉</span>' . e($x) . '</a>'; foreach (array_filter(array_map('trim', explode(',', (string)$tel))) as $x) echo '<a href="tel:' . e(preg_replace('~[^\d+]~', '', $x)) . '" onclick="event.stopPropagation()" class="t"><span>☎</span>' . e($x) . '</a>'; ?></span>
<?php if ($k['suhlas_novinky']): ?><small style="color:#22663E">✓ súhlas s novinkami <?= datum($k['suhlas_datum']) ?></small><?php endif; ?></span><?php if (can('edit')): ?><span class="kc-kedit">upraviť</span><?php endif; ?></summary>
<?php if (can('edit')): ?><form method="post" class="f" style="margin:10px 0 4px"><?= csrf_field() ?><input type="hidden" name="akcia" value="kontakt"><input type="hidden" name="kid" value="<?= $k['id'] ?>">
<label class="fl">Meno<input name="meno" required value="<?= e($k['meno']) ?>"></label><label class="fl">Funkcia<input name="funkcia" value="<?= e($k['funkcia']) ?>"></label>
<label class="fl w">E‑maily (oddeľte čiarkou)<input name="emaily" value="<?= e($em) ?>"></label><label class="fl w">Telefóny<input name="telefony" value="<?= e($tel) ?>"></label>
<label style="display:flex;gap:6px;align-items:center;font-size:12.5px"><input type="checkbox" name="suhlas" value="1"<?= $k['suhlas_novinky'] ? ' checked' : '' ?>> Súhlas s novinkami</label><input type="date" name="suhlas_datum" value="<?= e($k['suhlas_datum']) ?>" style="width:auto">
<div style="flex-basis:100%;display:flex;gap:8px"><button class="btn pri sm">Uložiť kontakt</button></div></form>
<form method="post" onsubmit="return confirm('Zmazať kontakt?')" style="margin-bottom:6px"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_kontakt"><input type="hidden" name="kid" value="<?= $k['id'] ?>"><button class="btn sm" style="color:#8A4512">Zmazať kontakt</button></form><?php endif; ?></details>
<?php endforeach; ?>
<?php if (can('edit')): ?><details id="novy-kontakt" class="kc-new"><summary>+ Pridať kontakt</summary><form method="post" class="f" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="kontakt">
<label class="fl">Meno<input name="meno" required></label><label class="fl">Funkcia<input name="funkcia"></label><label class="fl w">E‑maily<input name="emaily"></label><label class="fl w">Telefóny<input name="telefony"></label>
<label style="display:flex;gap:6px;align-items:center;font-size:12.5px"><input type="checkbox" name="suhlas" value="1"> Súhlas s novinkami</label><input type="date" name="suhlas_datum" style="width:auto"><div style="flex-basis:100%"><button class="btn pri sm">Pridať kontakt</button></div></form></details><?php endif; ?>
</section>
<?php if ($deti): $rk5 = []; [$cy5] = explode('/', rocnik_aktualny()); for ($y = (int)$cy5 - 4; $y <= (int)$cy5; $y++) $rk5[] = $y . '/' . substr((string)($y + 1), 2); $dsum = array_sum(array_column($deti, 'trzby')); ?><section class="card"><div class="ch"><h2>Fakulty a súčasti</h2><span class="muted"><?= count($deti) ?><?= can('financie') ? ' · spolu ' . eur($dsum) : '' ?></span></div>
<?php foreach ($deti as $d): $dr = array_flip(array_filter(explode(',', (string)$d['roky']))); ?><a class="kc-sub kc-fak" href="<?= url('klient', ['id' => $d['id']]) ?>"><span><?= e($d['nazov']) ?><?= $d['samostatne'] ? ' <small class="muted">· objednáva samostatne</small>' : '' ?></span><span class="rk-p sm"><?php foreach ($rk5 as $rk) echo '<i class="' . (isset($dr[$rk]) ? 'on' : '') . '">' . e(substr($rk, 2, 2)) . '</i>'; ?></span><?php if (can('financie')): ?><b><?= $d['trzby'] ? eur($d['trzby']) : '–' ?></b><?php endif; ?></a><?php endforeach; ?></section><?php endif; ?>
<section class="card"><details id="udaje" class="kc-ud"><summary><h2 style="margin:0;font-size:14px">Údaje organizácie</h2><span class="kc-kedit"><?= can('edit') ? 'upraviť' : 'zobraziť' ?></span></summary><div style="margin-top:12px">
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="org">
<label class="fl w">Názov<input name="nazov" required value="<?= e($g['nazov']) ?>"<?= $ro ?>></label>
<label class="fl">Typ<select name="typ"<?= $ro ?>><?= select_opts(TYPY_ORG, $g['typ']) ?></select></label>
<label class="fl">Patrí pod<select name="nadradena_id"<?= $ro ?>><option value="">–</option><?= select_opts($parents, $g['nadradena_id']) ?></select></label>
<label style="display:flex;gap:6px;align-items:center;font-size:12.5px;align-self:end;padding-bottom:9px" title="Fakulta si objednáva sama – keď príde iba univerzita, fakulta sa ráta medzi Neprišli"><input type="checkbox" name="samostatne" value="1"<?= !empty($g['samostatne']) ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> objednáva samostatne</label>
<label class="fl">IČO<input name="ico" value="<?= e($g['ico']) ?>"<?= $ro ?>></label><label class="fl">DIČ<input name="dic" value="<?= e($g['dic']) ?>"<?= $ro ?>></label><label class="fl">IČ DPH<input name="ic_dph" value="<?= e($g['ic_dph']) ?>"<?= $ro ?>></label>
<label class="fl w">Ulica<input name="ulica" value="<?= e($g['ulica']) ?>"<?= $ro ?>></label><label class="fl">PSČ<input name="psc" value="<?= e($g['psc']) ?>"<?= $ro ?>></label><label class="fl">Mesto<input name="mesto" value="<?= e($g['mesto']) ?>"<?= $ro ?>></label>
<label class="fl">Štát<input name="stat" maxlength="2" value="<?= e($g['stat']) ?>"<?= $ro ?>></label><label class="fl">Kraj<select name="kraj_id"<?= $ro ?>><option value="">–</option><?= select_opts($kraje, $g['kraj_id']) ?></select></label>
<label class="fl">Web<input name="web" value="<?= e($g['web']) ?>"<?= $ro ?>></label><label class="fl">Počet vystavovateľov (Gaudeamus)<input type="number" min="1" name="pocet_vystavovatelov" value="<?= e($g['pocet_vystavovatelov']) ?>"<?= $ro ?>></label>
<label class="fl w">Poznámka<textarea name="poznamka"<?= $ro ?>><?= e($g['poznamka']) ?></textarea></label>
<?php if (can('edit')): ?><button class="btn pri">Uložiť</button><?php endif; ?></form>
</div></details>
<dl class="kc-dl"><?php foreach (['IČO' => $g['ico'], 'DIČ' => $g['dic'], 'IČ DPH' => $g['ic_dph'], 'Adresa' => trim($g['ulica'] . ', ' . trim($g['psc'] . ' ' . $g['mesto']), ', '), 'Kraj' => $g['kraj_id'] ? ($kraje[$g['kraj_id']] ?? '') : '', 'Vystavovateľov' => $g['pocet_vystavovatelov'] > 1 ? $g['pocet_vystavovatelov'] : '', 'Poznámka' => $g['poznamka']] as $t => $v) if ((string)$v !== '') echo '<dt>' . $t . '</dt><dd>' . nl2br(e($v)) . '</dd>'; ?></dl></section>
<?php if ($id && can('edit')): $pocObj = (int)q('SELECT COUNT(*) FROM objednavka WHERE organizacia_id=?', [$id])->fetchColumn();
  $ine = q("SELECT id, CONCAT(nazov, IF(mesto IS NULL OR mesto='', '', CONCAT(' – ', mesto))) n FROM organizacia WHERE id<>? AND typ<>'stredna_skola' ORDER BY nazov", [$id])->fetchAll(PDO::FETCH_KEY_PAIR);
  ?><section class="card"><details class="kc-ud"><summary><h2 style="margin:0;font-size:14px">Zmazať alebo zlúčiť</h2><span class="kc-kedit">otvoriť</span></summary><div style="margin-top:12px">
<form method="post" class="f" style="align-items:flex-end;margin-bottom:12px" onsubmit="return confirm('Zlúčiť tohto klienta do vybraného? Jeho objednávky a kontakty sa presunú a táto karta zmizne.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zluc"><label class="fl" style="flex:3 1 280px">Je to duplikát? Zlúčiť do klienta<select name="ciel"><option value="">– vyberte –</option><?= select_opts($ine, '') ?></select></label><button class="btn">Zlúčiť</button></form>
<form method="post" onsubmit="return confirm('Naozaj zmazať klienta <?= e(addslashes($g['nazov'])) ?>? Zmažú sa aj jeho kontakty.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz"><button class="btn" style="color:#8A4512" <?= $pocObj ? 'disabled title="Klient má objednávky – dá sa len zlúčiť"' : '' ?>>Zmazať klienta</button> <span class="muted"><?= $pocObj ? "Má $pocObj objednávok – zmazať sa nedá, len zlúčiť." : 'Nemá žiadne objednávky.' ?></span></form>
</div></details></section><?php endif; ?>
</div><div>
<section class="card" style="padding:0;overflow:hidden"><div class="ch kc-oh"><h2>Objednávky <span class="muted" style="font-weight:400" id="kc-n"><?= count($o) ?></span></h2>
<div class="kc-f"><div class="tabs" style="margin:0" id="kc-r"><a href="#" data-r="" class="on">Všetky roky</a><?php foreach ($rocO as $r) echo '<a href="#" data-r="' . e($r) . '">' . e($r) . '</a>'; ?></div>
<?php if (count($projO) > 1): ?><select id="kc-p" style="width:auto;height:30px"><option value="">všetky projekty</option><?php foreach ($projO as $sk => $pn) echo '<option value="' . e($sk) . '">' . e($pn) . '</option>'; ?></select><?php endif; ?></div></div>
<div class="tw" style="margin:0"><table class="kc-t"><tr><th>Podujatie / aktivita</th><th>Položky</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php $lastR = null; foreach ($o as $x): if ($x['rocnik'] !== $lastR): $lastR = $x['rocnik']; ?><tr class="kc-g" data-g="<?= e($lastR) ?>"><td colspan="2"><b>Ročník <?= e($lastR) ?></b> <span class="muted kc-gn"></span></td><?php if (can('financie')): ?><td class="r kc-gs"></td><?php endif; ?><td></td></tr><?php endif; ?>
<tr class="kc-row" data-r="<?= e($x['rocnik']) ?>" data-p="<?= e($x['skratka']) ?>" data-s="<?= in_array($x['stav'], ['zrusena','stornovana','zaujem'], true) ? 0 : (float)$x['suma'] ?>"><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <a href="<?= url('objednavka', ['id' => $x['id']]) ?>" style="font-weight:500"><?= e(preg_replace(['~^Kam na vysokú ~u', '~^Kam po strednej ~u', '~^JobSpoT ~u', '~^Interview Day ~u'], '', $x['pod'])) ?></a><?php if ($x['datum']): ?> <span class="muted" style="font-size:11.5px"><?= datum($x['datum']) ?></span><?php endif; ?></td>
<td class="kc-pol" title="<?= e($x['pol']) ?>"><?= e($x['pol']) ?></td><?php if (can('financie')): ?><td class="r" style="font-variant-numeric:tabular-nums"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr>
<?php endforeach; if (!$o): ?><tr><td colspan="4" class="muted" style="padding:16px">Zatiaľ žiadne objednávky. <a href="<?= url('objednavka', ['org' => $id]) ?>">Pridať prvú</a></td></tr><?php endif; ?>
<?php if ($o && can('financie')): ?><tr class="kc-sum"><td colspan="2">Spolu <span id="kc-sn"></span></td><td class="r" id="kc-ss"></td><td></td></tr><?php endif; ?></table></div></section>
<section class="card"><details class="kc-ud"><summary><h2 style="margin:0;font-size:14px">História zmien</h2><span class="kc-kedit">zobraziť</span></summary><div style="margin-top:8px">
<?php foreach (q("SELECT a.*, u.meno FROM aktivita a LEFT JOIN pouzivatel u ON u.id=a.pouzivatel_id WHERE (a.objekt='organizacia' AND a.objekt_id=?) OR (a.objekt='objednavka' AND a.objekt_id IN (SELECT id FROM objednavka WHERE organizacia_id=?)) ORDER BY a.cas DESC LIMIT 30", [$id, $id])->fetchAll() as $a)
  echo '<div style="padding:6px 0;border-bottom:1px solid #EEF1F6;font-size:12.5px">' . e($a['akcia']) . ($a['detail'] ? ' – ' . e($a['detail']) : '') . ' <span class="muted">· ' . e($a['meno'] ?: 'systém') . ' · ' . date('j. n. Y H:i', strtotime($a['cas'])) . '</span></div>'; ?></div></details></section>
</div></div>
<script>(function(){var R='',P='',fm=function(v){return v.toLocaleString('sk-SK',{minimumFractionDigits:2,maximumFractionDigits:2})+' €'};
function up(){var g={},n=0,s=0;document.querySelectorAll('.kc-row').forEach(function(t){var ok=(!R||t.dataset.r===R)&&(!P||t.dataset.p===P);t.style.display=ok?'':'none';if(ok){n++;s+=+t.dataset.s;var k=t.dataset.r;g[k]=g[k]||[0,0];g[k][0]++;g[k][1]+=+t.dataset.s;}});
document.querySelectorAll('.kc-g').forEach(function(t){var x=g[t.dataset.g];t.style.display=x?'':'none';if(x){t.querySelector('.kc-gn').textContent='· '+x[0]+(x[0]===1?' objednávka':x[0]<5?' objednávky':' objednávok');var c=t.querySelector('.kc-gs');if(c)c.textContent=fm(x[1]);}});
var a=document.getElementById('kc-n');if(a)a.textContent=n;var b=document.getElementById('kc-ss');if(b)b.textContent=fm(s);var c=document.getElementById('kc-sn');if(c)c.textContent='· '+n;}
document.querySelectorAll('#kc-r a').forEach(function(a){a.onclick=function(e){e.preventDefault();R=a.dataset.r;document.querySelectorAll('#kc-r a').forEach(function(x){x.classList.toggle('on',x===a)});up();}});
var p=document.getElementById('kc-p');if(p)p.onchange=function(){P=p.value;up();};up();
if(location.hash==='#udaje')document.getElementById('udaje').open=true;})();</script>
<?php layout_bottom();
