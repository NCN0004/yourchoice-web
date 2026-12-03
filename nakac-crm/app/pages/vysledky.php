<?php
need('financie');
$r = $_GET['rocnik'] ?? rocnik_aktualny(); $pj = (int)($_GET['projekt'] ?? 0);
$projekty = q('SELECT id,nazov FROM projekt ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$rows = q("SELECT v.*, p.datum, p.mesto, pr.nazov projekt, pr.farba, (SELECT COALESCE(SUM(cena_bez_dph),0) FROM naklad WHERE podujatie_id=v.id AND plan=1) plan FROM vysledok_podujatia v JOIN podujatie p ON p.id=v.id JOIN projekt pr ON pr.id=p.projekt_id WHERE (?='' OR p.rocnik=?) AND (?=0 OR p.projekt_id=?) ORDER BY p.datum", [$r, $r, $pj, $pj])->fetchAll();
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
card_start('Všetky podujatia a čísla časopisu'); ?><div class="tw"><table><tr><th>Podujatie / číslo</th><th>Projekt</th><th>Dátum</th><th class="r">Príjmy</th><th class="r">Náklady</th><th class="r">Zisk / strata</th><th class="r">Marža</th><th class="r">Plán. náklady</th></tr>
<?php foreach ($rows as $x): ?><tr><td><a href="<?= url('podujatie', ['id' => $x['id']]) ?>"><?= e($x['nazov']) ?></a></td><td><?= proj_dot($x) ?></td><td><?= datum($x['datum']) ?></td><td class="r"><?= eur($x['prijmy']) ?></td><td class="r"><?= eur($x['naklady']) ?></td>
<td class="r"><span class="chip" style="background:<?= $x['zisk'] >= 0 ? '#E3F2E8;color:#22663E' : '#EEF0F1;color:#55606A' ?>"><?= eur($x['zisk']) ?></span></td><td class="r"><?= $x['prijmy'] > 0 ? round($x['zisk'] / $x['prijmy'] * 100) . ' %' : '–' ?></td><td class="r"><?= $x['plan'] ? eur($x['plan']) : '' ?></td></tr><?php endforeach; ?></table></div>
<?php card_end(); layout_bottom();
