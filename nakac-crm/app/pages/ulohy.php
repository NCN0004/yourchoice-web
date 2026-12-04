<?php
$u = user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'pridaj' && post('nazov') !== '') { q('INSERT INTO uloha (nazov, pouzivatel_id, termin, podujatie_id) VALUES (?,?,?,?)', [mb_substr(post('nazov'), 0, 255), (int)post('kto') ?: null, post('termin') ?: null, (int)post('pod') ?: null]); flash('Úloha pridaná.'); }
  if ($a === 'hotovo') q('UPDATE uloha SET hotovo = IF(hotovo IS NULL, NOW(), NULL) WHERE id=?', [(int)post('id')]);
  if ($a === 'zmaz') { q('DELETE FROM uloha WHERE id=?', [(int)post('id')]); flash('Úloha zmazaná.'); }
  if ($a === 'termin') q('UPDATE uloha SET termin=? WHERE id=?', [preg_match('~^\d{4}-\d{2}-\d{2}$~', post('termin')) ? post('termin') : null, (int)post('id')]);
  if ($a === 'komu') q('UPDATE uloha SET pouzivatel_id=? WHERE id=?', [(int)post('kto') ?: null, (int)post('id')]);
  go('ulohy', array_filter(['ja' => $_GET['ja'] ?? '']));
}
$ja = !empty($_GET['ja']);
$rows = q("SELECT x.*, p.meno, COALESCE(pd.nazov, pd2.nazov) pod, COALESCE(pd.id, pd2.id) pid, pr.skratka, pr.farba, o.cislo
  FROM uloha x LEFT JOIN pouzivatel p ON p.id=x.pouzivatel_id
  LEFT JOIN podujatie pd ON pd.id=x.podujatie_id LEFT JOIN objednavka o ON o.id=x.objednavka_id LEFT JOIN podujatie pd2 ON pd2.id=o.podujatie_id
  LEFT JOIN projekt pr ON pr.id=COALESCE(pd.projekt_id, pd2.projekt_id)
  WHERE (?=0 OR x.pouzivatel_id=? OR x.pouzivatel_id IS NULL) AND (x.hotovo IS NULL OR x.hotovo > NOW() - INTERVAL 14 DAY)
  ORDER BY x.termin IS NULL, x.termin, x.id", [$ja ? 1 : 0, $u['id']])->fetchAll();
$ludia = q('SELECT id, meno FROM pouzivatel WHERE aktivny=1 ORDER BY meno')->fetchAll(PDO::FETCH_KEY_PAIR);
$pods = q("SELECT id, nazov FROM podujatie WHERE datum IS NULL OR datum >= CURDATE() - INTERVAL 30 DAY ORDER BY datum IS NULL, datum")->fetchAll(PDO::FETCH_KEY_PAIR);
$dnes = date('Y-m-d'); $tyzden = date('Y-m-d', strtotime('+7 days'));
$stl = ['Dnes' => [], 'Tento týždeň' => [], 'Neskôr' => [], 'Hotovo' => []];
foreach ($rows as $x) {
  if ($x['hotovo']) $stl['Hotovo'][] = $x;
  elseif ($x['termin'] && $x['termin'] <= $dnes) $stl['Dnes'][] = $x;
  elseif ($x['termin'] && $x['termin'] <= $tyzden) $stl['Tento týždeň'][] = $x;
  else $stl['Neskôr'][] = $x;
}
$TYP = ['KNV' => 'KNV', 'JS' => 'JobSpoT', 'KPS' => 'Časopis', 'ID' => 'Interview Day', 'KNS' => 'Kam na strednú'];
layout_top('Úlohy', 'ulohy', 'Ručné aj automatické úlohy (napr. 14 dní pred uzávierkou, nové objednávky z webu, faktúry po splatnosti)');
echo '<div class="tabs"><a href="' . url('ulohy') . '" class="' . (!$ja ? 'on' : '') . '">Všetky</a><a href="' . url('ulohy', ['ja' => 1]) . '" class="' . ($ja ? 'on' : '') . '">Moje</a></div>';
if (can('edit')) { ?><details class="card" style="margin-bottom:16px" <?= !empty($_GET['nova']) ? 'open' : '' ?>><summary style="cursor:pointer;font-weight:600">+ Nová úloha</summary>
<form method="post" class="f" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="akcia" value="pridaj"><label class="fl" style="flex:3 1 260px">Úloha<input name="nazov" placeholder="Napr. Zavolať UK kvôli zmluve" required></label><label class="fl">Komu<select name="kto"><option value="">– ktokoľvek –</option><?= select_opts($ludia, $u['id']) ?></select></label><label class="fl">Termín<input type="date" name="termin" value="<?= $dnes ?>"></label><label class="fl">Podujatie<select name="pod"><option value="">–</option><?= select_opts($pods, '') ?></select></label><div style="align-self:flex-end"><button class="btn pri">Pridať</button></div></form></details>
<?php } ?>
<div class="kanban"><?php foreach ($stl as $nazov => $ulohy): ?><div><h3><span><?= e($nazov) ?></span><span><?= count($ulohy) ?></span></h3>
<?php foreach ($ulohy as $x): $po = !$x['hotovo'] && $x['termin'] && $x['termin'] < $dnes; ?><div class="tk" style="<?= $x['hotovo'] ? 'opacity:.6' : '' ?>">
<div class="t" style="<?= $x['hotovo'] ? 'text-decoration:line-through' : '' ?>"><?= e($x['nazov']) ?></div>
<div class="m"><?php if ($x['skratka']): ?><span class="chip" style="background:<?= e($x['farba']) ?>1F;color:<?= e($x['farba']) ?>"><?= e($TYP[$x['skratka']] ?? $x['skratka']) ?></span><?php endif; ?>
<?php if ($x['automaticka']): ?><span class="auto">automaticky</span><?php endif; ?>
<span><?= e($x['meno'] ?? 'ktokoľvek') ?></span><span style="<?= $po ? 'color:#B45309;font-weight:600' : '' ?>"><?= $x['termin'] ? datum($x['termin']) : 'bez termínu' ?></span>
<?php if ($x['cislo']): ?><a href="<?= url('objednavka', ['id' => $x['objednavka_id']]) ?>"><?= e($x['cislo']) ?></a><?php elseif ($x['pid']): ?><a href="<?= url('podujatie', ['id' => $x['pid']]) ?>"><?= e($x['pod']) ?></a><?php endif; ?></div>
<?php if (can('edit')): ?><div class="m" style="margin-top:10px"><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="hotovo"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn sm"><?= $x['hotovo'] ? 'Vrátiť' : '✓ Hotovo' ?></button></form>
<?php if (!$x['hotovo']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="komu"><input type="hidden" name="id" value="<?= $x['id'] ?>"><select name="kto" onchange="this.form.submit()" aria-label="Komu" style="min-height:32px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:12px"><option value="">ktokoľvek</option><?= select_opts($ludia, $x['pouzivatel_id']) ?></select></form><?php endif; ?><?php if (!$x['hotovo']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="termin"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="date" name="termin" value="<?= e($x['termin'] ?? '') ?>" onchange="this.form.submit()" aria-label="Termín" title="Zmeniť termín" style="min-height:32px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:12px;padding:0 6px"></form><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn sm" title="Zmazať" aria-label="Zmazať">×</button></form></div><?php endif; ?>
</div><?php endforeach; ?><?php if (!$ulohy): ?><p class="muted" style="font-size:13px">nič</p><?php endif; ?></div><?php endforeach; ?></div>
<?php layout_bottom();
