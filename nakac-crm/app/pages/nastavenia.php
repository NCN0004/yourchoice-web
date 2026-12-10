<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  need('admin'); $a = post('akcia');
  if ($a === 'notif') { $m = post('notif_komu'); if (filter_var($m, FILTER_VALIDATE_EMAIL)) { nast_uloz('notif_komu', $m); flash('Uložené.'); } else flash('Neplatná e-mailová adresa.'); }
  if ($a === 'smtp') {
    nast_uloz('smtp_host', post('smtp_host')); nast_uloz('smtp_port', (string)((int)post('smtp_port') ?: 465)); nast_uloz('smtp_user', post('smtp_user') ?: 'crm@nakac.sk');
    if (post('smtp_heslo') !== '') nast_uloz('smtp_heslo', post('smtp_heslo'));
    nast_uloz('emaily_zapnute', post('emaily_zapnute') === '1' ? '1' : '0'); nast_uloz('ranny_prehlad', post('ranny_prehlad') === '1' ? '1' : '0');
    flash('Nastavenia e-mailov uložené.');
  }
  if ($a === 'test') { $ok = posli_email(nast('notif_komu', 'info@nakac.sk'), 'CRM NAKAC – skúšobný e-mail', "Toto je skúšobný e-mail z CRM NAKAC.\nAk ho čítate, odosielanie funguje.\n"); flash($ok ? 'Skúšobný e-mail odoslaný na ' . nast('notif_komu', 'info@nakac.sk') . '.' : 'E-mail sa neodoslal. Skontrolujte, či je odosielanie zapnuté, server a heslo.'); }
  if ($a === 'se') {
    nast_uloz('se_user', post('se_user')); if (post('se_kluc') !== '') nast_uloz('se_kluc', post('se_kluc'));
    if (post('se_zoznam') !== '') nast_uloz('se_zoznam', post('se_zoznam')); nast_uloz('se_auto', post('se_auto') === '1' ? '1' : '0');
    $r = se_zoznamy_nacitaj(); flash($r['ok'] ? 'SmartEmailing pripojený – načítaných zoznamov: ' . count($r['zoznamy']) . '.' : 'SmartEmailing sa nepodarilo pripojiť (' . ($r['kod'] ?? 0) . '). Skontrolujte meno a API kľúč.');
  }
  if ($a === 'sf') {
    nast_uloz('sf_email', post('sf_email')); if (post('sf_kluc') !== '') nast_uloz('sf_kluc', post('sf_kluc'));
    if (post('sf_firma') !== '') nast_uloz('sf_firma', post('sf_firma'));
    $r = sf_firmy_nacitaj();
    flash($r['ok'] ? 'SuperFaktúra pripojená – ' . (count($r['firmy']) === 1 ? 'firma: ' . reset($r['firmy']) : 'nájdené firmy: ' . count($r['firmy']) . ', vyberte NAKAC') . '.' : 'SuperFaktúru sa nepodarilo pripojiť' . ($r['chyba'] !== '' ? ' (' . $r['chyba'] . ')' : ' (' . $r['kod'] . ')') . '. Skontrolujte e-mail a API kľúč.');
  }
  if ($a === 'sf_platby') { $r = sf_nacitaj_platby(); flash($r['ok'] ? 'Zo SuperFaktúry: ' . $r['v_sf'] . ' faktúr, spárovaných s CRM ' . $r['sparovane'] . ', novo označených ako uhradené ' . $r['uhradene'] . '.' . (($r['nesparovane'] || $r['bez_cisla']) ? ' Na kontrolu: ' . (count($r['nesparovane']) + count($r['bez_cisla'])) . ' neuhradených faktúr – zoznam je nižšie.' : '') : $r['chyba']); }
  if ($a === 'se_odosli') { $r = se_odosli(500); flash($r['ok'] ? 'Do SmartEmailingu odoslaných kontaktov: ' . $r['pocet'] . '.' : $r['chyba']); }
  if ($a === 'report') {
    $adr = array_filter(array_map('trim', preg_split('~[,;]~', post('report_komu'))), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL));
    if ($adr) nast_uloz('report_komu', implode(', ', $adr)); nast_uloz('report_zapnuty', post('report_zapnuty') === '1' ? '1' : '0'); flash('Týždenný report uložený.');
  }
  if ($a === 'report_teraz') flash(report_posli() ? 'Týždenný report odoslaný na ' . nast('report_komu') . '.' : 'Report sa neodoslal – skontrolujte nastavenie e-mailov.');
  if ($a === 'novy_kluc') { nast_uloz('prijem_kluc', bin2hex(random_bytes(16))); flash('Vytvorený nový kľúč pre web. Starý prestal platiť.'); }
  go('nastavenia');
}
$komu = nast('notif_komu', 'info@nakac.sk');
layout_top('Nastavenia', 'nastavenia', 'Používatelia, import, napojenia a e-maily');
$karty = [['import', 'Import údajov', 'Nahratie klientov, škôl, objednávok, cenníka a nákladov z tabuliek (CSV).', 'edit']];
if (can('admin')) $karty[] = ['pouzivatelia', 'Používatelia', 'Kto sa môže prihlásiť do CRM a čo smie robiť.', 'admin'];
echo '<div class="grid">';
foreach ($karty as [$p, $t, $d, $r]) if (can($r)) echo '<a class="card" href="' . url($p) . '" style="text-decoration:none;color:inherit"><h2 style="margin:0 0 6px;font-size:16px">' . e($t) . '</h2><div style="color:var(--mut);font-size:14px">' . e($d) . '</div></a>';
echo '</div>';

