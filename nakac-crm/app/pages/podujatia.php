<?php
$PF = ['projekt_id', 'rocnik', 'nazov', 'druh', 'mesto', 'kraj_id', 'datum', 'miesto', 'kapacita', 'uzavierka'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $v = []; foreach ($PF as $k) $v[] = post($k) === '' ? null : post($k);
  $pid = (int)post('id');
  if (!post('nazov') || !post('rocnik')) { flash('Vyplňte názov a ročník.'); go('podujatia'); }
  if ($pid) q('UPDATE podujatie SET ' . implode(',', array_map(fn($k) => "$k=?", $PF)) . ' WHERE id=?', [...$v, $pid]);
  else { q('INSERT INTO podujatie (' . implode(',', $PF) . ') VALUES (' . rtrim(str_repeat('?,', count($PF)), ',') . ')', $v); $pid = (int)db()->lastInsertId(); }
  log_akcia('podujatie', $pid, 'uložené'); flash('Podujatie uložené.'); go('podujatie', ['id' => $pid]);
}
$r = $_GET['rocnik'] ?? rocnik_aktualny(); $pj = (int)($_GET['projekt'] ?? 0);
$rocniky = q('SELECT DISTINCT rocnik FROM podujatie ORDER BY rocnik DESC')->fetchAll(PDO::FETCH_COLUMN);
$projekty = q('SELECT id,nazov FROM projekt WHERE aktivny=1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$rows = q("SELECT v.*, p.datum, p.mesto, p.druh, pr.nazov projekt, pr.farba, pr.skratka FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id JOIN projekt pr ON pr.id=p.projekt_id WHERE (?='' OR p.rocnik=?) AND (?=0 OR p.projekt_id=?) ORDER BY p.datum", [$r, $r, $pj, $pj])->fetchAll();
layout_top('Podujatia', 'podujatia', 'Zastávky Kam na vysokú, JobSpoT, Interview Day a čísla časopisu Kam po strednej');
echo '<div class="tabs"><a href="' . url('podujatia', ['rocnik' => '']) . '" class="' . ($r === '' ? 'on' : '') . '">Všetky ročníky</a>';
foreach (array_unique([rocnik_aktualny(), ...$rocniky]) as $x) echo '<a href="' . url('podujatia', ['rocnik' => $x]) . '" class="' . ($x === $r ? 'on' : '') . '">' . e($x) . '</a>';
echo '</div>'; card_start(); ?>
<div class="tw"><table><tr><th>Podujatie / číslo</th><th>Druh</th><th>Projekt</th><th>Dátum</th><th class="r">Predané / kapacita</th><?php if (can('financie')): ?><th class="r">Príjmy</th><th class="r">Náklady</th><th class="r">Zisk</th><?php endif; ?></tr>
<?php foreach ($rows as $x): ?><tr><td><a href="<?= url('podujatie', ['id' => $x['id']]) ?>" style="font-weight:600"><?= e($x['nazov']) ?></a></td><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?></td><td style="white-space:nowrap"><?= proj_dot($x) ?></td><td><?= datum($x['datum']) ?></td><td class="r"><?= (int)$x['predane'] ?> / <?= (int)$x['kapacita'] ?></td>
<?php if (can('financie')): ?><td class="r"><?= eur($x['prijmy']) ?></td><td class="r"><?= eur($x['naklady']) ?></td><td class="r <?= $x['zisk'] >= 0 ? 'plus' : 'minus' ?>"><?= eur($x['zisk']) ?></td><?php endif; ?></tr><?php endforeach; ?></table></div>
<?php card_end();
if (can('edit')) { card_start('Nové podujatie alebo číslo časopisu'); ?>
<form method="post" class="f"><?= csrf_field() ?>
<label class="fl">Projekt<select name="projekt_id"><?= select_opts($projekty, '') ?></select></label><label class="fl">Ročník<input name="rocnik" value="<?= e(rocnik_aktualny()) ?>" required></label>
<label class="fl">Druh<select name="druh"><?= select_opts(['podujatie' => 'podujatie', 'cislo_casopisu' => 'číslo časopisu'], '') ?></select></label>
<label class="fl w">Názov<input name="nazov" required placeholder="napr. Kam na vysokú Bratislava 2027"></label>
<label class="fl">Mesto<input name="mesto"></label><label class="fl">Kraj<select name="kraj_id"><option value="">–</option><?= select_opts(q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR), '') ?></select></label>
<label class="fl">Dátum<input type="date" name="datum"></label><label class="fl">Miesto konania<input name="miesto"></label>
<label class="fl">Kapacita (stánky / plochy)<input type="number" name="kapacita" min="0"></label><label class="fl">Uzávierka<input type="date" name="uzavierka"></label>
<div style="flex-basis:100%"><button class="btn pri">Pridať</button></div></form>
<?php card_end(); }
layout_bottom();
