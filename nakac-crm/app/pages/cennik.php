<?php
$r = $_GET['rocnik'] ?? rocnik_aktualny(); $pj = (int)($_GET['projekt'] ?? q('SELECT MIN(id) FROM projekt')->fetchColumn());
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('admin'); $a = post('akcia');
  if ($a === 'polozka') {
    $pid = (int)post('id'); $d = [(int)post('projekt_id'), post('rocnik'), post('nazov'), post('jednotka') ?: 'ks', post('velkost') === '' ? null : num(post('velkost')), num(post('cena')), num(post('sadzba', '23')), post('platne_od') ?: date('Y-m-d'), post('platne_do') ?: null, post('aktivna', '1') ? 1 : 0, post('povinna') ? 1 : 0];
    if ($pid) q('UPDATE cennik_polozka SET projekt_id=?,rocnik=?,nazov=?,jednotka=?,velkost_m2=?,cena_bez_dph=?,sadzba_dph=?,platne_od=?,platne_do=?,aktivna=?,povinna=? WHERE id=?', [...$d, $pid]);
    else q('INSERT INTO cennik_polozka (projekt_id,rocnik,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,platne_od,platne_do,aktivna,povinna) VALUES (?,?,?,?,?,?,?,?,?,?,?)', $d);
    flash('Položka cenníka uložená.'); go('cennik', ['rocnik' => post('rocnik'), 'projekt' => (int)post('projekt_id')]);
  }
  if ($a === 'kopia') {
    [$y] = explode('/', $r); $novy = ((int)$y + 1) . '/' . substr((string)((int)$y + 2), 2);
    if (q('SELECT COUNT(*) FROM cennik_polozka WHERE rocnik=?', [$novy])->fetchColumn()) { flash("Cenník $novy už existuje."); go('cennik', ['rocnik' => $novy]); }
    q("INSERT INTO cennik_polozka (projekt_id,rocnik,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,platne_od,platne_do,aktivna,povinna) SELECT projekt_id,?,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,?,?,aktivna,povinna FROM cennik_polozka WHERE rocnik=?", [$novy, ((int)$y + 1) . '-09-01', ((int)$y + 2) . '-08-31', $r]);
    flash("Cenník skopírovaný na ročník $novy. Upravte ceny, ktoré sa menia."); go('cennik', ['rocnik' => $novy]);
  }
}
$projekty = q('SELECT id,nazov FROM projekt WHERE aktivny=1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$rocniky = array_unique([rocnik_aktualny(), ...q('SELECT DISTINCT rocnik FROM cennik_polozka ORDER BY rocnik DESC')->fetchAll(PDO::FETCH_COLUMN)]);
$rows = q('SELECT * FROM cennik_polozka WHERE rocnik=? AND projekt_id=? ORDER BY aktivna DESC, povinna DESC, jednotka NOT IN ("m²","m2"), nazov', [$r, $pj])->fetchAll();
if (isset($_GET['tlac'])) { ?><!doctype html><html lang="sk"><head><meta charset="utf-8"><title>Cenník <?= e($projekty[$pj] ?? '') ?> <?= e($r) ?></title><link rel="stylesheet" href="/styl.css"></head><body style="background:#fff;padding:32px"><img src="/logo.png" alt="" style="width:200px;background:#0F2A5C;padding:12px;border-radius:10px"><h1>Cenník <?= e($projekty[$pj] ?? '') ?> · <?= e($r) ?></h1>
<table><tr><th>Položka</th><th>Jednotka</th><th class="r">Bez DPH</th><th class="r">S DPH</th></tr><?php foreach ($rows as $x) if ($x['aktivna']): ?><tr><td><?= e($x['nazov']) ?></td><td><?= in_array($x['jednotka'], ['m²', 'm2'], true) ? 'za 1 m²' : e($x['jednotka']) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td><td class="r"><?= eur($x['cena_bez_dph'] * (1 + $x['sadzba_dph'] / 100)) ?></td></tr><?php endif; ?></table>
<p class="muted">Cena stánku = veľkosť v m² × cena za 1 m². K objednávke sa pripočíta registračný poplatok. Národné kariérne centrum SK, s. r. o. je platiteľ DPH.</p><script>print()</script></body></html><?php exit; }
layout_top('Cenník služieb', 'cennik', 'Všetky ceny NAKAC na jednom mieste, po ročníkoch', btn('PDF / tlač pre klientov', url('cennik', ['rocnik' => $r, 'projekt' => $pj, 'tlac' => 1])));
echo '<div class="tabs">'; foreach ($rocniky as $x) echo '<a href="' . url('cennik', ['rocnik' => $x, 'projekt' => $pj]) . '" class="' . ($x === $r ? 'on' : '') . '">' . e($x) . '</a>'; echo '</div>';
echo '<div class="tabs">'; foreach ($projekty as $k => $x) echo '<a href="' . url('cennik', ['rocnik' => $r, 'projekt' => $k]) . '" class="' . ($k === $pj ? 'on' : '') . '">' . e($x) . '</a>'; echo '</div>';
card_start('Ročník ' . $r . ' · ' . ($projekty[$pj] ?? ''), can('admin') ? '<form method="post" onsubmit="return confirm(\'Skopírovať celý cenník ' . e($r) . ' na ďalší ročník?\')">' . csrf_field() . '<input type="hidden" name="akcia" value="kopia"><button class="btn">Skopírovať na ďalší ročník</button></form>' : ''); ?>
<div class="tw"><table><tr><th>Položka</th><th>Jednotka</th><th class="r">Bez DPH</th><th class="r">DPH</th><th class="r">S DPH</th><th>Platné</th><th></th></tr>
<?php foreach ($rows as $x): ?><tr style="<?= $x['aktivna'] ? '' : 'opacity:.5' ?>"><td><?= e($x['nazov']) ?><?= $x['povinna'] ? ' <span class="chip" style="background:#FFF4DF;color:#7A5410">ku každej objednávke</span>' : '' ?><?= in_array($x['jednotka'], ['m²', 'm2'], true) ? ' <span class="chip" style="background:#E6EEF9;color:#24508A">cena za 1 m² stánku</span>' : '' ?></td><td><?= e($x['jednotka']) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td><td class="r"><?= e((float)$x['sadzba_dph']) ?> %</td><td class="r"><?= eur($x['cena_bez_dph'] * (1 + $x['sadzba_dph'] / 100)) ?></td><td><?= datum($x['platne_od']) ?> – <?= datum($x['platne_do']) ?></td>
<td><?php if (can('admin')): ?><details><summary class="btn sm">Upraviť</summary><form method="post" class="f" style="margin-top:8px;min-width:420px"><?= csrf_field() ?><input type="hidden" name="akcia" value="polozka"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="hidden" name="projekt_id" value="<?= $pj ?>"><input type="hidden" name="rocnik" value="<?= e($r) ?>">
<label class="fl w">Názov<input name="nazov" value="<?= e($x['nazov']) ?>"></label><label class="fl">Jednotka<input name="jednotka" value="<?= e($x['jednotka']) ?>"></label><label class="fl">Pridať ku každej objednávke<select name="povinna"><?= select_opts(['0' => 'nie', '1' => 'áno'], $x['povinna']) ?></select></label><label class="fl">Bez DPH<input name="cena" value="<?= e($x['cena_bez_dph']) ?>"></label><label class="fl">DPH %<input name="sadzba" value="<?= e($x['sadzba_dph']) ?>"></label>
<label class="fl">Od<input type="date" name="platne_od" value="<?= e($x['platne_od']) ?>"></label><label class="fl">Do<input type="date" name="platne_do" value="<?= e($x['platne_do']) ?>"></label><label class="fl">Aktívna<select name="aktivna"><?= select_opts(['1' => 'áno', '0' => 'nie'], $x['aktivna']) ?></select></label><button class="btn pri">Uložiť</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></table></div>
<p class="muted">Objednávka si pamätá cenu z času, keď vznikla. Zmena cenníka staré objednávky nezmení.</p>
<?php card_end();
if (can('admin')) { card_start('Nová položka cenníka'); ?><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="polozka">
<label class="fl">Projekt<select name="projekt_id"><?= select_opts($projekty, $pj) ?></select></label><label class="fl">Ročník<input name="rocnik" value="<?= e($r) ?>"></label><label class="fl w">Názov<input name="nazov" required placeholder="napr. Registračný poplatok, Stánok – cena za 1 m², Káva navyše"></label>
<label class="fl">Jednotka (pri cene stánku napíšte m²)<input name="jednotka" value="ks"></label><label class="fl">Pridať ku každej objednávke<select name="povinna"><?= select_opts(['0' => 'nie', '1' => 'áno (napr. registračný poplatok)'], '0') ?></select></label><label class="fl">Cena bez DPH<input name="cena" required inputmode="decimal"></label><label class="fl">DPH %<input name="sadzba" value="23"></label>
<label class="fl">Platné od<input type="date" name="platne_od"></label><label class="fl">Platné do<input type="date" name="platne_do"></label><div style="display:flex;align-items:flex-end"><button class="btn pri">Pridať</button></div></form><?php card_end(); }
layout_bottom();
