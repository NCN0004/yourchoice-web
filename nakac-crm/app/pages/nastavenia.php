<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') { need('admin'); $m = post('notif_komu'); if (filter_var($m, FILTER_VALIDATE_EMAIL)) { q('INSERT INTO nastavenie (kluc,hodnota) VALUES ("notif_komu",?) ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota)', [$m]); flash('Uložené.'); } else flash('Neplatná e-mailová adresa.'); go('nastavenia'); }
$komu = q('SELECT hodnota FROM nastavenie WHERE kluc="notif_komu"')->fetchColumn() ?: 'info@nakac.sk';
layout_top('Nastavenia', 'nastavenia', 'Používatelia, import údajov a ďalšie nastavenia');
$karty = [['import', 'Import údajov', 'Nahratie klientov, škôl, objednávok, cenníka a nákladov z tabuliek (CSV).', 'edit']];
if (can('admin')) $karty[] = ['pouzivatelia', 'Používatelia', 'Kto sa môže prihlásiť do CRM a čo smie robiť.', 'admin'];
echo '<div class="grid">';
foreach ($karty as [$p, $t, $d, $r]) if (can($r)) echo '<a class="card" href="' . url($p) . '" style="text-decoration:none;color:inherit"><h2 style="margin:0 0 6px;font-size:16px">' . e($t) . '</h2><div style="color:var(--mut);font-size:14px">' . e($d) . '</div></a>';
echo '</div>';
card_start('Upozornenia e-mailom'); ?>
<p class="muted" style="margin-top:0">Sem budú chodiť upozornenia z CRM (nová objednávka, neuhradená faktúra, ranný prehľad). Odosielateľ: crm@nakac.sk.</p>
<?php if (can('admin')): ?><form method="post" class="f"><?= csrf_field() ?><label class="fl">Komu posielať<input type="email" name="notif_komu" value="<?= e($komu) ?>" required></label><div style="align-self:flex-end"><button class="btn pri">Uložiť</button></div></form><?php else: ?><p><b><?= e($komu) ?></b></p><?php endif;
card_end(); layout_bottom();
