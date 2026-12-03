<?php
$kraje = q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR);
$kraj = (int)($_GET['kraj'] ?? 1); $mesto = trim((string)($_GET['mesto'] ?? ''));
$knv = (int)q("SELECT id FROM projekt WHERE skratka='KNV'")->fetchColumn();
$zast = q("SELECT id, CONCAT(nazov,' · ',COALESCE(DATE_FORMAT(datum,'%e. %c. %Y'),'')) n FROM podujatie WHERE projekt_id=? ORDER BY datum DESC", [$knv])->fetchAll(PDO::FETCH_KEY_PAIR);
$zid = (int)($_GET['zastavka'] ?? (q('SELECT id FROM podujatie WHERE projekt_id=? AND datum<=CURDATE() ORDER BY datum DESC LIMIT 1', [$knv])->fetchColumn() ?: array_key_first($zast) ?: 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $sid = (int)post('skola'); $t = post('typ');
  if ($t === 'neboli') q('DELETE FROM ucast_skoly WHERE organizacia_id=? AND podujatie_id=?', [$sid, $zid]);
  elseif (in_array($t, ['organizovane', 'iba_studenti'], true)) q('INSERT INTO ucast_skoly (organizacia_id,podujatie_id,typ,pocet) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE typ=VALUES(typ), pocet=VALUES(pocet)', [$sid, $zid, $t, post('pocet') === '' ? null : (int)post('pocet')]);
  go('skoly', ['kraj' => $kraj, 'zastavka' => $zid, 'mesto' => $mesto]);
}
$hist = q("SELECT id, nazov, datum FROM podujatie WHERE projekt_id=? ORDER BY datum DESC LIMIT 6", [$knv])->fetchAll();
$hist = array_reverse($hist); $hids = array_column($hist, 'id') ?: [0];
$sk = q("SELECT g.*, u.typ ucast, u.pocet,
 (SELECT GROUP_CONCAT(k.meno SEPARATOR ', ') FROM kontakt k WHERE k.organizacia_id=g.id) kontakty,
 (SELECT GROUP_CONCAT(hodnota SEPARATOR ', ') FROM kontakt_udaj WHERE organizacia_id=g.id AND druh='email') emaily,
 (SELECT GROUP_CONCAT(hodnota SEPARATOR ', ') FROM kontakt_udaj WHERE organizacia_id=g.id AND druh='telefon') telefony
 FROM organizacia g LEFT JOIN ucast_skoly u ON u.organizacia_id=g.id AND u.podujatie_id=?
 WHERE g.typ='stredna_skola' AND (?=0 OR g.kraj_id=?) AND (?='' OR g.mesto LIKE ?) ORDER BY g.mesto, g.nazov", [$zid, $kraj, $kraj, $mesto, "%$mesto%"])->fetchAll();
$hx = []; foreach (q('SELECT organizacia_id, podujatie_id, typ FROM ucast_skoly WHERE podujatie_id IN (' . implode(',', array_map('intval', $hids)) . ')')->fetchAll() as $r) $hx[$r['organizacia_id']][$r['podujatie_id']] = $r['typ'];
$filter = $_GET['ucast'] ?? '';
if ($filter) $sk = array_values(array_filter($sk, fn($s) => ($s['ucast'] ?: 'neboli') === $filter));
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="skoly-' . ($filter ?: 'vsetky') . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Kraj', 'Mesto', 'Škola', 'Kontaktná osoba', 'E-maily', 'Telefóny', 'Účasť'], ';');
  foreach ($sk as $s) fputcsv($o, [$kraje[$s['kraj_id']] ?? '', $s['mesto'], $s['nazov'], $s['kontakty'], $s['emaily'], $s['telefony'], $s['ucast'] ?: 'neboli'], ';'); exit;
}
$all = q("SELECT COALESCE(u.typ,'neboli') t, COUNT(*) c FROM organizacia g LEFT JOIN ucast_skoly u ON u.organizacia_id=g.id AND u.podujatie_id=? WHERE g.typ='stredna_skola' AND (?=0 OR g.kraj_id=?) GROUP BY t", [$zid, $kraj, $kraj])->fetchAll(PDO::FETCH_KEY_PAIR);
$C = ['organizovane' => ['#2E8B57', '#E3F2E8', '#22663E', 'organizovane'], 'iba_studenti' => ['#D4A017', '#FBF1DC', '#7A5410', 'iba študenti'], 'neboli' => ['#B8C0C8', '#EEF0F1', '#55606A', 'neboli']];
layout_top('Stredné školy', 'skoly', 'Účasť škôl na Kam na vysokú po krajoch a zastávkach', btn('Import škôl a účastí', url('import')));
card_start(); ?>
<form class="f" method="get" style="margin-bottom:14px"><input type="hidden" name="p" value="skoly">
<label class="fl">Kraj<select name="kraj" onchange="this.form.submit()"><option value="0">všetky kraje</option><?= select_opts($kraje, $kraj) ?></select></label>
<label class="fl">Mesto<input name="mesto" value="<?= e($mesto) ?>"></label>
<label class="fl">Zastávka Kam na vysokú<select name="zastavka" onchange="this.form.submit()"><?= select_opts($zast, $zid) ?></select></label>
<label class="fl">Účasť<select name="ucast" onchange="this.form.submit()"><option value="">všetky</option><?= select_opts(array_map(fn($c) => $c[3], $C), $filter) ?></select></label></form>
<div class="grid"><?php foreach ($C as $k => $c): ?><a href="<?= url('skoly', ['kraj' => $kraj, 'zastavka' => $zid, 'ucast' => $k]) ?>" style="text-decoration:none;background:<?= $c[1] ?>;border-radius:12px;padding:14px;color:var(--ink)"><div style="font-size:24px;font-weight:700;color:<?= $c[2] ?>"><?= (int)($all[$k] ?? 0) ?></div><?= $c[3] ?></a><?php endforeach; ?></div>
<p class="muted">Štvorčeky = posledné zastávky Kam na vysokú: <?= e(implode(' · ', array_map(fn($h) => $h['nazov'], $hist))) ?></p>
<div class="tw"><table><tr><th>Stredná škola</th><th>Mesto</th><th>Kontaktná osoba</th><th>E‑maily</th><th>Telefóny</th><th>História</th><th>Účasť na vybranej zastávke</th></tr>
<?php foreach ($sk as $s): ?><tr><td><a href="<?= url('klient', ['id' => $s['id']]) ?>"><?= e($s['nazov']) ?></a></td><td><?= e($s['mesto']) ?></td><td><?= e($s['kontakty']) ?></td><td><?= e($s['emaily']) ?></td><td><?= e($s['telefony']) ?></td>
<td style="white-space:nowrap"><?php foreach ($hist as $h): $t = $hx[$s['id']][$h['id']] ?? 'neboli'; ?><span title="<?= e($h['nazov'] . ': ' . $C[$t][3]) ?>" style="display:inline-block;width:14px;height:14px;border-radius:4px;margin-right:3px;background:<?= $C[$t][0] ?>"></span><?php endforeach; ?></td>
<td><?php if (can('edit')): ?><form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="skola" value="<?= $s['id'] ?>"><select name="typ" onchange="this.form.submit()" style="min-height:32px;padding:2px 8px"><?= select_opts(array_map(fn($c) => $c[3], $C), $s['ucast'] ?: 'neboli') ?></select><input name="pocet" placeholder="počet" value="<?= e($s['pocet']) ?>" style="width:70px;min-height:32px;padding:2px 8px" onchange="this.form.submit()"></form><?php else: echo e($C[$s['ucast'] ?: 'neboli'][3]); endif; ?></td></tr><?php endforeach; ?></table></div>
<div style="display:flex;justify-content:space-between;margin-top:14px;gap:10px;flex-wrap:wrap"><span class="muted"><?= count($sk) ?> škôl</span><a class="btn pri" href="<?= e(url('skoly', ['kraj' => $kraj, 'zastavka' => $zid, 'ucast' => 'neboli', 'export' => 1])) ?>">Export „neboli“ na obvolanie</a></div>
<?php card_end(); layout_bottom();
