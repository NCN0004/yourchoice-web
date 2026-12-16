<?php
$u = user();
$USTAV = ['nova' => ['Nová', '#EEF1F5', '#475467'], 'rozpracovana' => ['Rozpracovaná', '#E6EEF9', '#24508A'], 'caka' => ['Čakám na odpoveď', '#FFF4DE', '#8A5A00'], 'nejde' => ['Neviem dokončiť', '#FBEBDD', '#8A4512'], 'hotovo' => ['Hotovo', '#E3F2E8', '#22663E']];
$dt = fn($v) => preg_match('~^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})~', (string)$v, $m) ? $m[1] . ' ' . $m[2] . ':00' : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'pridaj' && post('nazov') !== '') { q('INSERT INTO uloha (nazov, pouzivatel_id, termin, podujatie_id, pripomenut) VALUES (?,?,?,?,?)', [mb_substr(post('nazov'), 0, 255), (int)post('kto') ?: null, post('termin') ?: null, (int)post('pod') ?: null, $dt(post('pripomenut'))]);
    $nid = (int)db()->lastInsertId(); if (trim(post('pozn')) !== '') q('INSERT INTO uloha_poznamka (uloha_id, pouzivatel_id, text) VALUES (?,?,?)', [$nid, $u['id'], mb_substr(trim(post('pozn')), 0, 2000)]); flash('Úloha pridaná.'); }
  if ($a === 'hotovo') q("UPDATE uloha SET stav = IF(hotovo IS NULL, 'hotovo', 'nova'), hotovo = IF(hotovo IS NULL, NOW(), NULL) WHERE id=?", [(int)post('id')]);
  if ($a === 'stav' && isset($USTAV[post('stav')])) q("UPDATE uloha SET stav=?, hotovo = IF(?='hotovo', COALESCE(hotovo, NOW()), NULL) WHERE id=?", [post('stav'), post('stav'), (int)post('id')]);
  if ($a === 'pripomen') q('UPDATE uloha SET pripomenut=? WHERE id=?', [$dt(post('kedy')), (int)post('id')]);
  if ($a === 'pozn' && trim(post('text')) !== '') q('INSERT INTO uloha_poznamka (uloha_id, pouzivatel_id, text) VALUES (?,?,?)', [(int)post('id'), $u['id'], mb_substr(trim(post('text')), 0, 2000)]);
  if ($a === 'pozn_zmaz') q('DELETE FROM uloha_poznamka WHERE id=? AND (pouzivatel_id=? OR ?)', [(int)post('pid'), $u['id'], can('admin') ? 1 : 0]);
  if ($a === 'zmaz') { q('DELETE FROM uloha WHERE id=?', [(int)post('id')]); flash('Úloha zmazaná.'); }
  if ($a === 'termin') q('UPDATE uloha SET termin=? WHERE id=?', [preg_match('~^\d{4}-\d{2}-\d{2}$~', post('termin')) ? post('termin') : null, (int)post('id')]);
  if ($a === 'zoznam') { need('admin'); $j = post('zoznam'); q('UPDATE uloha SET zoznam=? WHERE id=?', [$j === '' ? null : (json_decode($j, true) !== null ? $j : null), (int)post('id')]); }
  if ($a === 'odskrtni') { // jedna položka zoznamu: hotovo / vrátiť
    $z = json_decode((string)q('SELECT zoznam FROM uloha WHERE id=?', [(int)post('id')])->fetchColumn(), true); $i = (int)post('i');
    if (isset($z['p'][$i])) { $z['p'][$i]['ok'] = empty($z['p'][$i]['ok']) ? 1 : 0; q('UPDATE uloha SET zoznam=? WHERE id=?', [json_encode($z, JSON_UNESCAPED_UNICODE), (int)post('id')]); }
  }
  if ($a === 'komu') q('UPDATE uloha SET pouzivatel_id=? WHERE id=?', [(int)post('kto') ?: null, (int)post('id')]);
  go('ulohy', array_filter(['ja' => $_GET['ja'] ?? '', 'o' => post('a_otvor')]));
}
$ja = !empty($_GET['ja']);
$rows = q("SELECT x.*, p.meno, COALESCE(pd.nazov, pd2.nazov) pod, COALESCE(pd.id, pd2.id) pid, pr.skratka, pr.farba, o.cislo
  FROM uloha x LEFT JOIN pouzivatel p ON p.id=x.pouzivatel_id
  LEFT JOIN podujatie pd ON pd.id=x.podujatie_id LEFT JOIN objednavka o ON o.id=x.objednavka_id LEFT JOIN podujatie pd2 ON pd2.id=o.podujatie_id
  LEFT JOIN projekt pr ON pr.id=COALESCE(pd.projekt_id, pd2.projekt_id)
  WHERE (?=0 OR x.pouzivatel_id=? OR x.pouzivatel_id IS NULL) AND (x.hotovo IS NULL OR x.hotovo > NOW() - INTERVAL 14 DAY)
  ORDER BY x.termin IS NULL, x.termin, x.id", [$ja ? 1 : 0, $u['id']])->fetchAll();
$ludia = q('SELECT id, meno FROM pouzivatel WHERE aktivny=1 ORDER BY meno')->fetchAll(PDO::FETCH_KEY_PAIR);
$pods = q("SELECT id, nazov FROM podujatie WHERE datum IS NULL OR datum >= CURDATE() - INTERVAL 30 DAY ORDER BY datum IS NULL, datum")->fetchAll(PDO::FETCH_KEY_PAIR);
$dnes = date('Y-m-d'); $tyzden = date('Y-m-d', strtotime('+7 days'));
$stl = ['Dnes' => [], 'Tento týždeň' => [], 'Neskôr' => [], 'Hotovo' => []];
$teraz = date('Y-m-d H:i:s'); usort($rows, fn($a, $b) => ((int)!($b['pripomenut'] && $b['pripomenut'] <= $teraz && !$b['hotovo'])) <=> ((int)!($a['pripomenut'] && $a['pripomenut'] <= $teraz && !$a['hotovo'])) ?: 0);
$ids = array_column($rows, 'id'); $POZ = [];
if ($ids) foreach (q('SELECT n.*, p.meno FROM uloha_poznamka n LEFT JOIN pouzivatel p ON p.id=n.pouzivatel_id WHERE n.uloha_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY n.vytvorene, n.id')->fetchAll() as $n) $POZ[$n['uloha_id']][] = $n;
foreach ($rows as $x) {
  if ($x['hotovo']) $stl['Hotovo'][] = $x;
  elseif (($x['termin'] && $x['termin'] <= $dnes) || ($x['pripomenut'] && $x['pripomenut'] <= date('Y-m-d H:i:s'))) $stl['Dnes'][] = $x;
  elseif ($x['termin'] && $x['termin'] <= $tyzden) $stl['Tento týždeň'][] = $x;
  else $stl['Neskôr'][] = $x;
}
// Zoznam pri úlohe: konkrétne karty, na ktoré sa dá kliknúť. Položka zmizne sama (zaplatená faktúra, klient s presným názvom) alebo sa odklikne.
function uloha_zoznam(array $x): string {
  $z = json_decode((string)($x['zoznam'] ?? ''), true); if (!is_array($z)) return '';
  $riadky = []; $spolu = 0; $ost = 0; $id = (int)$x['id'];
  if (($z['auto'] ?? '') === 'nezaplatene') {
    $f = q("SELECT f.cislo, COALESCE(f.zostava, f.suma_s_dph) suma_s_dph, f.splatnost, g.nazov, o.id oid, p.nazov pod FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id
      WHERE f.zaplatena IS NULL AND f.zrusena IS NULL AND f.typ<>'danovy_doklad' AND f.cislo IS NOT NULL ORDER BY g.nazov, f.cislo")->fetchAll();
    $spolu = $ost = count($f);
    foreach ($f as $r) $riadky[] = '<a class="zl" href="' . url('objednavka', ['id' => $r['oid']]) . '"><span><span class="zt">' . e($r['nazov']) . '</span><span class="zm">' . e($r['cislo']) . ' · ' . e($r['pod']) . '</span></span><b>' . eur($r['suma_s_dph']) . '</b></a>';
    $pozn = 'Klik na riadok otvorí objednávku – tam je tlačidlo „Označiť ako zaplatenú“. Zaplatená faktúra zo zoznamu sama zmizne.';
  } else {
    foreach (($z['p'] ?? []) as $i => $p) {
      $nazov = ''; $odkaz = ''; $info = $p['t'] ?? ''; $auto = false;
      if (!empty($p['o'])) { $g = q('SELECT nazov, ico FROM organizacia WHERE id=?', [(int)$p['o']])->fetch(); if (!$g) continue;
        $nazov = $g['nazov']; $odkaz = url('klient', ['id' => (int)$p['o']]); $info = trim(($g['ico'] ? 'IČO ' . $g['ico'] : 'bez IČO') . ($info !== '' ? ' · ' . $info : ''));
        if (($p['a'] ?? '') === 'nazov') $auto = stripos($g['nazov'], 'NEIDENTIF') === false;
        if (($p['a'] ?? '') === 'zmena') $auto = $g['nazov'] !== ($p['n'] ?? $g['nazov']); }
      elseif (!empty($p['j'])) { $o = q('SELECT o.cislo, g.nazov FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.id=?', [(int)$p['j']])->fetch(); if (!$o) continue;
        $nazov = $o['nazov']; $odkaz = url('objednavka', ['id' => (int)$p['j']]); $info = trim($o['cislo'] . ($info !== '' ? ' · ' . $info : '')); }
      elseif (!empty($p['d'])) { $d = q('SELECT nazov FROM podujatie WHERE id=?', [(int)$p['d']])->fetch(); if (!$d) continue;
        $nazov = $d['nazov']; $odkaz = url('podujatie', ['id' => (int)$p['d']]);
        if (($p['a'] ?? '') === 'naklady') { $n = (int)q('SELECT COUNT(*) FROM naklad WHERE podujatie_id=?', [(int)$p['d']])->fetchColumn(); $auto = $n > 0; $info = trim(($n ? 'zapísané náklady: ' . $n : 'zatiaľ bez nákladov') . ($info !== '' ? ' · ' . $info : '')); } }
      else continue;
      $ok = $auto || !empty($p['ok']); $spolu++; if (!$ok) $ost++;
      $ch = can('edit') && !$auto ? '<form method="post">' . csrf_field() . '<input type="hidden" name="akcia" value="odskrtni"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="i" value="' . $i . '"><input type="hidden" name="a_otvor" value="' . $id . '"><button class="zc' . ($ok ? ' on' : '') . '" title="' . ($ok ? 'Vrátiť' : 'Vybavené') . '" aria-label="' . ($ok ? 'Vrátiť' : 'Označiť ako vybavené') . '">' . ($ok ? '✓' : '') . '</button></form>' : '<span class="zc' . ($ok ? ' on' : '') . '">' . ($ok ? '✓' : '') . '</span>';
      $riadky[] = '<div class="zr' . ($ok ? ' ok' : '') . '">' . $ch . '<a class="zl" href="' . $odkaz . '"><span><span class="zt">' . e($nazov) . '</span>' . ($info !== '' ? '<span class="zm">' . e($info) . '</span>' : '') . '</span><span class="zs">otvoriť →</span></a></div>';
    }
    $pozn = $z['pozn'] ?? 'Klik na názov otvorí kartu. Keď je vec vybavená, odškrtnite ju vľavo.';
  }
  if (!$spolu) return '';
  $stav = $ost ? 'zostáva ' . $ost . ' z ' . $spolu : 'všetko vybavené – môžete dať ✓ Hotovo';
  return '<details class="zz"' . (($_GET['o'] ?? '') == $id ? ' open' : '') . '><summary>Zoznam · <b>' . $stav . '</b></summary><div class="zb">' . implode('', $riadky) . '<p class="zp">' . e($pozn) . '</p></div></details>';
}
$TYP = ['KNV' => 'KNV', 'JS' => 'JobSpoT', 'KPS' => 'Časopis', 'ID' => 'Interview Day', 'KNS' => 'Kam na strednú'];
layout_top('Úlohy', 'ulohy', 'Ručné aj automatické úlohy (napr. 14 dní pred uzávierkou, nové objednávky z webu, faktúry po splatnosti)');
echo '<div class="tabs"><a href="' . url('ulohy') . '" class="' . (!$ja ? 'on' : '') . '">Všetky</a><a href="' . url('ulohy', ['ja' => 1]) . '" class="' . ($ja ? 'on' : '') . '">Moje</a></div>';
if (can('edit')) { ?><details class="card" style="margin-bottom:16px" <?= !empty($_GET['nova']) ? 'open' : '' ?>><summary style="cursor:pointer;font-weight:600">+ Nová úloha</summary>
<form method="post" class="f" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="akcia" value="pridaj"><label class="fl" style="flex:3 1 260px">Úloha<input name="nazov" placeholder="Napr. Zavolať UK kvôli zmluve" required></label><label class="fl">Komu<select name="kto"><option value="">– ktokoľvek –</option><?= select_opts($ludia, $u['id']) ?></select></label><label class="fl">Termín<input type="date" name="termin" value="<?= $dnes ?>"></label><label class="fl">Podujatie<select name="pod"><option value="">–</option><?= select_opts($pods, '') ?></select></label><label class="fl">Pripomenúť (deň a hodina)<input type="datetime-local" name="pripomenut"></label><label class="fl" style="flex:3 1 100%">Poznámka<input name="pozn" placeholder="Napr. treba sa spýtať Mira na cenu"></label><div style="align-self:flex-end"><button class="btn pri">Pridať</button></div></form></details>
<?php } ?>
<div class="kanban"><?php foreach ($stl as $nazov => $ulohy): ?><div><h3><span><?= e($nazov) ?></span><span><?= count($ulohy) ?></span></h3>
<?php foreach ($ulohy as $x): $po = !$x['hotovo'] && $x['termin'] && $x['termin'] < $dnes; $us = $x['hotovo'] ? 'hotovo' : ($USTAV[$x['stav']] ?? null ? $x['stav'] : 'nova'); $zvon = !$x['hotovo'] && $x['pripomenut'] && $x['pripomenut'] <= $teraz; $pz = $POZ[$x['id']] ?? []; ?><div class="tk<?= $zvon ? ' tk-zvon' : '' ?> tk-<?= $us ?>" style="<?= $x['hotovo'] ? 'opacity:.6' : '' ?>">
<?php if ($zvon): ?><div class="zvon">Pripomienka · <?= date('j. n. \o H:i', strtotime($x['pripomenut'])) ?></div><?php endif; ?>
<div class="t" style="<?= $x['hotovo'] ? 'text-decoration:line-through' : '' ?>"><?= e($x['nazov']) ?></div>
<?php if (!$x['hotovo'] && $x['poznamka']): ?><div class="m" style="display:block"><?= e($x['poznamka']) ?></div><?php endif; ?>
<?php if (!$x['hotovo']) echo uloha_zoznam($x); ?>
<?php if ($pz): $last = end($pz); ?><div class="pz-last"><b><?= e($last['meno'] ?? '') ?> · <?= date('j. n.', strtotime($last['vytvorene'])) ?>:</b> <?= e($last['text']) ?></div><?php endif; ?>
<div class="m"><?php if ($x['skratka']): ?><span class="chip" style="background:<?= e($x['farba']) ?>1F;color:<?= e($x['farba']) ?>"><?= e($TYP[$x['skratka']] ?? $x['skratka']) ?></span><?php endif; ?>
<?php if ($x['automaticka']): ?><span class="auto">automaticky</span><?php endif; ?>
<span><?= e($x['meno'] ?? 'ktokoľvek') ?></span><span style="<?= $po ? 'color:#B45309;font-weight:600' : '' ?>"><?= $x['termin'] ? datum($x['termin']) : 'bez termínu' ?></span>
<?php if ($x['cislo']): ?><a href="<?= url('objednavka', ['id' => $x['objednavka_id']]) ?>"><?= e($x['cislo']) ?></a><?php elseif ($x['pid']): ?><a href="<?= url('podujatie', ['id' => $x['pid']]) ?>"><?= e($x['pod']) ?></a><?php endif; ?></div>
<?php if (can('edit')): ?><div class="m us-row"><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="id" value="<?= $x['id'] ?>"><select name="stav" class="us-sel" onchange="this.form.submit()" aria-label="Stav úlohy" style="background:<?= $USTAV[$us][1] ?>;color:<?= $USTAV[$us][2] ?>"><?php foreach ($USTAV as $k => $v): ?><option value="<?= $k ?>"<?= $k === $us ? ' selected' : '' ?>><?= $v[0] ?></option><?php endforeach; ?></select></form>
<?php if (!$x['hotovo']): ?><form method="post" class="pr-f"><?= csrf_field() ?><input type="hidden" name="akcia" value="pripomen"><input type="hidden" name="id" value="<?= $x['id'] ?>"><label title="Pripomenúť v konkrétny deň a hodinu"><span>Pripomenúť</span><input type="datetime-local" name="kedy" value="<?= $x['pripomenut'] ? date('Y-m-d\TH:i', strtotime($x['pripomenut'])) : '' ?>" onchange="this.form.submit()"></label><?php if ($x['pripomenut']): ?><button name="kedy" value="" class="pr-x" title="Zrušiť pripomienku" aria-label="Zrušiť pripomienku">×</button><?php endif; ?></form><?php endif; ?></div>
<details class="pz"<?= ($_GET['o'] ?? '') == $x['id'] ? ' open' : '' ?>><summary>Poznámky<?= $pz ? ' (' . count($pz) . ')' : '' ?> <span>+ pridať</span></summary><div class="pz-b"><?php foreach ($pz as $n): ?><div class="pz-n"><div><b><?= e($n['meno'] ?? '') ?></b> <span class="muted"><?= date('j. n. Y H:i', strtotime($n['vytvorene'])) ?></span><?php if ($n['pouzivatel_id'] == $u['id'] || can('admin')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="pozn_zmaz"><input type="hidden" name="pid" value="<?= $n['id'] ?>"><input type="hidden" name="a_otvor" value="<?= $x['id'] ?>"><button class="pz-del" title="Zmazať poznámku" aria-label="Zmazať poznámku">×</button></form><?php endif; ?></div><p><?= nl2br(e($n['text'])) ?></p></div><?php endforeach; ?>
<form method="post" class="pz-f"><?= csrf_field() ?><input type="hidden" name="akcia" value="pozn"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="hidden" name="a_otvor" value="<?= $x['id'] ?>"><textarea name="text" rows="2" placeholder="Napr. čakám na odpoveď od Mira, spýtať sa Igora…" required></textarea><button class="btn sm pri">Uložiť poznámku</button></form></div></details>
<div class="m" style="margin-top:8px"><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="hotovo"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn sm"><?= $x['hotovo'] ? 'Vrátiť' : '✓ Hotovo' ?></button></form>
<?php if (!$x['hotovo']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="komu"><input type="hidden" name="id" value="<?= $x['id'] ?>"><select name="kto" onchange="this.form.submit()" aria-label="Komu" style="min-height:32px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:12px"><option value="">ktokoľvek</option><?= select_opts($ludia, $x['pouzivatel_id']) ?></select></form><?php endif; ?><?php if (!$x['hotovo']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="termin"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="date" name="termin" value="<?= e($x['termin'] ?? '') ?>" onchange="this.form.submit()" aria-label="Termín" title="Zmeniť termín" style="min-height:32px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:12px;padding:0 6px"></form><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn sm" title="Zmazať" aria-label="Zmazať">×</button></form></div><?php endif; ?>
</div><?php endforeach; ?><?php if (!$ulohy): ?><p class="muted" style="font-size:13px">nič</p><?php endif; ?></div><?php endforeach; ?></div>
<?php layout_bottom();