$zap = nast('emaily_zapnute') === '1' && nast('smtp_host') !== '' && nast('smtp_heslo') !== '';
$web = (int)q("SELECT COUNT(*) FROM objednavka WHERE zdroj='nakac'")->fetchColumn();
$stav = fn(string $t, string $bg, string $c) => '<span class="chip" style="background:' . $bg . ';color:' . $c . '">' . $t . '</span>';
card_start('Napojenia'); ?>
<div class="tw"><table><tr><th>Služba</th><th>Na čo slúži</th><th>Stav</th></tr>
<tr><td><b>Formulár na nakac.sk</b></td><td>Objednávky z webu prídu do CRM samy ako „Nová“ a vytvorí sa úloha na potvrdenie.</td><td><?= $web ? $stav('funguje · z webu ' . $web, '#E3F2E8', '#22663E') : $stav('pripravené, čaká na web', '#FFF4DE', '#8A5A00') ?></td></tr>
<tr><td><b>SuperFaktúra</b></td><td>Vystavenie faktúry jedným klikom a nočné načítanie platieb.</td><td><?php $sy0 = json_decode(nast('sf_sync', '{}'), true) ?: []; echo !empty($sy0['ok']) ? $stav('funguje · platby sa načítavajú každé ráno', '#E3F2E8', '#22663E') : (nast('sf_kluc') !== '' ? $stav('kľúč uložený – kliknite „Načítať platby“', '#FFF4DE', '#8A5A00') : $stav('nenapojené', '#EEF0F1', '#55606A')); ?></td></tr>
<tr><td><b>SmartEmailing</b></td><td>Kontakty so súhlasom s novinkami sa posielajú do zoznamu na rozosielanie.</td><td><?= nast('se_zoznam') !== '' ? $stav('napojené' . (nast('se_auto') === '1' ? ' · automaticky' : ' · ručne'), '#E3F2E8', '#22663E') : (nast('se_kluc') !== '' ? $stav('vyberte zoznam', '#FFF4DE', '#8A5A00') : $stav('nenapojené', '#EEF0F1', '#55606A')) ?></td></tr>
<tr><td><b>E-maily z crm@nakac.sk</b></td><td>Upozornenia a ranný prehľad na <?= e($komu) ?>.</td><td><?= $zap ? $stav('zapnuté', '#E3F2E8', '#22663E') : $stav('vypnuté', '#FFF4DE', '#8A5A00') ?></td></tr>
</table></div>
<?php card_end();

