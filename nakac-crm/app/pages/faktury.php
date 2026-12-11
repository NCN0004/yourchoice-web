<?php
need('financie');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('edit'); $a = post('akcia');
  if ($a === 'zapis') { // ručný zápis čísla faktúry vystavenej v SuperFaktúre (platbu potom CRM načíta samo)
    $oid = (int)post('oid'); $s = q('SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) b, SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)*(1+sadzba_dph/100)) s FROM objednavka_polozka WHERE objednavka_id=?', [$oid])->fetch();
    if (post('cislo') === '') { flash('Doplňte číslo faktúry.'); go('faktury'); }
    q('INSERT INTO faktura (objednavka_id,cislo,suma_bez_dph,suma_s_dph,vystavena,splatnost) VALUES (?,?,?,?,?,?)', [$oid, mb_substr(post('cislo'), 0, 40), round((float)$s['b'], 2), round((float)$s['s'], 2), post('vystavena') ?: date('Y-m-d'), post('splatnost') ?: date('Y-m-d', strtotime('+14 days'))]);
    q("UPDATE objednavka SET stav='fakturovana' WHERE id=? AND stav IN ('nova','potvrdena')", [$oid]); log_akcia('objednavka', $oid, 'faktúra zapísaná', post('cislo')); flash('Faktúra zapísaná.');
  }
  if ($a === 'nefakt') { $oid = (int)post('oid'); if (q("UPDATE objednavka SET stav='nefakturovat' WHERE id=? AND stav IN ('nova','potvrdena')", [$oid])->rowCount()) { log_akcia('objednavka', $oid, 'nefakturuje sa'); flash('Objednávka označená: nefakturuje sa.'); } }
  if ($a === 'storno' || $a === 'storno_spat') { // objednávka sa fakturovať nebude (stornovaná) / vrátiť medzi pripravené
    $oid = (int)post('oid'); $nov = $a === 'storno' ? 'stornovana' : 'potvrdena';
    if (q("UPDATE objednavka SET stav=? WHERE id=? AND stav IN ('potvrdena','stornovana','nefakturovat','nova')", [$nov, $oid])->rowCount()) { log_akcia('objednavka', $oid, $a === 'storno' ? 'stornovaná – nefakturuje sa' : 'vrátená medzi pripravené na fakturáciu'); flash($a === 'storno' ? 'Objednávka označená ako stornovaná – nebude sa fakturovať.' : 'Objednávka je znova medzi pripravenými na fakturáciu.'); }
  }
  if ($a === 'oprav_cislo') { // skrytá faktúra mala zlé číslo – po oprave ju CRM hneď znova porovná so SuperFaktúrou
    $fid = (int)post('fid'); $c = mb_substr(trim(post('cislo')), 0, 40);
    if ($c !== '') { q('UPDATE faktura SET cislo=?, superfaktura_id=NULL, sf_token=NULL, zrusena=NULL, zrusena_dovod=NULL WHERE id=?', [$c, $fid]); $r = sf_nacitaj_platby(); $z = q('SELECT zrusena FROM faktura WHERE id=?', [$fid])->fetchColumn();
      flash($z ? 'Faktúra ' . $c . ' sa v SuperFaktúre stále nenašla – zostáva skrytá.' : 'Číslo opravené, faktúra ' . $c . ' sa našla v SuperFaktúre.'); }
  }
  if ($a === 'sf_platby') { $r = sf_nacitaj_platby(); flash($r['ok'] ? 'Údaje zo SuperFaktúry načítané – novo uhradených ' . $r['uhradene'] . ', skrytých (zmazané v SuperFaktúre) ' . $r['skryte'] . ($r['poistka'] ? ' · POZOR: ' . $r['poistka'] . ' faktúr chýba v SuperFaktúre naraz, preto som nič neskryl – skontrolujte to' : '') . '.' : $r['chyba']); }
  if ($a === 'zaplatena') {
    $f = q('SELECT * FROM faktura WHERE id=?', [(int)post('fid')])->fetch();
    if ($f) { q('UPDATE faktura SET zaplatena=? WHERE id=?', [post('dna') ?: date('Y-m-d'), $f['id']]); if (!q('SELECT 1 FROM faktura WHERE objednavka_id=? AND zaplatena IS NULL AND zrusena IS NULL', [$f['objednavka_id']])->fetchColumn()) q("UPDATE objednavka SET stav='zaplatena' WHERE id=? AND stav NOT IN ('zrusena','stornovana')", [$f['objednavka_id']]); log_akcia('objednavka', (int)$f['objednavka_id'], 'faktúra uhradená', (string)$f['cislo']); flash('Označené ako uhradené.'); }
  }
  go('faktury', array_filter(['f' => $_GET['f'] ?? '', 'projekt' => $_GET['projekt'] ?? '', 'pod' => $_GET['pod'] ?? '']));
}
// predvolená záložka: neuhradené; „Všetky“ = f=vsetky
$f = (string)($_GET['f'] ?? 'neuhradene'); $pod = (int)($_GET['pod'] ?? 0); $pj = (int)($_GET['projekt'] ?? 0);
if ($pod && !$pj) $pj = (int)q('SELECT projekt_id FROM podujatie WHERE id=?', [$pod])->fetchColumn();
$fw = '(?=0 OR p.projekt_id=?) AND (?=0 OR p.id=?)'; $fa = [$pj, $pj, $pod, $pod];
$projekty = q('SELECT id,nazov FROM projekt ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$pods = q("SELECT p.id, p.nazov, p.rocnik, (SELECT COUNT(*) FROM objednavka o WHERE o.podujatie_id=p.id AND (o.stav='potvrdena' OR EXISTS(SELECT 1 FROM faktura WHERE objednavka_id=o.id AND zrusena IS NULL))) n FROM podujatie p WHERE (?=0 OR p.projekt_id=?) ORDER BY p.rocnik DESC, p.datum IS NULL, p.datum, p.nazov", [$pj, $pj])->fetchAll();
$u = fn(array $ch) => url('faktury', array_filter(array_merge(['projekt' => $pj, 'pod' => $pod, 'f' => $f], $ch), fn($v) => $v !== '' && $v !== 0 && $v !== null));
// termín úhrady: splatnosť; ak chýba, vystavenie + 14 dní; ak chýba aj to, dátum podujatia (pri časopise mesiac vydania) + 14 dní
$TERM = "COALESCE(f.splatnost, f.vystavena + INTERVAL 14 DAY, COALESCE(p.datum, IF(p.nazov REGEXP '[0-9]{2}/[0-9]{4}', STR_TO_DATE(CONCAT('01/', REGEXP_SUBSTR(p.nazov, '[0-9]{2}/[0-9]{4}')), '%d/%m/%Y'), NULL)) + INTERVAL 14 DAY)";
$w = ['neuhradene' => 'f.zaplatena IS NULL', 'po_splatnosti' => "f.zaplatena IS NULL AND $TERM < CURDATE()", 'uhradene' => 'f.zaplatena IS NOT NULL'][$f] ?? '1';
$rows = q("SELECT f.*, $TERM termin, o.cislo obj, o.id oid, g.nazov org, p.nazov pod, pr.nazov projekt, pr.farba, pr.skratka FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id WHERE f.zrusena IS NULL AND $w AND $fw ORDER BY f.zaplatena IS NOT NULL, " . ($f === 'uhradene' ? 'f.zaplatena DESC' : 'termin') . ", f.id DESC LIMIT 1000", $fa)->fetchAll();
// pripravené na fakturáciu: potvrdené objednávky bez faktúry
$todo = q("SELECT o.id, o.cislo, g.nazov org, p.nazov pod, p.datum, pr.farba, pr.skratka, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma
  FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id
  WHERE o.stav='potvrdena' AND NOT EXISTS (SELECT 1 FROM faktura WHERE objednavka_id=o.id AND zrusena IS NULL) AND $fw ORDER BY p.datum IS NULL, p.datum, g.nazov LIMIT 300", $fa)->fetchAll();
$storn = q("SELECT o.id, o.cislo, g.nazov org, p.nazov pod, p.datum, pr.farba, pr.skratka, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma
  FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id WHERE o.stav='stornovana' AND $fw ORDER BY p.datum DESC, g.nazov LIMIT 300", $fa)->fetchAll();
$skryt = q("SELECT f.*, o.id oid, o.cislo obj, g.nazov org, p.nazov pod FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN organizacia g ON g.id=o.organizacia_id JOIN podujatie p ON p.id=o.podujatie_id WHERE f.zrusena IS NOT NULL AND $fw ORDER BY f.zrusena DESC LIMIT 300", $fa)->fetchAll();
$k = q("SELECT SUM(zaplatena IS NULL) nn, COALESCE(SUM(CASE WHEN zaplatena IS NULL THEN suma_s_dph END),0) ns,
  SUM(zaplatena IS NULL AND $TERM < CURDATE()) pn, COALESCE(SUM(CASE WHEN zaplatena IS NULL AND $TERM < CURDATE() THEN suma_s_dph END),0) ps,
  SUM(zaplatena >= DATE_FORMAT(CURDATE(),'%Y-%m-01')) zn, COALESCE(SUM(CASE WHEN zaplatena >= DATE_FORMAT(CURDATE(),'%Y-%m-01') THEN suma_s_dph END),0) zs FROM faktura f JOIN objednavka o ON o.id=f.objednavka_id JOIN podujatie p ON p.id=o.podujatie_id WHERE f.zrusena IS NULL AND f.typ<>'danovy_doklad' AND $fw", $fa)->fetch(); // daňový doklad nepočítame druhýkrát – suma je už v zálohovej faktúre
$sy = json_decode(nast('sf_sync', '{}'), true) ?: [];
layout_top('Faktúry', 'faktury', !empty($sy['ok']) ? 'Faktúry a platby sa preberajú zo SuperFaktúry každú hodinu · naposledy ' . e(date('j. n. H:i', strtotime($sy['cas']))) : 'Platby zo SuperFaktúry sa zatiaľ nenačítali',
  nast('sf_kluc') !== '' && can('edit') ? '<form method="post" style="margin:0">' . csrf_field() . '<input type="hidden" name="akcia" value="sf_platby"><button class="btn">Načítať platby teraz</button></form>' : '');
echo '<div style="display:flex;flex-direction:column;align-items:flex-start;gap:8px;margin-bottom:14px">';
echo '<div class="tabs" style="margin:0"><a href="' . $u(['projekt' => 0, 'pod' => 0]) . '" class="' . (!$pj ? 'on' : '') . '">Všetky projekty</a>'; foreach ($projekty as $kk => $t) echo '<a href="' . $u(['projekt' => $kk, 'pod' => 0]) . '" class="' . ($pj === $kk ? 'on' : '') . '">' . e($t) . '</a>'; echo '</div>';
echo '<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><form method="get" style="margin:0"><input type="hidden" name="p" value="faktury">' . ($pj ? '<input type="hidden" name="projekt" value="' . $pj . '">' : '') . ($f ? '<input type="hidden" name="f" value="' . e($f) . '">' : '') . '<select name="pod" onchange="this.form.submit()" style="min-width:300px;width:auto"><option value="">Podujatie / aktivita: všetky</option>';
$rk = null; foreach ($pods as $x) { if ($x['rocnik'] !== $rk) { echo ($rk !== null ? '</optgroup>' : '') . '<optgroup label="Ročník ' . e($x['rocnik']) . '">'; $rk = $x['rocnik']; } echo '<option value="' . $x['id'] . '"' . ($pod === (int)$x['id'] ? ' selected' : '') . '>' . e($x['nazov']) . ' (' . (int)$x['n'] . ')</option>'; } echo ($rk !== null ? '</optgroup>' : '') . '</select></form>';
echo ($pod || $pj ? '<a href="' . url('faktury') . '" class="muted" style="font-size:12.5px">× zrušiť filter</a>' : '') . '</div></div>';
?>
<div class="grid">
<section class="card kpi"><div class="l">Treba vyfakturovať</div><div class="v"><?= count($todo) ?></div><div class="s"><?= eur(array_sum(array_column($todo, 'suma'))) ?> bez DPH</div></section>
<section class="card kpi"><div class="l">Vystavené, nezaplatené</div><div class="v"><?= (int)$k['nn'] ?></div><div class="s"><?= eur($k['ns']) ?> s DPH</div></section>
<section class="card kpi"><div class="l">Po splatnosti</div><div class="v" style="color:#8A4512"><?= (int)$k['pn'] ?></div><div class="s"><?= eur($k['ps']) ?> s DPH · upomienka sa nepošle sama</div></section>
<section class="card kpi"><div class="l">Zaplatené tento mesiac</div><div class="v" style="color:#22663E"><?= (int)$k['zn'] ?></div><div class="s"><?= eur($k['zs']) ?> s DPH</div></section>
</div>
<?php echo '<div id="vystavene" style="scroll-margin-top:16px"></div><div class="tabs">'; foreach (['vsetky' => 'Všetky', 'neuhradene' => 'Neuhradené', 'po_splatnosti' => 'Po splatnosti', 'uhradene' => 'Uhradené'] as $kk => $t) echo '<a href="' . $u(['f' => $kk]) . '" class="' . ($f === $kk ? 'on' : '') . '">' . $t . '</a>'; echo '</div>';
card_start('Vystavené faktúry'); ?>
<div class="tw"><table><tr><th>Podujatie / aktivita</th><th>Faktúra</th><th>Klient</th><th>Objednávka</th><th class="r">Bez DPH</th><th class="r">S DPH</th><th>Splatnosť</th><th>Stav</th></tr>
<?php foreach ($rows as $x): $po = !$x['zaplatena'] && $x['termin'] && $x['termin'] < date('Y-m-d'); $dni = $po ? (int)floor((strtotime(date('Y-m-d')) - strtotime($x['termin'])) / 86400) : 0; ?><tr><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <span style="font-weight:500"><?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT |^Interview Day ~u', '', $x['pod'])) ?></span></td><td style="white-space:nowrap"><?= ($x['typ'] ?? 'faktura') !== 'faktura' ? '<span class="sf-typ t-' . e($x['typ']) . '" style="margin-right:6px">' . ($x['typ'] === 'zalohova' ? 'záloha' : 'daňový doklad') . '</span>' : '' ?><?php if ($x['superfaktura_id']): ?><a href="https://moja.superfaktura.sk/invoices/view/<?= (int)$x['superfaktura_id'] ?>" target="_blank" rel="noopener" title="Otvoriť v SuperFaktúre"><?= e($x['cislo']) ?></a><?php else: ?><?= e($x['cislo'] ?: '–') ?><?php endif; ?></td><td><?= e($x['org']) ?></td><td><a href="<?= url('objednavka', ['id' => $x['oid']]) ?>"><?= e($x['obj']) ?></a></td><td class="r"><?= eur($x['suma_bez_dph']) ?></td><td class="r"><?= eur($x['suma_s_dph']) ?></td><td style="white-space:nowrap;<?= $po ? 'color:#8A4512;font-weight:600' : '' ?>"><?= $x['splatnost'] ? datum($x['splatnost']) : ($x['termin'] ? '<span title="Splatnosť nie je zadaná – počítame 14 dní od vystavenia alebo podujatia">~ ' . datum($x['termin']) . '</span>' : '–') ?></td>
<td><?php if ($x['zaplatena']): ?><?= chip('zaplatena') ?> <span class="muted"><?= datum($x['zaplatena']) ?></span><?php else: ?><span class="chip" style="background:<?= $po ? '#FBEBDD;color:#8A4512' : '#FFF4DE;color:#8A5A00' ?>"><?= $po ? $dni . ' dní po splatnosti' : 'čaká' ?></span>
<?php if (can('edit')): ?> <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="zaplatena"><input type="hidden" name="fid" value="<?= $x['id'] ?>"><button class="btn sm" title="Označiť ako uhradenú dnes">Uhradená</button></form><?php endif; endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="muted">Žiadne faktúry.</td></tr><?php endif; ?></table></div>
<?php card_end(); ?>
<?php card_start('Pripravené na fakturáciu (' . count($todo) . ')', '<span class="muted">Potvrdené objednávky bez faktúry · nič sa nevystaví ani neodošle samo</span>'); ?>
<div class="tw"><table><tr><th>Podujatie / aktivita</th><th>Objednávka</th><th>Klient</th><th>Dátum</th><th class="r">Bez DPH</th><?php if (can('edit')): ?><th>Zapísať číslo faktúry zo SuperFaktúry</th><?php endif; ?></tr>
<?php foreach ($todo as $x): ?><tr><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <span style="font-weight:500"><?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT |^Interview Day ~u', '', $x['pod'])) ?></span></td><td style="white-space:nowrap"><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['cislo']) ?></a></td><td><?= e($x['org']) ?></td><td style="white-space:nowrap"><?= datum($x['datum']) ?></td><td class="r"><?= eur($x['suma']) ?></td>
<?php if (can('edit')): ?><td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="akcia" value="zapis"><input type="hidden" name="oid" value="<?= $x['id'] ?>"><input name="cislo" placeholder="č. faktúry" required style="width:110px;border:1px solid var(--line);border-radius:8px;padding:0 8px;font:inherit"><input type="date" name="splatnost" title="Splatnosť" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" style="border:1px solid var(--line);border-radius:8px;padding:0 6px;font:inherit"><button class="btn sm">Zapísať</button></form>
<form method="post" style="margin-top:6px;display:inline-block"><?= csrf_field() ?><input type="hidden" name="akcia" value="nefakt"><input type="hidden" name="oid" value="<?= $x['id'] ?>"><button class="ob-link nf-link">Nefakturovať</button></form>
<form method="post" style="margin-top:6px;display:inline-block" onsubmit="return confirm('Objednávka <?= e($x['cislo']) ?> je stornovaná a faktúra sa k nej robiť nebude?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="storno"><input type="hidden" name="oid" value="<?= $x['id'] ?>"><button class="ob-link st-link">Stornovaná – nefakturovať</button></form></td><?php endif; ?></tr><?php endforeach; ?>
<?php if (!$todo): ?><tr><td colspan="6" class="muted">Všetko vyfakturované.</td></tr><?php endif; ?></table></div>
<p class="muted" style="margin-bottom:0;font-size:12.5px">Faktúru vystavte v SuperFaktúre (alebo priamo na karte objednávky) a jej číslo zapíšte sem. Keď ju klient zaplatí, CRM ju označí ako uhradenú samo. Ak sa objednávka fakturovať nebude, kliknite „Stornovaná – nefakturovať“.</p>
<?php if ($storn): ?><details class="st-box"><summary>Stornované objednávky – nefakturujú sa (<?= count($storn) ?> · <?= eur(array_sum(array_column($storn, 'suma'))) ?> bez DPH)</summary>
<div class="tw"><table><?php foreach ($storn as $x): ?><tr class="st-row"><td style="white-space:nowrap"><?= druh_stitok($x['skratka'], $x['farba']) ?> <?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT |^Interview Day ~u', '', $x['pod'])) ?></td><td><a href="<?= url('objednavka', ['id' => $x['id']]) ?>"><?= e($x['cislo']) ?></a></td><td><?= e($x['org']) ?></td><td class="r"><s><?= eur($x['suma']) ?></s></td><td><?= chip('stornovana') ?></td>
<?php if (can('edit')): ?><td><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="storno_spat"><input type="hidden" name="oid" value="<?= $x['id'] ?>"><button class="ob-link">vrátiť medzi pripravené</button></form></td><?php endif; ?></tr><?php endforeach; ?></table></div></details><?php endif; ?>
<?php card_end();
if ($skryt) { card_start('Skryté faktúry – nie sú v SuperFaktúre (' . count($skryt) . ')', '<span class="muted">nerátajú sa do súm ani upomienok</span>'); ?>
<p class="muted" style="margin-top:0;font-size:12.5px">SuperFaktúra je hlavný zdroj. Faktúru, ktorú v nej niekto zmazal alebo stornoval, CRM samo skryje. Ak sa tam znova objaví, CRM ju vráti. Keď bolo v CRM iba zle zapísané číslo, opravte ho tu.</p>
<div class="tw"><table><tr><th>Faktúra</th><th>Klient</th><th>Objednávka</th><th class="r">S DPH</th><th>Prečo skrytá</th><?php if (can('edit')): ?><th>Opraviť číslo</th><?php endif; ?></tr>
<?php foreach ($skryt as $x): ?><tr class="zr-row"><td><s><?= e($x['cislo']) ?></s></td><td><?= e($x['org']) ?></td><td><a href="<?= url('objednavka', ['id' => $x['oid']]) ?>"><?= e($x['obj']) ?></a></td><td class="r"><?= eur($x['suma_s_dph']) ?></td><td><?= e($x['zrusena_dovod'] ?: 'nie je v SuperFaktúre') ?> <span class="muted"><?= datum(substr($x['zrusena'], 0, 10)) ?></span></td>
<?php if (can('edit')): ?><td><form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="akcia" value="oprav_cislo"><input type="hidden" name="fid" value="<?= $x['id'] ?>"><input name="cislo" required value="<?= e($x['cislo']) ?>" style="width:120px;border:1px solid var(--line);border-radius:8px;padding:0 8px;font:inherit"><button class="btn sm">Overiť</button></form></td><?php endif; ?></tr><?php endforeach; ?></table></div>
<?php card_end(); }
 layout_bottom();
