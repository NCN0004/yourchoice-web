<?php
layout_top('Nastavenia', 'nastavenia', 'Používatelia, import údajov a ďalšie nastavenia');
$karty = [['import', 'Import údajov', 'Nahratie klientov, škôl, objednávok, cenníka a nákladov z tabuliek (CSV).', 'edit']];
if (can('admin')) $karty[] = ['pouzivatelia', 'Používatelia', 'Kto sa môže prihlásiť do CRM a čo smie robiť.', 'admin'];
echo '<div class="grid">';
foreach ($karty as [$p, $t, $d, $r]) if (can($r)) echo '<a class="card" href="' . url($p) . '" style="text-decoration:none;color:inherit"><h2 style="margin:0 0 6px;font-size:16px">' . e($t) . '</h2><div style="color:var(--mut);font-size:14px">' . e($d) . '</div></a>';
echo '</div>'; layout_bottom();
