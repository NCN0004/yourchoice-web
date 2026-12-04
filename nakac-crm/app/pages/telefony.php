<?php
need('admin');
// Zjednotenie telefónov na 00421 / 00420 / 00xx – najprv náhľad, potom uloženie
function tel_plan(): array {
  $rows = q("SELECT u.id, u.organizacia_id, u.kontakt_id, u.hodnota, g.nazov, g.mesto, g.stat, k.meno
    FROM kontakt_udaj u JOIN organizacia g ON g.id=u.organizacia_id LEFT JOIN kontakt k ON k.id=u.kontakt_id
    WHERE u.druh='telefon' ORDER BY u.organizacia_id, u.kontakt_id, u.id")->fetchAll();
  $plan = []; $skip = [];
  foreach ($rows as $i => $r) {
    if (isset($skip[$r['id']])) continue;
    $cz = ($r['stat'] ?? '') === 'CZ' || tel_cz_hint($r['nazov'] . ' ' . $r['mesto']);
    $val = $r['hodnota']; $zmaz = null;
    // predvoľba rozdelená do dvoch riadkov (napr. "02" a "58231216") → spojiť
    $n = $rows[$i + 1] ?? null;
    if ($n && $n['organizacia_id'] == $r['organizacia_id'] && $n['kontakt_id'] == $r['kontakt_id']
      && preg_match('~^\s*\+?[\d ]+\s*$~', $val) && strlen(preg_replace('~\D~', '', $val)) <= 5
      && preg_match('~^\s*[\d ]{5,}\s*$~', $n['hodnota'])) {
      [$t, $st] = tel_jeden($val . ' ' . $n['hodnota'], $cz);
      if ($st !== 'nedá') { $plan[] = $r + ['nova' => $t, 'stav' => $st, 'zmaz' => (int)$n['id'], 'povodne' => $val . ' + ' . $n['hodnota']]; $skip[$n['id']] = 1; continue; }
    }
    [$t, $st] = tel_jeden($val, $cz);
    $plan[] = $r + ['nova' => $t, 'stav' => $st, 'zmaz' => null, 'povodne' => $val];
  }
  return $plan;
}
$plan = tel_plan();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('akcia') === 'zmaz') {
  $u = q("SELECT * FROM kontakt_udaj WHERE id=? AND druh='telefon'", [(int)post('id')])->fetch();
  if ($u) { q('DELETE FROM kontakt_udaj WHERE id=?', [$u['id']]); log_akcia('klient', (int)$u['organizacia_id'], 'poznámka v telefóne zmazaná', $u['hodnota']); }
  go('telefony');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('akcia') === 'rozdel') {
  $u = q("SELECT * FROM kontakt_udaj WHERE id=? AND druh='telefon'", [(int)post('id')])->fetch();
  $nove = array_values(array_filter(array_map('trim', preg_split('~\R~', post('hodnoty')))));
  if ($u && $nove) {
    q('UPDATE kontakt_udaj SET hodnota=? WHERE id=?', [$nove[0], $u['id']]);
    foreach (array_slice($nove, 1) as $v) q('INSERT INTO kontakt_udaj (organizacia_id,kontakt_id,druh,hodnota) VALUES (?,?,?,?)', [$u['organizacia_id'], $u['kontakt_id'], 'telefon', $v]);
    log_akcia('klient', (int)$u['organizacia_id'], 'telefón opravený', $u['hodnota'] . ' → ' . implode(', ', $nove));
  }
  go('telefony');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('akcia') === 'zjednot') {
  $z = 0;
  foreach ($plan as $x) {
    if ($x['stav'] === 'nedá' || $x['nova'] === $x['hodnota'] && !$x['zmaz']) continue;
    q('UPDATE kontakt_udaj SET hodnota=? WHERE id=?', [$x['nova'], $x['id']]);
    if ($x['zmaz']) q('DELETE FROM kontakt_udaj WHERE id=?', [$x['zmaz']]);
    $z++;
  }
  // rovnaké číslo dvakrát pri tom istom kontakte → nechať len raz
  $dup = q("DELETE u2 FROM kontakt_udaj u1 JOIN kontakt_udaj u2 ON u2.druh='telefon' AND u1.druh='telefon' AND u2.organizacia_id=u1.organizacia_id AND u2.kontakt_id <=> u1.kontakt_id AND u2.hodnota=u1.hodnota AND u2.id>u1.id")->rowCount();
  log_akcia('nastavenia', 0, 'telefóny zjednotené', $z . ' čísel, ' . $dup . ' duplicít');
  flash('Zjednotených ' . $z . ' telefónnych čísel' . ($dup ? ', odstránených ' . $dup . ' zdvojených' : '') . '.'); go('telefony');
}
$zmeny = array_filter($plan, fn($x) => $x['stav'] !== 'nedá' && ($x['nova'] !== $x['hodnota'] || $x['zmaz']));
$hotove = array_filter($plan, fn($x) => $x['stav'] !== 'nedá' && $x['nova'] === $x['hodnota'] && !$x['zmaz']);
$neda = array_filter($plan, fn($x) => $x['stav'] === 'nedá');
layout_top('Zjednotenie telefónov', 'nastavenia', '<a href="' . url('nastavenia') . '">Nastavenia</a> / Telefóny');
echo '<div class="grid">';
echo '<section class="card kpi"><div class="l">Zmením</div><div class="v">' . count($zmeny) . '</div><div class="s">na tvar 00421 / 00420 / 00xx</div></section>';
echo '<section class="card kpi"><div class="l">Už sú v poriadku</div><div class="v" style="color:#22663E">' . count($hotove) . '</div><div class="s">netreba nič robiť</div></section>';
echo '<section class="card kpi"><div class="l">Nedá sa automaticky</div><div class="v" style="color:#8A4512">' . count($neda) . '</div><div class="s">nechám tak – treba pozrieť ručne</div></section>';
echo '</div>';
$tab = function (array $l, bool $nova) {
  echo '<div class="tw"><table><tr><th>Klient</th><th>Kontakt</th><th>Teraz</th>' . ($nova ? '<th>Po zjednotení</th>' : '') . '</tr>';
  foreach ($l as $x) echo '<tr data-uid="' . $x['id'] . '"><td><a href="' . url('klient', ['id' => $x['organizacia_id']]) . '">' . e($x['nazov']) . '</a></td><td>' . e($x['meno'] ?? '') . '</td><td class="muted">' . e($x['povodne']) . '</td>'
    . ($nova ? '<td><b>' . e($x['nova']) . '</b>' . ($x['stav'] === 'odhad' ? ' <span class="chip" style="background:#FFF4DE;color:#8A5A00" title="Číslo bez predvoľby – podľa klienta odhadujem krajinu">odhad krajiny</span>' : '') . ($x['zmaz'] ? ' <span class="chip" title="Predvoľba a číslo boli v dvoch riadkoch – spojím ich">spojené</span>' : '') . '</td>' : '') . '</tr>';
  echo '</table></div>';
};
card_start('Návrh zmien (' . count($zmeny) . ')', $zmeny && can('admin') ? '<form method="post" style="margin:0">' . csrf_field() . '<input type="hidden" name="akcia" value="zjednot"><button class="btn pri">Zjednotiť ' . count($zmeny) . ' čísel</button></form>' : '');
if ($zmeny) $tab($zmeny, true); else echo '<p class="muted">Všetky čísla sú už zjednotené.</p>';
card_end();
if ($neda) { card_start('Nedá sa automaticky (' . count($neda) . ')', '<span class="muted">poznámky namiesto čísla, neúplné alebo zlepené čísla</span>'); $tab($neda, false); card_end(); }
layout_bottom();