if (can('admin')) { $fir = json_decode(nast('sf_firmy', '[]'), true) ?: [];
  card_start('SuperFaktúra'); ?>
<p class="muted" style="margin-top:0">API kľúč nájdete v SuperFaktúre: <b>Nástroje → API</b>. E-mail = ten, ktorým sa do SuperFaktúry prihlasujete. Kľúč sa uloží iba v CRM na serveri, nikde inde.</p>
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="sf">
<label class="fl">Prihlasovací e-mail do SuperFaktúry<input name="sf_email" type="email" value="<?= e(nast('sf_email')) ?>" autocomplete="off"></label>
<label class="fl">API kľúč<input type="password" name="sf_kluc" autocomplete="new-password" placeholder="<?= nast('sf_kluc') !== '' ? 'uložený – nechajte prázdne' : 'vložte API kľúč' ?>"></label>
<label class="fl">Firma (ak máte v SuperFaktúre viac firiem)<select name="sf_firma"><option value=""><?= $fir ? '– vyberte –' : 'načíta sa po uložení' ?></option><?= select_opts($fir, nast('sf_firma')) ?></select></label>
<div style="align-self:flex-end"><button class="btn pri">Uložiť a overiť</button></div></form>
<?php if (nast('sf_kluc') !== ''): $sy = json_decode(nast('sf_sync', '{}'), true) ?: []; ?>
<form method="post" class="f" style="margin-top:12px;align-items:center"><?= csrf_field() ?><input type="hidden" name="akcia" value="sf_platby"><button class="btn">Načítať platby zo SuperFaktúry teraz</button>
<span class="muted" style="font-size:12.5px"><?= $sy ? 'Naposledy ' . e(date('j. n. Y H:i', strtotime($sy['cas']))) . ' · spárovaných ' . (int)$sy['sparovane'] . ' faktúr · na kontrolu ' . (count($sy['nesparovane'] ?? []) + count($sy['bez_cisla'] ?? [])) . '.' : 'Ešte nenačítané.' ?> Robí sa aj samo každé ráno.</span></form>
<?php $zl = function (array $r, string $nadpis, string $pozn) { if (!$r) return; echo '<details style="margin-top:8px;font-size:12.5px"><summary style="cursor:pointer">' . e($nadpis) . ' (' . count($r) . ')</summary><p class="muted" style="margin:6px 0">' . e($pozn) . '</p>';
  foreach ($r as $x) echo is_array($x) ? '<a class="db-li sm" href="' . url('objednavka', ['id' => $x['o']]) . '"><span class="t">' . e($x['k']) . '</span><span class="muted">' . e($x['t']) . '</span></a>' : '<div class="db-li sm"><span class="muted">' . e($x) . '</span></div>';
  echo '</details>'; };
$zl($sy['bez_cisla'] ?? [], 'Neuhradené faktúry s poznámkou namiesto čísla faktúry', 'V políčku „číslo faktúry“ je text, nie číslo – nedá sa spárovať. Otvorte objednávku a zapíšte skutočné číslo faktúry zo SuperFaktúry.');
$zl($sy['nesparovane'] ?? [], 'Neuhradené faktúry, ktorých číslo sa v SuperFaktúre nenašlo', 'Skontrolujte číslo (preklep?) alebo či faktúra v SuperFaktúre existuje.'); ?>
<?php endif; ?>
<?php card_end(); }

if (can('admin')) { $zoz = json_decode(nast('se_zoznamy', '[]'), true) ?: []; $cak = count(se_cakajuce(100000));
  $odosl = (int)q('SELECT COUNT(*) FROM kontakt WHERE se_odoslane IS NOT NULL')->fetchColumn();
  card_start('SmartEmailing'); ?>
<p class="muted" style="margin-top:0">Do SmartEmailingu idú <b>len kontakty so súhlasom s novinkami</b> a s e-mailom. Kto sa v SmartEmailingu odhlásil, ostane odhlásený. API kľúč nájdete v SmartEmailingu: <b>Nastavenia → API</b>. Meno = prihlasovací e-mail do SmartEmailingu.</p>
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="se">
<label class="fl">Prihlasovací e-mail (meno)<input name="se_user" value="<?= e(nast('se_user')) ?>" autocomplete="off"></label>
<label class="fl">API kľúč<input type="password" name="se_kluc" autocomplete="new-password" placeholder="<?= nast('se_kluc') !== '' ? 'uložený – nechajte prázdne' : 'vložte API kľúč' ?>"></label>
<label class="fl">Zoznam pre kontakty z CRM<select name="se_zoznam"><option value=""><?= $zoz ? '– vyberte –' : 'najprv uložte meno a kľúč' ?></option><?= select_opts($zoz, nast('se_zoznam')) ?></select></label>
<label class="fl">Posielať nové kontakty automaticky<select name="se_auto"><?= select_opts(['0' => 'nie – len tlačidlom', '1' => 'áno'], nast('se_auto', '0')) ?></select></label>
<div style="align-self:flex-end"><button class="btn pri">Uložiť a overiť</button></div></form>
<p style="margin-bottom:0">Čaká na odoslanie: <b><?= $cak ?></b> kontaktov so súhlasom · už odoslané: <?= $odosl ?></p>
<?php if (nast('se_zoznam') !== '' && $cak): ?><form method="post" style="margin-top:10px" onsubmit="return confirm('Odoslať <?= $cak ?> kontaktov do zoznamu „<?= e($zoz[nast('se_zoznam')] ?? '') ?>“ v SmartEmailingu? Ak má zoznam v SmartEmailingu automatický uvítací e-mail, dostanú ho.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="se_odosli"><button class="btn">Odoslať teraz do zoznamu „<?= e($zoz[nast('se_zoznam')] ?? '') ?>“</button></form><?php endif; ?>
<?php card_end(); }

