<?php
$id = (int)($_GET['id'] ?? 0);
$p = q('SELECT p.*, pr.nazov projekt, pr.farba FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id WHERE p.id=?', [$id])->fetch();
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
  go('podujatie', ['id' => $id]);
}
$v = q('SELECT * FROM vysledok_podujatia WHERE id=?', [$id])->fetch();
$plan = (float)q('SELECT COALESCE(SUM(cena_bez_dph),0) FROM naklad WHERE podujatie_id=? AND plan=1', [$id])->fetchColumn();
$vyst = q("SELECT o.id,o.cislo,o.stav,o.stanok,g.nazov,g.pocet_vystavovatelov, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma,
  (SELECT COALESCE(MAX(pocet_vystavovatelov),0) FROM objednavka_polozka WHERE objednavka_id=o.id) pv, (SELECT SUM(velkost_m2*mnozstvo) FROM objednavka_polozka WHERE objednavka_id=o.id AND velkost_m2 IS NOT NULL) m2 FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.podujatie_id=? AND o.stav<>'zrusena' ORDER BY g.nazov", [$id])->fetchAll();
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="vystavovatelia-' . $id . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Vystavovateľ', 'Stánok', 'Veľkosť m²', 'Počet vystavovateľov', 'Stav'], ';');
  foreach ($vyst as $x) fputcsv($o, [$x['nazov'], $x['stanok'], $x['m2'] === null ? '' : (float)$x['m2'], $x['pv'] ?: $x['pocet_vystavovatelov'], STAVY[$x['stav']]], ';'); exit;
}
$pocetVyst = array_sum(array_map(fn($x) => (int)($x['pv'] ?: $x['pocet_vystavovatelov']), $vyst));
$predane = count($vyst); $m2 = array_sum(array_map(fn($x) => (float)$x['m2'], $vyst)); $naklSpolu = (float)$v['naklady'] + $plan;
$priemer = $predane ? $v['prijmy'] / $predane : 0; $bod = $priemer > 0 ? (int)ceil($naklSpolu / $priemer) : null;
layout_top($p['nazov'], 'podujatia', '<a href="' . url('podujatia') . '">Podujatia</a> / ' . e($p['projekt']) . ' · ' . datum($p['datum']) . ($p['miesto'] ? ' · ' . e($p['miesto']) : '') . ($p['uzavierka'] ? ' · uzávierka ' . datum($p['uzavierka']) : ''),
  (can('edit') ? btn('Nová objednávka', url('objednavka', ['pod' => $id]), true) : '') . btn('Export vystavovateľov', url('podujatie', ['id' => $id, 'export' => 1])));
