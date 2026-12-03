<?php
$id = (int)($_GET['id'] ?? 0);
$p = q('SELECT p.*, pr.nazov projekt, pr.farba, pr.skratka FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id WHERE p.id=?', [$id])->fetch();
if (!$p) go('podujatia');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'naklad') {
    $kat = in_array(post('kategoria'), KATEGORIE, true) ? post('kategoria') : 'ine';
    q('INSERT INTO naklad (podujatie_id,polozka,kategoria,cena_bez_dph,sadzba_dph,dodavatel,doklad,zaplatene,plan) VALUES (?,?,?,?,?,?,?,?,?)',
      [$id, post('polozka'), $kat, num(post('cena')), num(post('sadzba', '23')), post('dodavatel') ?: null, post('doklad') ?: null, post('zaplatene') ? 1 : 0, post('plan') ? 1 : 0]);
    log_akcia('podujatie', $id, 'náklad pridaný', post('polozka')); flash('Náklad pridaný.');
  }
  if ($a === 'zmaz_naklad') { q('DELETE FROM naklad WHERE id=? AND podujatie_id=?', [(int)post('nid'), $id]); log_akcia('podujatie', $id, 'náklad zmazaný'); flash('Náklad zmazaný.'); }
  if ($a === 'zaplatene') { q('UPDATE naklad SET zaplatene=1-zaplatene WHERE id=? AND podujatie_id=?', [(int)post('nid'), $id]); }
  go('podujatie', ['id' => $id, 'tab' => post('tab') ?: (in_array($a, ['naklad','zmaz_naklad','zaplatene'], true) ? 'naklady' : '')]);
}
$v = q('SELECT * FROM vysledok_podujatia WHERE id=?', [$id])->fetch();
$plan = (float)q('SELECT COALESCE(SUM(cena_bez_dph),0) FROM naklad WHERE podujatie_id=? AND plan=1', [$id])->fetchColumn();
$vyst = q("SELECT o.id,o.cislo,o.stav,o.stanok,g.nazov,g.pocet_vystavovatelov, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma,
  (SELECT COALESCE(MAX(pocet_vystavovatelov),0) FROM objednavka_polozka WHERE objednavka_id=o.id) pv, (SELECT SUM(velkost_m2) FROM objednavka_polozka WHERE objednavka_id=o.id AND velkost_m2 IS NOT NULL) m2 FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.podujatie_id=? AND o.stav<>'zrusena' ORDER BY g.nazov", [$id])->fetchAll();
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="vystavovatelia-' . $id . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Vystavovateľ', 'Stánok', 'Veľkosť m²', 'Počet vystavovateľov', 'Stav'], ';');
  foreach ($vyst as $x) fputcsv($o, [$x['nazov'], $x['stanok'], $x['m2'] === null ? '' : (float)$x['m2'], $x['pv'] ?: $x['pocet_vystavovatelov'], STAVY[$x['stav']]], ';'); exit;
}
$pocetVyst = array_sum(array_map(fn($x) => (int)($x['pv'] ?: $x['pocet_vystavovatelov']), $vyst));
$predane = count($vyst); $m2 = array_sum(array_map(fn($x) => (float)$x['m2'], $vyst)); $naklSpolu = (float)$v['naklady'] + $plan;
$priemer = $predane ? $v['prijmy'] / $predane : 0; $bod = $priemer > 0 ? (int)ceil($naklSpolu / $priemer) : null;
$tab = $_GET['tab'] ?? 'vystavovatelia'; if (!in_array($tab, ['vystavovatelia', 'naklady', 'upravit'], true)) $tab = 'vystavovatelia';
$n = can('financie') ? q('SELECT * FROM naklad WHERE podujatie_id=? ORDER BY plan, id', [$id])->fetchAll() : [];
$stavy = []; $zapl = 0; foreach ($vyst as $x) { $stavy[$x['stav']] = ($stavy[$x['stav']] ?? 0) + 1; if ($x['stav'] === 'zaplatena') $zapl += (float)$x['suma']; }
$maM2 = $m2 > 0; $maStanok = (bool)array_filter($vyst, fn($x) => trim((string)$x['stanok']) !== '');
$meta = druh_stitok($p['skratka'], $p['farba']) . ' <span>' . datum($p['datum']) . '</span>' . ($p['miesto'] ? ' · <span>' . e($p['miesto']) . '</span>' : ($p['mesto'] ? ' · <span>' . e($p['mesto']) . '</span>' : '')) . ($p['uzavierka'] ? ' · uzávierka ' . datum($p['uzavierka']) : '');
layout_top($p['nazov'], 'podujatia', '<a href="' . url('podujatia') . '">Podujatia</a> / ' . e($p['nazov']),
  btn('Export vystavovateľov', url('podujatie', ['id' => $id, 'export' => 1])) . (can('edit') ? btn('Nová objednávka', url('objednavka', ['pod' => $id]), true) : ''));
