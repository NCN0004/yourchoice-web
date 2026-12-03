<?php
need('edit');
// Priradenie fakúlt (a iných súčastí) pod ich univerzitu – nič sa nezlučuje, história fakulty ostáva
$ign = json_decode(nast('fak_ignorovat') ?: '[]', true) ?: [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $n = 0; $x = 0;
  foreach ((array)($_POST['f'] ?? []) as $fid => $r) {
    $fid = (int)$fid; if (empty($r['ok'])) continue;
    $u = (int)($r['u'] ?? 0);
    if ($u === -1) { $ign[] = $fid; $x++; continue; }
    if ($u <= 0 || $u === $fid) continue;
    q("UPDATE organizacia SET nadradena_id=?, samostatne=?, typ=IF(typ IN ('vysoka_skola','firma','ina'),'fakulta',typ) WHERE id=?", [$u, empty($r['s']) ? 0 : 1, $fid]);
    log_akcia('organizacia', $fid, 'priradená pod univerzitu', (string)q('SELECT nazov FROM organizacia WHERE id=?', [$u])->fetchColumn()); $n++;
  }
  if ($x) nast_uloz('fak_ignorovat', json_encode(array_values(array_unique($ign))));
  flash("Priradené pod univerzitu: $n" . ($x ? " · už neponúkať: $x" : '') . '.'); go('fakulty');
}

