<?php
$r = rocnik_aktualny();
$trzby = (float)q("SELECT COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id JOIN podujatie p ON p.id=o.podujatie_id WHERE o.stav<>'zrusena' AND p.rocnik=?", [$r])->fetchColumn();
$naklady = (float)q("SELECT COALESCE(SUM(n.cena_bez_dph),0) FROM naklad n JOIN podujatie p ON p.id=n.podujatie_id WHERE n.plan=0 AND p.rocnik=?", [$r])->fetchColumn();
$nove = q("SELECT COUNT(*) FROM objednavka WHERE zdroj<>'import' AND vytvorene >= NOW() - INTERVAL 7 DAY")->fetchColumn();
$nezapl = q("SELECT COUNT(*) c, COALESCE(SUM(suma_s_dph),0) s FROM faktura WHERE zaplatena IS NULL AND cislo IS NOT NULL")->fetch();
$hod = (int)date('G'); $pozdrav = $hod < 10 ? 'Dobré ráno' : ($hod < 18 ? 'Dobrý deň' : 'Dobrý večer');
$dni = ['nedeľa', 'pondelok', 'utorok', 'streda', 'štvrtok', 'piatok', 'sobota'];
layout_top('Prehľad', 'prehlad', ucfirst($dni[(int)date('w')]) . ' ' . date('j. n. Y') . ' · ' . $pozdrav . ', ' . e(explode(' ', trim(user()['meno'] ?? ''))[0]) . ' · ročník ' . e($r), can('edit') ? btn('Nová objednávka', url('objednavka'), true) : '');
?>
<div class="grid">
<?php if (can('financie')): ?>
<section class="card kpi"><div class="l">Tržby ročníka (bez DPH)</div><div class="v"><?= eur($trzby) ?></div><div class="s">z nezrušených objednávok</div></section>
<section class="card kpi"><div class="l">Zisk ročníka (bez DPH)</div><div class="v" style="color:var(--b)"><?= eur($trzby - $naklady) ?></div><div class="s">náklady <?= eur($naklady) ?></div></section>
<a class="card kpi" href="<?= url('faktury', ['f' => 'neuhradene']) ?>#vystavene" title="Zobraziť zoznam nezaplatených faktúr"><div class="l">Nezaplatené faktúry</div><div class="v"><?= (int)$nezapl['c'] ?></div><div class="s"><?= eur($nezapl['s']) ?> s DPH · <span class="go">zobraziť zoznam</span></div></a>
<?php endif; ?>
<section class="card kpi"><div class="l">Nové objednávky (7 dní)</div><div class="v"><?= (int)$nove ?></div><div class="s"><a href="<?= url('objednavky', ['stav' => 'nova']) ?>">zobraziť nové</a></div></section>
</div>
<?php
// ---------- 1) Ako stoja projekty: tento ročník vs. minulý + vývoj za 5 ročníkov ----------
$rk = q("SELECT DISTINCT rocnik FROM podujatie WHERE rocnik <= ? ORDER BY rocnik DESC LIMIT 5", [$r])->fetchAll(PDO::FETCH_COLUMN);
$rk = array_reverse($rk); $rMin = $rk[count($rk) - 2] ?? null;
$hist = [];
foreach (q("SELECT pr.id, p.rocnik, COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) s, COUNT(DISTINCT o.id) n
  FROM projekt pr JOIN podujatie p ON p.projekt_id=pr.id JOIN objednavka o ON o.podujatie_id=p.id AND o.stav<>'zrusena'
  LEFT JOIN objednavka_polozka op ON op.objednavka_id=o.id GROUP BY pr.id, p.rocnik")->fetchAll() as $x) $hist[$x['id']][$x['rocnik']] = $x;
$proj = q("SELECT id, nazov projekt, farba FROM projekt WHERE aktivny=1 ORDER BY id")->fetchAll();
$riadky = [];
foreach ($proj as $x) {
  $teraz = (float)($hist[$x['id']][$r]['s'] ?? 0); $minule = $rMin ? (float)($hist[$x['id']][$rMin]['s'] ?? 0) : 0;
  if ($teraz <= 0 && $minule <= 0) continue;
  $riadky[] = $x + ['teraz' => $teraz, 'minule' => $minule, 'n' => (int)($hist[$x['id']][$r]['n'] ?? 0), 'nm' => (int)($rMin ? ($hist[$x['id']][$rMin]['n'] ?? 0) : 0)];
}
usort($riadky, fn($a, $b) => $b['teraz'] <=> $a['teraz']);
$mxP = max(1, ...array_map(fn($x) => max($x['teraz'], $x['minule']), $riadky ?: [['teraz' => 1, 'minule' => 1]]));
$spoluT = array_sum(array_column($riadky, 'teraz')); $spoluM = array_sum(array_column($riadky, 'minule'));
$pct = fn($t, $m) => $m > 0 ? (int)round(($t / $m - 1) * 100) : null;
$delta = function ($p) { if ($p === null) return '<span class="db-d n">nový</span>'; $c = $p >= 0 ? 'up' : 'dn'; return '<span class="db-d ' . $c . '">' . ($p >= 0 ? '▲ +' : '▼ ') . $p . ' %</span>'; };

if (can('financie')):
echo '<div class="cols db-top"><div class="w2">';
card_start('Ako stoja projekty · ' . $r, '<span class="muted" style="font-size:12px">plný = ' . e($r) . ' · svetlý = celý ' . e((string)$rMin) . '</span>'); ?>
<div class="db-sum"><div><span class="muted">Spolu <?= e($r) ?></span><b><?= eur($spoluT) ?></b></div><div><span class="muted">Celý <?= e((string)$rMin) ?></span><b class="m"><?= eur($spoluM) ?></b></div><div><span class="muted">Oproti minulému ročníku</span><?= $delta($pct($spoluT, $spoluM)) ?></div></div>
<div class="db-pj">
<?php foreach ($riadky as $x): $p = $pct($x['teraz'], $x['minule']); $mx5 = max(1, ...array_map(fn($y) => (float)($hist[$x['id']][$y]['s'] ?? 0), $rk)); ?>
<div class="db-row" title="<?= e($x['projekt']) ?>: <?= e($r) ?> = <?= eur($x['teraz']) ?> (<?= $x['n'] ?> obj.) · <?= e((string)$rMin) ?> = <?= eur($x['minule']) ?> (<?= $x['nm'] ?> obj.)">
 <div class="db-n"><?= proj_dot($x) ?><span class="muted"><?= $x['n'] ?> obj.</span></div>
 <div class="db-b"><i class="g" style="width:<?= round($x['minule'] / $mxP * 100, 1) ?>%;background:<?= e($x['farba']) ?>"></i><i style="width:<?= round($x['teraz'] / $mxP * 100, 1) ?>%;background:<?= e($x['farba']) ?>"></i></div>
 <div class="db-v"><b><?= eur($x['teraz']) ?></b><span class="muted"><?= eur($x['minule']) ?></span></div>
 <div class="db-dd"><?= $delta($p) ?></div>
 <div class="db-sp" aria-label="vývoj za ročníky"><?php foreach ($rk as $y): $v = (float)($hist[$x['id']][$y]['s'] ?? 0); ?><i title="<?= e($y) ?>: <?= eur($v) ?>" style="height:<?= max(2, round($v / $mx5 * 26)) ?>px;background:<?= e($x['farba']) ?>;opacity:<?= $y === $r ? 1 : .35 ?>"></i><?php endforeach; ?><span class="muted"><?= e(substr($rk[0], 2, 2)) ?>–<?= e(substr($r, 5, 2)) ?></span></div>
</div>
<?php endforeach; if (!$riadky) echo '<p class="muted">Zatiaľ žiadne tržby.</p>'; ?>
</div>
<?php card_end(); echo '</div><div class="db-side">';
// ---------- 1c) Odhad do konca ročníka ----------
// párujeme podujatia medzi ročníkmi podľa názvu bez roku (napr. „Kam na vysokú Nitra 2026“ ↔ „… 2027“, „Kam po strednej 09/2025“ ↔ „09/2026“)
$kluc = fn($n) => trim(preg_replace(['~(\d{2})/\d{4}~', '~\b(19|20)\d{2}\b~', '~\s+~'], ['$1', '', ' '], (string)$n));
$ev2 = q("SELECT p.nazov, p.rocnik, pr.nazov projekt, COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) s FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id
  LEFT JOIN objednavka o ON o.podujatie_id=p.id AND o.stav<>'zrusena' LEFT JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE p.rocnik IN (?, ?) GROUP BY p.id", [$r, (string)$rMin])->fetchAll();
$tento = []; $minuly = [];
foreach ($ev2 as $x) { $kk = $x['projekt'] . '|' . $kluc($x['nazov']); if ($x['rocnik'] === $r) $tento[$kk] = ($tento[$kk] ?? 0) + $x['s']; else $minuly[$kk] = ($minuly[$kk] ?? 0) + $x['s']; }
$caka = 0; $cakaN = 0; foreach ($minuly as $kk => $v) if ($v > 0 && empty($tento[$kk])) { $caka += $v; $cakaN++; }
$odhad = $spoluT + $caka; $po = $pct($odhad, $spoluM);
card_start('Odhad do konca ročníka');
echo '<div class="db-big">' . eur($odhad) . ' ' . $delta($po) . '</div>';
echo '<div class="db-stack"><i style="width:' . ($odhad > 0 ? round($spoluT / $odhad * 100, 1) : 0) . '%;background:#1D4ED8"></i><i style="width:' . ($odhad > 0 ? round($caka / $odhad * 100, 1) : 0) . '%;background:#9DB6E8"></i></div>';
echo '<div class="db-leg"><span><i style="background:#1D4ED8"></i>už máme <b>' . eur($spoluT) . '</b></span><span><i style="background:#9DB6E8"></i>ešte príde <b>' . eur($caka) . '</b></span></div>';
echo '<p class="muted" style="font-size:11.5px;margin:8px 0 0">Ak podujatia, ktoré minulý rok mali tržby a tento rok ešte nie (' . $cakaN . '), dopadnú rovnako ako v ' . e((string)$rMin) . '.</p>';
card_end();
// ---------- 1d) Noví klienti ----------
$fam = "IF(g.nadradena_id IS NOT NULL AND g.samostatne=0, g.nadradena_id, g.id)";
$nk = q("SELECT k.id, k.nazov, SUM(t.s) s FROM (SELECT $fam kid, SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) s FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id
  JOIN podujatie p ON p.id=o.podujatie_id AND p.rocnik=? JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.stav<>'zrusena' GROUP BY o.id) t JOIN organizacia k ON k.id=t.kid
  WHERE NOT EXISTS (SELECT 1 FROM objednavka o2 JOIN organizacia g ON g.id=o2.organizacia_id JOIN podujatie p2 ON p2.id=o2.podujatie_id WHERE $fam=t.kid AND o2.stav<>'zrusena' AND p2.rocnik < ?)
  GROUP BY k.id ORDER BY s DESC", [$r, $r])->fetchAll();
card_start('Noví klienti · ' . $r);
echo '<div class="db-big">' . count($nk) . ' <span class="muted" style="font-size:13px;font-weight:400">' . (count($nk) === 1 ? 'nový klient' : (count($nk) >= 2 && count($nk) <= 4 ? 'noví klienti' : 'nových klientov')) . ' · ' . eur(array_sum(array_column($nk, 's'))) . '</span></div>';
foreach (array_slice($nk, 0, 3) as $x) echo '<a class="db-li sm" href="' . url('klient', ['id' => $x['id']]) . '"><span class="t">' . e($x['nazov']) . '</span><b>' . eur($x['s']) . '</b></a>';
if (!$nk) echo '<p class="muted" style="margin:0">Zatiaľ žiadny úplne nový klient.</p>';
card_end(); echo '</div></div>';
// ---------- 1e) Najväčší klienti + Oplatí sa ozvať ----------
$top = q("SELECT k.id, k.nazov, SUM(t.s) s, COUNT(*) n FROM (SELECT IF(g.nadradena_id IS NOT NULL AND g.samostatne=0, g.nadradena_id, g.id) kid, SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) s
  FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id AND p.rocnik=? JOIN objednavka_polozka op ON op.objednavka_id=o.id
  WHERE o.stav<>'zrusena' GROUP BY o.id) t JOIN organizacia k ON k.id=t.kid GROUP BY k.id ORDER BY s DESC LIMIT 10", [$r])->fetchAll();
echo '<div class="cols db-top">';
echo '<div>'; card_start('Najväčší klienti · ' . $r, btn('Všetci', url('klienti')));
$mxT = max(1, ...array_map(fn($x) => (float)$x['s'], $top ?: [['s' => 1]]));
$kr = fn($v) => $v >= 1000 ? number_format($v / 1000, 1, ',', ' ') . ' tis.' : number_format($v, 0, ',', ' ');
if ($top) {
  echo '<div class="db-col">';
  foreach ($top as $i => $x) echo '<a class="c" href="' . url('klient', ['id' => $x['id']]) . '" title="' . e($x['nazov']) . ' · ' . eur($x['s']) . '"><span class="v">' . number_format((float)$x['s'], 2, ',', '&nbsp;') . '</span><span class="b"><i style="height:' . max(2, round($x['s'] / $mxT * 100)) . '%"></i></span><span class="r">' . ($i + 1) . '</span><span class="t">' . e($x['nazov']) . '</span></a>';
  echo '</div>';
  echo '<p class="muted" style="font-size:11.5px;margin:10px 0 0">Top 10 = ' . ($spoluT > 0 ? round(array_sum(array_column($top, 's')) / $spoluT * 100) : 0) . ' % tržieb ročníka. Sumy v € bez DPH. Fakulty sú započítané pod svoju univerzitu.</p>';
}
card_end(); echo '</div><div>';
// ---------- 1b) Oplatí sa ozvať: minulý ročník objednali, tento ešte nie ----------
$oz = $rMin ? q("SELECT g.id, g.nazov, SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) s, MAX(p.nazov) pod
  FROM organizacia g JOIN objednavka o ON o.organizacia_id=g.id AND o.stav<>'zrusena' JOIN podujatie p ON p.id=o.podujatie_id AND p.rocnik=?
  JOIN objednavka_polozka op ON op.objednavka_id=o.id
  WHERE NOT EXISTS (SELECT 1 FROM objednavka o2 JOIN podujatie p2 ON p2.id=o2.podujatie_id WHERE o2.organizacia_id=g.id AND o2.stav<>'zrusena' AND p2.rocnik=?)
    AND NOT (g.nadradena_id IS NOT NULL AND g.samostatne=0 AND EXISTS (SELECT 1 FROM objednavka o3 JOIN podujatie p3 ON p3.id=o3.podujatie_id WHERE o3.organizacia_id=g.nadradena_id AND o3.stav<>'zrusena' AND p3.rocnik=?))
  GROUP BY g.id HAVING s > 0 ORDER BY s DESC", [$rMin, $r, $r])->fetchAll() : [];
card_start('Oplatí sa ozvať', btn('Všetci', url('klienti')));
echo '<p class="muted" style="margin:-4px 0 10px;font-size:12.5px">Objednali v ' . e((string)$rMin) . ', v ' . e($r) . ' zatiaľ nie.</p>';
if ($oz) echo '<div class="db-pot"><span class="muted">Na stole je</span><b>' . eur(array_sum(array_column($oz, 's'))) . '</b><span class="muted">od ' . count($oz) . ' klientov z minulého roka</span></div>';
else echo '<p class="muted" style="margin:0">Všetci minuloroční klienti už objednali. 👏</p>';
foreach (array_slice($oz, 0, 4) as $x) echo '<a class="db-li" href="' . url('klient', ['id' => $x['id']]) . '"><span><span class="t">' . e($x['nazov']) . '</span><span class="muted">' . e($x['pod']) . '</span></span><b>' . eur($x['s']) . '</b></a>';
if (count($oz) > 4) echo '<a class="db-more" href="' . url('klienti') . '">+ ďalších ' . (count($oz) - 4) . '</a>';
card_end(); echo '</div></div>'; endif; ?>
<?php // ---------- 1f) Neuhradené faktúry – graf podľa toho, ako dlho sú po termíne ----------
if (can('financie')) {
  $nu = q("SELECT t.*, CASE WHEN t.termin IS NULL OR t.termin >= CURDATE() THEN 0 WHEN t.termin >= CURDATE() - INTERVAL 30 DAY THEN 1 WHEN t.termin >= CURDATE() - INTERVAL 90 DAY THEN 2 ELSE 3 END pas FROM (
    SELECT f.cislo, f.suma_s_dph, g.id gid, g.nazov, o.id oid, COALESCE(f.splatnost, f.vystavena + INTERVAL 14 DAY, COALESCE(p.datum, IF(p.nazov REGEXP '[0-9]{2}/[0-9]{4}', STR_TO_DATE(CONCAT('01/', REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}')), '%d/%m/%Y'), NULL)) + INTERVAL 14 DAY) termin
    FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE f.zaplatena IS NULL AND f.cislo IS NOT NULL) t")->fetchAll();
  $PAS = [['v splatnosti', '#9DB4D3'], ['1–30 dní po termíne', '#E9C46A'], ['31–90 dní po termíne', '#D99A3E'], ['viac ako 90 dní', '#8C5A2B']];
  $pp = array_fill(0, 4, [0, 0.0]); $kl = [];
  foreach ($nu as $x) { $pp[$x['pas']][0]++; $pp[$x['pas']][1] += (float)$x['suma_s_dph'];
    $k = &$kl[$x['gid']]; $k['nazov'] = $x['nazov']; $k['gid'] = $x['gid']; $k['s'] = ($k['s'] ?? 0) + (float)$x['suma_s_dph']; $k['n'] = ($k['n'] ?? 0) + 1; $k['pas'] = max($k['pas'] ?? 0, (int)$x['pas']); $k['cisla'][] = $x['cislo']; unset($k); }
  usort($kl, fn($a, $b) => $b['s'] <=> $a['s']);
  $spoluN = array_sum(array_column($pp, 1)); $sy = json_decode(nast('sf_sync', '{}'), true) ?: [];
  card_start('Neuhradené faktúry', btn('Zoznam', url('faktury', ['f' => 'neuhradene']) . '#vystavene'));
  if (!$nu) echo '<p class="muted" style="margin:0">Všetky faktúry sú uhradené.</p>';
  else {
    echo '<div style="display:flex;align-items:baseline;gap:10px;margin-bottom:10px"><b style="font-size:22px;font-variant-numeric:tabular-nums">' . eur($spoluN) . '</b><span class="muted">s DPH · ' . count($nu) . ' ' . (count($nu) === 1 ? 'faktúra' : (count($nu) < 5 ? 'faktúry' : 'faktúr')) . ' od ' . count($kl) . ' klientov</span></div>';
    echo '<div class="nu-stack">'; foreach ($pp as $i => [$n, $s]) if ($s > 0) echo '<i style="flex:' . round($s, 2) . ';background:' . $PAS[$i][1] . '" title="' . e($PAS[$i][0]) . ': ' . $n . ' · ' . eur($s) . '"></i>'; echo '</div>';
    echo '<div class="nu-leg">'; foreach ($pp as $i => [$n, $s]) echo '<span><i style="background:' . $PAS[$i][1] . '"></i>' . e($PAS[$i][0]) . ' <b>' . eur($s) . '</b> <span class="muted">(' . $n . ')</span></span>'; echo '</div>';
    $mx = max(1, $kl[0]['s']);
    echo '<div class="nu-bars">';
    foreach (array_slice($kl, 0, 12) as $x) echo '<a href="' . url('klient', ['id' => $x['gid']]) . '" title="' . e($x['nazov'] . ' · ' . implode(', ', $x['cisla'])) . '"><span class="t">' . e($x['nazov']) . '<span class="muted"> · ' . $x['n'] . ' ' . ($x['n'] === 1 ? 'faktúra' : ($x['n'] < 5 ? 'faktúry' : 'faktúr')) . '</span></span><span class="b"><i style="width:' . max(1.5, round($x['s'] / $mx * 100, 1)) . '%;background:' . $PAS[$x['pas']][1] . '"></i></span><b>' . eur($x['s']) . '</b></a>';
    echo '</div>';
    if (count($kl) > 12) echo '<a class="db-more" href="' . url('faktury', ['f' => 'neuhradene']) . '#vystavene">+ ďalších ' . (count($kl) - 12) . ' klientov</a>';
    echo '<p class="muted" style="font-size:11.5px;margin:10px 0 0">Farba stĺpca = najstaršia neuhradená faktúra klienta. ' . ($sy ? 'Platby zo SuperFaktúry načítané ' . e(date('j. n. H:i', strtotime($sy['cas']))) . '.' : 'Platby zo SuperFaktúry sa zatiaľ nenačítali.') . '</p>';
  }
  card_end();
} ?>
<div class="cols"><div class="w2">
<?php // ---------- 2) Posledné objednávky s dátumom ----------
card_start('Posledné objednávky', btn('Všetky', url('objednavky')));
$o = q("SELECT o.*, g.nazov org, p.nazov pod, pr.skratka, pr.farba, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id WHERE o.vytvorene <= NOW() AND (o.zdroj<>'import' OR p.rocnik >= ?) ORDER BY o.vytvorene DESC, o.id DESC LIMIT 10", [$r])->fetchAll();
$kedy = function ($d) { $t = strtotime(date('Y-m-d', strtotime($d))); $dn = (int)round((strtotime(date('Y-m-d')) - $t) / 86400); return $dn === 0 ? 'dnes' : ($dn === 1 ? 'včera' : date('j. n.', $t) . (date('Y', $t) !== date('Y') ? date(' Y', $t) : '')); }; ?>
<div class="tw"><table><tr><th>Prišla</th><th>Klient</th><th>Podujatie</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php foreach ($o as $x): ?><tr><td style="white-space:nowrap" title="<?= e(date('j. n. Y H:i', strtotime($x['vytvorene']))) ?><?= $x['zdroj'] === 'import' ? ' · dátum importu' : '' ?>"><?php if ($x['zdroj'] !== 'import'): ?><b style="font-weight:600"><?= e($kedy($x['vytvorene'])) ?></b> <span class="muted"><?= date('H:i', strtotime($x['vytvorene'])) ?></span><?php else: ?><span class="muted">import <?= date('j. n.', strtotime($x['vytvorene'])) ?></span><?php endif; ?></td><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>" style="color:var(--ink);font-weight:500;text-decoration:none"><?= e($x['org']) ?></a><div class="muted" style="font-size:12px"><?= e($x['cislo']) ?></div></td><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <span><?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT ~u', '', $x['pod'])) ?></span></td><?php if (can('financie')): ?><td class="r" style="white-space:nowrap"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr><?php endforeach; ?>
<?php if (!$o): ?><tr><td colspan="5" class="muted">Zatiaľ žiadne objednávky.</td></tr><?php endif; ?>
</table></div><p class="muted" style="font-size:11.5px;margin:10px 0 0">Pri objednávkach zo starého importu nepoznáme presný dátum príchodu, preto je pri nich „import“. Nové objednávky majú dátum aj čas.</p><?php card_end(); ?>
</div><div>
<?php // ---------- 3) Nezaplatené viac ako 15 dní po termíne ----------
if (can('financie')) {
  // termín úhrady: splatnosť; ak chýba, vystavenie + 14 dní; ak chýba aj to, dátum podujatia (pri časopise mesiac vydania) + 14 dní
  $nf = q("SELECT * FROM (SELECT f.cislo, f.suma_s_dph, g.nazov, o.id oid,
    COALESCE(f.splatnost, f.vystavena + INTERVAL 14 DAY, COALESCE(p.datum, IF(p.nazov REGEXP '[0-9]{2}/[0-9]{4}', STR_TO_DATE(CONCAT('01/', REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}')), '%d/%m/%Y'), NULL)) + INTERVAL 14 DAY) termin
    FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE f.zaplatena IS NULL) t
    WHERE t.termin < CURDATE() - INTERVAL 15 DAY ORDER BY t.termin")->fetchAll();
  card_start('Nezaplatené viac ako 15 dní', btn('Všetky', url('faktury', ['f' => 'neuhradene']) . '#vystavene'));
  if ($nf) echo '<div class="db-alert"><b>' . count($nf) . '</b> ' . (count($nf) === 1 ? 'faktúra' : (count($nf) < 5 ? 'faktúry' : 'faktúr')) . ' · <b>' . eur(array_sum(array_column($nf, 'suma_s_dph'))) . '</b> s DPH</div>';
  else echo '<p class="muted" style="margin:0">Nič nie je viac ako 15 dní po termíne. 👍</p>';
  foreach (array_slice($nf, 0, 7) as $x) { $dn = (int)floor((time() - strtotime($x['termin'])) / 86400);
    echo '<a class="db-li" href="' . url('objednavka', ['id' => $x['oid']]) . '"><span><span class="t">' . e($x['nazov']) . '</span><span class="muted">' . e($x['cislo'] ?: 'bez čísla') . ' · ' . $dn . ' dní po termíne</span></span><b>' . eur($x['suma_s_dph']) . '</b></a>'; }
  if (count($nf) > 7) echo '<a class="db-more" href="' . url('faktury', ['f' => 'neuhradene']) . '#vystavene">+ ďalších ' . (count($nf) - 7) . '</a>';
  echo '<p class="muted" style="font-size:11.5px;margin:10px 0 0">Kde faktúra nemá splatnosť, počítame 14 dní od podujatia.</p>';
  card_end();
}
// ---------- 4) Moje úlohy ----------
card_start('Moje úlohy', btn('Všetky', url('ulohy', ['ja' => 1])));
$mu = q('SELECT id, nazov, termin, automaticka FROM uloha WHERE hotovo IS NULL AND (pouzivatel_id=? OR pouzivatel_id IS NULL) ORDER BY termin IS NULL, termin LIMIT 8', [user()['id']])->fetchAll();
if (!$mu) echo '<p class="muted" style="margin:0">Žiadne otvorené úlohy.</p>';
foreach ($mu as $x) { $pz = $x['termin'] && $x['termin'] < date('Y-m-d'); $dnes = $x['termin'] === date('Y-m-d');
  echo '<div class="db-li"><span><span class="t">' . e($x['nazov']) . ($x['automaticka'] ? ' <span class="auto">auto</span>' : '') . '</span></span><span class="db-tag' . ($pz ? ' late' : ($dnes ? ' today' : '')) . '">' . ($pz ? 'mešká od ' . date('j. n.', strtotime($x['termin'])) : ($dnes ? 'dnes' : ($x['termin'] ? date('j. n.', strtotime($x['termin'])) : 'bez termínu'))) . '</span></div>'; }
card_end(); ?>
</div></div>
<?php layout_bottom();
