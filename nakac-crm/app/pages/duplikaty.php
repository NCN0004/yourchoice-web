<?php
need('edit');
// Návrhy na zlúčenie klientov s podobným názvom alebo rovnakým IČO
$ign = json_decode(nast('dup_ignorovat') ?: '[]', true) ?: [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = (int)post('a'); $b = (int)post('b');
  if (post('akcia') === 'zluc' && $a && $b) { $n = q('SELECT nazov FROM organizacia WHERE id=?', [$a])->fetchColumn(); if (zluc_klienta($a, $b)) flash('Zlúčené: „' . $n . '“ je teraz súčasťou „' . q('SELECT nazov FROM organizacia WHERE id=?', [$b])->fetchColumn() . '“.'); }
  if (post('akcia') === 'nie' && $a && $b) { $ign[] = min($a, $b) . '-' . max($a, $b); nast_uloz('dup_ignorovat', json_encode(array_values(array_unique($ign)))); flash('Dobre, túto dvojicu už nebudem navrhovať.'); }
  go('duplikaty');
}
$org = q("SELECT g.id, g.nazov, g.typ, g.ico, g.mesto, g.nadradena_id, (SELECT COUNT(*) FROM objednavka WHERE organizacia_id=g.id) obj,
  (SELECT GROUP_CONCAT(DISTINCT p.rocnik ORDER BY p.rocnik SEPARATOR ', ') FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.organizacia_id=g.id) roky
  FROM organizacia g WHERE g.typ<>'stredna_skola'")->fetchAll();
$skr = ['uk' => 'univerzita komenskeho v bratislave', 'ukba' => 'univerzita komenskeho v bratislave', 'stu' => 'slovenska technicka univerzita v bratislave', 'ukf' => 'univerzita konstantina filozofa v nitre',
  'umb' => 'univerzita mateja bela v banskej bystrici', 'upjs' => 'univerzita pavla jozefa safarika v kosiciach', 'tuke' => 'technicka univerzita v kosiciach', 'uniza' => 'zilinska univerzita v ziline', 'zu' => 'zilinska univerzita v ziline',
  'euba' => 'ekonomicka univerzita v bratislave', 'spu' => 'slovenska polnohospodarska univerzita v nitre', 'tuzvo' => 'technicka univerzita vo zvolene', 'tnuad' => 'trencianska univerzita alexandra dubceka v trencine',
  'ucm' => 'univerzita sv cyrila a metoda v trnave', 'truni' => 'trnavska univerzita v trnave', 'ku' => 'katolicka univerzita v ruzomberku', 'muni' => 'masarykova univerzita', 'vut' => 'vysoke uceni technicke v brne',
  'vsb' => 'vsb technicka univerzita ostrava', 'utb' => 'univerzita tomase bati ve zline', 'upol' => 'univerzita palackeho v olomouci', 'pevs' => 'paneuropska vysoka skola', 'vse' => 'vysoka skola ekonomicka v praze',
  'vsemba' => 'vysoka skola ekonomie a manazmentu v bratislave', 'aos' => 'akademia ozbrojenych sil gen m r stefanika', 'unipo' => 'presovska univerzita v presove', 'pu' => 'presovska univerzita v presove'];
$K = []; foreach ($org as $o) { $k = nazov_kluc($o['nazov']); $K[$o['id']] = $skr[$k] ?? $k; }
$fak = fn($s) => (bool)preg_match('~fakult|ustav|katedr|rektor|\\bff\\b|filozof~', $s);
$par = [];
$n = count($org);
for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
  $x = $org[$i]; $y = $org[$j]; $kx = $K[$x['id']]; $ky = $K[$y['id']]; $dovod = null;
  if ($x['nadradena_id'] == $y['id'] || $y['nadradena_id'] == $x['id'] || ($x['typ'] === 'fakulta') !== ($y['typ'] === 'fakulta')) continue; // fakulta a jej univerzita / fakulta a iný typ
  $ix = preg_replace('~\D~', '', (string)$x['ico']); $iy = preg_replace('~\D~', '', (string)$y['ico']);
  if ($ix !== '' && ltrim($ix, '0') === ltrim($iy, '0') && !$fak($kx) && !$fak($ky)) $dovod = 'rovnaké IČO';
  elseif ($kx === '' || $ky === '') continue;
  elseif ($kx === $ky) $dovod = 'rovnaký názov';
  elseif ($fak($kx) !== $fak($ky)) continue;
  elseif (strlen($kx) >= 6 && strlen($ky) >= 6 && (str_starts_with($kx, $ky . ' ') || str_starts_with($ky, $kx . ' ') || str_contains(' ' . $kx . ' ', ' ' . $ky . ' ') || str_contains(' ' . $ky . ' ', ' ' . $kx . ' '))) $dovod = 'jeden názov obsahuje druhý';
  else { $l = max(strlen($kx), strlen($ky)); if (!$fak($kx) && preg_replace('~\\D~', '', $kx) === preg_replace('~\\D~', '', $ky) && $l >= 8 && $l <= 255 && levenshtein($kx, $ky) / $l <= 0.15) $dovod = 'takmer rovnaký názov'; }
  if (!$dovod) continue;
  if (in_array(min($x['id'], $y['id']) . '-' . max($x['id'], $y['id']), $ign, true)) continue;
  // cieľ = ten s viac objednávkami, pri rovnosti dlhší (úplnejší) názov
  [$z, $c] = ($x['obj'] > $y['obj'] || ($x['obj'] == $y['obj'] && mb_strlen($x['nazov']) >= mb_strlen($y['nazov']))) ? [$y, $x] : [$x, $y];
  $par[] = ['z' => $z, 'c' => $c, 'd' => $dovod];
}
usort($par, fn($p, $q) => [$q['d'] === 'rovnaké IČO', $q['c']['obj'] + $q['z']['obj']] <=> [$p['d'] === 'rovnaké IČO', $p['c']['obj'] + $p['z']['obj']]);
layout_top('Duplicitní klienti', 'klienti', '<a href="' . url('klienti') . '">Klienti</a> / Návrhy na zlúčenie', btn('Späť na klientov', url('klienti')));
?>
<p class="muted" style="margin:-6px 0 14px">CRM našlo <b><?= count($par) ?></b> dvojíc, ktoré sú pravdepodobne ten istý klient. Pri každej skontrolujte a kliknite <b>Zlúčiť</b> (objednávky, kontakty a údaje sa presunú do klienta vpravo; ak je správny ten vľavo, kliknite najprv <b>→ ⇄</b> a strany sa vymenia) alebo <b>Nie sú to tí istí</b> (dvojica sa už nebude ponúkať). Fakulty sa s univerzitou nikdy nespájajú.</p>
<section class="card" style="padding:0"><div class="tw" style="margin:0"><table><tr><th>Zlúčiť tohto klienta…</th><th></th><th>…do tohto</th><th>Prečo</th><th></th></tr>
<?php foreach ($par as $p): $z = $p['z']; $c = $p['c']; ?><tr>
<td><a href="<?= url('klient', ['id' => $z['id']]) ?>"><b><?= e($z['nazov']) ?></b></a><div class="muted" style="font-size:11.5px"><?= (int)$z['obj'] ?> obj.<?= $z['roky'] ? ' · ' . e($z['roky']) : '' ?><?= $z['ico'] ? ' · IČO ' . e($z['ico']) : '' ?></div></td>
<td style="text-align:center"><button type="button" class="btn sm dup-sw" title="Vymeniť smer – zlúčiť doľava" onclick="dupSw(this)">→ ⇄</button></td>
<td><a href="<?= url('klient', ['id' => $c['id']]) ?>"><b><?= e($c['nazov']) ?></b></a><div class="muted" style="font-size:11.5px"><?= (int)$c['obj'] ?> obj.<?= $c['roky'] ? ' · ' . e($c['roky']) : '' ?><?= $c['ico'] ? ' · IČO ' . e($c['ico']) : '' ?></div></td>
<td><span class="chip" style="background:<?= $p['d'] === 'rovnaké IČO' ? '#E3F2E8;color:#22663E' : ($p['d'] === 'rovnaký názov' ? '#E6EEF9;color:#24508A' : '#FBF1DC;color:#7A5410') ?>"><?= e($p['d']) ?></span></td>
<td style="white-space:nowrap;text-align:right"><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="zluc"><input type="hidden" name="a" value="<?= $z['id'] ?>" class="da"><input type="hidden" name="b" value="<?= $c['id'] ?>" class="db"><button class="btn sm pri">Zlúčiť</button></form>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="nie"><input type="hidden" name="a" value="<?= $z['id'] ?>"><input type="hidden" name="b" value="<?= $c['id'] ?>"><button class="btn sm">Nie sú to tí istí</button></form></td></tr>
<?php endforeach; if (!$par): ?><tr><td colspan="5" class="muted" style="padding:16px">Žiadne podozrivé dvojice – klienti sú upratané. 👍</td></tr><?php endif; ?></table></div></section>
<script>function dupSw(b){var tr=b.closest('tr'),c=tr.children,t=c[0].innerHTML;c[0].innerHTML=c[2].innerHTML;c[2].innerHTML=t;var a=tr.querySelector('.da'),d=tr.querySelector('.db'),v=a.value;a.value=d.value;d.value=v;tr.style.background='#FFFBEB';setTimeout(function(){tr.style.background=''},600);}</script>
<?php layout_bottom();
