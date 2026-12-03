<?php
$r = $_GET['rocnik'] ?? rocnik_aktualny(); $pj = (int)($_GET['projekt'] ?? q('SELECT MIN(id) FROM projekt')->fetchColumn());
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('admin'); $a = post('akcia');
  if ($a === 'polozka') {
    $pid = (int)post('id'); $d = [(int)post('projekt_id'), post('rocnik'), post('nazov'), post('jednotka') ?: 'ks', post('velkost') === '' ? null : num(post('velkost')), num(post('cena')), num(post('sadzba', '23')), post('platne_od') ?: date('Y-m-d'), post('platne_do') ?: null, post('aktivna', '1') ? 1 : 0, post('povinna') ? 1 : 0, (int)post('podujatie_id') ?: null];
    if ($pid) q('UPDATE cennik_polozka SET projekt_id=?,rocnik=?,nazov=?,jednotka=?,velkost_m2=?,cena_bez_dph=?,sadzba_dph=?,platne_od=?,platne_do=?,aktivna=?,povinna=?,podujatie_id=? WHERE id=?', [...$d, $pid]);
    else q('INSERT INTO cennik_polozka (projekt_id,rocnik,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,platne_od,platne_do,aktivna,povinna,podujatie_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', $d);
    flash('Položka cenníka uložená.'); go('cennik', ['rocnik' => post('rocnik'), 'projekt' => (int)post('projekt_id')]);
  }
  if ($a === 'nova') {
    [$yy] = explode('/', $r); $od = (int)$yy . '-09-01'; $do = ((int)$yy + 1) . '-08-31';
    $pod = (int)post('podujatie_id') ?: null; $mesto = $pod ? (string)q('SELECT mesto FROM podujatie WHERE id=?', [$pod])->fetchColumn() : '';
    $ins = fn($n, $j, $vel, $c, $pdo, $pov = 0) => q('INSERT INTO cennik_polozka (projekt_id,rocnik,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,platne_od,platne_do,aktivna,povinna,podujatie_id) VALUES (?,?,?,?,?,?,?,?,?,1,?,?)', [$pj, $r, $n, $j, $vel, $c, num(post('sadzba', '23')), $od, $pdo, $pov, $pod]);
    $t = post('typ');
    if ($t === 'stanok') { $v = num(post('velkost')); if ($v <= 0) { flash('Zadajte veľkosť stánku.'); go('cennik', ['rocnik' => $r, 'projekt' => $pj]); }
      $n = 'Stánok ' . m2txt($v) . ' m²' . ($mesto ? ' ' . $mesto : '');
      $ins($n, 'stánok', $v, num(post('cena')), $do);
      if (post('cena_zl') !== '') { $zd = post('zl_do') ?: $do; $ins($n . ' – zľavnená (do ' . date('j. n.', strtotime($zd)) . ')', 'stánok', $v, num(post('cena_zl')), $zd); } }
    elseif ($t === 'sluzba') $ins(post('nazov') ?: 'Služba', post('jednotka') ?: 'ks', null, num(post('cena')), $do);
    elseif ($t === 'poplatok') $ins('Registračný poplatok', 'ks', null, num(post('cena')), $do, 1);
    elseif ($t === 'm2') $ins('Stánok – cena za 1 m²', 'm²', null, num(post('cena')), $do);
    flash('Pridané do cenníka.'); go('cennik', ['rocnik' => $r, 'projekt' => $pj]);
  }
  if ($a === 'matica') {
    foreach ((array)($_POST['cena'] ?? []) as $cid => $val) if (trim((string)$val) !== '') q('UPDATE cennik_polozka SET cena_bez_dph=? WHERE id=?', [num($val), (int)$cid]);
    flash('Ceny uložené.'); go('cennik', ['rocnik' => $r, 'projekt' => $pj]);
  }
  if ($a === 'kopia') {
    [$y] = explode('/', $r); $novy = ((int)$y + 1) . '/' . substr((string)((int)$y + 2), 2);
    if (q('SELECT COUNT(*) FROM cennik_polozka WHERE rocnik=?', [$novy])->fetchColumn()) { flash("Cenník $novy už existuje."); go('cennik', ['rocnik' => $novy]); }
    q("INSERT INTO cennik_polozka (projekt_id,rocnik,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,platne_od,platne_do,aktivna,povinna) SELECT projekt_id,?,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,?,?,aktivna,povinna FROM cennik_polozka WHERE rocnik=? AND podujatie_id IS NULL", [$novy, ((int)$y + 1) . '-09-01', ((int)$y + 2) . '-08-31', $r]);
    flash("Cenník skopírovaný na ročník $novy. Upravte ceny, ktoré sa menia."); go('cennik', ['rocnik' => $novy]);
  }
}
$projekty = q('SELECT id,nazov FROM projekt WHERE aktivny=1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$rocniky = array_unique([rocnik_aktualny(), ...q('SELECT DISTINCT rocnik FROM cennik_polozka ORDER BY rocnik DESC')->fetchAll(PDO::FETCH_COLUMN)]);
$rows = q('SELECT * FROM cennik_polozka WHERE rocnik=? AND projekt_id=? ORDER BY podujatie_id IS NOT NULL, podujatie_id, aktivna DESC, povinna DESC, jednotka NOT IN ("m²","m2"), nazov', [$r, $pj])->fetchAll();
if (isset($_GET['tlac'])) { ?><!doctype html><html lang="sk"><head><meta charset="utf-8"><title>Cenník <?= e($projekty[$pj] ?? '') ?> <?= e($r) ?></title><link rel="stylesheet" href="/styl.css"></head><body style="background:#fff;padding:32px"><img src="/logo.png" alt="" style="width:200px;background:#0F2A5C;padding:12px;border-radius:10px"><h1>Cenník <?= e($projekty[$pj] ?? '') ?> · <?= e($r) ?></h1>
<table><tr><th>Položka</th><th>Jednotka</th><th class="r">Bez DPH</th><th class="r">S DPH</th></tr><?php foreach ($rows as $x) if ($x['aktivna']): ?><tr><td><?= e($x['nazov']) ?></td><td><?= in_array($x['jednotka'], ['m²', 'm2'], true) ? 'za 1 m²' : ($x['jednotka'] === 'stánok' ? 'celý stánok ' . rtrim(rtrim(number_format((float)$x['velkost_m2'], 2, ',', ''), '0'), ',') . ' m²' : e($x['jednotka'])) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td><td class="r"><?= eur($x['cena_bez_dph'] * (1 + $x['sadzba_dph'] / 100)) ?></td></tr><?php endif; ?></table>
<p class="muted">Cena = registračný poplatok + cena stánku (pevná cena za celý stánok, inak veľkosť v m² × cena za 1 m²). Národné kariérne centrum SK, s. r. o. je platiteľ DPH.</p><script>print()</script></body></html><?php exit; }
layout_top('Cenník služieb', 'cennik', 'Všetky ceny NAKAC na jednom mieste, po ročníkoch', btn('PDF / tlač pre klientov', url('cennik', ['rocnik' => $r, 'projekt' => $pj, 'tlac' => 1])));
echo '<div style="display:flex;gap:10px;flex-wrap:wrap"><div class="tabs">'; foreach ($rocniky as $x) echo '<a href="' . url('cennik', ['rocnik' => $x, 'projekt' => $pj]) . '" class="' . ($x === $r ? 'on' : '') . '">' . e($x) . '</a>'; echo '</div>';
$podu = q('SELECT id, nazov FROM podujatie WHERE projekt_id=? AND rocnik=? ORDER BY datum IS NULL, datum', [$pj, $r])->fetchAll(PDO::FETCH_KEY_PAIR);
$podSel = fn($sel) => '<label class="fl">Platí pre<select name="podujatie_id"><option value="">celý ročník (všetky podujatia)</option>' . select_opts($podu, $sel) . '</select></label>';
echo '<div class="tabs">'; foreach ($projekty as $k => $x) echo '<a href="' . url('cennik', ['rocnik' => $r, 'projekt' => $k]) . '" class="' . ($k === $pj ? 'on' : '') . '">' . e($x) . '</a>'; echo '</div></div>';
// ---- prehľadné tabuľky: stánky (včasná / bežná), zľava za viac miest, služby
[$ry] = explode('/', $r); $edit = can('admin') && !empty($_GET['upravit']);
$akt = array_values(array_filter($rows, fn($x) => $x['aktivna']));
$poplatok = null; foreach ($akt as $x) if ($x['povinna'] && !$x['podujatie_id']) { $poplatok = $x; break; }
$stanky = []; // [podujatie_id|0][velkost] => [items sorted by platne_do]
foreach ($akt as $x) if ($x['jednotka'] === 'stánok' && $x['velkost_m2'] !== null) $stanky[(int)$x['podujatie_id']][m2txt((float)$x['velkost_m2'])][] = $x;
foreach ($stanky as &$sk) { uksort($sk, fn($a, $b) => (float)str_replace(',', '.', $a) <=> (float)str_replace(',', '.', $b)); foreach ($sk as &$it) usort($it, fn($a, $b) => strcmp($a['platne_do'] ?? '9999', $b['platne_do'] ?? '9999')); unset($it); } unset($sk);
$sluzby = array_filter($akt, fn($x) => !$x['povinna'] && $x['jednotka'] !== 'stánok');
$ZLAVY = [1 => 0, 2 => 6, 3 => 9, 4 => 12, 5 => 15, 6 => 18, 7 => 21, 8 => 24];
$pf = (float)($poplatok['cena_bez_dph'] ?? 0);
$cell = function (?array $x, bool $big = false) use ($edit) {
  if (!$x) return '<td class="r muted">–</td>';
  if ($edit) return '<td class="r"><input name="cena[' . $x['id'] . ']" value="' . e(number_format((float)$x['cena_bez_dph'], 2, ',', '')) . '" style="width:96px;height:28px;text-align:right"></td>';
  return '<td class="r"' . ($big ? ' style="font-weight:600"' : '') . '>' . eur($x['cena_bez_dph']) . '</td>';
};
echo '<div style="display:flex;align-items:center;gap:10px;margin:-4px 0 12px"><b style="font-size:15px">Cenník ' . e($projekty[$pj] ?? '') . ' · ročník ' . e($r) . '</b><span class="muted">podujatia september ' . (int)$ry . ' – august ' . ((int)$ry + 1) . ' · ceny bez DPH 23 %</span><span style="margin-left:auto;display:flex;gap:8px">'
  . (can('admin') ? ($edit ? '' : btn('Upraviť ceny', url('cennik', ['rocnik' => $r, 'projekt' => $pj, 'upravit' => 1]))) : '') . '</span></div>';
if ($edit) echo '<form method="post">' . csrf_field() . '<input type="hidden" name="akcia" value="matica">';
if (!$akt) echo '<div class="card"><p class="muted" style="margin:0">Pre tento ročník a projekt ešte nie je cenník. Skopírujte ho z minulého ročníka (dole „Všetky položky“ → Skopírovať na ďalší ročník) alebo pridajte položky.</p></div>';
foreach ($stanky as $podId => $velk) {
  $nazov = $podId ? 'Stánky – ' . ($podu[$podId] ?? 'podujatie') : 'Stánky – všetky zastávky';
  $maZlavu = false; foreach ($velk as $it) if (count($it) > 1) $maZlavu = true;
  $zlNazov = 'Včasná registrácia'; foreach ($velk as $it) if (count($it) > 1 && $it[0]['platne_do']) { $zlNazov = ($podId ? 'Zľavnená' : 'Včasná registrácia') . ' (do ' . date('j. n.', strtotime($it[0]['platne_do'])) . ')'; break; }
  card_start($nazov, '<span class="muted">registračný poplatok ' . eur($pf) . ' sa pripočíta ku každej objednávke</span>');
  echo '<div class="tw"><table><tr><th>Stánok</th>' . ($maZlavu ? '<th class="r">' . e($zlNazov) . '</th>' : '') . '<th class="r">Bežná cena</th><th class="r">Bežná + poplatok</th><th class="r">s DPH</th><th class="r">Cena za 1 m²</th></tr>';
  foreach ($velk as $v => $it) { $bezna = end($it); $zl = count($it) > 1 ? $it[0] : null; $spolu = (float)$bezna['cena_bez_dph'] + $pf;
    echo '<tr><td style="font-weight:600">' . e($v) . ' m²</td>' . ($maZlavu ? $cell($zl) : '') . $cell($bezna, true) . '<td class="r">' . eur($spolu) . '</td><td class="r muted">' . eur($spolu * 1.23) . '</td><td class="r muted">' . eur($spolu / max(1, (float)str_replace(',', '.', $v))) . '</td></tr>'; }
  echo '</table></div>'; card_end();
  if (!$podId) { // zľava za počet miest (roadshow)
    card_start('Cena pri viacerých zastávkach – za 1 mesto, bežná cena + poplatok', '<span class="muted">zľava sa ráta len zo stánku: 2 mestá 6 %, 3 → 9 % … 8 → 24 %</span>');
    echo '<div class="tw"><table><tr><th>Stánok</th>'; foreach ($ZLAVY as $n => $z) echo '<th class="r">' . $n . ($n === 1 ? ' mesto' : ($n < 5 ? ' mestá' : ' miest')) . '<div style="font-weight:400">' . ($z ? '−' . $z . ' %' : '') . '</div></th>'; echo '</tr>';
    foreach ($velk as $v => $it) { $b = (float)end($it)['cena_bez_dph']; echo '<tr><td style="font-weight:600">' . e($v) . ' m²</td>'; foreach ($ZLAVY as $z) echo '<td class="r">' . eur($b * (1 - $z / 100) + $pf) . '</td>'; echo '</tr>'; }
    echo '</table></div>'; card_end(); }
}
$ostatne = array_filter($akt, fn($x) => $x['povinna'] || ($x['jednotka'] !== 'stánok'));
if ($ostatne) { card_start('Registračný poplatok a služby');
  echo '<div class="tw"><table><tr><th>Položka</th><th>Jednotka</th><th class="r">Bez DPH</th><th class="r">s DPH</th></tr>';
  foreach ($ostatne as $x) echo '<tr><td>' . e($x['nazov']) . ($x['povinna'] ? ' <span class="chip" style="background:#FFF4DF;color:#7A5410">ku každej objednávke</span>' : '') . ($x['podujatie_id'] ? ' <span class="chip" style="background:#EEF0F1;color:#55606A">len ' . e($podu[$x['podujatie_id']] ?? '') . '</span>' : '') . '</td><td class="muted">' . (in_array($x['jednotka'], ['m²', 'm2'], true) ? 'za 1 m² stánku' : e($x['jednotka'])) . '</td>' . $cell($x) . '<td class="r muted">' . eur($x['cena_bez_dph'] * (1 + $x['sadzba_dph'] / 100)) . '</td></tr>';
  echo '</table></div>'; card_end(); }
if ($edit) echo '<div style="display:flex;gap:8px;justify-content:flex-end;margin:-4px 0 16px"><a class="btn" href="' . url('cennik', ['rocnik' => $r, 'projekt' => $pj]) . '">Zrušiť</a><button class="btn pri">Uložiť ceny</button></div></form>';
echo '<details class="card" style="padding:10px 14px"><summary style="cursor:pointer;font-weight:500">Všetky položky podrobne – pridať, upraviť názov, platnosť, kopírovať na ďalší ročník</summary><div style="margin-top:12px">';
card_start('Ročník ' . $r . ' · ' . ($projekty[$pj] ?? ''), can('admin') ? '<form method="post" onsubmit="return confirm(\'Skopírovať celý cenník ' . e($r) . ' na ďalší ročník?\')">' . csrf_field() . '<input type="hidden" name="akcia" value="kopia"><button class="btn">Skopírovať na ďalší ročník</button></form>' : ''); ?>
<div class="tw"><table><tr><th>Položka</th><th>Jednotka</th><th class="r">Bez DPH</th><th class="r">DPH</th><th class="r">S DPH</th><th>Platné</th><th></th></tr>
<?php foreach ($rows as $x): ?><tr style="<?= $x['aktivna'] ? '' : 'opacity:.5' ?>"><td><?= e($x['nazov']) ?><?= $x['povinna'] ? ' <span class="chip" style="background:#FFF4DF;color:#7A5410">ku každej objednávke</span>' : '' ?><?= in_array($x['jednotka'], ['m²', 'm2'], true) ? ' <span class="chip" style="background:#E6EEF9;color:#24508A">cena za 1 m² stánku</span>' : '' ?><?= $x['podujatie_id'] ? ' <span class="chip" style="background:#EEF0F1;color:#55606A">len ' . e($podu[$x['podujatie_id']] ?? 'podujatie') . '</span>' : '' ?></td><td><?= e($x['jednotka']) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td><td class="r"><?= e((float)$x['sadzba_dph']) ?> %</td><td class="r"><?= eur($x['cena_bez_dph'] * (1 + $x['sadzba_dph'] / 100)) ?></td><td><?= datum($x['platne_od']) ?> – <?= datum($x['platne_do']) ?></td>
<td><?php if (can('admin')): ?><details><summary class="btn sm">Upraviť</summary><form method="post" class="f" style="margin-top:8px;min-width:420px"><?= csrf_field() ?><input type="hidden" name="akcia" value="polozka"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="hidden" name="projekt_id" value="<?= $pj ?>"><input type="hidden" name="rocnik" value="<?= e($r) ?>">
<label class="fl w">Názov<input name="nazov" value="<?= e($x['nazov']) ?>"></label><label class="fl">Jednotka<input name="jednotka" value="<?= e($x['jednotka']) ?>"></label><label class="fl">Veľkosť stánku m²<input name="velkost" inputmode="decimal" value="<?= e($x['velkost_m2'] === null ? '' : rtrim(rtrim($x['velkost_m2'], '0'), '.')) ?>"></label><label class="fl">Pridať ku každej objednávke<select name="povinna"><?= select_opts(['0' => 'nie', '1' => 'áno'], $x['povinna']) ?></select></label><label class="fl">Bez DPH<input name="cena" value="<?= e($x['cena_bez_dph']) ?>"></label><label class="fl">DPH %<input name="sadzba" value="<?= e($x['sadzba_dph']) ?>"></label>
<label class="fl">Od<input type="date" name="platne_od" value="<?= e($x['platne_od']) ?>"></label><label class="fl">Do<input type="date" name="platne_do" value="<?= e($x['platne_do']) ?>"></label><label class="fl">Aktívna<select name="aktivna"><?= select_opts(['1' => 'áno', '0' => 'nie'], $x['aktivna']) ?></select></label><?= $podSel($x['podujatie_id']) ?><button class="btn pri">Uložiť</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></table></div>
<p class="muted">Objednávka si pamätá cenu z času, keď vznikla. Zmena cenníka staré objednávky nezmení.</p>
<?php card_end(); echo '</div></details>';
if (can('admin')) { card_start('Pridať do cenníka ' . ($projekty[$pj] ?? '') . ' ' . $r); ?>
<form method="post" class="f" id="nova" style="align-items:flex-end"><?= csrf_field() ?><input type="hidden" name="akcia" value="nova">
<div style="flex-basis:100%;display:flex;gap:10px;align-items:center;flex-wrap:wrap"><span class="muted">Čo pridávate?</span><div class="tabs" style="margin:0">
<?php foreach (['stanok' => 'Stánok', 'sluzba' => 'Službu (káva, obed, banner…)', 'poplatok' => 'Registračný poplatok', 'm2' => 'Cenu za 1 m²'] as $k => $t): ?><a href="#" data-t="<?= $k ?>" class="<?= $k === 'stanok' ? 'on' : '' ?>"><?= $t ?></a><?php endforeach; ?></div><input type="hidden" name="typ" value="stanok">
<label class="fl" style="flex:0 1 300px;flex-direction:row;align-items:center;gap:8px;margin-left:auto;white-space:nowrap">Platí pre<select name="podujatie_id" style="flex:1;min-width:0"><option value="">všetky podujatia ročníka</option><?= select_opts($podu, '') ?></select></label></div>
<label class="fl t-stanok" style="flex:0 1 120px">Veľkosť m²<input name="velkost" inputmode="decimal" placeholder="8"></label>
<label class="fl t-sluzba" style="flex:2 1 260px;display:none">Názov služby<input name="nazov" placeholder="Extra káva"></label>
<label class="fl t-sluzba" style="flex:0 1 160px;display:none">Jednotka<input name="jednotka" value="ks" placeholder="ks, za mesto"></label>
<label class="fl" style="flex:0 1 160px"><span><span class="t-stanok">Bežná cena</span><span class="t-ine" style="display:none">Cena</span> bez DPH</span><input name="cena" required inputmode="decimal" placeholder="1 000,00"></label>
<label class="fl t-stanok" style="flex:0 1 180px">Zľavnená cena (nepovinné)<input name="cena_zl" inputmode="decimal" placeholder="900,00"></label>
<label class="fl t-stanok" style="flex:0 1 170px">Zľava platí do<input type="date" name="zl_do" value="<?= (int)$ry + 1 ?>-03-15"></label>
<label class="fl" style="flex:0 1 90px">DPH %<input name="sadzba" value="23"></label>
<div><button class="btn pri">Pridať</button></div></form>
<p class="muted" style="margin:10px 0 0">Stánok = pevná cena za celý stánok, k nej sa vždy pripočíta registračný poplatok. Keď vyplníte aj zľavnenú cenu, CRM ju použije pri objednávkach do zadaného dátumu.</p>
<script>document.querySelectorAll('#nova .tabs a').forEach(a=>a.onclick=e=>{e.preventDefault();const t=a.dataset.t;document.querySelectorAll('#nova .tabs a').forEach(x=>x.classList.toggle('on',x===a));document.querySelector('#nova [name=typ]').value=t;
document.querySelectorAll('#nova .t-stanok').forEach(x=>x.style.display=t==='stanok'?'':'none');document.querySelectorAll('#nova .t-sluzba').forEach(x=>x.style.display=t==='sluzba'?'':'none');document.querySelectorAll('#nova .t-ine').forEach(x=>x.style.display=t==='stanok'?'none':'');document.querySelector('#nova [name=nazov]').required=t==='sluzba';});</script>
<?php card_end(); }
layout_bottom();
