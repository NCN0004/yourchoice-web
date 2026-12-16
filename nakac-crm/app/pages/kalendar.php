<?php
// Kalendár: čo nás čaká 3 mesiace dopredu – podujatia, čísla časopisu, uzávierky, úlohy a splatnosť faktúr
$u = user(); $ja = !empty($_GET['ja']); $mes = max(1, min(6, (int)($_GET['m'] ?? 3)));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'hotovo') q('UPDATE uloha SET hotovo = IF(hotovo IS NULL, NOW(), NULL) WHERE id=?', [(int)post('id')]);
  if ($a === 'uloha' && post('nazov') !== '') { q('INSERT INTO uloha (nazov, pouzivatel_id, termin, podujatie_id) VALUES (?,?,?,?)', [mb_substr(post('nazov'), 0, 255), (int)post('kto') ?: null, post('termin') ?: date('Y-m-d'), (int)post('pod') ?: null]); flash('Úloha pridaná do kalendára.'); }
  go('kalendar', array_filter(['ja' => $_GET['ja'] ?? '', 'm' => $_GET['m'] ?? '']));
}
$od = date('Y-m-01'); $do = date('Y-m-t', strtotime("+" . ($mes - 1) . " months", strtotime($od)));
$TYP = ['KNV' => 'Výstava', 'JS' => 'Veľtrh práce', 'KPS' => 'Časopis', 'ID' => 'Interview Day', 'KNS' => 'Výstava'];
$FARBA = ['pod' => '#2E7D4F', 'cas' => '#2F6FB0', 'uz' => '#C26A12', 'ul' => '#174FBF', 'fa' => '#6A5FD8'];
$pol = [];
if (!$ja) {
  foreach (q("SELECT * FROM (SELECT p.*, pr.skratka, pr.farba, COALESCE(p.datum, IF(p.nazov REGEXP '[0-9]{2}/[0-9]{4}', STR_TO_DATE(CONCAT('01/', REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}')), '%d/%m/%Y'), NULL)) kedy,
      (SELECT COUNT(*) FROM objednavka o WHERE o.podujatie_id=p.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')) obj,
      (SELECT COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=p.id AND o.stav NOT IN ('zrusena','stornovana','zaujem')) trzby
      FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id) t WHERE t.kedy BETWEEN ? AND ?", [$od, $do])->fetchAll() as $p) {
    $cas = $p['druh'] === 'cislo_casopisu' || $p['skratka'] === 'KPS';
    $pol[] = ['d' => $p['kedy'], 'k' => $cas ? 'cas' : 'pod', 'tag' => [$p['skratka'], $p['farba']], 'url' => url('podujatie', ['id' => $p['id']]),
      't' => $cas ? $p['nazov'] . ' – vychádza' : $p['nazov'], 's' => ($p['miesto'] ? $p['miesto'] . ' · ' : '') . $p['obj'] . ($cas ? ' inzerentov' : ' vystavovateľov') . (can('financie') ? ' · ' . eur($p['trzby']) : '')];
  }
  foreach (q("SELECT p.*, pr.skratka, pr.farba FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id WHERE p.uzavierka BETWEEN ? AND ?", [$od, $do])->fetchAll() as $p)
    $pol[] = ['d' => $p['uzavierka'], 'k' => 'uz', 'tag' => [$p['skratka'], $p['farba']], 'url' => url('podujatie', ['id' => $p['id']]), 't' => 'Uzávierka – ' . $p['nazov'], 's' => ''];
  if (can('financie')) foreach (q("SELECT f.splatnost d, COUNT(*) n, SUM(COALESCE(f.zostava, f.suma_s_dph)) s FROM faktura f WHERE f.zaplatena IS NULL AND f.zrusena IS NULL AND f.splatnost BETWEEN ? AND ? GROUP BY f.splatnost", [$od, $do])->fetchAll() as $f)
    $pol[] = ['d' => $f['d'], 'k' => 'fa', 'tag' => null, 'url' => url('faktury', ['f' => 'neuhradene']), 't' => 'Splatné faktúry: ' . $f['n'], 's' => eur($f['s']) . ' s DPH'];
}
// úlohy: v rozsahu + staršie nesplnené (presunú sa na dnes)
foreach (q("SELECT x.*, p.meno, pr.skratka, pr.farba FROM uloha x LEFT JOIN pouzivatel p ON p.id=x.pouzivatel_id LEFT JOIN podujatie pd ON pd.id=x.podujatie_id LEFT JOIN projekt pr ON pr.id=pd.projekt_id
  WHERE ((x.termin BETWEEN ? AND ?) OR (x.hotovo IS NULL AND x.termin < ?)) AND (?=0 OR x.pouzivatel_id=? OR x.pouzivatel_id IS NULL) ORDER BY x.termin", [$od, $do, $od, $ja ? 1 : 0, $u['id']])->fetchAll() as $x)
  $pol[] = ['d' => max($x['termin'], $x['hotovo'] ? $x['termin'] : ($x['termin'] < date('Y-m-d') ? date('Y-m-d') : $x['termin'])), 'k' => 'ul', 'tag' => $x['skratka'] ? [$x['skratka'], $x['farba']] : null, 'uloha' => $x,
    't' => $x['nazov'], 's' => ($x['meno'] ?? 'ktokoľvek') . ($x['automaticka'] ? ' · automaticky' : '') . (!$x['hotovo'] && $x['termin'] < date('Y-m-d') ? ' · mala byť ' . datum($x['termin']) : '')];
usort($pol, fn($a, $b) => strcmp($a['d'], $b['d']));
$MES = ['', 'Január', 'Február', 'Marec', 'Apríl', 'Máj', 'Jún', 'Júl', 'August', 'September', 'Október', 'November', 'December'];
$DNI = ['ne', 'po', 'ut', 'st', 'št', 'pi', 'so'];
$stl = []; for ($i = 0; $i < $mes; $i++) { $k = date('Y-m', strtotime("+$i months", strtotime($od))); $stl[$k] = []; }
foreach ($pol as $p) { $k = substr($p['d'], 0, 7); if (isset($stl[$k])) $stl[$k][] = $p; }
$ludia = q('SELECT id, meno FROM pouzivatel WHERE aktivny=1 ORDER BY meno')->fetchAll(PDO::FETCH_KEY_PAIR);
$pods = q("SELECT id, nazov FROM podujatie WHERE datum IS NULL OR datum >= CURDATE() - INTERVAL 30 DAY ORDER BY datum IS NULL, datum")->fetchAll(PDO::FETCH_KEY_PAIR);
layout_top('Kalendár', 'kalendar', 'Čo nás čaká – podujatia, čísla časopisu, uzávierky, faktúry a úlohy',
  (can('edit') ? btn('+ Nové podujatie', url('sprievodca'), true) : ''));
?>
<div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;flex-wrap:wrap">
<div class="tabs" style="margin:0"><?php foreach ([1 => 'Mesiac', 3 => '3 mesiace', 6 => '6 mesiacov'] as $k => $t): ?><a href="<?= url('kalendar', array_filter(['m' => $k, 'ja' => $ja ? 1 : ''])) ?>" class="<?= $mes === $k ? 'on' : '' ?>"><?= $t ?></a><?php endforeach; ?></div>
<div class="tabs" style="margin:0"><a href="<?= url('kalendar', ['m' => $mes]) ?>" class="<?= !$ja ? 'on' : '' ?>">Všetko</a><a href="<?= url('kalendar', ['m' => $mes, 'ja' => 1]) ?>" class="<?= $ja ? 'on' : '' ?>">Len moje úlohy</a></div>
<div class="lg" style="margin-left:auto"><span><i style="background:#2E7D4F"></i>podujatie</span><span><i style="background:#2F6FB0"></i>časopis</span><span><i style="background:#C26A12"></i>uzávierka</span><span><i style="background:#174FBF"></i>úloha</span><span><i style="background:#6A5FD8"></i>faktúry</span></div></div>
<?php if (can('edit')): ?><details class="card" style="padding:10px 14px"><summary style="cursor:pointer;font-weight:500">+ Pridať úlohu do kalendára</summary>
<form method="post" class="f" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="uloha"><label class="fl" style="flex:3 1 260px">Úloha<input name="nazov" required placeholder="Napr. Objednať halu na Trnavu"></label><label class="fl">Komu<select name="kto"><option value="">– ktokoľvek –</option><?= select_opts($ludia, $u['id']) ?></select></label><label class="fl">Termín<input type="date" name="termin" value="<?= date('Y-m-d') ?>"></label><label class="fl">Podujatie<select name="pod"><option value="">–</option><?= select_opts($pods, '') ?></select></label><div style="align-self:flex-end"><button class="btn pri">Pridať</button></div></form></details><?php endif; ?>
<div class="cal"><?php foreach ($stl as $mk => $polozky): [$yy, $mm] = explode('-', $mk); ?><section class="card"><div class="mh"><b><?= $MES[(int)$mm] ?> <?= $yy ?></b><span class="muted"><?= count($polozky) ?> položiek</span></div>
<?php foreach ($polozky as $p): $ts = strtotime($p['d']); $x = $p['uloha'] ?? null; ?><div class="ev" style="box-shadow:inset 3px 0 0 <?= $FARBA[$p['k']] ?>;<?= $x && $x['hotovo'] ? 'opacity:.5' : '' ?>"><div class="d"><b><?= date('j', $ts) ?></b><span><?= $DNI[(int)date('w', $ts)] ?></span></div><div><div class="t">
<?php if ($x && can('edit')): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="hotovo"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="checkbox" onchange="this.form.submit()" <?= $x['hotovo'] ? 'checked' : '' ?> title="Hotovo" style="vertical-align:-2px;margin:0 5px 0 0"></form><?php endif; ?>
<?php if ($p['tag']) echo druh_stitok($p['tag'][0], $p['tag'][1]) . ' '; ?><?= isset($p['url']) ? '<a href="' . e($p['url']) . '">' . e($p['t']) . '</a>' : '<span style="' . ($x && $x['hotovo'] ? 'text-decoration:line-through' : '') . '">' . e($p['t']) . '</span>' ?></div>
<?php if ($p['s']): ?><div class="s"><?= e($p['s']) ?></div><?php endif; ?></div></div><?php endforeach; ?>
<?php if (!$polozky): ?><p class="muted" style="padding:10px 14px;margin:0">Nič naplánované.</p><?php endif; ?></section><?php endforeach; ?></div>
<?php layout_bottom();
