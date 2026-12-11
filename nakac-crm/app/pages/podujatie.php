<?php
$id = (int)($_GET['id'] ?? 0);
$p = q('SELECT p.*, pr.nazov projekt, pr.farba, pr.skratka FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id WHERE p.id=?', [$id])->fetch();
if (!$p) go('podujatia');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'novy_klient_obj') {
    $naz = trim(post('klient')); $oid = (int)post('organizacia_id');
    if (!$oid && $naz !== '') $oid = (int)q('SELECT id FROM organizacia WHERE nazov=? LIMIT 1', [$naz])->fetchColumn();
    if (!$oid) {
      if ($naz === '') { flash('Zadajte názov klienta.'); go('podujatie', ['id' => $id]); }
      $typ = in_array(post('typ'), ['vysoka_skola', 'fakulta', 'firma', 'stredna_skola', 'institucia', 'ina'], true) ? post('typ') : 'firma';
      q('INSERT INTO organizacia (nazov,typ,ico,ulica,psc,mesto,pocet_vystavovatelov) VALUES (?,?,?,?,?,?,1)', [$naz, $typ, post('ico') ?: null, post('ulica') ?: null, post('psc') ?: null, post('mesto') ?: null]);
      $oid = (int)db()->lastInsertId(); log_akcia('organizacia', $oid, 'vytvorenie', 'z podujatia');
    } else {
      foreach (['ico', 'ulica', 'psc', 'mesto'] as $f) if (post($f)) q("UPDATE organizacia SET $f=COALESCE(NULLIF($f,''),?) WHERE id=?", [post($f), $oid]);
    }
    $kid = null;
    if (post('kontakt')) { $kid = (int)q('SELECT id FROM kontakt WHERE organizacia_id=? AND meno=? LIMIT 1', [$oid, post('kontakt')])->fetchColumn() ?: null;
      if (!$kid) { q('INSERT INTO kontakt (organizacia_id,meno,funkcia) VALUES (?,?,?)', [$oid, post('kontakt'), post('funkcia') ?: null]); $kid = (int)db()->lastInsertId(); } }
    foreach (['email' => post('email'), 'telefon' => post('telefon') ? tel_norm(post('telefon')) : ''] as $dr => $hv) if ($hv && !q('SELECT 1 FROM kontakt_udaj WHERE organizacia_id=? AND druh=? AND hodnota=?', [$oid, $dr, $hv])->fetchColumn())
      q('INSERT INTO kontakt_udaj (organizacia_id,kontakt_id,druh,hodnota) VALUES (?,?,?,?)', [$oid, $kid, $dr, $hv]);
    $st = isset(STAVY[post('stav')]) ? post('stav') : 'potvrdena';
    q('INSERT INTO objednavka (cislo,organizacia_id,kontakt_id,podujatie_id,stav,zdroj,stanok,poznamka,vytvoril_id) VALUES (?,?,?,?,?,?,?,?,?)', [nove_cislo(), $oid, $kid, $id, $st, 'rucne', post('stanok') ?: null, post('poznamka') ?: null, user()['id']]);
    $nid = (int)db()->lastInsertId(); log_akcia('objednavka', $nid, 'vytvorená', 'z podujatia');
    $cp = (int)post('cennik_id'); $c = $cp ? q('SELECT * FROM cennik_polozka WHERE id=?', [$cp])->fetch() : null;
    $nazovP = trim(post('polozka')) ?: ($c['nazov'] ?? ''); $cena = post('cena') !== '' ? num(post('cena')) : (float)($c['cena_bez_dph'] ?? 0);
    if ($nazovP !== '' || $cena > 0) vloz($nid, $c ? (int)$c['id'] : null, $nazovP ?: 'Položka', max(1, num(post('mnozstvo', '1'))), $c && $c['velkost_m2'] ? (float)$c['velkost_m2'] : null, $cena, num(post('sadzba', '23')), num(post('zlava', '0')), max(1, (int)post('pv', '1')));
    if (post('povinne')) pridaj_povinne($nid, $id);
    flash('Pridaný: ' . ($naz ?: 'klient') . ' (objednávka ' . q('SELECT cislo FROM objednavka WHERE id=?', [$nid])->fetchColumn() . ').'); go('podujatie', ['id' => $id]);
  }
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
// inzercia jednej objednávky: formát (A4, A4/2 …) a počet strán
function inz_riadok(int $oid): array {
  $f = []; $sp = 0.0;
  foreach (q('SELECT nazov, mnozstvo, velkost_m2 FROM objednavka_polozka WHERE objednavka_id=?', [$oid])->fetchAll() as $r) {
    $s = inzerat_strany((string)$r['nazov'], $r['velkost_m2']); if ($s === null) continue;
    $ks = max(1, (int)round((float)$r['mnozstvo'])); $sp += $s * $ks;
    $t = inzerat_format($s) . (mb_stripos($r['nazov'], 'profil') !== false ? ' profil' : ''); $f[] = ($ks > 1 ? $ks . 'x ' : '') . $t;
  }
  return [implode(' + ', $f), $sp];
}
$v = q('SELECT * FROM vysledok_podujatia WHERE id=?', [$id])->fetch();
$plan = (float)q('SELECT COALESCE(SUM(cena_bez_dph),0) FROM naklad WHERE podujatie_id=? AND plan=1', [$id])->fetchColumn();
$vyst = q("SELECT o.id,o.cislo,o.stav,o.stanok,g.nazov,g.pocet_vystavovatelov, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma,
  (SELECT COALESCE(MAX(pocet_vystavovatelov),0) FROM objednavka_polozka WHERE objednavka_id=o.id) pv, (SELECT SUM(velkost_m2) FROM objednavka_polozka WHERE objednavka_id=o.id AND velkost_m2 IS NOT NULL) m2 FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.podujatie_id=? AND o.stav NOT IN ('zrusena','stornovana','zaujem') ORDER BY g.nazov", [$id])->fetchAll();
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); $cas0 = $p['druh'] === 'cislo_casopisu' || $p['skratka'] === 'KPS';
  header('Content-Disposition: attachment; filename="' . ($cas0 ? 'inzerenti-' : 'vystavovatelia-') . $id . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  if ($cas0) { fputcsv($o, ['Inzerent', 'Inzercia', 'Strán', 'Stav'], ';'); foreach ($vyst as $x) { [$f, $st] = inz_riadok((int)$x['id']); fputcsv($o, [$x['nazov'], $f, $st ? str_replace('.', ',', (string)$st) : '', STAVY[$x['stav']]], ';'); } exit; }
  fputcsv($o, ['Vystavovateľ', 'Stánok', 'Veľkosť m²', 'Počet vystavovateľov', 'Stav'], ';');
  foreach ($vyst as $x) fputcsv($o, [$x['nazov'], $x['stanok'], $x['m2'] === null ? '' : (float)$x['m2'], $x['pv'] ?: $x['pocet_vystavovatelov'], STAVY[$x['stav']]], ';'); exit;
}
$pocetVyst = array_sum(array_map(fn($x) => (int)($x['pv'] ?: $x['pocet_vystavovatelov']), $vyst));
$predane = count($vyst); $m2 = array_sum(array_map(fn($x) => (float)$x['m2'], $vyst)); $naklSpolu = (float)$v['naklady'] + $plan;
$priemer = $predane ? $v['prijmy'] / $predane : 0; $bod = $priemer > 0 ? (int)ceil($naklSpolu / $priemer) : null;
$tab = $_GET['tab'] ?? 'vystavovatelia'; if (!in_array($tab, ['vystavovatelia', 'naklady', 'upravit'], true)) $tab = 'vystavovatelia';
$n = can('financie') ? q('SELECT * FROM naklad WHERE podujatie_id=? ORDER BY plan, id', [$id])->fetchAll() : [];
$stavy = []; $zapl = 0; foreach ($vyst as $x) { $stavy[$x['stav']] = ($stavy[$x['stav']] ?? 0) + 1; if ($x['stav'] === 'zaplatena') $zapl += (float)$x['suma']; }
$maM2 = $m2 > 0; $maStanok = (bool)array_filter($vyst, fn($x) => trim((string)$x['stanok']) !== '');
$cas = $p['druh'] === 'cislo_casopisu' || $p['skratka'] === 'KPS'; $slovo = $cas ? 'Inzerenti' : 'Vystavovatelia'; $slovo2 = $cas ? 'inzerentov' : 'vystavovateľov';
$inz = []; $inzStrany = 0.0; if ($cas) foreach ($vyst as $x) { $inz[$x['id']] = inz_riadok((int)$x['id']); $inzStrany += $inz[$x['id']][1]; }
$meta = druh_stitok($p['skratka'], $p['farba']) . ($p['datum'] ? ' <span>' . datum($p['datum']) . '</span>' : '') . ($p['miesto'] ? ($p['datum'] ? ' · ' : ' ') . '<span>' . e($p['miesto']) . '</span>' : ($p['mesto'] ? ($p['datum'] ? ' · ' : ' ') . '<span>' . e($p['mesto']) . '</span>' : '')) . ($p['uzavierka'] ? ' · uzávierka ' . datum($p['uzavierka']) : '')
  . ($cas ? ' · ' . ($p['pocet_stran'] ? '<b style="color:var(--ink)">' . e(strany_text((float)$p['pocet_stran'])) . ' v čísle</b>' : (can('edit') ? '<a href="' . url('podujatie', ['id' => $id, 'tab' => 'upravit']) . '#pocet_stran">doplniť počet strán</a>' : 'počet strán nezadaný')) . ($inzStrany ? ' · inzercia ' . e(strany_text($inzStrany)) : '') : '');
