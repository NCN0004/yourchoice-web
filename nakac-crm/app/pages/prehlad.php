<?php
$r = rocnik_aktualny();
$trzby = (float)q("SELECT COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.stav<>'zrusena' AND p.rocnik=?", [$r])->fetchColumn();
$naklady = (float)q("SELECT COALESCE(SUM(n.cena_bez_dph),0) FROM naklad n JOIN podujatie p ON p.id=n.podujatie_id WHERE n.plan=0 AND p.rocnik=?", [$r])->fetchColumn();
$nove = q("SELECT COUNT(*) FROM objednavka WHERE zdroj<>'import' AND vytvorene >= NOW() - INTERVAL 7 DAY")->fetchColumn();
$nezapl = q("SELECT COUNT(*) c, COALESCE(SUM(suma_s_dph),0) s FROM faktura WHERE zaplatena IS NULL AND cislo IS NOT NULL")->fetch();
$hod = (int)date('G'); $pozdrav = $hod < 10 ? 'Dobré ráno' : ($hod < 18 ? 'Dobrý deň' : 'Dobrý večer');
$dni = ['nedeľa', 'pondelok', 'utorok', 'streda', 'štvrtok', 'piatok', 'sobota'];
layout_top('Prehľad', 'prehlad', ucfirst($dni[(int)date('w')]) . ' ' . date('j. n. Y') . ' · ' . $pozdrav . ', ' . e(explode(' ', trim(user()['meno'] ?? ''))[0]) . ' · ročník ' . e($r), can('edit') ? btn('Nová objednávka', url('objednavka'), true) : '');
?>
<div class="grid">
<?php if (can('financie')): ?>
<section class="card kpi"><div class="l">Tržby ročníka (bez DPH)</div><div class="v"><?= eur($trzby) ?></div><div class="s">z nezrušených objednávok</div></section>
<section class="card kpi"><div class="l">Zisk ročníka (bez DPH)</div><div class="v" style="color:var(--b)"><?= eur($trzby - $naklady) ?></div><div class="s">náklady <?= eur($naklady) ?></div></section>
<a class="card kpi" href="<?= url('faktury', ['f' => 'neuhradene']) ?>#vystavene" title="Zobraziť zoznam nezaplatených faktúr"><div class="l">Nezaplatené faktúry</div><div class="v"><?= (int)$nezapl['c'] ?></div><div class="s"><?= eur($nezapl['s']) ?> s DPH · <span class="go">zobraziť zoznam</span></div></a>
<?php endif; ?>
<section class="card kpi"><div class="l">Nové objednávky (7 dní)</div><div class="v"><?= (int)$nove ?></div><div class="s"><a href="<?= url('objednavky', ['stav' => 'nova']) ?>">zobraziť nové</a></div></section>
</div>
<div class="cols"><div class="w2">
<?php card_start('Najbližšie aktivity', btn('Všetky', url('podujatia')));
// dátum aktivity: dátum podujatia, pri časopise mesiac vydania z názvu (napr. 01/2027 → 1. 1. 2027)
$ev = q("SELECT * FROM (SELECT p.*, pr.nazov projekt, pr.skratka, pr.farba,
  COALESCE(p.datum, IF(p.nazov REGEXP '[0-9]{2}/[0-9]{4}', STR_TO_DATE(CONCAT('01/', REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}')), '%d/%m/%Y'), NULL)) kedy,
  (SELECT COUNT(*) FROM objednavka o WHERE o.podujatie_id=p.id AND o.stav<>'zrusena') obj,
  (SELECT SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=p.id AND o.stav<>'zrusena') trzby
  FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id) t WHERE (t.datum IS NOT NULL AND t.datum >= CURDATE()) OR (t.datum IS NULL AND t.kedy >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) ORDER BY t.kedy LIMIT 8")->fetchAll();
if (!$ev) echo '<p class="muted">Žiadne naplánované aktivity. <a href="' . url('podujatia') . '">Pridať podujatie</a></p>';
foreach ($ev as $x):
  $cas = $x['druh'] === 'cislo_casopisu' || $x['skratka'] === 'KPS';
  $typ = $cas ? 'Časopis' : (['KNV' => 'KNV', 'JS' => 'JobSpoT', 'ID' => 'Interview Day', 'KNS' => 'Kam na strednú'][$x['skratka']] ?? $x['skratka']);
  $dni = (int)floor((strtotime($x['kedy']) - strtotime(date('Y-m-d'))) / 86400);
  $kedy = $cas ? 'vychádza ' . date('n/Y', strtotime($x['kedy'])) : datum($x['kedy']) . ($dni === 0 ? ' · dnes' : ($dni > 0 ? ' · o ' . $dni . ' ' . ($dni === 1 ? 'deň' : ($dni < 5 ? 'dni' : 'dní')) : '')); ?>
<div style="display:grid;grid-template-columns:112px minmax(0,1fr) auto;gap:14px;align-items:center;padding:12px 0;border-bottom:1px solid #EEF1F6">
<div><?= druh_stitok($x['skratka'], $x['farba']) ?></div>
<div style="min-width:0"><a href="<?= url('podujatie', ['id' => $x['id']]) ?>" style="font-weight:600;text-decoration:none;color:var(--ink)"><?= e($x['nazov']) ?></a><div class="muted"><?= e($kedy) ?><?= $x['miesto'] ? ' · ' . e($x['miesto']) : '' ?></div></div>
<div style="text-align:right;white-space:nowrap"><div style="font-weight:600"><?php $n = (int)$x['obj']; $f = $n === 1 ? 0 : ($n >= 2 && $n <= 4 ? 1 : 2); echo $n . ' ' . ($cas ? ['inzerent', 'inzerenti', 'inzerentov'] : ['vystavovateľ', 'vystavovatelia', 'vystavovateľov'])[$f]; ?></div><?php if (can('financie')): ?><div class="muted"><?= eur($x['trzby']) ?> bez DPH</div><?php endif; ?></div></div>
<?php endforeach; card_end(); ?>
<?php card_start('Posledné objednávky', btn('Všetky', url('objednavky')));
$o = q("SELECT o.*, g.nazov org, p.nazov pod, pr.skratka, pr.farba, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id ORDER BY o.vytvorene DESC LIMIT 8")->fetchAll(); ?>
<div class="tw"><table><tr><th>Podujatie / aktivita</th><th>Číslo</th><th>Klient</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php foreach ($o as $x): ?><tr><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <span style="font-weight:500"><?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT ~u', '', $x['pod'])) ?></span></td><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['cislo']) ?></a></td><td><?= e($x['org']) ?></td><?php if (can('financie')): ?><td class="r" style="white-space:nowrap"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr><?php endforeach; ?>
</table></div><?php card_end(); ?>
</div><div>
<?php card_start('Moje úlohy na dnes', btn('Všetky', url('ulohy', ['ja' => 1])));
$mu = q('SELECT id, nazov, termin, automaticka FROM uloha WHERE hotovo IS NULL AND termin <= CURDATE() AND (pouzivatel_id=? OR pouzivatel_id IS NULL) ORDER BY termin LIMIT 8', [user()['id']])->fetchAll();
if (!$mu) echo '<p class="muted" style="margin:0">Na dnes nič.</p>';
foreach ($mu as $x) echo '<div style="padding:8px 0;border-bottom:1px solid #EEF1F6;font-size:14px">' . e($x['nazov']) . ($x['automaticka'] ? ' <span class="auto">auto</span>' : '') . ($x['termin'] < date('Y-m-d') ? ' <span class="muted" style="color:#B45309">od ' . datum($x['termin']) . '</span>' : '') . '</div>';
card_end();
card_start('Tržby podľa projektu · ' . $r);
$pp = q("SELECT pr.nazov projekt, pr.farba, COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) s FROM projekt pr LEFT JOIN podujatie p ON p.projekt_id=pr.id AND p.rocnik=? LEFT JOIN objednavka o ON o.podujatie_id=p.id AND o.stav<>'zrusena' LEFT JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE pr.aktivny=1 GROUP BY pr.id ORDER BY s DESC", [$r])->fetchAll();
$mx = max(1, ...array_map(fn($x) => (float)$x['s'], $pp ?: [['s' => 1]]));
if (can('financie')) foreach ($pp as $x): ?><div style="margin-bottom:12px"><div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:5px"><?= proj_dot($x) ?><b><?= eur($x['s']) ?></b></div><div class="bar"><i style="width:<?= round($x['s'] / $mx * 100) ?>%;background:<?= e($x['farba']) ?>"></i></div></div><?php endforeach; card_end(); ?>
<?php card_start('Nové objednávky na potvrdenie');
foreach (q("SELECT o.id,o.cislo,g.nazov FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.stav='nova' ORDER BY o.vytvorene LIMIT 8")->fetchAll() as $x)
  echo '<div style="padding:8px 0;border-bottom:1px solid #EEF1F6"><a href="' . url('objednavka', ['id' => $x['id']]) . '">' . e($x['cislo']) . '</a> · ' . e($x['nazov']) . '</div>';
if (!q("SELECT 1 FROM objednavka WHERE stav='nova' LIMIT 1")->fetchColumn()) echo '<p class="muted" style="margin:0">Žiadne nové objednávky.</p>';
card_end();
if (can('financie')) { card_start('Nezaplatené faktúry', btn('Všetky', url('faktury', ['f' => 'neuhradene'])));
  $nf = q("SELECT f.cislo, f.suma_s_dph, f.splatnost, g.nazov, o.id oid FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id WHERE f.zaplatena IS NULL ORDER BY f.splatnost IS NULL, f.splatnost LIMIT 6")->fetchAll();
  if (!$nf) echo '<p class="muted" style="margin:0">Všetko uhradené.</p>';
  foreach ($nf as $x) { $po = $x['splatnost'] && $x['splatnost'] < date('Y-m-d'); echo '<div style="padding:8px 0;border-bottom:1px solid #EEF1F6;display:flex;justify-content:space-between;gap:10px;font-size:14px"><span><a href="' . url('objednavka', ['id' => $x['oid']]) . '">' . e($x['cislo'] ?: '–') . '</a> · ' . e($x['nazov']) . '<br><span class="muted" style="' . ($po ? 'color:#8A4512' : '') . '">' . ($po ? 'po splatnosti od ' : 'splatná ') . datum($x['splatnost']) . '</span></span><b style="white-space:nowrap">' . eur($x['suma_s_dph']) . '</b></div>'; }
  card_end(); } ?>
</div></div>
<?php layout_bottom();