card_start('Upozornenia e-mailom'); ?>
<p class="muted" style="margin-top:0">Odosielateľ crm@nakac.sk. Pošle sa: nová objednávka z webu a ranný prehľad (nové objednávky, faktúry po splatnosti, úlohy na dnes). Nikomu inému CRM nič nepošle.</p>
<?php if (can('admin')): ?>
<form method="post" class="f" style="margin-bottom:16px"><?= csrf_field() ?><input type="hidden" name="akcia" value="notif"><label class="fl">Komu posielať<input type="email" name="notif_komu" value="<?= e($komu) ?>" required></label><div style="align-self:flex-end"><button class="btn">Uložiť adresu</button></div></form>
<form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="smtp">
<label class="fl">Poštový server (SMTP)<input name="smtp_host" value="<?= e(nast('smtp_host')) ?>" placeholder="z Webglobe – nastavenia schránky crm@nakac.sk"></label>
<label class="fl">Port<input name="smtp_port" value="<?= e(nast('smtp_port', '465')) ?>" inputmode="numeric"></label>
<label class="fl">Schránka<input name="smtp_user" value="<?= e(nast('smtp_user', 'crm@nakac.sk')) ?>"></label>
<label class="fl">Heslo schránky<input type="password" name="smtp_heslo" autocomplete="new-password" placeholder="<?= nast('smtp_heslo') !== '' ? 'uložené – nechajte prázdne' : 'zadajte heslo' ?>"></label>
<label class="fl">Posielať upozornenia<select name="emaily_zapnute"><?= select_opts(['0' => 'nie (vypnuté)', '1' => 'áno'], nast('emaily_zapnute', '0')) ?></select></label>
<label class="fl">Ranný prehľad o 7:00<select name="ranny_prehlad"><?= select_opts(['0' => 'nie', '1' => 'áno'], nast('ranny_prehlad', '0')) ?></select></label>
<div style="align-self:flex-end;display:flex;gap:8px"><button class="btn pri">Uložiť</button></div></form>
<form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="akcia" value="test"><button class="btn sm">Poslať skúšobný e-mail na <?= e($komu) ?></button></form>
<?php else: ?><p><b><?= e($komu) ?></b></p><?php endif;
card_end();

card_start('Týždenný report (pondelok 8:00)'); ?>
<p class="muted" style="margin-top:0">Každý pondelok o 8:00 príde e-mail so stavom projektov. Projekt bez naplánovanej aktivity (napr. JobSpoT po veľtrhu) sa v ňom nezobrazí. Ak v pondelok ráno nikto CRM neotvorí, odíde pri prvom otvorení.</p>
<?php if (can('admin')): ?><form method="post" class="f" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="akcia" value="report"><label class="fl" style="flex:3 1 300px">Komu (oddeľte čiarkou)<input name="report_komu" value="<?= e(nast('report_komu', 'igor@nakac.sk, miro@nakac.sk')) ?>"></label><label class="fl">Posielať<select name="report_zapnuty"><?= select_opts(['1' => 'áno', '0' => 'nie'], nast('report_zapnuty', '1')) ?></select></label><div style="align-self:flex-end"><button class="btn pri">Uložiť</button></div></form>
<form method="post" style="margin-bottom:14px" onsubmit="return confirm('Poslať týždenný report teraz na <?= e(nast('report_komu')) ?>?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="report_teraz"><button class="btn sm">Poslať report teraz</button></form><?php endif; ?>
<details><summary class="btn sm">Ukážka reportu s dnešnými číslami</summary><div style="margin-top:12px"><?= report_html(report_data()) ?></div></details>
<?php card_end();


if (can('admin')) { card_start('Pre programátora webu nakac.sk'); ?>
<p class="muted" style="margin-top:0">Formulár na nakac.sk pošle objednávku sem. Je to ako schránka na dverách: kto pozná kľúč, môže vhodiť objednávku. Kľúč nikomu inému nedávajte.</p>
<div class="tw"><table>
<tr><td>Adresa</td><td><code>https://crm.nakac.sk/prijem.php</code> (POST, JSON)</td></tr>
<tr><td>Kľúč</td><td><details><summary class="btn sm">Zobraziť</summary><code style="word-break:break-all"><?= e(nast('prijem_kluc')) ?></code></details></td></tr>
<tr><td>Príklad</td><td><code style="white-space:pre-wrap;font-size:12px">{"kluc":"…","podujatie":"Kam na vysokú Bratislava 2027","organizacia":{"nazov":"…","typ":"vysoka_skola","ico":"…","dic":"…","ic_dph":"…","ulica":"…","psc":"…","mesto":"…"},"kontakt":{"meno":"…","email":"…","telefon":"…","funkcia":"…","suhlas_novinky":true},"velkost_m2":8,"polozky":[{"nazov":"Extra káva","mnozstvo":10}],"poznamka":"…"}</code></td></tr>
</table></div>
<form method="post" style="margin-top:10px" onsubmit="return confirm('Vytvoriť nový kľúč? Starý prestane platiť a web bude treba upraviť.')"><?= csrf_field() ?><input type="hidden" name="akcia" value="novy_kluc"><button class="btn sm">Vytvoriť nový kľúč</button></form>
<?php card_end(); }
layout_bottom();
