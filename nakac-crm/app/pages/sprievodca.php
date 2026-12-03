<?php
// Sprievodca novým podujatím: 1 podujatie → 2 cenník → 3 vystavovatelia → 4 náklady
need('edit');
$id = (int)($_GET['id'] ?? 0); $krok = max(1, min(4, (int)($_GET['krok'] ?? 1)));
$p = $id ? q('SELECT p.*, pr.nazov projekt, pr.skratka, pr.farba FROM podujatie p JOIN projekt pr ON pr.id=p.projekt_id WHERE p.id=?', [$id])->fetch() : null;
if ($id && !$p) go('sprievodca');
if (!$p) $krok = 1;
$predRocnik = fn(string $r) => ((int)$r - 1) . '/' . substr((string)(int)$r, 2);
// minuloročné podujatie: rovnaký projekt a mesto, predchádzajúci ročník
$vlani = function (array $p) use ($predRocnik) {
  if (!empty($p['zdroj_id'])) return (int)$p['zdroj_id'];
  return (int)q('SELECT id FROM podujatie WHERE projekt_id=? AND rocnik=? AND id<>? AND (mesto=? OR (? IS NULL AND druh=?)) ORDER BY datum DESC LIMIT 1', [$p['projekt_id'], $predRocnik($p['rocnik']), $p['id'], $p['mesto'], $p['mesto'], $p['druh']])->fetchColumn();
};
$PF = ['projekt_id', 'rocnik', 'nazov', 'druh', 'mesto', 'kraj_id', 'datum', 'miesto', 'kapacita', 'uzavierka'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = post('akcia');
  if ($a === 'podujatie') {
    if (post('nazov') === '' || post('rocnik') === '') { flash('Vyplňte názov a ročník.'); go('sprievodca', $id ? ['id' => $id] : []); }
    $v = []; foreach ($PF as $k) $v[$k] = post($k) === '' ? null : post($k);
    $src = (int)post('zdroj') ? q('SELECT * FROM podujatie WHERE id=?', [(int)post('zdroj')])->fetch() : null;
    if ($src) foreach (['mesto', 'kraj_id', 'miesto', 'kapacita'] as $k) if ($v[$k] === null) $v[$k] = $src[$k];
    if ($id) q('UPDATE podujatie SET ' . implode(',', array_map(fn($k) => "$k=?", $PF)) . ' WHERE id=?', [...array_values($v), $id]);
    else { q('INSERT INTO podujatie (' . implode(',', $PF) . ') VALUES (' . rtrim(str_repeat('?,', count($PF)), ',') . ')', array_values($v)); $id = (int)db()->lastInsertId(); }
    if ($src && post('kopia_naklady') && !q('SELECT 1 FROM naklad WHERE podujatie_id=?', [$id])->fetchColumn())
      q('INSERT INTO naklad (podujatie_id,polozka,kategoria,cena_bez_dph,sadzba_dph,dodavatel,zaplatene,plan) SELECT ?,polozka,kategoria,cena_bez_dph,sadzba_dph,dodavatel,0,1 FROM naklad WHERE podujatie_id=?', [$id, $src['id']]);
    if ($src) nast_uloz('zdroj_pod_' . $id, (string)$src['id']);
    log_akcia('podujatie', $id, 'uložené v sprievodcovi'); flash('Podujatie uložené.'); go('sprievodca', ['id' => $id, 'krok' => 2]);
  }
  if ($a === 'kopia_cennik' && $p) {
    $pct = num(post('pct', '0')); $z = $predRocnik($p['rocnik']);
    foreach (q('SELECT * FROM cennik_polozka WHERE projekt_id=? AND rocnik=? AND podujatie_id IS NULL AND aktivna=1', [$p['projekt_id'], $z])->fetchAll() as $c) {
      $cena = $c['povinna'] ? (float)$c['cena_bez_dph'] : round((float)$c['cena_bez_dph'] * (1 + $pct / 100), 2);
      $sh = fn($d) => $d ? date('Y-m-d', strtotime($d . ' +1 year')) : null;
      q('INSERT INTO cennik_polozka (projekt_id,rocnik,nazov,jednotka,velkost_m2,cena_bez_dph,sadzba_dph,platne_od,platne_do,aktivna,povinna) VALUES (?,?,?,?,?,?,?,?,?,1,?)',
        [$p['projekt_id'], $p['rocnik'], $c['nazov'], $c['jednotka'], $c['velkost_m2'], $cena, $c['sadzba_dph'], $sh($c['platne_od']) ?? date('Y-m-d'), $sh($c['platne_do']), $c['povinna']]);
    }
    flash('Cenník skopírovaný z ročníka ' . $z . ($pct ? ' (ceny ' . ($pct > 0 ? '+' : '') . $pct . ' %)' : '') . '.'); go('sprievodca', ['id' => $id, 'krok' => 2]);
  }
  if ($a === 'ceny' && $p) {
    foreach ((array)($_POST['cena'] ?? []) as $cid => $val) if (trim((string)$val) !== '') q('UPDATE cennik_polozka SET cena_bez_dph=? WHERE id=? AND projekt_id=? AND rocnik=?', [num($val), (int)$cid, $p['projekt_id'], $p['rocnik']]);
    flash('Cenník uložený.'); go('sprievodca', ['id' => $id, 'krok' => post('dalej') ? 3 : 2]);
  }
  if ($a === 'vystavovatelia' && $p) {
    $n = 0;
    foreach ((array)($_POST['org'] ?? []) as $oid => $on) {
      $oid = (int)$oid; if (!$on || q("SELECT 1 FROM objednavka WHERE podujatie_id=? AND organizacia_id=? AND stav<>'zrusena'", [$id, $oid])->fetchColumn()) continue;
      $v = num($_POST['m2'][$oid] ?? '0');
      q("INSERT INTO objednavka (cislo,organizacia_id,podujatie_id,zdroj,stav,vytvoril_id) VALUES (?,?,?,'rucne','nova',?)", [nove_cislo(), $oid, $id, user()['id']]);
      $o = (int)db()->lastInsertId(); pridaj_povinne($o, $id);
      if ($v > 0) { $f = cena_stanku($id, $v); if ($f) vloz($o, (int)$f['id'], $f['nazov'], 1, $v, (float)$f['cena_bez_dph'], (float)$f['sadzba_dph']); elseif ($r = cena_m2($id)) vloz($o, (int)$r['id'], 'Stánok ' . m2txt($v) . ' m²', $v, $v, (float)$r['cena_bez_dph'], (float)$r['sadzba_dph']); }
      log_akcia('objednavka', $o, 'vytvorená v sprievodcovi'); $n++;
    }
    flash($n ? "Vytvorených objednávok: $n (stav Nová)." : 'Nevybrali ste nikoho nového.'); go('sprievodca', ['id' => $id, 'krok' => 3]);
  }
  if ($a === 'naklad' && $p && post('polozka') !== '') {
    $kat = in_array(post('kategoria'), KATEGORIE, true) ? post('kategoria') : 'ine';
    q('INSERT INTO naklad (podujatie_id,polozka,kategoria,cena_bez_dph,sadzba_dph,dodavatel,zaplatene,plan) VALUES (?,?,?,?,?,?,0,?)', [$id, post('polozka'), $kat, num(post('cena')), num(post('sadzba', '23')), post('dodavatel') ?: null, post('plan') ? 1 : 0]);
    flash('Náklad pridaný.'); go('sprievodca', ['id' => $id, 'krok' => 4]);
  }
  if ($a === 'skutocny' && $p) { q('UPDATE naklad SET plan=1-plan WHERE id=? AND podujatie_id=?', [(int)post('nid'), $id]); go('sprievodca', ['id' => $id, 'krok' => 4]); }
  if ($a === 'zmaz' && $p) { q('DELETE FROM naklad WHERE id=? AND podujatie_id=?', [(int)post('nid'), $id]); go('sprievodca', ['id' => $id, 'krok' => 4]); }
  go('sprievodca', ['id' => $id, 'krok' => $krok]);
}
if ($p) $p['zdroj_id'] = nast('zdroj_pod_' . $id);

