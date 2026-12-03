<?php
$id = (int)($_GET['id'] ?? 0);
$g = $id ? q('SELECT * FROM organizacia WHERE id=?', [$id])->fetch() : null;
if ($id && !$g) go('klienti');
$F = ['nazov', 'typ', 'nadradena_id', 'ico', 'dic', 'ic_dph', 'ulica', 'psc', 'mesto', 'stat', 'kraj_id', 'web', 'pocet_vystavovatelov', 'poznamka'];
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
    $v['stat'] = $v['stat'] ?: 'SK'; $v['pocet_vystavovatelov'] = (int)($v['pocet_vystavovatelov'] ?: 1);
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
      foreach (preg_split('~[,;\n]+~', $txt) as $x) if (trim($x) !== '') q('INSERT INTO kontakt_udaj (organizacia_id,kontakt_id,druh,hodnota) VALUES (?,?,?,?)', [$id, $kid, $druh, trim($x)]);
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
layout_top($id ? $g['nazov'] : 'Nový klient', 'klienti', '<a href="' . url('klienti') . '">Klienti</a> / ' . ($id ? 'karta klienta' : 'nový'), $id && can('edit') ? btn('GDPR export', url('klient', ['id' => $id, 'gdpr' => 1])) . btn('Nová objednávka', url('objednavka', ['org' => $id]), true) : '');
$ro = can('edit') ? '' : ' disabled'; ?>
<div class="cols"><div>
<?php card_start('Údaje organizácie'); ?>
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="org">
<label class="fl w">Názov<input name="nazov" required value="<?= e($g['nazov']) ?>"<?= $ro ?>></label>
<label class="fl">Typ<select name="typ"<?= $ro ?>><?= select_opts(TYPY_ORG, $g['typ']) ?></select></label>
<label class="fl">Patrí pod<select name="nadradena_id"<?= $ro ?>><option value="">–</option><?= select_opts($parents, $g['nadradena_id']) ?></select></label>
<label class="fl">IČO<input name="ico" value="<?= e($g['ico']) ?>"<?= $ro ?>></label><label class="fl">DIČ<input name="dic" value="<?= e($g['dic']) ?>"<?= $ro ?>></label><label class="fl">IČ DPH<input name="ic_dph" value="<?= e($g['ic_dph']) ?>"<?= $ro ?>></label>
<label class="fl w">Ulica<input name="ulica" value="<?= e($g['ulica']) ?>"<?= $ro ?>></label><label class="fl">PSČ<input name="psc" value="<?= e($g['psc']) ?>"<?= $ro ?>></label><label class="fl">Mesto<input name="mesto" value="<?= e($g['mesto']) ?>"<?= $ro ?>></label>
<label class="fl">Štát<input name="stat" maxlength="2" value="<?= e($g['stat']) ?>"<?= $ro ?>></label><label class="fl">Kraj<select name="kraj_id"<?= $ro ?>><option value="">–</option><?= select_opts($kraje, $g['kraj_id']) ?></select></label>
<label class="fl">Web<input name="web" value="<?= e($g['web']) ?>"<?= $ro ?>></label><label class="fl">Počet vystavovateľov (Gaudeamus)<input type="number" min="1" name="pocet_vystavovatelov" value="<?= e($g['pocet_vystavovatelov']) ?>"<?= $ro ?>></label>
<label class="fl w">Poznámka<textarea name="poznamka"<?= $ro ?>><?= e($g['poznamka']) ?></textarea></label>
<?php if (can('edit')): ?><button class="btn pri">Uložiť</button><?php endif; ?></form>
<?php card_end();
if ($id): card_start('Kontakty');
  foreach (q('SELECT * FROM kontakt WHERE organizacia_id=? ORDER BY id', [$id])->fetchAll() as $k):
    $em = q("SELECT GROUP_CONCAT(hodnota SEPARATOR ', ') FROM kontakt_udaj WHERE kontakt_id=? AND druh='email'", [$k['id']])->fetchColumn();
    $tel = q("SELECT GROUP_CONCAT(hodnota SEPARATOR ', ') FROM kontakt_udaj WHERE kontakt_id=? AND druh='telefon'", [$k['id']])->fetchColumn(); ?>
