<?php
$h = trim((string)($_GET['q'] ?? '')); $l = '%' . $h . '%';
$org = $kon = $obj = $fak = [];
if (mb_strlen($h) >= 2) {
  $org = q("SELECT id, nazov, typ, mesto FROM organizacia WHERE nazov LIKE ? OR ico LIKE ? OR mesto LIKE ? ORDER BY nazov LIMIT 30", [$l, $l, $l])->fetchAll();
  $kon = q("SELECT DISTINCT k.meno, k.funkcia, g.id gid, g.nazov FROM kontakt k JOIN organizacia g ON g.id=k.organizacia_id LEFT JOIN kontakt_udaj u ON u.kontakt_id=k.id WHERE k.meno LIKE ? OR u.hodnota LIKE ? ORDER BY k.meno LIMIT 30", [$l, $l])->fetchAll();
  $obj = q("SELECT o.id, o.cislo, o.stav, g.nazov, p.nazov pod FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.cislo LIKE ? OR o.stanok LIKE ? ORDER BY o.vytvorene DESC LIMIT 30", [$l, $l])->fetchAll();
  if (can('financie')) $fak = q("SELECT f.cislo, f.suma_s_dph, f.zaplatena, f.zostava, o.id oid, g.nazov FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id WHERE f.zrusena IS NULL AND f.cislo LIKE ? ORDER BY f.id DESC LIMIT 30", [$l])->fetchAll();
}
$n = count($org) + count($kon) + count($obj) + count($fak);
layout_top('Hľadať', '', mb_strlen($h) >= 2 ? 'Výsledky pre „' . e($h) . '“ · ' . $n : 'Napíšte aspoň 2 znaky');
if (mb_strlen($h) >= 2 && !$n) echo '<div class="card"><p class="muted" style="margin:0">Nič sa nenašlo. Skúste časť názvu, IČO, meno, e-mail, číslo objednávky alebo faktúry.</p></div>';
if ($org) { card_start('Klienti (' . count($org) . ')'); echo '<div class="tw"><table><tr><th>Organizácia</th><th>Typ</th><th>Mesto</th></tr>'; foreach ($org as $x) echo '<tr><td><a href="' . url('klient', ['id' => $x['id']]) . '">' . e($x['nazov']) . '</a></td><td>' . e(TYPY_ORG[$x['typ']] ?? '') . '</td><td>' . e($x['mesto']) . '</td></tr>'; echo '</table></div>'; card_end(); }
if ($kon) { card_start('Kontaktné osoby (' . count($kon) . ')'); echo '<div class="tw"><table><tr><th>Meno</th><th>Funkcia</th><th>Organizácia</th></tr>'; foreach ($kon as $x) echo '<tr><td>' . e($x['meno']) . '</td><td>' . e($x['funkcia']) . '</td><td><a href="' . url('klient', ['id' => $x['gid']]) . '">' . e($x['nazov']) . '</a></td></tr>'; echo '</table></div>'; card_end(); }
if ($obj) { card_start('Objednávky (' . count($obj) . ')'); echo '<div class="tw"><table><tr><th>Č.</th><th>Klient</th><th>Podujatie</th><th>Stav</th></tr>'; foreach ($obj as $x) echo '<tr><td><a href="' . url('objednavka', ['id' => $x['id']]) . '">' . e($x['cislo']) . '</a></td><td>' . e($x['nazov']) . '</td><td>' . e($x['pod']) . '</td><td>' . chip($x['stav']) . '</td></tr>'; echo '</table></div>'; card_end(); }
if ($fak) { card_start('Faktúry (' . count($fak) . ')'); echo '<div class="tw"><table><tr><th>Faktúra</th><th>Klient</th><th class="r">S DPH</th><th>Stav</th></tr>'; foreach ($fak as $x) echo '<tr><td><a href="' . url('objednavka', ['id' => $x['oid']]) . '">' . e($x['cislo']) . '</a></td><td>' . e($x['nazov']) . '</td><td class="r">' . eur($x['suma_s_dph']) . '</td><td>' . ($x['zaplatena'] ? chip('zaplatena') : ($x['zostava'] !== null ? '<span class="chip ciast">čiastočne uhradená · zostáva ' . eur($x['zostava']) . '</span>' : '<span class="chip" style="background:#FFF4DE;color:#8A5A00">neuhradená</span>')) . '</td></tr>'; echo '</table></div>'; card_end(); }
layout_bottom();