layout_top($p['nazov'], 'podujatia', '<a href="' . url('podujatia') . '">' . ($cas ? 'Časopisy' : 'Podujatia') . '</a> / ' . e($p['nazov']),
  btn('Export ' . $slovo2, url('podujatie', ['id' => $id, 'export' => 1])) . (can('edit') && can('financie') ? btn('+ Pridať náklad', url('podujatie', ['id' => $id, 'tab' => 'naklady']) . '#novy-naklad') : '') . (can('edit') ? btn('+ Pridať ' . ($cas ? 'inzerenta' : 'vystavovateľa'), url('podujatie', ['id' => $id]) . '#novy-klient', true) : ''));
$m2t = rtrim(rtrim(number_format($m2, 1, ',', ' '), '0'), ','); ?>
<div style="display:flex;align-items:center;gap:8px;margin:-6px 0 14px;color:var(--mut);font-size:13px"><?= $meta ?></div>
<div class="grid">
<a class="card kpi" href="<?= url('podujatie', ['id' => $id]) ?>"><div class="l"><?= $slovo ?></div><div class="v"><?= $predane ?><?= $p['kapacita'] ? ' <small style="font-size:13px;color:var(--mut);font-weight:400">/ ' . (int)$p['kapacita'] . '</small>' : '' ?></div><div class="s"><?= $cas ? ($inzStrany ? 'inzercia ' . e(strany_text($inzStrany)) . ($p['pocet_stran'] ? ' z ' . (int)$p['pocet_stran'] : '') : 'objednávok') : ($m2 ? 'predaná plocha ' . e($m2t) . ' m²' : 'objednávok') ?><?= !$cas && $pocetVyst > $predane ? ' · ' . $pocetVyst . ' vystavovateľov spolu' : '' ?> · <span class="go">zoznam →</span></div></a>
<?php if (can('financie')): ?><section class="card kpi"><div class="l">Príjmy bez DPH</div><div class="v"><?= eur($v['prijmy']) ?></div><div class="s">zaplatené <?= eur($zapl) ?></div></section>
<a class="card kpi" href="<?= url('podujatie', ['id' => $id, 'tab' => 'naklady']) ?>#novy-naklad"><div class="l">Náklady bez DPH</div><div class="v"><?= eur($naklSpolu) ?></div><div class="s"><?= $n ? ($plan ? 'z toho plánované ' . eur($plan) . ' · ' : count($n) . ' položiek · ') : '' ?><span class="go"><?= $n ? 'upraviť / pridať →' : '+ zadať náklady' ?></span></div></a>
<section class="card kpi"><div class="l">Výsledok</div><div class="v <?= $v['prijmy'] - $naklSpolu >= 0 ? 'plus' : 'minus' ?>"><?= eur($v['prijmy'] - $naklSpolu) ?></div><div class="s"><?= $v['prijmy'] > 0 ? 'marža ' . round(($v['prijmy'] - $naklSpolu) / $v['prijmy'] * 100) . ' %' : '' ?><?= $bod ? ' · v zisku od ' . $bod . '. objednávky' : '' ?></div></section><?php endif; ?>
</div>
<nav class="ptabs">
<a href="<?= url('podujatie', ['id' => $id]) ?>" class="<?= $tab === 'vystavovatelia' ? 'on' : '' ?>"><?= ikona('users', 15) ?> <?= $slovo ?> <span class="n"><?= $predane ?></span></a>
<?php if (can('financie')): ?><a href="<?= url('podujatie', ['id' => $id, 'tab' => 'naklady']) ?>" class="<?= $tab === 'naklady' ? 'on' : '' ?>"><?= ikona('coin', 15) ?> Náklady <span class="n"><?= count($n) ?></span></a><?php endif; ?>
<?php if (can('edit')): ?><a href="<?= url('podujatie', ['id' => $id, 'tab' => 'upravit']) ?>" class="<?= $tab === 'upravit' ? 'on' : '' ?>"><?= ikona('gear', 15) ?> <?= $cas ? 'Údaje o čísle' : 'Údaje o podujatí' ?></a><?php endif; ?>
<span class="sp"></span><?php if ($tab === 'vystavovatelia' && $stavy): ?><div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;padding-bottom:8px"><?php foreach (['zaplatena', 'fakturovana', 'potvrdena', 'nova'] as $st) if (!empty($stavy[$st])) echo chip($st) . ' <b style="margin-right:6px">' . $stavy[$st] . '</b>'; ?></div><?php endif; ?></nav>
<?php if ($tab === 'vystavovatelia'): ?><section class="card"><?php if (can('edit')): $cen = q('SELECT c.* ' . cen_sql('c.povinna=0') . ' ORDER BY c.jednotka<>\'stánok\', c.velkost_m2, c.cena_bez_dph', [$id])->fetchAll(); $povinne = q('SELECT c.nazov, c.cena_bez_dph ' . cen_sql('c.povinna=1'), [$id])->fetchAll();
$orgs = q('SELECT id,nazov FROM organizacia ORDER BY nazov')->fetchAll(PDO::FETCH_KEY_PAIR); $jeden = $cas ? 'inzerenta' : 'vystavovateľa'; ?>
<details class="novy" id="novy-klient" style="margin:0 0 12px"><summary>+ Pridať <?= $jeden ?> <span class="muted" style="font-weight:400;font-size:12px">– kliknite, otvorí sa formulár</span></summary><div style="margin-top:12px">
<form method="post" id="fnk"><?= csrf_field() ?><input type="hidden" name="akcia" value="novy_klient_obj"><input type="hidden" name="organizacia_id" id="nk_oid">
<div class="g4"><label class="fl s2">Klient (začnite písať – existujúci sa ponúkne, nový sa vytvorí)<input name="klient" id="nk_kl" list="nk_orgs" required autocomplete="off" placeholder="napr. Lidl Slovenská republika, s.r.o."></label>
<label class="fl">Typ klienta<select name="typ"><?= select_opts(['firma' => 'firma', 'vysoka_skola' => 'vysoká škola', 'fakulta' => 'fakulta', 'stredna_skola' => 'stredná škola', 'institucia' => 'inštitúcia', 'ina' => 'iné'], $cas ? 'vysoka_skola' : 'firma') ?></select></label>
<label class="fl">IČO<input name="ico" inputmode="numeric"></label></div>
<datalist id="nk_orgs"><?php foreach ($orgs as $k => $o) echo '<option data-id="' . $k . '" value="' . e($o) . '">'; ?></datalist>
<div class="g4"><label class="fl">Ulica<input name="ulica"></label><label class="fl">PSČ<input name="psc"></label><label class="fl">Mesto<input name="mesto"></label><span id="nk_info" class="muted" style="align-self:end;font-size:12px;padding-bottom:8px"></span></div>
<div class="g4"><label class="fl">Kontaktná osoba<input name="kontakt" placeholder="meno a priezvisko"></label><label class="fl">Funkcia<input name="funkcia" placeholder="napr. HR manažérka"></label>
<label class="fl">E-mail<input name="email" type="email"></label><label class="fl">Telefón<input name="telefon" inputmode="tel"></label></div>
<div class="g4"><label class="fl s2">Čo si objednal (z cenníka)<select name="cennik_id" id="nk_cp"><option value="">– vlastná položka (napíšte vpravo) –</option><?php foreach ($cen as $c) echo '<option value="' . $c['id'] . '" data-cena="' . (float)$c['cena_bez_dph'] . '" data-dph="' . (float)$c['sadzba_dph'] . '">' . e($c['nazov']) . ' – ' . eur($c['cena_bez_dph']) . ($c['platne_do'] && $c['platne_do'] < substr((string)$p['datum'], 0, 10) ? ' (do ' . datum($c['platne_do']) . ')' : '') . '</option>'; ?></select></label>
<label class="fl s2">Názov položky (ak nie je v cenníku)<input name="polozka" placeholder="<?= $cas ? 'napr. inzercia 1/2 strany' : 'napr. stánok 6 m²' ?>"></label></div>
<div class="g4 g6"><label class="fl">Počet ks<input name="mnozstvo" value="1" inputmode="decimal"></label><label class="fl">Cena bez DPH €<input name="cena" id="nk_cena" inputmode="decimal"></label><label class="fl">Zľava %<input name="zlava" value="0" inputmode="decimal"></label><label class="fl">DPH %<input name="sadzba" id="nk_dph" value="23" inputmode="decimal"></label>
<?php if (!$cas): ?><label class="fl">Počet vystavovateľov<input name="pv" value="1" inputmode="numeric"></label><label class="fl">Číslo stánku<input name="stanok"></label><?php else: ?><input type="hidden" name="pv" value="1"><span></span><span></span><?php endif; ?></div>
<div class="g4"><label class="fl">Stav<select name="stav"><?= select_opts(['nova' => 'Nová', 'potvrdena' => 'Potvrdená', 'fakturovana' => 'Fakturovaná', 'zaplatena' => 'Zaplatená'], 'potvrdena') ?></select></label><label class="fl s2">Poznámka<input name="poznamka"></label>
<label style="display:flex;gap:6px;align-items:center;font-size:12.5px;align-self:end;padding-bottom:8px"><input type="checkbox" name="povinne" value="1" <?= $povinne ? 'checked' : 'disabled' ?>> <?= $povinne ? 'pripočítať ' . e(implode(', ', array_map(fn($x) => mb_strtolower($x['nazov']) . ' ' . eur($x['cena_bez_dph']), $povinne))) : 'bez registračného poplatku' ?></label></div>
<div style="display:flex;gap:10px;align-items:center;margin-top:4px"><button class="btn pri">Pridať <?= $jeden ?></button><span class="muted" style="font-size:12px">Ďalšie položky a faktúru doplníte potom v detaile objednávky.</span></div></form></div></details>
<script>(function(){const kl=document.getElementById('nk_kl'),oid=document.getElementById('nk_oid'),inf=document.getElementById('nk_info'),cp=document.getElementById('nk_cp');
kl.addEventListener('input',()=>{const o=[...document.querySelectorAll('#nk_orgs option')].find(x=>x.value===kl.value);oid.value=o?o.dataset.id:'';inf.textContent=kl.value?(o?'✓ existujúci klient – adresu netreba vypĺňať':'nový klient – vytvorí sa'):''});
cp.addEventListener('change',()=>{const o=cp.selectedOptions[0];if(o.dataset.cena){document.getElementById('nk_cena').value=o.dataset.cena.replace('.',',');document.getElementById('nk_dph').value=o.dataset.dph}});
const ot=()=>{if(location.hash==='#novy-klient'){const d=document.getElementById('novy-klient');d.open=true;d.scrollIntoView({block:'start'});kl.focus()}};ot();addEventListener('hashchange',ot)})()</script>
<?php endif; ?><div class="tw"><table><tr><th>Klient</th><?php if ($maStanok): ?><th>Stánok</th><?php endif; ?><?php if ($maM2): ?><th class="r">m²</th><?php endif; ?><?php if ($cas): ?><th>Inzercia</th><?php else: ?><th class="r">Vyst.</th><?php endif; ?><?php if (can('financie')): ?><th class="r">Bez DPH</th><?php endif; ?><th>Stav</th></tr>
<?php foreach ($vyst as $x): ?><tr><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['nazov']) ?></a></td><?php if ($maStanok): ?><td><?= e($x['stanok']) ?></td><?php endif; ?><?php if ($maM2): ?><td class="r"><?= $x['m2'] ? e((float)$x['m2']) : '–' ?></td><?php endif; ?><?php if ($cas): ?><td><?= e($inz[$x['id']][0] ?: '–') ?></td><?php else: ?><td class="r"><?= (int)($x['pv'] ?: $x['pocet_vystavovatelov']) ?></td><?php endif; ?><?php if (can('financie')): ?><td class="r"><?= eur($x['suma']) ?></td><?php endif; ?><td><?= chip($x['stav']) ?></td></tr><?php endforeach; ?>
<?php if (!$vyst): ?><tr><td colspan="6" class="muted">Zatiaľ nikto – pridajte prvého vo formulári nižšie.</td></tr><?php else: ?>
<tr><th>Spolu <?= $predane ?></th><?php if ($maStanok): ?><th></th><?php endif; ?><?php if ($maM2): ?><th class="r"><?= e($m2t) ?></th><?php endif; ?><?php if ($cas): ?><th><?= $inzStrany ? e(strany_text($inzStrany)) : '' ?></th><?php else: ?><th class="r"><?= $pocetVyst ?></th><?php endif; ?><?php if (can('financie')): ?><th class="r"><?= eur($v['prijmy']) ?></th><?php endif; ?><th></th></tr><?php endif; ?></table></div></section>
<?php elseif ($tab === 'naklady' && can('financie')): ?><section class="card"><div class="tw"><table><tr><th>Položka</th><th>Kategória</th><th>Dodávateľ / doklad</th><th class="r">Bez DPH</th><th class="r">S DPH</th><th>Zaplatené</th><th></th></tr>
<?php $s = [0, 0]; foreach ($n as $x): $s[0] += $x['cena_bez_dph']; $s[1] += $x['cena_s_dph']; ?><tr><td><?= e($x['polozka']) ?><?= $x['plan'] ? ' <span class="chip" style="background:#FFF4DF;color:#7A5410">plán</span>' : '' ?></td><td><?= e(KAT_NAZOV[$x['kategoria']]) ?></td><td class="muted"><?= e(trim($x['dodavatel'] . ' · ' . $x['doklad'], ' ·')) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td><td class="r"><?= eur($x['cena_s_dph']) ?></td>
<td><?php if (can('edit')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="zaplatene"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm"><?= $x['zaplatene'] ? '✓ áno' : 'nie' ?></button></form><?php else: echo $x['zaplatene'] ? 'áno' : 'nie'; endif; ?></td>
<td class="r"><?php if (can('edit')): ?><form method="post" onsubmit="return confirm('Zmazať náklad?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz_naklad"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm" title="Zmazať">×</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$n): ?><tr><td colspan="7" class="muted">Zatiaľ žiadne náklady – pridajte ich vo formulári nižšie.</td></tr><?php endif; ?>
<tr><th>Spolu</th><th></th><th></th><th class="r"><?= eur($s[0]) ?></th><th class="r"><?= eur($s[1]) ?></th><th colspan="2"></th></tr></table></div>
<?php if (can('edit')): ?><div class="novy" id="novy-naklad"><h3>+ Pridať nový náklad</h3><form method="post" style="display:grid;grid-template-columns:2fr 1.2fr .9fr .5fr 1.3fr .9fr auto auto auto;gap:8px;align-items:end"><?= csrf_field() ?><input type="hidden" name="akcia" value="naklad">
<label class="fl" style="margin:0;min-width:0">Nový náklad<input name="polozka" required placeholder="napr. prenájom sály"></label><label class="fl" style="margin:0;min-width:0">Kategória<select name="kategoria"><?= select_opts(KAT_NAZOV, '') ?></select></label>
<label class="fl" style="margin:0;min-width:0">Bez DPH €<input name="cena" required inputmode="decimal"></label><label class="fl" style="margin:0;min-width:0">DPH %<input name="sadzba" value="23" inputmode="decimal"></label>
<label class="fl" style="margin:0;min-width:0">Dodávateľ<input name="dodavatel"></label><label class="fl" style="margin:0;min-width:0">Doklad<input name="doklad"></label>
<label style="display:flex;gap:4px;align-items:center;font-size:12.5px;height:32px"><input type="checkbox" name="zaplatene" value="1"> zaplatené</label><label style="display:flex;gap:4px;align-items:center;font-size:12.5px;height:32px"><input type="checkbox" name="plan" value="1"> len plán</label>
<button class="btn pri">Pridať náklad</button></form></div><script>if(location.hash==="#novy-naklad")document.querySelector("#novy-naklad input[name=polozka]").focus()</script><?php endif; ?></section>
<?php elseif ($tab === 'upravit' && can('edit')): $projekty = q('SELECT id,nazov FROM projekt ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR); ?><section class="card">
<form method="post" action="<?= url('podujatia') ?>" class="f"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
<label class="fl w">Názov<input name="nazov" value="<?= e($p['nazov']) ?>"></label><label class="fl">Projekt<select name="projekt_id"><?= select_opts($projekty, $p['projekt_id']) ?></select></label><label class="fl">Ročník<input name="rocnik" value="<?= e($p['rocnik']) ?>"></label>
<label class="fl">Druh<select name="druh"><?= select_opts(['podujatie' => 'podujatie', 'cislo_casopisu' => 'číslo časopisu'], $p['druh'] === 'podujatie' && $cas ? 'cislo_casopisu' : $p['druh']) ?></select></label>
<label class="fl"><?= $cas ? 'Dátum vydania' : 'Dátum' ?><input type="date" name="datum" value="<?= e($p['datum']) ?>"></label><label class="fl">Uzávierka<input type="date" name="uzavierka" value="<?= e($p['uzavierka']) ?>"></label>
<?php if ($cas): ?><label class="fl">Počet strán čísla<input type="number" name="pocet_stran" id="pocet_stran" min="0" step="4" value="<?= e($p['pocet_stran']) ?>" placeholder="napr. 64"></label><label class="fl">Počet inzertných plôch (nepovinné)<input type="number" name="kapacita" value="<?= e($p['kapacita']) ?>"></label>
<input type="hidden" name="mesto" value="<?= e($p['mesto']) ?>"><input type="hidden" name="kraj_id" value="<?= e($p['kraj_id']) ?>"><input type="hidden" name="miesto" value="<?= e($p['miesto']) ?>">
<?php else: ?><input type="hidden" name="pocet_stran" value="<?= e($p['pocet_stran']) ?>">
<label class="fl">Mesto<input name="mesto" value="<?= e($p['mesto']) ?>"></label><label class="fl">Kraj<select name="kraj_id"><option value="">–</option><?= select_opts(q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR), $p['kraj_id']) ?></select></label>
<label class="fl">Miesto konania<input name="miesto" value="<?= e($p['miesto']) ?>"></label><label class="fl">Kapacita (počet stánkov)<input type="number" name="kapacita" value="<?= e($p['kapacita']) ?>"></label><?php endif; ?>
<div style="flex-basis:100%"><button class="btn pri">Uložiť</button></div></form></section>
<?php endif;
layout_bottom();