// stav krokov
$ok = [1 => (bool)$p, 2 => $p && q('SELECT 1 FROM cennik_polozka WHERE projekt_id=? AND rocnik=? AND aktivna=1', [$p['projekt_id'], $p['rocnik']])->fetchColumn(),
  3 => $p && q("SELECT 1 FROM objednavka WHERE podujatie_id=? AND stav<>'zrusena'", [$id])->fetchColumn(), 4 => $p && q('SELECT 1 FROM naklad WHERE podujatie_id=?', [$id])->fetchColumn()];
$KROKY = [1 => ['Podujatie', 'dátum, miesto, kapacita'], 2 => ['Cenník', 'stánky, poplatok, služby'], 3 => ['Vystavovatelia', 'objednávky a stánky'], 4 => ['Náklady', 'hala, ľudia, catering']];
layout_top($p ? $p['nazov'] : 'Nové podujatie', 'podujatia', '<a href="' . url('podujatia') . '">Podujatia</a> / ' . ($p ? 'sprievodca' : 'nové podujatie'), $p ? btn('Otvoriť podujatie', url('podujatie', ['id' => $id])) : '');
echo '<div class="wf">';
foreach ($KROKY as $k => [$t, $s]) { $cls = $k === $krok ? 'now' : ($ok[$k] ? 'ok' : '');
  echo '<a class="' . $cls . '" href="' . ($p ? url('sprievodca', ['id' => $id, 'krok' => $k]) : '#') . '"><span class="nm">' . ($ok[$k] && $k !== $krok ? '✓' : $k) . '</span><span><b>' . $t . '</b><small>' . $s . '</small></span></a>'; }
