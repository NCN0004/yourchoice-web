<?php
// Spúšťa sa raz denne (napr. o 7:00): automatické úlohy a ranný prehľad e-mailom.
require dirname(__DIR__) . '/app/bootstrap.php';
migruj();
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals(nast('cron_kluc'), (string)($_GET['k'] ?? ''))) { http_response_code(403); exit('Neplatný kľúč.'); }
if (nast('sf_kluc') !== '') { $r = sf_nacitaj_platby(); echo $r['ok'] ? "SuperFaktúra: novo uhradené {$r['uhradene']}.\n" : 'SuperFaktúra: ' . $r['chyba'] . "\n"; }
$_SESSION['ulohy_gen'] = 0; ulohy_generuj(); echo "Úlohy a týždenný report skontrolované.\n";
if (nast('ranny_prehlad') === '1' && nast('ranny_posledny') !== date('Y-m-d')) {
  if (posli_email(nast('notif_komu', 'info@nakac.sk'), 'CRM NAKAC – ranný prehľad ' . date('j. n. Y'), ranny_prehlad_text())) { nast_uloz('ranny_posledny', date('Y-m-d')); echo "Ranný prehľad odoslaný.\n"; }
  else echo "Ranný prehľad sa neodoslal (e-maily vypnuté alebo chyba).\n";
} else echo "Ranný prehľad dnes nie je potrebný.\n";