$org = q("SELECT g.id, g.nazov, g.typ, g.nadradena_id, (SELECT COUNT(*) FROM objednavka WHERE organizacia_id=g.id) obj,
  (SELECT GROUP_CONCAT(DISTINCT p.rocnik ORDER BY p.rocnik SEPARATOR ', ') FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.organizacia_id=g.id) roky,
  (SELECT GROUP_CONCAT(DISTINCT LOWER(SUBSTRING_INDEX(hodnota,'@',-1))) FROM kontakt_udaj WHERE organizacia_id=g.id AND druh='email') dom
  FROM organizacia g WHERE g.typ<>'stredna_skola'")->fetchAll(PDO::FETCH_UNIQUE);
$skr = ['uk' => 'univerzita komenskeho v bratislave', 'ukba' => 'univerzita komenskeho v bratislave', 'stu' => 'slovenska technicka univerzita v bratislave', 'ukf' => 'univerzita konstantina filozofa v nitre',
  'umb' => 'univerzita mateja bela v banskej bystrici', 'upjs' => 'univerzita pavla jozefa safarika v kosiciach', 'tuke' => 'technicka univerzita v kosiciach', 'uniza' => 'zilinska univerzita v ziline', 'zu' => 'zilinska univerzita v ziline',
  'euba' => 'ekonomicka univerzita v bratislave', 'spu' => 'slovenska polnohospodarska univerzita v nitre', 'tuzvo' => 'technicka univerzita vo zvolene', 'tnuad' => 'trencianska univerzita alexandra dubceka v trencine',
  'ucm' => 'univerzita sv cyrila a metoda v trnave', 'truni' => 'trnavska univerzita v trnave', 'ku' => 'katolicka univerzita v ruzomberku', 'muni' => 'masarykova univerzita', 'vut' => 'vysoke uceni technicke v brne',
  'vsb' => 'vsb technicka univerzita ostrava', 'utb' => 'univerzita tomase bati ve zline', 'upol' => 'univerzita palackeho v olomouci', 'unipo' => 'presovska univerzita v presove', 'pu' => 'presovska univerzita v presove',
  'szu' => 'slovenska zdravotnicka univerzita v bratislave', 'vse' => 'vysoka skola ekonomicka v praze', 'cvut' => 'ceske vysoke uceni technicke v praze', 'vscht' => 'vysoka skola chemicko technologicka v praze'];
$fak = fn($k) => (bool)preg_match('~fakult[ay]\b|fakultn|\bustav\b|katedr|institut|rektorat~', $k);
$base = function ($d) { $p = explode('.', trim($d)); return count($p) >= 2 ? $p[count($p) - 2] . '.' . $p[count($p) - 1] : ''; };
$dom = fn($d) => in_array($d, ['gmail.com', 'centrum.sk', 'azet.sk', 'zoznam.sk', 'post.sk', 'seznam.cz', 'outlook.com', 'yahoo.com'], true) ? '' : $d;

// univerzity: kľúč názvu a ich e‑mailové domény
$U = []; $D = [];
foreach ($org as $id => $o) {
  $k = nazov_kluc($o['nazov']);
  if ($o['typ'] !== 'vysoka_skola' || $o['nadradena_id'] || $fak($k)) continue;
  $k = trim(preg_replace('~\b(rektorat|cela univerzita)\b~', '', $k)); $U[$id] = $skr[$k] ?? $k;
  foreach (array_filter(explode(',', (string)$o['dom'])) as $d) if ($b = $dom($base($d))) $D[$b][$id] = true;
}
$Usel = array_map(fn($id) => $org[$id]['nazov'], array_keys($U)); $Usel = array_combine(array_keys($U), $Usel); asort($Usel);

$rows = [];
foreach ($org as $id => $o) {
  if ($o['nadradena_id'] || isset($U[$id]) || in_array($id, $ign, true)) continue;
  $k = nazov_kluc($o['nazov']);
  if ($o['typ'] !== 'fakulta' && !$fak($k)) continue;
  $sug = null; $why = '';
  // 1) názov fakulty obsahuje celý názov univerzity
  $best = null;
  foreach ($U as $uid => $uk) { $kr = preg_replace('~ (v|vo|ve) [a-z]+$~', '', $uk);
    foreach ([[$uk, 1], [$kr, 0]] as [$kk, $full]) if (strlen($kk) >= 12 && str_word_count($kk) >= 2 && str_contains(" $k ", " $kk ")) { $sc = [$full, strlen($kk), $org[$uid]['obj']]; if (!$best || $sc > $best) { $best = $sc; $sug = $uid; $why = 'názov'; } }
    // skrátený kľúč („technicka univerzita“) nesmie byť len všeobecné slovo
  }
  if ($sug && $best[0] === 0) { $n2 = 0; foreach ($U as $uk) if (preg_replace('~ (v|vo|ve) [a-z]+$~', '', $uk) === preg_replace('~ (v|vo|ve) [a-z]+$~', '', $U[$sug])) $n2++; if ($n2 > 1 && count(array_unique(array_map(fn($i) => $U[$i], array_keys(array_filter($U, fn($uk) => preg_replace('~ (v|vo|ve) [a-z]+$~', '', $uk) === preg_replace('~ (v|vo|ve) [a-z]+$~', '', $U[$sug]))))) ) > 1) { $sug = null; $why = ''; } }
  // 2) skratka v názve (STU, UK, TUZVO…)
  if (!$sug) foreach (explode(' ', $k) as $t) if (isset($skr[$t])) { $uid = array_search($skr[$t], $U, true); if ($uid) { $sug = $uid; $why = 'skratka ' . strtoupper($t); break; } }
  // 3) e‑mailová doména (fm.uniba.sk → uniba.sk)
  if (!$sug) foreach (array_filter(explode(',', (string)$o['dom'])) as $d) { $b = $dom($base($d)); if ($b && isset($D[$b]) && count($D[$b]) === 1) { $sug = array_key_first($D[$b]); $why = 'e‑mail @' . $b; break; } }
  $rows[] = ['id' => $id, 'o' => $o, 'sug' => $sug, 'why' => $why, 'ist' => $sug && $fak($k)];
}
usort($rows, fn($a, $b) => [!$a['sug'], $a['sug'] ? $org[$a['sug']]['nazov'] : '', $a['o']['nazov']] <=> [!$b['sug'], $b['sug'] ? $org[$b['sug']]['nazov'] : '', $b['o']['nazov']]);
$hotovo = (int)q("SELECT COUNT(*) FROM organizacia WHERE nadradena_id IS NOT NULL")->fetchColumn();
$navrh = count(array_filter($rows, fn($r) => $r['sug']));
layout_top('Fakulty → univerzity', 'klienti', '<a href="' . url('klienti') . '">Klienti</a> / Priradenie fakúlt pod univerzitu', btn('Späť na klientov', url('klienti')));
?>
<p class="muted" style="margin:-6px 0 14px;max-width:900px">Fakulta sa so svojou univerzitou <b>nezlučuje</b> – ostane jej história aj kontakty, len sa „zavesí“ pod univerzitu. Keď potom príde univerzita, jej fakulty sa už nerátajú medzi „Neprišli“. Návrhov: <b><?= $navrh ?></b> z <?= count($rows) ?> · už priradených: <?= $hotovo ?>.
Skontrolujte univerzitu v každom riadku (dá sa zmeniť), odškrtnite, čo nechcete, a kliknite <b>Uložiť označené</b>. „Objednáva samostatne“ zaškrtnite pri fakulte, ktorá si aj naďalej objednáva sama.</p>
<form method="post"><?= csrf_field() ?>
<section class="card" style="padding:0"><div class="tw" style="margin:0"><table>
<tr><th style="width:1%"><input type="checkbox" checked onclick="document.querySelectorAll('.fk-ok').forEach(c=>{if(!c.disabled)c.checked=this.checked})" title="Označiť všetko"></th><th>Fakulta / súčasť</th><th>Patrí pod univerzitu</th><th>Prečo</th><th title="Fakulta si objednáva sama, nie cez univerzitu">Objednáva samostatne</th></tr>
<?php foreach ($rows as $r): $o = $r['o']; ?><tr>
<td><input type="checkbox" class="fk-ok" name="f[<?= $r['id'] ?>][ok]" value="1"<?= $r['ist'] ? ' checked' : '' ?>></td>
<td><a href="<?= url('klient', ['id' => $r['id']]) ?>"><b><?= e($o['nazov']) ?></b></a><div class="muted" style="font-size:11.5px"><?= (int)$o['obj'] ?> obj.<?= $o['roky'] ? ' · ' . e($o['roky']) : '' ?></div></td>
<td><select name="f[<?= $r['id'] ?>][u]" style="min-width:300px" onchange="this.closest('tr').querySelector('.fk-ok').checked=this.value!==''"><option value="">– vyberte –</option><option value="-1">✕ nepatrí pod univerzitu (už neponúkať)</option><?= select_opts($Usel, $r['sug']) ?></select></td>
<td><?= $r['sug'] && !$r['ist'] ? '<span class="chip" style="background:#FBF1DC;color:#7A5410">skontrolujte – nevyzerá ako fakulta</span>' : ($r['why'] ? '<span class="chip" style="background:' . ($r['why'] === 'názov' ? '#E3F2E8;color:#22663E' : '#E6EEF9;color:#24508A') . '">' . e($r['why']) . '</span>' : '<span class="muted">nenašiel som</span>') ?></td>
<td style="text-align:center"><input type="checkbox" name="f[<?= $r['id'] ?>][s]" value="1"></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted" style="padding:16px">Všetky fakulty sú priradené pod svoju univerzitu. 👍</td></tr><?php endif; ?>
</table></div></section>
<?php if ($rows): ?><div style="position:sticky;bottom:0;background:var(--bg,#F5F7FA);padding:12px 0"><button class="btn pri">Uložiť označené</button></div><?php endif; ?></form>
<?php layout_bottom();
