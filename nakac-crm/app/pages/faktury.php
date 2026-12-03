<?php
need('financie');
$f = $_GET['f'] ?? '';
$w = $f === 'neuhradene' ? 'f.zaplatena IS NULL' : ($f === 'uhradene' ? 'f.zaplatena IS NOT NULL' : '1');
$rows = q("SELECT f.*, o.cislo obj, o.id oid, g.nazov org, p.nazov pod FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE $w ORDER BY f.zaplatena IS NOT NULL, f.splatnost, f.id DESC LIMIT 1000")->fetchAll();
$s = q('SELECT COUNT(*) n, COALESCE(SUM(suma_bez_dph),0) b, COALESCE(SUM(CASE WHEN zaplatena IS NULL THEN suma_bez_dph END),0) nb, SUM(zaplatena IS NULL) nn FROM faktura')->fetch();
layout_top('Faktúry', 'faktury', 'Zatiaľ z importu – neskôr automaticky zo SuperFaktúry');
echo '<div class="grid"><div class="card kpi"><div class="l">Faktúr spolu</div><div class="v">' . (int)$s['n'] . '</div><div class="s">' . eur($s['b']) . ' bez DPH</div></div><div class="card kpi"><div class="l">Neuhradené</div><div class="v">' . (int)$s['nn'] . '</div><div class="s">' . eur($s['nb']) . ' bez DPH</div></div></div>';
echo '<div class="tabs">'; foreach (['' => 'Všetky', 'neuhradene' => 'Neuhradené', 'uhradene' => 'Uhradené'] as $k => $t) echo '<a href="' . url('faktury', $k ? ['f' => $k] : []) . '" class="' . ($f === $k ? 'on' : '') . '">' . $t . '</a>'; echo '</div>';
card_start(); ?>
<div class="tw"><table><tr><th>Faktúra</th><th>Klient</th><th>Podujatie</th><th>Objednávka</th><th class="r">Bez DPH</th><th class="r">S DPH</th><th>Splatnosť</th><th>Stav</th></tr>
<?php foreach ($rows as $x): ?><tr><td><?= e($x['cislo'] ?: '–') ?></td><td><?= e($x['org']) ?></td><td><?= e($x['pod']) ?></td><td><a href="<?= url('objednavka', ['id' => $x['oid']]) ?>"><?= e($x['obj']) ?></a></td><td class="r"><?= eur($x['suma_bez_dph']) ?></td><td class="r"><?= eur($x['suma_s_dph']) ?></td><td><?= datum($x['splatnost']) ?></td><td><?= $x['zaplatena'] ? chip('zaplatena') : '<span class="chip" style="background:#FFF4DE;color:#8A5A00">neuhradená</span>' ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" style="color:var(--mut)">Žiadne faktúry.</td></tr><?php endif; ?></table></div>
<?php card_end(); layout_bottom();
