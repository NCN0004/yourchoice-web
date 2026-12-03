<?php
need('financie');
$r = $_GET['rocnik'] ?? rocnik_aktualny(); $pj = (int)($_GET['projekt'] ?? 0);
$projekty = q('SELECT id,nazov FROM projekt ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$rows = q("SELECT v.*, p.datum, p.mesto, pr.nazov projekt, pr.farba, pr.skratka, (SELECT COALESCE(SUM(cena_bez_dph),0) FROM naklad WHERE podujatie_id=v.id AND plan=1) plan FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id JOIN projekt pr ON pr.id=p.projekt_id WHERE (?='' OR p.rocnik=?) AND (?=0 OR p.projekt_id=?) ORDER BY p.datum", [$r, $r, $pj, $pj])->fetchAll();
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="vysledky.csv"'); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Podujatie', 'Projekt', 'Ročník', 'Príjmy bez DPH', 'Náklady bez DPH', 'Zisk', 'Marža %'], ';');
  foreach ($rows as $x) fputcsv($o, [$x['nazov'], $x['projekt'], $x['rocnik'], $x['prijmy'], $x['naklady'], $x['zisk'], $x['prijmy'] > 0 ? round($x['zisk'] / $x['prijmy'] * 100) : ''], ';'); exit;
}
$proj = []; foreach ($rows as $x) { $proj[$x['projekt']] ??= ['farba' => $x['farba'], 'prijmy' => 0, 'zisk' => 0]; $proj[$x['projekt']]['prijmy'] += $x['prijmy']; $proj[$x['projekt']]['zisk'] += $x['zisk']; }
$mx = max([1, ...array_map(fn($p) => $p['prijmy'], $proj)]);
layout_top('Výsledky', 'vysledky', 'Zisk a strata každého podujatia a čísla časopisu · sumy bez DPH (NAKAC je platiteľ DPH)', btn('Excel (CSV)', url('vysledky', ['rocnik' => $r, 'projekt' => $pj, 'export' => 1])));
?><form class="f" method="get" style="margin-bottom:16px"><input type="hidden" name="p" value="vysledky"><label class="fl">Ročník<input name="rocnik" value="<?= e($r) ?>"></label><label class="fl">Projekt<select name="projekt"><option value="0">všetky</option><?= select_opts($projekty, $pj) ?></select></label><div style="display:flex;align-items:flex-end"><button class="btn pri">Zobraziť</button></div></form>
<?php card_start('Príjmy a zisk podľa projektu'); ?><div style="display:flex;gap:24px;align-items:flex-end;flex-wrap:wrap">
<?php foreach ($proj as $n => $p): ?><div style="text-align:center;min-width:90px"><div style="height:160px;display:flex;align-items:flex-end;gap:4px;justify-content:center"><div title="príjmy <?= eur($p['prijmy']) ?>" style="width:26px;height:<?= max(2, round($p['prijmy'] / $mx * 100)) ?>%;background:#F6C978;border-radius:6px 6px 0 0"></div><div title="zisk <?= eur($p['zisk']) ?>" style="width:26px;height:<?= max(2, round(max(0, $p['zisk']) / $mx * 100)) ?>%;background:var(--b);border-radius:6px 6px 0 0"></div></div><div class="muted"><?= e($n) ?></div><div style="font-size:13px"><b><?= eur($p['zisk']) ?></b></div></div><?php endforeach; ?>
</div><p class="muted"><span style="display:inline-block;width:10px;height:10px;background:#F6C978"></span> príjmy &nbsp; <span style="display:inline-block;width:10px;height:10px;background:var(--b)"></span> zisk</p><?php card_end();
// porovnanie dvoch podujatí (predvolene: najbližšie podujatie a rovnaké mesto o rok skôr)
$vs = fn(int $id) => $id ? q("SELECT v.*, p.mesto, p.projekt_id, p.rocnik, (SELECT COUNT(DISTINCT o.organizacia_id) FROM objednavka o WHERE o.podujatie_id=v.id AND o.stav<>'zrusena') vyst,
  (SELECT COALESCE(SUM(op.velkost_m2),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=v.id AND o.stav<>'zrusena') m2 FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id WHERE v.id=?", [$id])->fetch() : null;
$pa = (int)($_GET['a'] ?? 0); $pb = (int)($_GET['b'] ?? 0);
if (!$pa) $pa = (int)q("SELECT id FROM podujatie WHERE druh='podujatie' AND mesto IS NOT NULL AND datum >= CURDATE() ORDER BY datum LIMIT 1")->fetchColumn() ?: (int)q("SELECT id FROM podujatie WHERE druh='podujatie' ORDER BY datum DESC LIMIT 1")->fetchColumn();
$A = $vs($pa);
if (!$pb && $A) { [$y] = explode('/', $A['rocnik']); $pb = (int)q("SELECT id FROM podujatie WHERE projekt_id=? AND mesto=? AND rocnik=? AND id<>? ORDER BY datum DESC LIMIT 1", [$A['projekt_id'], $A['mesto'], ((int)$y - 1) . '/' . substr((string)$y, 2), $pa])->fetchColumn(); }
$B = $vs($pb);
$vsetky = q("SELECT id, CONCAT(nazov, ' (', rocnik, ')') n FROM podujatie ORDER BY datum IS NULL, datum DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
card_start('Porovnanie podujatí'); ?>
<form class="f" method="get" style="margin-bottom:14px"><input type="hidden" name="p" value="vysledky"><input type="hidden" name="rocnik" value="<?= e($r) ?>"><input type="hidden" name="projekt" value="<?= $pj ?>"><label class="fl">Staršie<select name="b" onchange="this.form.submit()"><option value="0">–</option><?= select_opts($vsetky, $pb) ?></select></label><label class="fl">Novšie<select name="a" onchange="this.form.submit()"><?= select_opts($vsetky, $pa) ?></select></label></form>
<?php if ($A): $riad = [['Vystavovatelia', 'vyst', 0], ['Predaná plocha m²', 'm2', 0], ['Príjmy bez DPH', 'prijmy', 1], ['Náklady bez DPH', 'naklady', 1], ['Zisk', 'zisk', 1]]; ?>
<div class="tw"><table><tr><th></th><th class="r"><?= e($B['nazov'] ?? '–') ?></th><th class="r"><?= e($A['nazov']) ?></th><th class="r">Rozdiel</th></tr>
<?php foreach ($riad as [$t, $k, $m]): $a = (float)$A[$k]; $b = $B ? (float)$B[$k] : null; $d = $b === null ? null : $a - $b; ?><tr><td><?= $t ?></td><td class="r"><?= $b === null ? '–' : ($m ? eur($b) : (int)round($b)) ?></td><td class="r" style="font-weight:600"><?= $m ? eur($a) : (int)round($a) ?></td><td class="r" style="color:<?= $d === null ? 'inherit' : ($d >= 0 ? '#22663E' : '#8A4512') ?>"><?= $d === null ? '–' : ($d >= 0 ? '+' : '−') . ($m ? eur(abs($d)) : (int)round(abs($d))) ?></td></tr><?php endforeach; ?>
<tr><td>Príjem na vystavovateľa</td><td class="r"><?= $B && $B['vyst'] ? eur($B['prijmy'] / $B['vyst']) : '–' ?></td><td class="r" style="font-weight:600"><?= $A['vyst'] ? eur($A['prijmy'] / $A['vyst']) : '–' ?></td><td></td></tr></table></div>
<?php if ($B):
$ob = fn($pid) => q("SELECT g.id, g.nazov, SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) suma, SUM(op.velkost_m2) m2 FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id LEFT JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=? AND o.stav<>'zrusena' GROUP BY g.id, g.nazov", [$pid])->fetchAll(PDO::FETCH_UNIQUE);
$va = $ob($A['id']); $vb = $ob($B['id']); $vsetciK = $va + $vb;
$skup = ['znova' => [], 'novi' => [], 'nepr' => []];
foreach ($vsetciK as $k => $x) $skup[isset($va[$k]) && isset($vb[$k]) ? 'znova' : (isset($va[$k]) ? 'novi' : 'nepr')][$k] = $x;
foreach ($skup as &$g) uasort($g, fn($x, $y) => strcoll($x['nazov'], $y['nazov'])); unset($g);
$nadp = ['znova' => ['Prišli znova', '#E3F2E8', '#22663E'], 'novi' => ['Noví v ' . $A['nazov'], '#E6EEF9', '#24508A'], 'nepr' => ['Neprišli (boli v ' . $B['nazov'] . ') – tip na obvolanie', '#FBF1DC', '#7A5410']];
$f = fn($x) => $x === null ? '<span class="muted">–</span>' : eur($x['suma']) . ($x['m2'] ? ' <span class="muted" style="font-size:11.5px">· ' . m2txt((float)$x['m2']) . ' m²</span>' : ''); ?>
<h3 style="margin:22px 0 8px;font-size:14px">Vystavovatelia v oboch rokoch</h3>
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px"><?php foreach ($nadp as $k => [$t, $bg, $c]) echo '<a href="#vs-' . $k . '" class="chip" style="background:' . $bg . ';color:' . $c . ';text-decoration:none;font-size:12.5px;padding:3px 10px">' . ['znova' => 'Prišli znova', 'novi' => 'Noví', 'nepr' => 'Neprišli'][$k] . '&nbsp; <b>' . count($skup[$k]) . '</b></a>'; ?></div>
<div class="tw"><table><tr><th>Vystavovateľ</th><th class="r"><?= e($B['nazov']) ?></th><th class="r"><?= e($A['nazov']) ?></th><th class="r">Rozdiel</th></tr>
<?php foreach ($nadp as $k => [$t, $bg, $c]): if (!$skup[$k]) continue; ?><tr id="vs-<?= $k ?>"><td colspan="4" style="background:<?= $bg ?>;color:<?= $c ?>;font-weight:600"><?= e($t) ?> (<?= count($skup[$k]) ?>)</td></tr>
<?php foreach ($skup[$k] as $oid => $x): $xa = $va[$oid] ?? null; $xb = $vb[$oid] ?? null; $d = (float)($xa['suma'] ?? 0) - (float)($xb['suma'] ?? 0); ?><tr><td><a href="<?= url('klient', ['id' => $oid]) ?>"><?= e($x['nazov']) ?></a></td><td class="r"><?= $f($xb) ?></td><td class="r"><?= $f($xa) ?></td><td class="r" style="color:<?= $d > 0 ? '#22663E' : ($d < 0 ? '#9A5B00' : 'inherit') ?>"><?= $d == 0 ? '' : ($d > 0 ? '+' : '−') . eur(abs($d)) ?></td></tr><?php endforeach; endforeach; ?></table></div>
<?php endif; ?><?php if ((float)$A['naklady'] == 0): ?><p class="muted" style="margin-bottom:0">Pri „<?= e($A['nazov']) ?>“ ešte nie sú zapísané náklady, zisk je preto zatiaľ len odhad.</p><?php endif; endif;
card_end();
card_start('Všetky podujatia a čísla časopisu'); ?><div class="tw"><table><tr><th>Podujatie / číslo</th><th>Projekt</th><th>Dátum</th><th class="r">Príjmy</th><th class="r">Náklady</th><th class="r">Zisk / strata</th><th class="r">Marža</th><th class="r">Plán. náklady</th></tr>
<?php foreach ($rows as $x): ?><tr><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <a href="<?= url('podujatie', ['id' => $x['id']]) ?>"><?= e($x['nazov']) ?></a></td><td><?= proj_dot($x) ?></td><td><?= datum($x['datum']) ?></td><td class="r"><?= eur($x['prijmy']) ?></td><td class="r"><?= eur($x['naklady']) ?></td>
<td class="r"><span class="chip" style="background:<?= $x['zisk'] >= 0 ? '#E3F2E8;color:#22663E' : '#EEF0F1;color:#55606A' ?>"><?= eur($x['zisk']) ?></span></td><td class="r"><?= $x['prijmy'] > 0 ? round($x['zisk'] / $x['prijmy'] * 100) . ' %' : '–' ?></td><td class="r"><?= $x['plan'] ? eur($x['plan']) : '' ?></td></tr><?php endforeach; ?></table></div>
<?php card_end(); layout_bottom();