echo '</div>';

if ($krok === 1) {
  $projekty = q('SELECT id,nazov FROM projekt WHERE aktivny=1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
  $vsetky = q("SELECT p.id, CONCAT(p.nazov,' (',p.rocnik,')') n FROM podujatie p" . ($id ? ' WHERE p.id<>' . $id : '') . " ORDER BY p.datum IS NULL, p.datum DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
  $x = $p ?: ['projekt_id' => '', 'rocnik' => ((int)rocnik_aktualny() + 1) . '/' . substr((string)((int)rocnik_aktualny() + 2), 2), 'druh' => 'podujatie', 'nazov' => '', 'mesto' => '', 'kraj_id' => '', 'datum' => '', 'miesto' => '', 'kapacita' => '', 'uzavierka' => ''];
  card_start(); ?>
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="podujatie">
<label class="fl">Projekt<select name="projekt_id"><?= select_opts($projekty, $x['projekt_id']) ?></select></label><label class="fl">Ročník<input name="rocnik" value="<?= e($x['rocnik']) ?>" required placeholder="2027/28"></label>
<label class="fl">Druh<select name="druh"><?= select_opts(['podujatie' => 'podujatie (výstava, veľtrh)', 'cislo_casopisu' => 'číslo časopisu'], $x['druh']) ?></select></label>
<label class="fl" style="flex:2 1 360px">Názov<input name="nazov" value="<?= e($x['nazov']) ?>" required placeholder="napr. Kam na vysokú Trnava 2027 alebo Kam po strednej 09/2027"></label>
<label class="fl">Dátum<input type="date" name="datum" value="<?= e($x['datum']) ?>"></label><label class="fl">Uzávierka objednávok<input type="date" name="uzavierka" value="<?= e($x['uzavierka']) ?>"></label>
<label class="fl">Mesto<input name="mesto" value="<?= e($x['mesto']) ?>"></label><label class="fl">Kraj<select name="kraj_id"><option value="">–</option><?= select_opts(q('SELECT id,nazov FROM kraj')->fetchAll(PDO::FETCH_KEY_PAIR), $x['kraj_id']) ?></select></label>
<label class="fl">Miesto konania<input name="miesto" value="<?= e($x['miesto']) ?>"></label><label class="fl">Kapacita stánkov / plôch<input type="number" min="0" name="kapacita" value="<?= e($x['kapacita']) ?>"></label>
<?php if (!$p): ?><label class="fl" style="flex:2 1 360px">Skopírovať z minulého roka (nepovinné)<select name="zdroj"><option value="">– nekopírovať –</option><?= select_opts($vsetky, '') ?></select></label>
<label class="fl" style="flex:1 1 220px;flex-direction:row;align-items:center;gap:8px;align-self:flex-end;height:34px"><input type="checkbox" name="kopia_naklady" value="1" checked> prevziať aj náklady ako plán</label><?php endif; ?>
<div style="flex-basis:100%;display:flex;gap:8px;border-top:1px solid var(--line2);padding-top:12px;margin-top:4px"><a class="btn" href="<?= url('podujatia') ?>">Zrušiť</a><button class="btn pri" style="margin-left:auto">Uložiť a pokračovať na cenník →</button></div></form>
<p class="muted" style="margin:10px 0 0">Pri kopírovaní sa prázdne polia (mesto, kraj, miesto, kapacita) doplnia z vybraného podujatia a jeho náklady sa prenesú ako „plán“.</p>
<?php card_end(); }

if ($krok === 2) {
  $c = q('SELECT * FROM cennik_polozka WHERE projekt_id=? AND rocnik=? AND aktivna=1 AND (podujatie_id IS NULL OR podujatie_id=?) ORDER BY podujatie_id IS NOT NULL, povinna DESC, jednotka<>"stánok", velkost_m2, nazov', [$p['projekt_id'], $p['rocnik'], $id])->fetchAll();
  $z = $predRocnik($p['rocnik']); $zn = (int)q('SELECT COUNT(*) FROM cennik_polozka WHERE projekt_id=? AND rocnik=? AND podujatie_id IS NULL AND aktivna=1', [$p['projekt_id'], $z])->fetchColumn();
  card_start('Cenník ' . $p['rocnik'] . ' · ' . $p['projekt'], '<span class="muted">platí pre všetky podujatia ročníka · <a href="' . url('cennik', ['rocnik' => $p['rocnik'], 'projekt' => $p['projekt_id']]) . '">celý cenník a nové položky</a></span>');
  if (!$c) { ?><div style="background:#F3F7FE;border:1px solid #E1E9F8;border-radius:10px;padding:14px"><b>Cenník ročníka <?= e($p['rocnik']) ?> ešte nie je.</b>
<?php if ($zn): ?><form method="post" class="f" style="margin-top:10px;align-items:flex-end"><?= csrf_field() ?><input type="hidden" name="akcia" value="kopia_cennik"><span class="muted" style="flex:2 1 300px">Skopírujem <?= $zn ?> položiek z ročníka <?= e($z) ?> – potom prepíšete len to, čo sa mení. Registračný poplatok sa nemení.</span><label class="fl" style="flex:0 1 160px">Zvýšiť ceny o %<input name="pct" value="0" inputmode="decimal"></label><button class="btn pri">Skopírovať cenník <?= e($z) ?></button></form>
<?php else: ?><p class="muted">Minuloročný cenník nie je. <a href="<?= url('cennik', ['rocnik' => $p['rocnik'], 'projekt' => $p['projekt_id']]) ?>">Zadať cenník</a></p><?php endif; ?></div>
<?php } else { ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="ceny"><div class="tw"><table><tr><th>Položka</th><th>Jednotka</th><th>Platí do</th><th class="r">Cena bez DPH</th></tr>
<?php foreach ($c as $x): ?><tr><td><?= e($x['nazov']) ?><?= $x['povinna'] ? ' <span class="chip" style="background:#FFF4DF;color:#7A5410">ku každej objednávke</span>' : '' ?><?= $x['podujatie_id'] ? ' <span class="chip" style="background:#EEF0F1;color:#55606A">len toto podujatie</span>' : '' ?></td><td class="muted"><?= $x['jednotka'] === 'stánok' ? 'celý stánok' : ($x['jednotka'] === 'm²' ? 'za 1 m²' : e($x['jednotka'])) ?></td><td class="muted"><?= datum($x['platne_do']) ?></td><td class="r"><input name="cena[<?= $x['id'] ?>]" value="<?= e(number_format((float)$x['cena_bez_dph'], 2, ',', '')) ?>" style="width:110px;text-align:right;height:30px"> €</td></tr><?php endforeach; ?></table></div>
<div style="display:flex;gap:8px;padding-top:12px"><a class="btn" href="<?= url('sprievodca', ['id' => $id, 'krok' => 1]) ?>">← Späť</a><button class="btn" style="margin-left:auto">Uložiť</button><button class="btn pri" name="dalej" value="1">Uložiť a pokračovať na vystavovateľov →</button></div></form><?php }
  card_end(); }

if ($krok === 3) {
  $vid = $vlani($p);
  $teraz = q("SELECT o.id, o.cislo, o.stav, g.nazov, (SELECT SUM(mnozstvo*cena_bez_dph*(1-zlava_pct/100)) FROM objednavka_polozka WHERE objednavka_id=o.id) suma, (SELECT MAX(velkost_m2) FROM objednavka_polozka WHERE objednavka_id=o.id) m2 FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id WHERE o.podujatie_id=? AND o.stav<>'zrusena' ORDER BY g.nazov", [$id])->fetchAll();
  $uz = array_flip(q("SELECT organizacia_id FROM objednavka WHERE podujatie_id=? AND stav<>'zrusena'", [$id])->fetchAll(PDO::FETCH_COLUMN));
  $vl = $vid ? q("SELECT g.id, g.nazov, g.typ, MAX(op.velkost_m2) m2, SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)) suma FROM objednavka o JOIN organizacia g ON g.id=o.organizacia_id LEFT JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.podujatie_id=? AND o.stav<>'zrusena' GROUP BY g.id ORDER BY g.nazov", [$vid])->fetchAll() : [];
  $vlNazov = $vid ? q('SELECT nazov FROM podujatie WHERE id=?', [$vid])->fetchColumn() : '';
  card_start('Vlaňajší vystavovatelia' . ($vlNazov ? ' – ' . $vlNazov : ''), btn('+ Iný klient (nová objednávka)', url('objednavka', ['pod' => $id])));
  if (!$vl) echo '<p class="muted" style="margin:0">Minuloročné podujatie v rovnakom meste sa nenašlo. Vystavovateľov pridáte cez „Iný klient“.</p>';
  else { ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="vystavovatelia"><div class="tw"><table><tr><th style="width:34px"><input type="checkbox" onclick="document.querySelectorAll('.vyb').forEach(c=>{if(!c.disabled)c.checked=this.checked})" title="Vybrať všetkých"></th><th>Vystavovateľ</th><th>Vlani</th><th class="r">Stánok m² teraz</th><th>Stav</th></tr>
<?php foreach ($vl as $x): $je = isset($uz[$x['id']]); ?><tr><td><input type="checkbox" class="vyb" name="org[<?= $x['id'] ?>]" value="1" <?= $je ? 'checked disabled' : '' ?>></td><td><a href="<?= url('klient', ['id' => $x['id']]) ?>" style="color:var(--ink);font-weight:500"><?= e($x['nazov']) ?></a></td><td class="muted"><?= $x['m2'] ? e(m2txt((float)$x['m2'])) . ' m² · ' : '' ?><?= eur($x['suma']) ?></td><td class="r"><input name="m2[<?= $x['id'] ?>]" value="<?= $x['m2'] ? e(m2txt((float)$x['m2'])) : '' ?>" style="width:70px;text-align:right;height:30px" <?= $je ? 'disabled' : '' ?>></td><td><?= $je ? chip('potvrdena') . ' <span class="muted">už prihlásený</span>' : '<span class="muted">zatiaľ nie</span>' ?></td></tr><?php endforeach; ?></table></div>
<div style="display:flex;gap:8px;padding-top:12px;align-items:center"><a class="btn" href="<?= url('sprievodca', ['id' => $id, 'krok' => 2]) ?>">← Späť</a><span class="muted">Vybraným sa vytvorí objednávka (stav Nová) s registračným poplatkom a stánkom podľa nového cenníka.</span><button class="btn pri" style="margin-left:auto">Vytvoriť objednávky vybraným</button></div></form>
<?php }
  card_end();
  card_start('Prihlásení na ' . $p['nazov'] . ' (' . count($teraz) . ')', btn('Pokračovať na náklady →', url('sprievodca', ['id' => $id, 'krok' => 4]), true));
  if (!$teraz) echo '<p class="muted" style="margin:0">Zatiaľ nikto.</p>';
  else { echo '<div class="tw"><table><tr><th>Číslo</th><th>Vystavovateľ</th><th class="r">m²</th><th class="r">Bez DPH</th><th>Stav</th></tr>'; foreach ($teraz as $x) echo '<tr><td><a href="' . url('objednavka', ['id' => $x['id']]) . '">' . e($x['cislo']) . '</a></td><td>' . e($x['nazov']) . '</td><td class="r">' . ($x['m2'] ? e(m2txt((float)$x['m2'])) : '') . '</td><td class="r">' . eur($x['suma']) . '</td><td>' . chip($x['stav']) . '</td></tr>'; echo '</table></div>'; }
  card_end(); }

if ($krok === 4) {
  $n = q('SELECT * FROM naklad WHERE podujatie_id=? ORDER BY plan DESC, kategoria, polozka', [$id])->fetchAll();
  $vid = $vlani($p); $vlS = $vid ? (float)q('SELECT COALESCE(SUM(cena_bez_dph),0) FROM naklad WHERE podujatie_id=? AND plan=0', [$vid])->fetchColumn() : null;
  $v = q('SELECT * FROM vysledok_podujatia WHERE id=?', [$id])->fetch();
  $nakl = array_sum(array_map(fn($x) => (float)$x['cena_bez_dph'], $n)); $obj = (int)q("SELECT COUNT(*) FROM objednavka WHERE podujatie_id=? AND stav<>'zrusena'", [$id])->fetchColumn();
  $priemer = $obj ? $v['prijmy'] / $obj : 0; $bod = $priemer > 0 ? (int)ceil($nakl / $priemer) : null; ?>
<div class="cols"><div class="w2"><?php card_start('Náklady'); ?>
<div class="tw"><table><tr><th>Položka</th><th>Kategória</th><th class="r">Bez DPH</th><th>Druh</th><th></th></tr>
<?php foreach ($n as $x): ?><tr><td><?= e($x['polozka']) ?><?= $x['dodavatel'] ? '<div class="muted" style="font-size:11.5px">' . e($x['dodavatel']) . '</div>' : '' ?></td><td class="muted"><?= e(KAT_NAZOV[$x['kategoria']] ?? $x['kategoria']) ?></td><td class="r"><?= eur($x['cena_bez_dph']) ?></td>
<td><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="skutocny"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm" title="Prepnúť plán / skutočný"><?= $x['plan'] ? 'plán → skutočný' : 'skutočný' ?></button></form></td>
<td class="r"><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz"><input type="hidden" name="nid" value="<?= $x['id'] ?>"><button class="btn sm" title="Zmazať" aria-label="Zmazať">×</button></form></td></tr><?php endforeach; ?>
<?php if (!$n): ?><tr><td colspan="5" class="muted">Zatiaľ žiadne náklady.</td></tr><?php endif; ?></table></div>
<form method="post" class="f" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="akcia" value="naklad"><label class="fl" style="flex:2 1 220px">Položka<input name="polozka" required placeholder="napr. Hala – prenájom"></label><label class="fl">Kategória<select name="kategoria"><?= select_opts(KAT_NAZOV, 'priestor') ?></select></label><label class="fl" style="flex:0 1 130px">Bez DPH<input name="cena" required inputmode="decimal"></label><label class="fl">Dodávateľ<input name="dodavatel"></label><label class="fl" style="flex:0 1 120px">Druh<select name="plan"><?= select_opts(['1' => 'plán', '0' => 'skutočný'], '1') ?></select></label><div style="align-self:flex-end"><button class="btn pri">Pridať</button></div></form>
<?php card_end(); ?></div><div><?php card_start('Odhad výsledku'); ?>
<div style="display:flex;justify-content:space-between;margin-bottom:6px"><span>Príjmy (<?= $obj ?> objednávok)</span><b><?= eur($v['prijmy']) ?></b></div>
<div style="display:flex;justify-content:space-between;margin-bottom:6px"><span>Náklady (plán + skutočné)</span><b><?= eur($nakl) ?></b></div>
<?php if ($vlS !== null): ?><div class="muted" style="margin-bottom:6px">vlani skutočné náklady <?= eur($vlS) ?></div><?php endif; ?>
<div style="display:flex;justify-content:space-between;border-top:1px solid var(--line2);padding-top:10px;font-size:15px"><span>Zisk</span><b class="<?= $v['prijmy'] - $nakl >= 0 ? 'plus' : 'minus' ?>"><?= eur($v['prijmy'] - $nakl) ?></b></div>
<p class="muted" style="margin:8px 0 12px"><?= $bod ? 'Bod zvratu: ' . $bod . '. objednávka' : 'Bod zvratu sa ukáže po prvých objednávkach.' ?></p>
<a class="btn pri" style="width:100%;justify-content:center" href="<?= url('podujatie', ['id' => $id]) ?>">Dokončiť – podujatie je pripravené</a>
<?php card_end(); ?></div></div>
<?php }
layout_bottom();