$m2t = rtrim(rtrim(number_format($m2, 1, ',', ' '), '0'), ','); ?>
<div style="display:flex;align-items:center;gap:8px;margin:-6px 0 14px;color:var(--mut);font-size:13px"><?= $meta ?></div>
<div class="grid">
<section class="card kpi"><div class="l">Vystavovatelia</div><div class="v"><?= $predane ?><?= $p['kapacita'] ? ' <small style="font-size:13px;color:var(--mut);font-weight:400">/ ' . (int)$p['kapacita'] . '</small>' : '' ?></div><div class="s"><?= $m2 ? 'predaná plocha ' . e($m2t) . ' m²' : 'objednávok' ?><?= $pocetVyst > $predane ? ' · ' . $pocetVyst . ' vystavovateľov spolu' : '' ?></div></section>
<?php if (can('financie')): ?><section class="card kpi"><div class="l">Príjmy bez DPH</div><div class="v"><?= eur($v['prijmy']) ?></div><div class="s">zaplatené <?= eur($zapl) ?></div></section>
<section class="card kpi"><div class="l">Náklady bez DPH</div><div class="v"><?= eur($naklSpolu) ?></div><div class="s"><?= $plan ? 'z toho plánované ' . eur($plan) : count($n) . ' položiek' ?></div></section>
<section class="card kpi"><div class="l">Výsledok</div><div class="v <?= $v['prijmy'] - $naklSpolu >= 0 ? 'plus' : 'minus' ?>"><?= eur($v['prijmy'] - $naklSpolu) ?></div><div class="s"><?= $v['prijmy'] > 0 ? 'marža ' . round(($v['prijmy'] - $naklSpolu) / $v['prijmy'] * 100) . ' %' : '' ?><?= $bod ? ' · v zisku od ' . $bod . '. objednávky' : '' ?></div></section><?php endif; ?>
</div>
<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px"><div class="tabs" style="margin:0">
<a href="<?= url('podujatie', ['id' => $id]) ?>" class="<?= $tab === 'vystavovatelia' ? 'on' : '' ?>">Vystavovatelia <?= $predane ?></a>
<?php if (can('financie')): ?><a href="<?= url('podujatie', ['id' => $id, 'tab' => 'naklady']) ?>" class="<?= $tab === 'naklady' ? 'on' : '' ?>">Náklady <?= count($n) ?></a><?php endif; ?>
<?php if (can('edit')): ?><a href="<?= url('podujatie', ['id' => $id, 'tab' => 'upravit']) ?>" class="<?= $tab === 'upravit' ? 'on' : '' ?>">Údaje podujatia</a><?php endif; ?></div>
<?php if ($tab === 'vystavovatelia' && $stavy): ?><div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;color:var(--mut)"><?php foreach (['zaplatena', 'fakturovana', 'potvrdena', 'nova'] as $st) if (!empty($stavy[$st])) echo chip($st) . ' <b style="margin-right:6px;color:var(--ink)">' . $stavy[$st] . '</b>'; ?></div><?php endif; ?></div>
<?php if ($tab === 'vystavovatelia'): ?><section class="card"><div class="tw"><table><tr><th>Klient</th><?php if ($maStanok): ?><th>Stánok</th><?php endif; ?><?php if ($maM2): ?><th class="r">m²</th><?php endif; ?><th class="r">Vyst.</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php foreach ($vyst as $x): ?><tr><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['nazov']) ?></a></td><?php if ($maStanok): ?><td><?= e($x['stanok']) ?></td><?php endif; ?><?php if ($maM2): ?><td class="r"><?= $x['m2'] ? e((float)$x['m2']) : '–' ?></td><?php endif; ?><td class="r"><?= (int)($x['pv'] ?: $x['pocet_vystavovatelov']) ?></td><?php if (can('financie')): ?><td class="r"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr><?php endforeach; ?>
<?php if (!$vyst): ?><tr><td colspan="6" class="muted">Zatiaľ žiadna objednávka. <a href="<?= url('objednavka', ['pod' => $id]) ?>">Pridať prvú</a></td></tr><?php else: ?>
<tr><th>Spolu <?= $predane ?></th><?php if ($maStanok): ?><th></th><?php endif; ?><?php if ($maM2): ?><th class="r"><?= e($m2t) ?></th><?php endif; ?><th class="r"><?= $pocetVyst ?></th><?php if (can('financie')): ?><th class="r"><?= eur($v['prijmy']) ?></th><?php endif; ?><th></th></tr><?php endif; ?></table></div></section>
<?php elseif ($tab === 'naklady' && can('financie')): ?><section class="card"><div class="tw"><table><tr><th>Položka</th><th>Kategória</th><th>Dodávateľ / doklad</th><th class="r">Bez DPH</th><th class="r">S DPH</th><th>Zaplatené</th><th></th></tr>
<?php $s = [0, 0]; foreach ($n as $x): $s[0] += $x['cena_bez_dph']; $s[1] += $x['cena_s_dph']; ?><tr><td><?= e($x['polozka']) ?><?= $x['plan'] ? ' <span class="chip" style="background:#FFF4DF;color:#7A5410">plán</span>' : '' ?></td><td><?= e(KAT_NAZOV[$x['kategoria']]) ?></td><td class="muted"><?= e(trim($x['dodavatel'] . ' · ' . $x['doklad'], ' ·')) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td><td class="r"><?= eur($x['cena_s_dph']) ?></td>
<td><?php if (can('edit')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="zaplatene"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm"><?= $x['zaplatene'] ? '✓ áno' : 'nie' ?></button></form><?php else: echo $x['zaplatene'] ? 'áno' : 'nie'; endif; ?></td>
<td class="r"><?php if (can('edit')): ?><form method="post" onsubmit="return confirm('Zmazať náklad?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_naklad"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm" title="Zmazať">×</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$n): ?><tr><td colspan="7" class="muted">Zatiaľ žiadne náklady.</td></tr><?php endif; ?>
<tr><th>Spolu</th><th></th><th></th><th class="r"><?= eur($s[0]) ?></th><th class="r"><?= eur($s[1]) ?></th><th colspan="2"></th></tr></table></div>
<?php if (can('edit')): ?><form method="post" style="display:grid;grid-template-columns:2fr 1.2fr .9fr .5fr 1.3fr .9fr auto auto auto;gap:8px;align-items:end;margin-top:14px;padding-top:14px;border-top:1px solid var(--line)"><?= csrf_field() ?><input type="hidden" name="akcia" value="naklad">
<label class="fl" style="margin:0;min-width:0">Nový náklad<input name="polozka" required placeholder="napr. prenájom sály"></label><label class="fl" style="margin:0;min-width:0">Kategória<select name="kategoria"><?= select_opts(KAT_NAZOV, '') ?></select></label>
<label class="fl" style="margin:0;min-width:0">Bez DPH €<input name="cena" required inputmode="decimal"></label><label class="fl" style="margin:0;min-width:0">DPH %<input name="sadzba" value="23" inputmode="decimal"></label>
<label class="fl" style="margin:0;min-width:0">Dodávateľ<input name="dodavatel"></label><label class="fl" style="margin:0;min-width:0">Doklad<input name="doklad"></label>
<label style="display:flex;gap:4px;align-items:center;font-size:12.5px;height:32px"><input type="checkbox" name="zaplatene" value="1"> zaplatené</label><label style="display:flex;gap:4px;align-items:center;font-size:12.5px;height:32px"><input type="checkbox" name="plan" value="1"> len plán</label>
<button class="btn pri">Pridať</button></form><?php endif; ?></section>
<?php elseif ($tab === 'upravit' && can('edit')): $projekty = q('SELECT id,nazov FROM projekt ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR); ?><section class="card">
<form method="post" action="<?= url('podujatia') ?>" class="f"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
<label class="fl w">Názov<input name="nazov" value="<?= e($p['nazov']) ?>"></label><label class="fl">Projekt<select name="projekt_id"><?= select_opts($projekty, $p['projekt_id']) ?></select></label><label class="fl">Ročník<input name="rocnik" value="<?= e($p['rocnik']) ?>"></label>
<label class="fl">Druh<select name="druh"><?= select_opts(['podujatie' => 'podujatie', 'cislo_casopisu' => 'číslo časopisu'], $p['druh']) ?></select></label>
<label class="fl">Dátum<input type="date" name="datum" value="<?= e($p['datum']) ?>"></label><label class="fl">Uzávierka<input type="date" name="uzavierka" value="<?= e($p['uzavierka']) ?>"></label>
<label class="fl">Mesto<input name="mesto" value="<?= e($p['mesto']) ?>"></label><label class="fl">Kraj<select name="kraj_id"><option value="">–</option><?= select_opts(q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR), $p['kraj_id']) ?></select></label>
<label class="fl">Miesto konania<input name="miesto" value="<?= e($p['miesto']) ?>"></label><label class="fl">Kapacita (počet stánkov)<input type="number" name="kapacita" value="<?= e($p['kapacita']) ?>"></label>
<div style="flex-basis:100%"><button class="btn pri">Uložiť</button></div></form></section>
<?php endif;
layout_bottom();
