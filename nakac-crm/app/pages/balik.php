<?php
// Hromadná objednávka (balík miest): klient objednal viac podujatí naraz → jedna faktúra, spoločné tlačidlá
need('financie');
$bid = (int)($_GET['id'] ?? 0);
$b = q('SELECT b.*, g.nazov org FROM balik b JOIN organizacia g ON g.id=b.organizacia_id WHERE b.id=?', [$bid])->fetch();
if (!$b) { flash('Hromadná objednávka neexistuje.'); go('objednavky'); }
$obj = fn() => q("SELECT o.*, p.nazov pod, p.datum, pr.farba, pr.skratka, (SELECT COALESCE(SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)),0) FROM objednavka_polozka WHERE objednavka_id=o.id) suma,
  (SELECT COALESCE(SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)*(1+sadzba_dph/100)),0) FROM objednavka_polozka WHERE objednavka_id=o.id) suma_s,
  (SELECT COUNT(*) FROM faktura WHERE objednavka_id=o.id AND zrusena IS NULL) nf
  FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id WHERE o.balik_id=? ORDER BY p.datum, o.id", [$bid])->fetchAll();
$rows = $obj();
$aktivne = array_values(array_filter($rows, fn($x) => !in_array($x['stav'], ['zrusena','stornovana','nefakturovat'], true)));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia'); $vsetky = array_map('intval', array_column($aktivne, 'id'));
  if ($a === 'vystav') {
    $typ = post('typ');
    $ids = $typ === 'danovy_doklad' ? $vsetky : array_map('intval', array_column(array_filter($aktivne, fn($x) => !$x['nf']), 'id'));
    if (!$ids) flash('Všetky mestá už majú faktúru.');
    else { $r = sf_vystav($ids, $typ, post('splatnost'), post('dodanie'), post('pozn')); flash($r['ok'] ? DOKLADY[$typ] . ' ' . $r['cislo'] . ' vystavená v SuperFaktúre za ' . count($ids) . ' miest. Skontrolujte ju a odošlite klientovi.' : $r['chyba']); }
  }
  if ($a === 'vsetko_nefakt' || $a === 'vsetko_storno') {
    $nov = $a === 'vsetko_nefakt' ? 'nefakturovat' : 'stornovana'; $sp = [];
    foreach ($aktivne as $x) { q('UPDATE objednavka SET stav=? WHERE id=?', [$nov, $x['id']]); log_akcia('objednavka', (int)$x['id'], 'zmena stavu (balík)', STAVY[$nov]); }
    foreach ($aktivne as $x) if ($x['nf']) { $r = sf_zrus_doklady((int)$x['id'], $vsetky); $sp = array_merge($sp, $r['ok'], $r['nie']); }
    flash('Celý balík: ' . STAVY[$nov] . '.' . ($sp ? ' SuperFaktúra: ' . implode('; ', array_unique($sp)) . '.' : ''));
  }
  if ($a === 'jedno_storno') { // jedno mesto odpadlo
    $oid = (int)post('oid'); q("UPDATE objednavka SET stav='stornovana' WHERE id=? AND balik_id=?", [$oid, $bid]); log_akcia('objednavka', $oid, 'zmena stavu', STAVY['stornovana']);
    $r = sf_zrus_doklady($oid); flash('Mesto stornované.' . sf_zrus_sprava($r));
  }
  if ($a === 'spat') { $oid = (int)post('oid'); $maF = (bool)q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zrusena IS NULL', [$oid])->fetchColumn(); q('UPDATE objednavka SET stav=? WHERE id=? AND balik_id=?', [$maF ? 'fakturovana' : 'potvrdena', $oid, $bid]); flash('Mesto vrátené.'); }
  if ($a === 'vyber') { $oid = (int)post('oid'); q('UPDATE objednavka SET balik_id=NULL WHERE id=? AND balik_id=?', [$oid, $bid]); log_akcia('objednavka', $oid, 'vybraná z hromadnej objednávky', $b['cislo']); balik_uprac($bid); flash('Objednávka vybraná z balíka.'); if (!q('SELECT 1 FROM balik WHERE id=?', [$bid])->fetchColumn()) go('objednavky'); }
  if ($a === 'pridaj' && (int)post('oid')) { $oid = (int)post('oid'); q('UPDATE objednavka SET balik_id=? WHERE id=? AND organizacia_id=? AND balik_id IS NULL', [$bid, $oid, $b['organizacia_id']]); log_akcia('objednavka', $oid, 'pridaná do hromadnej objednávky', $b['cislo']); flash('Mesto pridané do balíka.'); }
  if ($a === 'rozdel') { foreach ($rows as $x) log_akcia('objednavka', (int)$x['id'], 'hromadná objednávka zrušená', $b['cislo']); q('UPDATE objednavka SET balik_id=NULL WHERE balik_id=?', [$bid]); q('DELETE FROM balik WHERE id=?', [$bid]); flash('Balík rozdelený – mestá sú znova samostatné objednávky.'); go('objednavky'); }
  go('balik', ['id' => $bid]);
}
$fakt = q("SELECT f.superfaktura_id, f.cislo, f.typ, f.sf_token, MIN(f.id) id, SUM(f.suma_s_dph) suma, MAX(f.splatnost) splatnost, MIN(f.zaplatena IS NOT NULL) zapl, MAX(f.zaplatena) zaplatena, MAX(f.odoslana) odoslana, COUNT(*) miest
  FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id WHERE o.balik_id=? AND f.zrusena IS NULL GROUP BY COALESCE(f.superfaktura_id, f.cislo), f.typ, f.cislo, f.sf_token ORDER BY MIN(f.id)", [$bid])->fetchAll();
$bez = array_sum(array_column($aktivne, 'suma')); $sdph = array_sum(array_column($aktivne, 'suma_s'));
$bezF = array_filter($aktivne, fn($x) => !$x['nf']);
$zalPlat = array_filter($fakt, fn($f) => $f['typ'] === 'zalohova' && $f['zapl']); $maDan = (bool)array_filter($fakt, fn($f) => $f['typ'] === 'danovy_doklad');
$volba = $_GET['doklad'] ?? ''; if (!isset(DOKLADY[$volba])) $volba = '';
$dalsie = q("SELECT o.id, o.cislo, p.nazov pod FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id WHERE o.organizacia_id=? AND o.balik_id IS NULL AND o.stav IN ('nova','potvrdena','fakturovana') ORDER BY p.datum DESC LIMIT 60", [$b['organizacia_id']])->fetchAll();
layout_top('Hromadná objednávka ' . $b['cislo'], 'objednavky', e($b['nazov']), btn('Karta klienta', url('klient', ['id' => $b['organizacia_id']])));
?>
<div class="grid" style="grid-template-columns:repeat(3,minmax(0,1fr))">
<section class="card kpi"><div class="l">Klient</div><div class="v" style="font-size:17px"><a href="<?= url('klient', ['id' => $b['organizacia_id']]) ?>" style="color:inherit"><?= e($b['org']) ?></a></div><div class="s"><?= count($rows) ?> podujatí v jednej objednávke</div></section>
<section class="card kpi"><div class="l">Spolu (platné mestá)</div><div class="v"><?= eur($sdph) ?></div><div class="s">s DPH · bez DPH <?= eur($bez) ?></div></section>
<section class="card kpi"><div class="l">Faktúra</div><div class="v" style="font-size:17px"><?= $fakt ? e(implode(', ', array_column($fakt, 'cislo'))) : 'ešte nie je' ?></div><div class="s"><?= count($bezF) ? count($bezF) . ' miest bez faktúry' : 'všetky mestá vyfakturované' ?></div></section>
</div>
<?php card_start('Mestá v balíku', '<span class="muted">každé mesto má svoj riadok pre zoznam vystavovateľov a tržby</span>'); ?>
<div class="tw"><table class="tb-husto"><tr><th>Podujatie</th><th>Dátum</th><th>Objednávka</th><th class="r">Bez DPH</th><th>Stav</th><?php if (can('edit')): ?><th></th><?php endif; ?></tr>
<?php foreach ($rows as $x): $off = in_array($x['stav'], ['zrusena','stornovana','nefakturovat'], true); ?><tr<?= $x['stav'] === 'stornovana' ? ' class="st-cerv st-preskrt"' : ($x['stav'] === 'nefakturovat' ? ' class="st-zlt st-preskrt"' : '') ?>>
<td><?= druh_stitok($x['skratka'], $x['farba']) ?> <b><?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT |^Interview Day ~u', '', $x['pod'])) ?></b></td><td><?= datum($x['datum']) ?></td><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['cislo']) ?></a></td><td class="r"><?= eur($x['suma']) ?></td><td><?= chip($x['stav']) ?></td>
<?php if (can('edit')): ?><td style="white-space:nowrap"><?php if (!$off): ?><form method="post" style="display:inline" onsubmit="return confirm('Toto mesto odpadlo – stornovať iba <?= e($x['cislo']) ?>?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="jedno_storno"><input type="hidden" name="oid" value="<?= $x['id'] ?>"><button class="ob-link st-link">Stornovať toto mesto</button></form><?php elseif ($x['stav'] !== 'zrusena'): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="spat"><input type="hidden" name="oid" value="<?= $x['id'] ?>"><button class="ob-link" style="color:var(--mut)">vrátiť</button></form><?php endif; ?>
 <form method="post" style="display:inline" onsubmit="return confirm('Vybrať <?= e($x['cislo']) ?> z balíka? Bude zase samostatná objednávka.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="vyber"><input type="hidden" name="oid" value="<?= $x['id'] ?>"><button class="ob-link" style="color:var(--mut)">vybrať z balíka</button></form></td><?php endif; ?></tr><?php endforeach; ?>
</table></div>
<?php if (can('edit') && $dalsie): ?><form method="post" style="display:flex;gap:8px;align-items:center;margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="pridaj"><select name="oid" style="width:auto"><option value="">+ pridať ďalšie mesto tohto klienta…</option><?php foreach ($dalsie as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['pod'] . ' · ' . $d['cislo']) ?></option><?php endforeach; ?></select><button class="btn sm">Pridať do balíka</button></form><?php endif; ?>
<?php card_end(); ?>

<section class="card" id="doklady"><div class="ch"><h2>Faktúra za celý balík – SuperFaktúra</h2></div>
<?php foreach ($fakt as $f): $pdf = sf_pdf_url($f); ?>
<div class="sf-doc"><div class="sf-dh"><span class="sf-typ t-<?= e($f['typ']) ?>"><?= e(DOKLADY[$f['typ']] ?? 'Faktúra') ?></span>
<b><?= $f['superfaktura_id'] ? '<a href="https://moja.superfaktura.sk/invoices/view/' . (int)$f['superfaktura_id'] . '" target="_blank" rel="noopener">' . e($f['cislo']) . '</a>' : e($f['cislo']) ?></b>
<span class="muted">· <?= eur($f['suma']) ?> s DPH · <?= (int)$f['miest'] ?> miest<?= $f['splatnost'] ? ' · splatná ' . datum($f['splatnost']) : '' ?></span></div>
<div class="sf-chips"><?= $f['zapl'] ? '<span class="sf-c ok">zaplatená ' . datum($f['zaplatena']) . '</span>' : '<span class="sf-c wa">čaká na úhradu</span>' ?><?= $f['odoslana'] ? '<span class="sf-c ok">odoslaná</span>' : '' ?></div>
<?php if (can('edit') && $pdf): ?><div class="sf-act"><a class="btn sm" href="<?= e($pdf) ?>" target="_blank" rel="noopener">PDF</a> <a class="btn sm" href="<?= url('objednavka', ['id' => $rows[0]['id']]) ?>#doklady">Odoslať klientovi (na karte objednávky)</a></div><?php endif; ?>
</div>
<?php endforeach; ?>
<?php if (can('edit') && $aktivne && !$volba): ?>
<?php if ($zalPlat && !$maDan): ?><div class="sf-next"><b>Záloha je zaplatená.</b> Vystavte daňový doklad k prijatej platbe za celý balík. <a class="btn pri sm" href="<?= url('balik', ['id' => $bid, 'doklad' => 'danovy_doklad']) ?>#doklady">Vystaviť daňový doklad</a></div>
<?php elseif ($bezF): ?><p class="sf-empty"><?= count($bezF) ?> miest zatiaľ nemá faktúru. Vystaví sa jedna faktúra, v ktorej bude každé mesto samostatnou položkou. Nič sa nevystaví ani neodošle samo.</p>
<div class="sf-pick"><a href="<?= url('balik', ['id' => $bid, 'doklad' => 'zalohova']) ?>#doklady"><b>1. Zálohová faktúra za celý balík</b><span>Bežný postup – klient zaplatí vopred.</span></a><a href="<?= url('balik', ['id' => $bid, 'doklad' => 'faktura']) ?>#doklady"><b>Ostrá faktúra za celý balík</b><span>Ak klient nemôže platiť zálohu.</span></a></div><?php endif; ?>
<div class="sf-moz"><span class="muted">Celý balík sa fakturovať nebude?</span>
<form method="post" onsubmit="return confirm('Celý balík (<?= count($aktivne) ?> miest) sa nebude fakturovať?<?= $fakt ? ' Zmena prebehne aj v SuperFaktúre.' : '' ?>')"><?= csrf_field() ?><input type="hidden" name="akcia" value="vsetko_nefakt"><button class="ob-link nf-link">Nefakturovať všetko</button></form>
<form method="post" onsubmit="return confirm('Celý balík (<?= count($aktivne) ?> miest) je stornovaný?<?= $fakt ? ' Zmena prebehne aj v SuperFaktúre: nezaplatená zálohová faktúra sa zmaže, k ostrej sa vystaví dobropis.' : '' ?>')"><?= csrf_field() ?><input type="hidden" name="akcia" value="vsetko_storno"><button class="ob-link st-link">Stornovať všetko</button></form></div>
<?php endif; ?>
<?php if ($volba && can('edit')): $g = q('SELECT * FROM organizacia WHERE id=?', [$b['organizacia_id']])->fetch(); $chyb = array_filter(['IČO' => $g['ico'], 'adresa' => $g['ulica'], 'mesto' => $g['mesto'], 'PSČ' => $g['psc']], fn($v) => !$v); $pre = $volba === 'danovy_doklad' ? $aktivne : $bezF; ?>
<form method="post" class="sf-check" onsubmit="return confirm('Vystaviť <?= e(DOKLADY[$volba]) ?> za <?= count($pre) ?> miest v SuperFaktúre?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="vystav"><input type="hidden" name="typ" value="<?= e($volba) ?>">
<div class="sf-ct"><b><?= e(DOKLADY[$volba]) ?> za celý balík</b> – skontrolujte údaje pred vystavením</div>
<div class="sf-g"><div><span class="l">Odberateľ</span><b><?= e($g['nazov']) ?></b><br><?= e(trim($g['ulica'] . ', ' . $g['psc'] . ' ' . $g['mesto'], ', ')) ?><br>IČO <?= e($g['ico'] ?: '–') ?> · DIČ <?= e($g['dic'] ?: '–') ?> · IČ DPH <?= e($g['ic_dph'] ?: '–') ?>
<?php if ($chyb): ?><div class="sf-warn">Chýba: <?= e(implode(', ', array_keys($chyb))) ?> · <a href="<?= url('klient', ['id' => $g['id']]) ?>">doplniť na karte klienta</a></div><?php endif; ?></div>
<div><span class="l">Položky faktúry</span><?php foreach ($pre as $x): ?><?= e(preg_replace('~^Kam na vysokú |^JobSpoT ~u', '', $x['pod'])) ?> <?= $x['datum'] ? datum($x['datum']) : '' ?> – <?= eur($x['suma']) ?><br><?php endforeach; ?><b>Spolu <?= eur(array_sum(array_column($pre, 'suma_s'))) ?> s DPH</b></div></div>
<div class="sf-g"><?php if ($volba !== 'danovy_doklad'): ?><label class="fl">Splatnosť<input type="date" name="splatnost" value="<?= date('Y-m-d', strtotime('+14 days')) ?>"></label><?php endif; ?>
<?php if ($volba === 'faktura'): ?><label class="fl">Dátum dodania<input type="date" name="dodanie" value="<?= e(max(array_filter(array_column($pre, 'datum'))) ?: date('Y-m-d')) ?>"></label><?php endif; ?>
<label class="fl">Poznámka na doklade (nepovinné)<input name="pozn" placeholder="napr. číslo objednávky klienta"></label></div>
<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><button class="btn pri">Vystaviť v SuperFaktúre</button><a class="btn" href="<?= url('balik', ['id' => $bid]) ?>#doklady">Späť</a><span class="muted" style="font-size:12px">Klientovi sa nič neodošle, kým nekliknete „Odoslať klientovi“.</span></div>
</form>
<?php endif; ?>
</section>
<?php if (can('edit')): ?><form method="post" style="margin-top:6px" onsubmit="return confirm('Rozdeliť balík? Mestá budú zase samostatné objednávky (faktúry ostanú).')"><?= csrf_field() ?><input type="hidden" name="akcia" value="rozdel"><button class="ob-link" style="color:var(--mut)">rozdeliť balík na samostatné objednávky</button></form><?php endif; ?>
<?php layout_bottom();
