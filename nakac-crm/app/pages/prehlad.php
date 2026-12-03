<?php
$r = rocnik_aktualny();
$trzby = (float)q("SELECT COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.stav<>'zrusena' AND p.rocnik=?", [$r])->fetchColumn();
$naklady = (float)q("SELECT COALESCE(SUM(n.cena_bez_dph),0) FROM naklad n JOIN podujatie p ON p.id=n.podujatie_id WHERE n.plan=0 AND p.rocnik=?", [$r])->fetchColumn();
$nove = q("SELECT COUNT(*) FROM objednavka WHERE vytvorene >= NOW() - INTERVAL 7 DAY")->fetchColumn();
$nezapl = q("SELECT COUNT(*) c, COALESCE(SUM(suma_s_dph),0) s FROM faktura WHERE zaplatena IS NULL AND cislo IS NOT NULL")->fetch();
layout_top('Prehľad', 'prehlad', 'Ročník ' . e($r) . ' · ' . date('j. n. Y'), can('edit') ? btn('Nová objednávka', url('objednavka'), true) : '');
?>
<div class="grid">
<?php if (can('financie')): ?>
<section class="card kpi"><div class="l">Tržby ročníka (bez DPH)</div><div class="v"><?= eur($trzby) ?></div><div class="s">z nezrušených objednávok</div></section>
<section class="card kpi"><div class="l">Zisk ročníka (bez DPH)</div><div class="v" style="color:var(--b)"><?= eur($trzby - $naklady) ?></div><div class="s">náklady <?= eur($naklady) ?></div></section>
<section class="card kpi"><div class="l">Nezaplatené faktúry</div><div class="v"><?= (int)$nezapl['c'] ?></div><div class="s"><?= eur($nezapl['s']) ?> s DPH</div></section>
<?php endif; ?>
<section class="card kpi"><div class="l">Nové objednávky (7 dní)</div><div class="v"><?= (int)$nove ?></div><div class="s"><a href="<?= url('objednavky', ['stav' => 'nova']) ?>">zobraziť nové</a></div></section>
</div>
<div class="cols"><div class="w2">
<?php card_start('Najbližšie podujatia a obsadenosť', btn('Všetky', url('podujatia')));
$ev = q("SELECT p.*, pr.nazov projekt, pr.farba, (SELECT COUNT(*) FROM objednavka o WHERE o.podujatie_id=p.id AND o.stav<>'zrusena') predane FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id WHERE p.datum >= CURDATE() OR p.datum IS NULL ORDER BY p.datum IS NULL, p.datum LIMIT 6")->fetchAll();
if (!$ev) echo '<p class="muted">Zatiaľ žiadne podujatia. <a href="' . url('podujatia') . '">Pridať podujatie</a></p>';
foreach ($ev as $x): $pct = $x['kapacita'] ? min(100, round($x['predane'] / $x['kapacita'] * 100)) : 0; ?>
<div style="display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr) 60px;gap:14px;align-items:center;padding:10px 0;border-bottom:1px solid #EEF1F6">
<div><a href="<?= url('podujatie', ['id' => $x['id']]) ?>" style="font-weight:600;text-decoration:none;color:var(--ink)"><?= e($x['nazov']) ?></a><div class="muted"><?= proj_dot($x) ?> · <?= datum($x['datum']) ?></div></div>
<div><div class="bar"><i style="width:<?= $pct ?>%;background:<?= e($x['farba']) ?>"></i></div><div class="muted"><?= (int)$x['predane'] ?> z <?= (int)$x['kapacita'] ?></div></div><div class="r" style="text-align:right;font-weight:600"><?= $pct ?> %</div></div>
<?php endforeach; card_end(); ?>
<?php card_start('Posledné objednávky', btn('Všetky', url('objednavky')));
$o = q("SELECT o.*, g.nazov org, p.nazov pod, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id ORDER BY o.vytvorene DESC LIMIT 8")->fetchAll(); ?>
<div class="tw"><table><tr><th>Č.</th><th>Klient</th><th>Podujatie</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php foreach ($o as $x): ?><tr><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['cislo']) ?></a></td><td><?= e($x['org']) ?></td><td><?= e($x['pod']) ?></td><?php if (can('financie')): ?><td class="r"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr><?php endforeach; ?>
</table></div><?php card_end(); ?>
</div><div>
<?php card_start('Tržby podľa projektu · ' . $r);
$pp = q("SELECT pr.nazov projekt, pr.farba, COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) s FROM projekt pr LEFT JOIN podujatie p ON p.projekt_id=pr.id AND p.rocnik=? LEFT JOIN objednavka o ON o.podujatie_id=p.id AND o.stav<>'zrusena' LEFT JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE pr.aktivny=1 GROUP BY pr.id ORDER BY s DESC", [$r])->fetchAll();
$mx = max(1, ...array_map(fn($x) => (float)$x['s'], $pp ?: [['s' => 1]]));
if (can('financie')) foreach ($pp as $x): ?><div style="margin-bottom:12px"><div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:5px"><?= proj_dot($x) ?><b><?= eur($x['s']) ?></b></div><div class="bar"><i style="width:<?= round($x['s'] / $mx * 100) ?>%;background:<?= e($x['farba']) ?>"></i></div></div><?php endforeach; card_end(); ?>
<?php card_start('Nové objednávky na potvrdenie');
foreach (q("SELECT o.id,o.cislo,g.nazov FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.stav='nova' ORDER BY o.vytvorene LIMIT 8")->fetchAll() as $x)
  echo '<div style="padding:8px 0;border-bottom:1px solid #EEF1F6"><a href="' . url('objednavka', ['id' => $x['id']]) . '">' . e($x['cislo']) . '</a> · ' . e($x['nazov']) . '</div>';
card_end(); ?>
</div></div>
<?php layout_bottom();
