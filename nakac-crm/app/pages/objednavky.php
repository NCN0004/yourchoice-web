<?php
$stav = $_GET['stav'] ?? ''; $pod = (int)($_GET['pod'] ?? 0);
$cnt = q('SELECT stav, COUNT(*) c FROM objednavka GROUP BY stav')->fetchAll(PDO::FETCH_KEY_PAIR);
$rows = q("SELECT o.*, g.nazov org, p.nazov pod, pr.nazov projekt, pr.farba, pr.skratka, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma
 FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id
 WHERE (?='' OR o.stav=?) AND (?=0 OR o.podujatie_id=?) ORDER BY o.vytvorene DESC LIMIT 500", [$stav, $stav, $pod, $pod])->fetchAll();
layout_top('Objednávky', 'objednavky', 'Ručne zadané, importované a neskôr aj automaticky z nakac.sk', can('edit') ? btn('Nová objednávka', url('objednavka'), true) : '');
echo '<div class="tabs"><a href="' . url('objednavky') . '" class="' . ($stav === '' ? 'on' : '') . '">Všetky ' . array_sum($cnt) . '</a>';
foreach (STAVY as $k => $t) echo '<a href="' . url('objednavky', ['stav' => $k]) . '" class="' . ($stav === $k ? 'on' : '') . '">' . e($t) . ' ' . (int)($cnt[$k] ?? 0) . '</a>';
echo '</div>'; card_start(); ?>
<div class="tw"><table><tr><th>Podujatie / aktivita</th><th>Číslo</th><th>Klient</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Zdroj</th><th>Stav</th><th>Vytvorená</th></tr>
<?php foreach ($rows as $x): ?><tr><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <span style="font-weight:500"><?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT |^Interview Day ~u', '', $x['pod'])) ?></span></td><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>" style="font-weight:500"><?= e($x['cislo']) ?></a></td><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>" style="color:var(--ink)"><?= e($x['org']) ?></a></td><?php if (can('financie')): ?><td class="r"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= e($x['zdroj']) ?></td><td><?= chip($x['stav']) ?></td><td><?= datum($x['vytvorene']) ?></td></tr><?php endforeach; ?></table></div>
<?php card_end(); layout_bottom();
