<?php
$h = trim((string)($_GET['h'] ?? '')); $typ = $_GET['typ'] ?? ''; $f = $_GET['f'] ?? ''; $sort = $_GET['sort'] ?? 'trzby';
$cur = rocnik_aktualny(); [$cy] = explode('/', $cur); $prev = ((int)$cy - 1) . '/' . substr((string)$cy, 2);
$roky = []; for ($y = (int)$cy - 4; $y <= (int)$cy; $y++) $roky[] = $y . '/' . substr((string)($y + 1), 2);

// všetky organizácie (bez stredných škôl) + štatistiky z objednávok
$org = q("SELECT g.id, g.nazov, g.typ, g.mesto, g.ico, g.nadradena_id, g.samostatne,
 (SELECT meno FROM kontakt WHERE organizacia_id=g.id ORDER BY id LIMIT 1) kontakt,
 (SELECT hodnota FROM kontakt_udaj u WHERE u.organizacia_id=g.id AND u.druh='email' ORDER BY u.kontakt_id IS NULL, u.kontakt_id, u.id LIMIT 1) email,
 (SELECT hodnota FROM kontakt_udaj u WHERE u.organizacia_id=g.id AND u.druh='telefon' ORDER BY u.kontakt_id IS NULL, u.kontakt_id, u.id LIMIT 1) telefon
 FROM organizacia g WHERE g.typ<>'stredna_skola'")->fetchAll(PDO::FETCH_UNIQUE);
$st = q("SELECT o.organizacia_id oid, p.rocnik, pr.skratka, pr.farba, p.nazov, p.datum, p.id pid,
 COALESCE((SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id),0) suma
 FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id WHERE o.stav NOT IN ('zrusena','stornovana','zaujem')")->fetchAll();
foreach ($org as &$g) $g += ['obj' => 0, 'trzby' => 0, 'trzby_cur' => 0, 'roky' => [], 'proj' => [], 'last' => null];
unset($g);
foreach ($st as $s) {
  if (!isset($org[$s['oid']])) continue; $g = &$org[$s['oid']];
  $g['obj']++; $g['trzby'] += $s['suma']; if ($s['rocnik'] === $cur) $g['trzby_cur'] += $s['suma'];
  $g['roky'][$s['rocnik']] = ($g['roky'][$s['rocnik']] ?? 0) + 1;
  $g['proj'][$s['skratka']] ??= ['n' => 0, 'farba' => $s['farba']]; $g['proj'][$s['skratka']]['n']++;
  $kl = ($s['rocnik'] ?? '') . ($s['datum'] ?? '');
  if (!$g['last'] || $kl > $g['last']['k']) $g['last'] = ['k' => $kl, 'nazov' => $s['nazov'], 'datum' => $s['datum'], 'pid' => $s['pid'], 'rocnik' => $s['rocnik']];
  unset($g);
}
$stav0 = fn($g) => isset($g['roky'][$cur]) ? (isset($g['roky'][$prev]) || array_filter(array_keys($g['roky']), fn($r) => $r < $cur) ? 'aktivni' : 'novi') : (isset($g['roky'][$prev]) ? 'neprisli' : ($g['obj'] ? 'starsi' : 'bez'));
// fakulta pod univerzitou: ak univerzita v tomto ročníku prišla, fakulta sa neráta medzi „Neprišli“
$stav = function ($g) use ($stav0, $org, $cur) { $s = $stav0($g); if ($s === 'neprisli' && $g['nadradena_id'] && !$g['samostatne'] && isset($org[$g['nadradena_id']]['roky'][$cur])) return 'cez'; return $s; };
$poc = ['vsetci' => count($org), 'aktivni' => 0, 'novi' => 0, 'neprisli' => 0, 'bez' => 0];
foreach ($org as $g) { $s = $stav($g); if ($s === 'aktivni' || $s === 'novi') $poc['aktivni']++; if ($s === 'novi') $poc['novi']++; if ($s === 'neprisli') $poc['neprisli']++; if ($s === 'bez') $poc['bez']++; }
$typPoc = array_count_values(array_column($org, 'typ'));

// filtre
$rows = array_filter($org, function ($g) use ($h, $typ, $f, $stav) {
  if ($typ !== '' && $g['typ'] !== $typ) return false;
  $s = $stav($g);
  if ($f === 'aktivni' && !in_array($s, ['aktivni', 'novi'], true)) return false;
  if ($f === 'novi' && $s !== 'novi') return false;
  if ($f === 'neprisli' && $s !== 'neprisli') return false;
  if ($f === 'bez' && $s !== 'bez') return false;
  if ($h !== '') { $x = mb_strtolower($h); if (!str_contains(mb_strtolower($g['nazov'] . ' ' . $g['ico'] . ' ' . $g['kontakt'] . ' ' . $g['email'] . ' ' . $g['mesto']), $x)) return false; }
  return true;
});
uasort($rows, match ($sort) {
  'nazov' => fn($a, $b) => strcoll($a['nazov'], $b['nazov']),
  'naposledy' => fn($a, $b) => strcmp($b['last']['k'] ?? '', $a['last']['k'] ?? ''),
  default => fn($a, $b) => $b['trzby'] <=> $a['trzby'] ?: strcoll($a['nazov'], $b['nazov']),
});
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="klienti.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Názov', 'Typ', 'Mesto', 'IČO', 'Kontakt', 'E-mail', 'Telefón', 'Ročníky', 'Naposledy', 'Objednávky', 'Tržby bez DPH spolu', "Tržby $cur"], ';');
  foreach ($rows as $r) fputcsv($o, [$r['nazov'], TYPY_ORG[$r['typ']], $r['mesto'], $r['ico'], $r['kontakt'], $r['email'], $r['telefon'], implode(', ', array_keys($r['roky'])), $r['last']['nazov'] ?? '', $r['obj'], number_format((float)$r['trzby'], 2, ',', ''), number_format((float)$r['trzby_cur'], 2, ',', '')], ';'); exit;
}
$u = fn(array $ch) => url('klienti', array_filter(array_merge(['h' => $h, 'typ' => $typ, 'f' => $f, 'sort' => $sort === 'trzby' ? '' : $sort], $ch), fn($v) => $v !== '' && $v !== null));
$AV = ['vysoka_skola' => ['#E6EEF9', '#24508A'], 'fakulta' => ['#EEEDFE', '#3C3489'], 'firma' => ['#FBF1DC', '#7A5410'], 'institucia' => ['#E3F2E8', '#22663E'], 'ina' => ['#EEF0F1', '#55606A']];
$ini = function ($n) { $w = preg_split('~[\s,.\-–()]+~u', preg_replace('~\b(s\.?\s?r\.?\s?o|a\.?\s?s|spol|v|vo|na|a|z|s)\b\.?~iu', '', $n), -1, PREG_SPLIT_NO_EMPTY); return mb_strtoupper(mb_substr($w[0] ?? $n, 0, 1) . mb_substr($w[1] ?? '', 0, 1)); };
layout_top('Klienti', 'klienti', 'Vysoké školy, fakulty, firmy a inštitúcie', (can('edit') ? btn('Fakulty → univerzity', url('fakulty')) . btn('Zlúčiť duplikáty', url('duplikaty')) : '') . btn('Excel (CSV)', $u(['export' => 1])) . (can('edit') ? btn('+ Nový klient', url('klient'), true) : ''));
?>
<div class="kl-kpi">
<?php foreach ([['', 'Všetci klienti', $poc['vsetci'], 'v CRM'], ['aktivni', 'Aktívni ' . $cur, $poc['aktivni'], 'majú objednávku v tomto ročníku'], ['novi', 'Noví ' . $cur, $poc['novi'], 'prvýkrát s nami'], ['neprisli', 'Neprišli ' . $cur, $poc['neprisli'], "boli $prev – tip na obvolanie"]] as [$k, $t, $n, $s]): ?>
<a class="kl-k<?= $f === $k ? ' on' : '' ?><?= $k === 'neprisli' ? ' warn' : '' ?>" href="<?= $u(['f' => $k]) ?>"><span class="l"><?= e($t) ?></span><span class="v"><?= $n ?></span><span class="s"><?= e($s) ?></span></a>
<?php endforeach; ?></div>

<div class="kl-bar">
<form method="get" class="kl-search"><input type="hidden" name="p" value="klienti"><?php foreach (['typ' => $typ, 'f' => $f, 'sort' => $sort === 'trzby' ? '' : $sort] as $k => $v) if ($v !== '') echo '<input type="hidden" name="' . $k . '" value="' . e($v) . '">'; ?>
<?= ikona('search', 15) ?><input name="h" value="<?= e($h) ?>" placeholder="Hľadať názov, IČO, kontakt, e‑mail, mesto…" autocomplete="off"></form>
<div class="tabs" style="margin:0"><a href="<?= $u(['typ' => '']) ?>" class="<?= $typ === '' ? 'on' : '' ?>">Všetky typy</a><?php foreach (['vysoka_skola' => 'Vysoké školy', 'fakulta' => 'Fakulty', 'firma' => 'Firmy', 'institucia' => 'Inštitúcie'] as $k => $t) echo '<a href="' . $u(['typ' => $k]) . '" class="' . ($typ === $k ? 'on' : '') . '">' . $t . ' <span class="muted">' . (int)($typPoc[$k] ?? 0) . '</span></a>'; ?></div>
<label class="kl-sort">Zoradiť <select onchange="location=this.value"><?php foreach (['trzby' => 'podľa tržieb', 'nazov' => 'podľa názvu', 'naposledy' => 'podľa poslednej účasti'] as $k => $t) echo '<option value="' . e($u(['sort' => $k === 'trzby' ? '' : $k])) . '"' . ($sort === $k ? ' selected' : '') . '>' . $t . '</option>'; ?></select></label>
</div>

<section class="card" style="padding:0;overflow:hidden"><div class="tw" style="margin:0"><table class="kl">
<tr><th>Klient</th><th>Kontakt</th><th title="Zelená = klient mal v danom ročníku objednávku">Bol v ročníkoch</th><th>Projekty</th><th>Naposledy</th><?php if (can('financie')): ?><th class="r">Tržby spolu</th><?php endif; ?><th></th></tr>
<?php foreach (array_slice($rows, 0, 400, true) as $id => $r): [$bg, $fg] = $AV[$r['typ']] ?? $AV['ina']; ?><tr>
<td><a class="kl-n" href="<?= url('klient', ['id' => $id]) ?>"><span class="kl-av" style="background:<?= $bg ?>;color:<?= $fg ?>"><?= e($ini($r['nazov'])) ?></span><span><b><?= e($r['nazov']) ?></b><small><?= e(TYPY_ORG[$r['typ']]) ?><?= $r['mesto'] ? ' · ' . e($r['mesto']) : '' ?><?php if ($r['nadradena_id'] && isset($org[$r['nadradena_id']])): ?> · <?= $stav($r) === 'cez' ? 'prišla v rámci ' : 'patrí pod ' ?><?= e($org[$r['nadradena_id']]['nazov']) ?><?php endif; ?></small></span></a></td>
<td class="kl-c kl-kt"><?php if ($r['kontakt'] || $r['email'] || $r['telefon']): ?><span><?= e($r['kontakt'] ?: '—') ?><?php if ($r['telefon']): ?> · <a href="tel:<?= e(preg_replace('~[^\d+]~', '', $r['telefon'])) ?>" class="tel"><?= e($r['telefon']) ?></a><?php endif; ?></span><?php if ($r['email']): ?><small><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></small><?php endif; ?><?php else: ?><span class="muted">bez kontaktu</span><?php endif; ?></td>
<td><span class="rk-p sm"><?php foreach ($roky as $rk) echo '<i class="' . (isset($r['roky'][$rk]) ? 'on' : '') . '" title="Ročník ' . e($rk) . (isset($r['roky'][$rk]) ? ': ' . $r['roky'][$rk] . ' obj.' : ': nebol') . '">' . e(substr($rk, 2, 2)) . '</i>'; ?></span></td>
<td><span class="kl-pr"><?php foreach ($r['proj'] as $sk => $p) echo '<span style="background:' . e($p['farba']) . '1F;color:' . e($p['farba']) . '" title="' . e(['KNV' => 'Kam na vysokú', 'KPS' => 'Kam po strednej', 'JS' => 'JobSpoT', 'ID' => 'Interview Day'][$sk] ?? $sk) . ': ' . $p['n'] . ' objednávok">' . e(['JS' => 'JS'][$sk] ?? $sk) . ' ' . $p['n'] . '</span>'; ?></span></td>
<td class="kl-c"><?php if ($r['last']): ?><a href="<?= url('podujatie', ['id' => $r['last']['pid']]) ?>" style="color:var(--ink)"><?= e(preg_replace(['~^Kam na vysokú ~u', '~^Kam po strednej ~u', '~^Interview Day ~u'], ['KNV ', 'KPS ', 'ID '], $r['last']['nazov'])) ?></a><small><?= $r['last']['datum'] ? datum($r['last']['datum']) : e($r['last']['rocnik']) ?></small><?php else: ?><span class="muted">zatiaľ nič</span><?php endif; ?></td>
<?php if (can('financie')): ?><td class="r kl-c"><b><?= $r['trzby'] ? eur($r['trzby']) : '<span class="muted">–</span>' ?></b><small><?= $r['trzby_cur'] ? 'tento ročník ' . eur($r['trzby_cur']) : '' ?></small></td><?php endif; ?>
<td class="r"><a class="kl-ed" href="<?= url('klient', ['id' => $id]) ?>" title="Upraviť"><?= ikona('gear', 15) ?></a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted" style="padding:20px">Nič sa nenašlo. <a href="<?= url('klienti') ?>">Zrušiť filtre</a></td></tr><?php endif; ?>
</table></div></section>
<p class="muted" style="font-size:12px"><?= count($rows) > 400 ? 'Zobrazených prvých 400 z ' . count($rows) . ' – spresnite vyhľadávanie.' : 'Zobrazených ' . count($rows) . ' klientov.' ?> Stĺpec „Bol v ročníkoch“: čísla sú začiatky ročníkov (22 = 2022/23 … <?= e(substr($cur, 2, 2)) ?> = <?= e($cur) ?>), zelená = klient mal v tom ročníku objednávku, sivá = nebol.</p>
<script>(function(){var i=document.querySelector('.kl-search input[name=h]'),t;i.addEventListener('input',function(){clearTimeout(t);t=setTimeout(function(){i.form.submit()},450)});if(i.value){i.focus();i.setSelectionRange(i.value.length,i.value.length)}})();</script>
<?php layout_bottom();
