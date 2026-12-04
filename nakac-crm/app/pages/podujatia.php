<?php
$PF = ['projekt_id', 'rocnik', 'nazov', 'druh', 'mesto', 'kraj_id', 'datum', 'miesto', 'kapacita', 'uzavierka', 'pocet_stran'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $v = []; foreach ($PF as $k) $v[] = post($k) === '' ? null : post($k);
  $pid = (int)post('id');
  if (!post('nazov') || !post('rocnik')) { flash('Vyplňte názov a ročník.'); go('podujatia'); }
  if ($pid) q('UPDATE podujatie SET ' . implode(',', array_map(fn($k) => "$k=?", $PF)) . ' WHERE id=?', [...$v, $pid]);
  else { q('INSERT INTO podujatie (' . implode(',', $PF) . ') VALUES (' . rtrim(str_repeat('?,', count($PF)), ',') . ')', $v); $pid = (int)db()->lastInsertId(); }
  log_akcia('podujatie', $pid, 'uložené'); flash(post('druh') === 'cislo_casopisu' ? 'Číslo časopisu uložené.' : 'Podujatie uložené.'); go('podujatie', ['id' => $pid]);
}
$r = $_GET['rocnik'] ?? rocnik_aktualny(); $pj = (int)($_GET['projekt'] ?? 0);
$rocniky = q('SELECT DISTINCT rocnik FROM podujatie ORDER BY rocnik DESC')->fetchAll(PDO::FETCH_COLUMN);
$projekty = q('SELECT id,nazov FROM projekt WHERE aktivny=1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$rows = q("SELECT v.*, p.datum, p.mesto, p.druh, pr.nazov projekt, pr.farba, pr.skratka FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id JOIN projekt pr ON pr.id=p.projekt_id WHERE (?='' OR p.rocnik=?) AND (?=0 OR p.projekt_id=?) ORDER BY COALESCE(p.datum, STR_TO_DATE(CONCAT('01/', NULLIF(REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}$'), '')), '%d/%m/%Y'), CONCAT(LEFT(p.rocnik, 4) + 1, '-06-30'))", [$r, $r, $pj, $pj])->fetchAll();
layout_top('Výstavy a časopisy', 'podujatia', 'Zastávky Kam na vysokú, JobSpoT, Interview Day a čísla časopisu Kam po strednej', can('edit') ? btn('+ Nové podujatie', url('sprievodca'), true) : '');
$u = fn(array $ch) => url('podujatia', array_filter(array_merge(['projekt' => $pj, 'rocnik' => $r], $ch), fn($v) => $v !== 0 && $v !== null));
echo '<div style="display:flex;flex-direction:column;align-items:flex-start;gap:10px;margin-bottom:14px"><div class="tabs" style="margin:0"><a href="' . $u(['projekt' => 0]) . '" class="' . (!$pj ? 'on' : '') . '">Všetky projekty</a>'; foreach ($projekty as $k => $t) echo '<a href="' . $u(['projekt' => $k]) . '" class="' . ($pj === $k ? 'on' : '') . '">' . e($t) . '</a>'; echo '</div>';
echo '<div class="tabs" style="margin:0"><a href="' . $u(['rocnik' => '']) . '" class="' . ($r === '' ? 'on' : '') . '">Všetky ročníky</a>';
foreach (array_unique([rocnik_aktualny(), ...$rocniky]) as $x) echo '<a href="' . $u(['rocnik' => $x]) . '" class="' . ($x === $r ? 'on' : '') . '">' . e($x) . '</a>';
echo '</div>';
echo '</div>'; card_start(); ?>
<div class="tw"><table><tr><th style="width:1%">Druh</th><th style="width:1%">Projekt</th><th>Podujatie / číslo</th><th>Dátum</th><th class="r">Klienti</th><?php if (can('financie')): ?><th class="r">Príjmy</th><th class="r">Náklady</th><th class="r">Zisk</th><?php endif; ?></tr>
<?php foreach ($rows as $x): ?><tr><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?></td><td style="white-space:nowrap;padding-right:24px"><?= proj_dot($x) ?></td><td><a href="<?= url('podujatie', ['id' => $x['id']]) ?>" style="font-weight:600"><?= e($x['nazov']) ?></a></td><td><?= datum($x['datum']) ?></td><td class="r"><?= (int)$x['predane'] ?><?= $x['kapacita'] ? ' / ' . (int)$x['kapacita'] : '' ?></td>
<?php if (can('financie')): ?><td class="r"><?= eur($x['prijmy']) ?></td><td class="r"><?= eur($x['naklady']) ?></td><td class="r <?= $x['zisk'] >= 0 ? 'plus' : 'minus' ?>"><?= eur($x['zisk']) ?></td><?php endif; ?></tr><?php endforeach; ?></table></div>
<?php card_end();
if (!empty($_GET['naklad'])) echo '<p class="muted">Náklad pridáte v detaile podujatia alebo v sprievodcovi (krok 4) – kliknite na podujatie.</p>';
layout_bottom();
