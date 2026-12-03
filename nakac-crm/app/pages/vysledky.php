<?php
need('financie');
$r = $_GET['rocnik'] ?? rocnik_aktualny(); $pj = (int)($_GET['projekt'] ?? 0);
$projekty = q('SELECT id,nazov FROM projekt ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$rows = q("SELECT v.*, p.datum, p.mesto, pr.nazov projekt, pr.farba, pr.skratka, (SELECT COALESCE(SUM(cena_bez_dph),0) FROM naklad WHERE podujatie_id=v.id AND plan=1) plan FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id JOIN projekt pr ON pr.id=p.projekt_id WHERE (?='' OR p.rocnik=?) AND (?=0 OR p.projekt_id=?) ORDER BY COALESCE(p.datum, STR_TO_DATE(CONCAT('01/', NULLIF(REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}$'), '')), '%d/%m/%Y'), CONCAT(LEFT(p.rocnik, 4) + 1, '-06-30')) DESC, p.nazov", [$r, $r, $pj, $pj])->fetchAll();
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="vysledky.csv"'); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Podujatie', 'Projekt', 'Ročník', 'Príjmy bez DPH', 'Náklady bez DPH', 'Zisk', 'Marža %'], ';');
  foreach ($rows as $x) fputcsv($o, [$x['nazov'], $x['projekt'], $x['rocnik'], $x['prijmy'], $x['naklady'], $x['zisk'], $x['prijmy'] > 0 ? round($x['zisk'] / $x['prijmy'] * 100) : ''], ';'); exit;
}
$proj = []; foreach ($rows as $x) { $proj[$x['projekt']] ??= ['farba' => $x['farba'], 'prijmy' => 0, 'zisk' => 0]; $proj[$x['projekt']]['prijmy'] += $x['prijmy']; $proj[$x['projekt']]['zisk'] += $x['zisk']; }
$mx = max([1, ...array_map(fn($p) => $p['prijmy'], $proj)]);
layout_top('Porovnania', 'vysledky', 'Porovnanie podujatí, zisk a strata každého podujatia a čísla časopisu · sumy bez DPH (NAKAC je platiteľ DPH)', btn('Excel (CSV)', url('vysledky', ['rocnik' => $r, 'projekt' => $pj, 'export' => 1])));
$rocniky = q("SELECT DISTINCT rocnik FROM podujatie WHERE rocnik IS NOT NULL AND rocnik<>'' ORDER BY rocnik DESC")->fetchAll(PDO::FETCH_COLUMN);
$sum = ['prijmy' => array_sum(array_column($rows, 'prijmy')), 'naklady' => array_sum(array_column($rows, 'naklady')), 'zisk' => array_sum(array_column($rows, 'zisk'))];
?><div style="display:flex;flex-direction:column;align-items:flex-start;gap:8px;margin-bottom:12px"><div class="tabs" style="margin:0"><a href="<?= url('vysledky', ['rocnik' => $r]) ?>" class="<?= !$pj ? 'on' : '' ?>">Všetky projekty</a><?php foreach ($projekty as $k => $x) echo '<a href="' . url('vysledky', ['rocnik' => $r, 'projekt' => $k]) . '" class="' . ($k === $pj ? 'on' : '') . '">' . e($x) . '</a>'; ?></div>
<div class="tabs" style="margin:0"><a href="<?= url('vysledky', ['rocnik' => '', 'projekt' => $pj]) ?>" class="<?= $r === '' ? 'on' : '' ?>">Všetky ročníky</a><?php foreach ($rocniky as $x) echo '<a href="' . url('vysledky', ['rocnik' => $x, 'projekt' => $pj]) . '" class="' . ($x === $r ? 'on' : '') . '">' . e($x) . '</a>'; ?></div></div>
<?php
// porovnanie dvoch podujatí (predvolene: najbližšie podujatie a rovnaké mesto o rok skôr)
$vs = fn(int $id) => $id ? q("SELECT v.*, p.mesto, p.projekt_id, p.rocnik, (SELECT COUNT(DISTINCT o.organizacia_id) FROM objednavka o WHERE o.podujatie_id=v.id AND o.stav<>'zrusena') vyst,
  (SELECT COALESCE(SUM(op.velkost_m2),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=v.id AND o.stav<>'zrusena') m2 FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id WHERE v.id=?", [$id])->fetch() : null;
$pa = (int)($_GET['a'] ?? 0); $pb = (int)($_GET['b'] ?? 0);
if (!$pa && $pj) $pa = (int)q("SELECT id FROM podujatie WHERE projekt_id=? AND (?='' OR rocnik=?) ORDER BY datum IS NULL, ABS(DATEDIFF(datum, CURDATE())) LIMIT 1", [$pj, $r, $r])->fetchColumn();
if (!$pa) $pa = (int)q("SELECT id FROM podujatie WHERE druh='podujatie' AND mesto IS NOT NULL AND datum >= CURDATE() ORDER BY datum LIMIT 1")->fetchColumn() ?: (int)q("SELECT id FROM podujatie WHERE druh='podujatie' ORDER BY datum DESC LIMIT 1")->fetchColumn();
$A = $vs($pa);
if (!$pb && $A) { [$y] = explode('/', $A['rocnik']); $pb = (int)q("SELECT id FROM podujatie WHERE projekt_id=? AND mesto=? AND rocnik=? AND id<>? ORDER BY datum DESC LIMIT 1", [$A['projekt_id'], $A['mesto'], ((int)$y - 1) . '/' . substr((string)$y, 2), $pa])->fetchColumn(); }
if (!$pb && $A) $pb = (int)q("SELECT id FROM podujatie WHERE projekt_id=? AND id<>? AND (datum < ? OR ? IS NULL) ORDER BY datum DESC, id DESC LIMIT 1", [$A['projekt_id'], $pa, $A['datum'] ?? '9999-12-31', $A['datum'] ?? null])->fetchColumn();
$B = $vs($pb);
$vsetky = q("SELECT id, CONCAT(nazov, ' (', rocnik, ')') n FROM podujatie WHERE (?=0 OR projekt_id=? OR id IN (?,?)) ORDER BY COALESCE(datum, STR_TO_DATE(CONCAT('01/', NULLIF(REGEXP_SUBSTR(nazov, '[0-9]{2}/[0-9]{4}$'), '')), '%d/%m/%Y'), CONCAT(LEFT(rocnik, 4) + 1, '-06-30')) DESC, nazov", [$pj, $pj, $pa, $pb])->fetchAll(PDO::FETCH_KEY_PAIR);
card_start('Porovnanie podujatí', ''); ?>
<form method="get" class="cmp-f"><input type="hidden" name="p" value="vysledky"><input type="hidden" name="rocnik" value="<?= e($r) ?>"><input type="hidden" name="projekt" value="<?= $pj ?>">
<select name="b" onchange="this.form.submit()"><option value="0">– vyberte –</option><?= select_opts($vsetky, $pb) ?></select><span class="cmp-ar">→</span><select name="a" onchange="this.form.submit()"><?= select_opts($vsetky, $pa) ?></select></form>
<?php if ($A): $riad = [['Vystavovatelia', 'vyst', 0], ['Plocha m²', 'm2', 0], ['Príjmy', 'prijmy', 1], ['Náklady', 'naklady', 1], ['Zisk', 'zisk', 1], ['Príjem / vystavovateľ', 'pv', 1]];
$A['pv'] = $A['vyst'] ? $A['prijmy'] / $A['vyst'] : 0; if ($B) $B['pv'] = $B['vyst'] ? $B['prijmy'] / $B['vyst'] : 0;
$casA = (int)$A['projekt_id'] === (int)q("SELECT id FROM projekt WHERE skratka='KPS'")->fetchColumn(); if ($casA) $riad[0][0] = 'Inzerenti';
if ((float)$A['m2'] == 0 && (!$B || (float)$B['m2'] == 0)) unset($riad[1]);
$fm = fn($v, $m) => $m ? number_format($v, 0, ',', ' ') . ' €' : number_format($v, 0, ',', ' '); ?>
<div class="cmp" style="grid-template-columns:repeat(<?= count($riad) ?>,minmax(0,1fr))">
<?php foreach ($riad as [$t, $k, $m]): $a = (float)$A[$k]; $b = $B ? (float)$B[$k] : null; $d = $b === null ? null : $a - $b; $up = $k === 'naklady' ? $d < 0 : $d > 0; ?>
<div class="cmp-t"><div class="l"><?= $t ?></div><div class="v"><?= $fm($a, $m) ?></div><div class="s"><?php if ($b !== null): ?><span class="muted">z <?= $fm($b, $m) ?></span> <?php if (abs($d) >= 0.5): ?><b style="color:<?= $up ? '#22663E' : '#9A5B00' ?>"><?= $d > 0 ? '▲ +' : '▼ −' ?><?= $fm(abs($d), $m) ?></b><?php else: ?><span class="muted">bez zmeny</span><?php endif; endif; ?></div></div>
<?php endforeach; ?></div>
<?php if ($B):
$ob = fn($pid) => q("SELECT g.id, g.nazov, SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) suma, SUM(op.velkost_m2) m2 FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id LEFT JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=? AND o.stav<>'zrusena' GROUP BY g.id, g.nazov", [$pid])->fetchAll(PDO::FETCH_UNIQUE);
// fakulty sa rátajú pod svoju univerzitu (vystavujú v rámci nej) – zoskupíme podľa univerzity
$zosk = function (array $rows) { $out = [];
  foreach ($rows as $id => $x) { $par = q("SELECT p.id, p.nazov FROM organizacia g JOIN organizacia p ON p.id=g.nadradena_id WHERE g.id=? AND g.typ='fakulta'", [$id])->fetch();
    $k = $par ? (int)$par['id'] : (int)$id; $out[$k] ??= ['nazov' => $par ? $par['nazov'] : $x['nazov'], 'suma' => 0, 'm2' => 0, 'fak' => []];
    $out[$k]['suma'] += (float)$x['suma']; $out[$k]['m2'] += (float)$x['m2']; if ($par) $out[$k]['fak'][] = $x['nazov']; }
  return $out; };
$va = $zosk($ob($A['id'])); $vb = $zosk($ob($B['id'])); $vsetciK = $va + $vb;
$skup = ['znova' => [], 'novi' => [], 'nepr' => []];
foreach ($vsetciK as $k => $x) $skup[isset($va[$k]) && isset($vb[$k]) ? 'znova' : (isset($va[$k]) ? 'novi' : 'nepr')][$k] = $x;
foreach ($skup as &$g) uasort($g, fn($x, $y) => strcoll($x['nazov'], $y['nazov'])); unset($g);
$nadp = ['znova' => ['Prišli znova', '#E3F2E8', '#22663E'], 'novi' => ['Noví v ' . $A['nazov'], '#E6EEF9', '#24508A'], 'nepr' => ['Neprišli (boli v ' . $B['nazov'] . ') – tip na obvolanie', '#FBF1DC', '#7A5410']];
$f = fn($x) => $x === null ? '<span class="muted">–</span>' : eur($x['suma']) . ($x['m2'] ? ' <span class="muted" style="font-size:11.5px">· ' . m2txt((float)$x['m2']) . ' m²</span>' : ''); ?>
<?php $tot = fn($g, $src) => array_sum(array_map(fn($k) => (float)($src[$k]['suma'] ?? 0), array_keys($g)));
foreach (['znova' => $va, 'novi' => $va, 'nepr' => $vb] as $k => $src) uksort($skup[$k], fn($x, $y) => ($src[$y]['suma'] ?? 0) <=> ($src[$x]['suma'] ?? 0) ?: strcoll($skup[$k][$x]['nazov'], $skup[$k][$y]['nazov']));
$rokA = preg_replace('/^.*?(\d{4})$/', '$1', $A['nazov']); $rokB = preg_replace('/^.*?(\d{4})$/', '$1', $B['nazov']);
$st = ['znova' => ['Prišli znova', '#22663E', '#E3F2E8', 'boli ' . $rokB . ' aj ' . $rokA, $va], 'novi' => ['Noví', '#24508A', '#E6EEF9', 'prvýkrát v ' . $rokA, $va], 'nepr' => ['Neprišli', '#8A5A0B', '#FBF1DC', 'boli ' . $rokB . ', v ' . $rokA . ' zatiaľ nie – tip na obvolanie', $vb]]; ?>
<div class="vsk-h"><h3>Kto prišiel a kto nie</h3><span class="muted"><?= e($B['nazov']) ?> → <?= e($A['nazov']) ?></span></div>
<div class="vsk">
<?php foreach ($st as $k => [$t, $c, $bg, $pod, $src]): ?><section class="vsk-c">
<header style="background:<?= $bg ?>;color:<?= $c ?>"><div><b><?= $t ?></b> <span class="vsk-n" style="background:<?= $c ?>"><?= count($skup[$k]) ?></span></div><div class="vsk-s"><?= e($pod) ?></div><div class="vsk-t"><?= eur($tot($skup[$k], $src)) ?></div></header>
<ul><?php foreach ($skup[$k] as $oid => $x): $xa = $va[$oid] ?? null; $xb = $vb[$oid] ?? null; $hl = $k === 'nepr' ? $xb : $xa; $d = $k === 'znova' ? (float)$xa['suma'] - (float)$xb['suma'] : 0; ?>
<?php $fk = array_values(array_unique(array_merge($xa['fak'] ?? [], $xb['fak'] ?? []))); ?><li><a href="<?= url('klient', ['id' => $oid]) ?>" title="<?= e($x['nazov'] . ($fk ? "\nvrátane fakúlt:\n– " . implode("\n– ", $fk) : '')) ?>"><?= e($x['nazov']) ?><?php if ($fk): ?> <small class="muted">+ <?= count($fk) ?> <?= count($fk) === 1 ? 'fakulta' : (count($fk) < 5 ? 'fakulty' : 'fakúlt') ?></small><?php endif; ?></a><span class="vsk-m"><?= $hl['m2'] ? m2txt((float)$hl['m2']) . ' m²' : '' ?></span><?php if ($k === 'znova'): ?><span class="vsk-d" title="rozdiel oproti <?= e($rokB) ?>" style="color:<?= $d > 0 ? '#22663E' : ($d < 0 ? '#9A5B00' : '#9AA4B2') ?>"><?= abs($d) < 0.005 ? '=' : ($d > 0 ? '+' : '−') . number_format(abs($d), 0, ',', ' ') . ' €' ?></span><?php endif; ?><span class="vsk-e<?= (float)$hl['suma'] == 0 ? ' z' : '' ?>"><?= (float)$hl['suma'] == 0 ? '0 €' : eur($hl['suma']) ?></span></li>
<?php endforeach; if (!$skup[$k]): ?><li class="muted">nikto</li><?php endif; ?></ul></section>
<?php endforeach; ?></div>
<?php endif; ?><?php if ((float)$A['naklady'] == 0): ?><p class="muted" style="margin-bottom:0">Pri „<?= e($A['nazov']) ?>“ ešte nie sú zapísané náklady, zisk je preto zatiaľ len odhad.</p><?php endif; endif;
card_end();
card_start('Všetky podujatia a čísla časopisu'); ?><div class="tw"><table><tr><th>Podujatie / číslo</th><th>Projekt</th><th>Dátum</th><th class="r">Príjmy</th><th class="r">Náklady</th><th class="r">Zisk / strata</th><th class="r">Marža</th><th class="r">Plán. náklady</th></tr>
<?php foreach ($rows as $x): ?><tr><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <a href="<?= url('podujatie', ['id' => $x['id']]) ?>"><?= e($x['nazov']) ?></a></td><td><?= proj_dot($x) ?></td><td><?= datum($x['datum']) ?></td><td class="r"><?= eur($x['prijmy']) ?></td><td class="r"><?= eur($x['naklady']) ?></td>
<td class="r"><span class="chip" style="background:<?= $x['zisk'] >= 0 ? '#E3F2E8;color:#22663E' : '#EEF0F1;color:#55606A' ?>"><?= eur($x['zisk']) ?></span></td><td class="r"><?= $x['prijmy'] > 0 ? round($x['zisk'] / $x['prijmy'] * 100) . ' %' : '–' ?></td><td class="r"><?= $x['plan'] ? eur($x['plan']) : '' ?></td></tr><?php endforeach; ?></table></div>
<?php card_end(); layout_bottom();