$pct = $p['kapacita'] ? min(100, round($predane / $p['kapacita'] * 100)) : 0; ?>
<div class="grid"><section class="card kpi"><div class="l">Obsadenosť</div><div class="v"><?= $predane ?> / <?= (int)$p['kapacita'] ?></div><div class="s"><?= $pct ?> % · predaná plocha <?= e(rtrim(rtrim(number_format($m2, 1, ',', ' '), '0'), ',')) ?> m²</div></section>
<section class="card kpi"><div class="l">Vystavovatelia (Gaudeamus)</div><div class="v"><?= $pocetVyst ?></div><div class="s">univerzita a každá fakulta zvlášť</div></section>
<?php if (can('financie')): ?><section class="card kpi"><div class="l">Príjmy bez DPH</div><div class="v"><?= eur($v['prijmy']) ?></div><div class="s">z objednávok</div></section>
<section class="card kpi"><div class="l">Náklady bez DPH</div><div class="v"><?= eur($v['naklady']) ?></div><div class="s"><?= $plan ? 'plus plánované ' . eur($plan) : 'skutočné' ?></div></section>
<section class="card kpi"><div class="l">Zisk / strata</div><div class="v <?= $v['zisk'] >= 0 ? 'plus' : 'minus' ?>"><?= eur($v['prijmy'] - $naklSpolu) ?></div><div class="s"><?= $v['prijmy'] > 0 ? 'marža ' . round(($v['prijmy'] - $naklSpolu) / $v['prijmy'] * 100) . ' %' : '' ?></div></section><?php endif; ?></div>
<div class="cols"><?php if (can('financie')): ?><div><?php card_start('Bod zvratu'); ?>
<?php if ($bod): ?><p>Pri priemernom príjme <b><?= eur($priemer) ?></b> na objednávku je podujatie v zisku od <b><?= $bod ?>. objednávky</b>. Predaných je <?= $predane ?><?= $p['kapacita'] ? ', do kapacity zostáva ' . max(0, $p['kapacita'] - $predane) : '' ?>.</p>
<div style="position:relative;margin-top:16px"><div class="bar" style="height:14px"><i style="width:<?= $pct ?>%"></i></div><?php if ($p['kapacita']): ?><div style="position:absolute;left:<?= min(100, round($bod / $p['kapacita'] * 100)) ?>%;top:-6px;height:26px;border-left:3px solid var(--a)"></div><?php endif; ?></div>
<?php else: ?><p class="muted">Bod zvratu sa ukáže po prvej objednávke a zadaní nákladov.</p><?php endif; card_end(); ?></div><?php endif; ?>
<div class="w2"><?php card_start('Vystavovatelia / inzerenti'); ?><div class="tw"><table><tr><th>Klient</th><th>Stánok</th><th class="r">m²</th><th class="r">Vyst.</th><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php foreach ($vyst as $x): ?><tr><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['nazov']) ?></a></td><td><?= e($x['stanok']) ?></td><td class="r"><?= $x['m2'] ? e((float)$x['m2']) : '' ?></td><td class="r"><?= (int)($x['pv'] ?: $x['pocet_vystavovatelov']) ?></td><?php if (can('financie')): ?><td class="r"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr><?php endforeach; ?></table></div><?php card_end(); ?></div></div>
<?php if (can('financie')): card_start('Náklady');
$n = q('SELECT * FROM naklad WHERE podujatie_id=? ORDER BY plan, id', [$id])->fetchAll(); ?>
<div class="tw"><table><tr><th>Položka</th><th>Kategória</th><th class="r">Bez DPH</th><th class="r">DPH</th><th class="r">S DPH</th><th>Dodávateľ / doklad</th><th>Zaplatené</th><th></th></tr>
<?php $s = [0, 0, 0]; foreach ($n as $x): $s[0] += $x['cena_bez_dph']; $s[1] += $x['dph']; $s[2] += $x['cena_s_dph']; ?><tr><td><?= e($x['polozka']) ?><?= $x['plan'] ? ' <span class="chip" style="background:#FFF4DF;color:#7A5410">plán</span>' : '' ?></td><td><?= e(KAT_NAZOV[$x['kategoria']]) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td><td class="r"><?= eur($x['dph']) ?></td><td class="r"><?= eur($x['cena_s_dph']) ?></td><td><?= e(trim($x['dodavatel'] . ' · ' . $x['doklad'], ' ·')) ?></td>
<td><?php if (can('edit')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="zaplatene"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm"><?= $x['zaplatene'] ? 'áno' : 'nie' ?></button></form><?php else: echo $x['zaplatene'] ? 'áno' : 'nie'; endif; ?></td>
<td><?php if (can('edit')): ?><form method="post" onsubmit="return confirm('Zmazať náklad?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_naklad"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm">Zmazať</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<tr><th>Spolu</th><th></th><th class="r"><?= eur($s[0]) ?></th><th class="r"><?= eur($s[1]) ?></th><th class="r"><?= eur($s[2]) ?></th><th colspan="3"></th></tr></table></div>
<?php if (can('edit')): ?><form method="post" class="f" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="akcia" value="naklad">
<label class="fl">Položka<input name="polozka" required placeholder="prenájom priestorov"></label><label class="fl">Kategória<select name="kategoria"><?= select_opts(KAT_NAZOV, '') ?></select></label>
<label class="fl">Cena bez DPH<input name="cena" required inputmode="decimal"></label><label class="fl">Sadzba DPH %<input name="sadzba" value="23" inputmode="decimal"></label>
<label class="fl">Dodávateľ<input name="dodavatel"></label><label class="fl">Doklad<input name="doklad"></label>
<label class="fl"><span><input type="checkbox" name="zaplatene" value="1" style="min-height:auto"> zaplatené</span><span><input type="checkbox" name="plan" value="1" style="min-height:auto"> len plánovaný</span></label>
<div style="display:flex;align-items:flex-end"><button class="btn pri">Pridať náklad</button></div></form><?php endif; card_end(); endif;
if (can('edit')) { card_start('Upraviť podujatie'); $projekty = q('SELECT id,nazov FROM projekt ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR); ?>
<details><summary class="btn sm">Zobraziť formulár</summary><form method="post" action="<?= url('podujatia') ?>" class="f" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
<label class="fl">Projekt<select name="projekt_id"><?= select_opts($projekty, $p['projekt_id']) ?></select></label><label class="fl">Ročník<input name="rocnik" value="<?= e($p['rocnik']) ?>"></label>
<label class="fl">Druh<select name="druh"><?= select_opts(['podujatie' => 'podujatie', 'cislo_casopisu' => 'číslo časopisu'], $p['druh']) ?></select></label><label class="fl w">Názov<input name="nazov" value="<?= e($p['nazov']) ?>"></label>
<label class="fl">Mesto<input name="mesto" value="<?= e($p['mesto']) ?>"></label><label class="fl">Kraj<select name="kraj_id"><option value="">–</option><?= select_opts(q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR), $p['kraj_id']) ?></select></label>
<label class="fl">Dátum<input type="date" name="datum" value="<?= e($p['datum']) ?>"></label><label class="fl">Miesto<input name="miesto" value="<?= e($p['miesto']) ?>"></label>
<label class="fl">Kapacita<input type="number" name="kapacita" value="<?= e($p['kapacita']) ?>"></label><label class="fl">Uzávierka<input type="date" name="uzavierka" value="<?= e($p['uzavierka']) ?>"></label>
<div style="flex-basis:100%"><button class="btn pri">Uložiť</button></div></form></details><?php card_end(); }
layout_bottom();