<details style="border-bottom:1px solid #EEF1F6;padding:8px 0"><summary><b><?= e($k['meno']) ?></b> <span class="muted"><?= e($k['funkcia']) ?> · <?= e($em) ?> · <?= e($tel) ?><?= $k['suhlas_novinky'] ? ' · súhlas s novinkami ' . datum($k['suhlas_datum']) : '' ?></span></summary>
<?php if (can('edit')): ?><form method="post" class="f" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="kontakt"><input type="hidden" name="kid" value="<?= $k['id'] ?>">
<label class="fl">Meno<input name="meno" required value="<?= e($k['meno']) ?>"></label><label class="fl">Funkcia<input name="funkcia" value="<?= e($k['funkcia']) ?>"></label>
<label class="fl">E‑maily (oddeľte čiarkou)<input name="emaily" value="<?= e($em) ?>"></label><label class="fl">Telefóny<input name="telefony" value="<?= e($tel) ?>"></label>
<label class="fl"><span><input type="checkbox" name="suhlas" value="1" style="min-height:auto"<?= $k['suhlas_novinky'] ? ' checked' : '' ?>> Súhlas s novinkami</span><input type="date" name="suhlas_datum" value="<?= e($k['suhlas_datum']) ?>"></label>
<button class="btn pri">Uložiť kontakt</button></form>
<form method="post" onsubmit="return confirm('Zmazať kontakt?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_kontakt"><input type="hidden" name="kid" value="<?= $k['id'] ?>"><button class="btn sm" style="margin-top:8px">Zmazať kontakt</button></form><?php endif; ?></details>
<?php endforeach;
  if (can('edit')): ?><details style="padding:10px 0"><summary class="btn sm">+ Pridať kontakt</summary><form method="post" class="f" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="kontakt">
<label class="fl">Meno<input name="meno" required></label><label class="fl">Funkcia<input name="funkcia"></label><label class="fl">E‑maily<input name="emaily"></label><label class="fl">Telefóny<input name="telefony"></label>
<label class="fl"><span><input type="checkbox" name="suhlas" value="1" style="min-height:auto"> Súhlas s novinkami</span><input type="date" name="suhlas_datum"></label><button class="btn pri">Pridať</button></form></details><?php endif;
  card_end(); endif;
if ($id && can('edit')): $pocObj = (int)q('SELECT COUNT(*) FROM objednavka WHERE organizacia_id=?', [$id])->fetchColumn();
  $ine = q("SELECT id, CONCAT(nazov, IF(mesto IS NULL OR mesto='', '', CONCAT(' – ', mesto))) n FROM organizacia WHERE id<>? AND typ<>'stredna_skola' ORDER BY nazov", [$id])->fetchAll(PDO::FETCH_KEY_PAIR);
  card_start('Zmazať alebo zlúčiť klienta'); ?>
<form method="post" class="f" style="align-items:flex-end;margin-bottom:12px" onsubmit="return confirm('Zlúčiť tohto klienta do vybraného? Jeho objednávky a kontakty sa presunú a táto karta zmizne.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zluc"><label class="fl" style="flex:3 1 280px">Je to duplikát? Zlúčiť do klienta<select name="ciel"><option value="">– vyberte –</option><?= select_opts($ine, '') ?></select></label><button class="btn">Zlúčiť</button></form>
<form method="post" onsubmit="return confirm('Naozaj zmazať klienta <?= e(addslashes($g['nazov'])) ?>? Zmažú sa aj jeho kontakty.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz"><button class="btn" style="color:#8A4512" <?= $pocObj ? 'disabled title="Klient má objednávky – dá sa len zlúčiť"' : '' ?>>Zmazať klienta</button> <span class="muted"><?= $pocObj ? "Má $pocObj objednávok – zmazať sa nedá, len zlúčiť." : 'Nemá žiadne objednávky.' ?></span></form>
<?php card_end(); endif; ?>
</div><?php if ($id): ?><div class="w2">
<?php card_start('Objednávky za všetky roky');
$o = q("SELECT o.*, p.nazov pod, p.rocnik, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma, (SELECT GROUP_CONCAT(nazov SEPARATOR ', ') FROM objednavka_polozka WHERE objednavka_id=o.id) pol FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.organizacia_id=? ORDER BY p.datum DESC, o.id DESC", [$id])->fetchAll(); ?>
<div class="tw"><table><tr><th>Ročník</th><th>Podujatie</th><th>Položky</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php foreach ($o as $x): ?><tr><td><?= e($x['rocnik']) ?></td><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['pod']) ?></a></td><td><?= e($x['pol']) ?></td><?php if (can('financie')): ?><td class="r"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr><?php endforeach; ?></table></div>
<?php card_end(); card_start('História');
foreach (q("SELECT a.*, u.meno FROM aktivita a LEFT JOIN pouzivatel u ON u.id=a.pouzivatel_id WHERE (a.objekt='organizacia' AND a.objekt_id=?) OR (a.objekt='objednavka' AND a.objekt_id IN (SELECT id FROM objednavka WHERE organizacia_id=?)) ORDER BY a.cas DESC LIMIT 30", [$id, $id])->fetchAll() as $a)
  echo '<div style="padding:7px 0;border-bottom:1px solid #EEF1F6">' . e($a['akcia']) . ($a['detail'] ? ' – ' . e($a['detail']) : '') . '<div class="muted">' . e($a['meno'] ?: 'systém') . ' · ' . date('j. n. Y H:i', strtotime($a['cas'])) . '</div></div>';
card_end(); ?></div><?php endif; ?></div>
<?php layout_bottom();
