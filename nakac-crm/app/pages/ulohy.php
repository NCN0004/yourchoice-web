<?php
$u = user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'pridaj' && post('nazov') !== '') { q('INSERT INTO uloha (nazov, pouzivatel_id, termin) VALUES (?,?,?)', [mb_substr(post('nazov'), 0, 255), (int)post('kto') ?: null, post('termin') ?: null]); flash('Úloha pridaná.'); }
  if ($a === 'hotovo') q('UPDATE uloha SET hotovo = IF(hotovo IS NULL, NOW(), NULL) WHERE id=?', [(int)post('id')]);
  if ($a === 'zmaz') { q('DELETE FROM uloha WHERE id=?', [(int)post('id')]); flash('Úloha zmazaná.'); }
  go('ulohy', array_filter(['ja' => $_GET['ja'] ?? '']));
}
$ja = !empty($_GET['ja']);
$rows = q('SELECT x.*, p.meno FROM uloha x LEFT JOIN pouzivatel p ON p.id=x.pouzivatel_id WHERE (?=0 OR x.pouzivatel_id=?) ORDER BY x.hotovo IS NOT NULL, x.termin IS NULL, x.termin, x.id DESC LIMIT 300', [$ja ? 1 : 0, $u['id']])->fetchAll();
$ludia = q('SELECT id, meno FROM pouzivatel WHERE aktivny=1 ORDER BY meno')->fetchAll(PDO::FETCH_KEY_PAIR);
layout_top('Úlohy', 'ulohy', 'Čo treba urobiť – komu a do kedy');
echo '<div class="tabs"><a href="' . url('ulohy') . '" class="' . (!$ja ? 'on' : '') . '">Všetky</a><a href="' . url('ulohy', ['ja' => 1]) . '" class="' . ($ja ? 'on' : '') . '">Moje</a></div>';
if (can('edit')) { card_start('Nová úloha'); ?>
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="pridaj"><label class="fl" style="flex:3 1 260px">Úloha<input name="nazov" placeholder="Napr. Zavolať UK kvôli zmluve" required></label><label class="fl">Komu<select name="kto"><option value="">– nikto –</option><?= select_opts($ludia, $u['id']) ?></select></label><label class="fl">Termín<input type="date" name="termin"></label><div><button class="btn pri">Pridať</button></div></form>
<?php card_end(); }
card_start(); ?>
<div class="tw"><table><tr><th></th><th>Úloha</th><th>Komu</th><th>Termín</th><th></th></tr>
<?php foreach ($rows as $x): $po = !$x['hotovo'] && $x['termin'] && $x['termin'] < date('Y-m-d'); ?><tr style="<?= $x['hotovo'] ? 'opacity:.55' : '' ?>">
<td style="width:40px"><?php if (can('edit')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="hotovo"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn sm" title="Hotovo / späť" aria-label="Označiť hotovo"><?= $x['hotovo'] ? '✓' : '○' ?></button></form><?php endif; ?></td>
<td style="<?= $x['hotovo'] ? 'text-decoration:line-through' : '' ?>"><?= e($x['nazov']) ?></td><td><?= e($x['meno'] ?? '–') ?></td><td style="<?= $po ? 'color:#B45309;font-weight:600' : '' ?>"><?= datum($x['termin']) ?></td>
<td class="r"><?php if (can('edit')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn sm">Zmazať</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" style="color:var(--mut)">Zatiaľ žiadne úlohy.</td></tr><?php endif; ?></table></div>
<?php card_end(); layout_bottom();
