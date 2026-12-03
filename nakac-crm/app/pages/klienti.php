<?php
$h = trim((string)($_GET['h'] ?? '')); $typ = $_GET['typ'] ?? ''; $mesto = trim((string)($_GET['mesto'] ?? ''));
$w = ["g.typ<>'stredna_skola'"]; $a = [];
if ($typ !== '' && isset(TYPY_ORG[$typ])) { $w = ['g.typ=?']; $a[] = $typ; }
if ($h !== '') { $w[] = '(g.nazov LIKE ? OR g.ico LIKE ? OR EXISTS(SELECT 1 FROM kontakt k WHERE k.organizacia_id=g.id AND k.meno LIKE ?) OR EXISTS(SELECT 1 FROM kontakt_udaj u WHERE u.organizacia_id=g.id AND u.hodnota LIKE ?))'; array_push($a, "%$h%", "%$h%", "%$h%", "%$h%"); $w[0] = '1=1'; }
if ($mesto !== '') { $w[] = 'g.mesto LIKE ?'; $a[] = "%$mesto%"; }
$rows = q("SELECT g.*, (SELECT meno FROM kontakt WHERE organizacia_id=g.id ORDER BY id LIMIT 1) kontakt,
 (SELECT hodnota FROM kontakt_udaj u WHERE u.organizacia_id=g.id AND u.druh='email' ORDER BY u.kontakt_id IS NULL, u.kontakt_id, u.id LIMIT 1) email,
 (SELECT hodnota FROM kontakt_udaj u WHERE u.organizacia_id=g.id AND u.druh='telefon' ORDER BY u.kontakt_id IS NULL, u.kontakt_id, u.id LIMIT 1) telefon,
 (SELECT GROUP_CONCAT(DISTINCT CONCAT(pr.skratka, '|', pr.farba, '|', p.id, '|', p.nazov) ORDER BY COALESCE(p.datum, '9999-12-31') SEPARATOR ';;') FROM objednavka o JOIN podujatie p ON p.id=o.podujatie_id JOIN projekt pr ON pr.id=p.projekt_id
   WHERE o.organizacia_id=g.id AND o.stav<>'zrusena' AND (p.datum >= CURDATE() - INTERVAL 1 YEAR OR (p.datum IS NULL AND p.rocnik >= ?))) podujatia, (SELECT COUNT(*) FROM objednavka WHERE organizacia_id=g.id) obj,
 (SELECT COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.organizacia_id=g.id AND o.stav<>'zrusena') trzby
 FROM organizacia g WHERE " . implode(' AND ', $w) . " ORDER BY g.nazov LIMIT 500", [((int)date('Y') - 1) . '/' . date('y'), ...$a])->fetchAll();
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="klienti.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Názov', 'Typ', 'Mesto', 'IČO', 'Kontakt', 'E-mail', 'Telefón', 'Podujatia za posledný rok', 'Objednávky', 'Tržby bez DPH'], ';');
  foreach ($rows as $r) fputcsv($o, [$r['nazov'], TYPY_ORG[$r['typ']], $r['mesto'], $r['ico'], $r['kontakt'], $r['email'], $r['telefon'], implode(', ', array_map(fn($x) => explode('|', $x, 4)[3] ?? '', array_filter(explode(';;', (string)$r['podujatia'])))), $r['obj'], number_format((float)$r['trzby'], 2, ',', '')], ';'); exit;
}
layout_top('Klienti', 'klienti', 'Vysoké školy, fakulty, firmy a inštitúcie', can('edit') ? btn('Zlúčiť duplikáty', url('duplikaty')) . btn('Nový klient', url('klient'), true) : '');
card_start(); ?>
<form class="f" method="get" style="margin-bottom:14px"><input type="hidden" name="p" value="klienti">
<label class="fl">Hľadať<input name="h" value="<?= e($h) ?>" placeholder="názov, IČO, meno, e‑mail"></label>
<label class="fl">Typ<select name="typ"><option value="">všetky okrem stredných škôl</option><?= select_opts(TYPY_ORG, $typ) ?></select></label>
<label class="fl">Mesto<input name="mesto" value="<?= e($mesto) ?>"></label>
<div style="display:flex;align-items:flex-end;gap:8px"><button class="btn pri">Filtrovať</button><a class="btn" href="<?= e($_SERVER['REQUEST_URI'] . '&export=1') ?>">Excel (CSV)</a></div></form>
<div class="tw"><table><tr><th>Organizácia</th><th>Typ</th><th>Mesto</th><th>Hlavný kontakt</th><th>E‑mail a telefón</th><th>Podujatia za posledný rok</th><th class="r">Objednávky</th><?php if (can('financie')): ?><th class="r">Tržby bez DPH</th><?php endif; ?><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= url('klient', ['id' => $r['id']]) ?>" style="font-weight:600"><?= e($r['nazov']) ?></a></td><td><?= e(TYPY_ORG[$r['typ']]) ?></td><td><?= e($r['mesto']) ?></td><td><?= e($r['kontakt']) ?></td><td style="font-size:13px;line-height:1.4"><?php if ($r['email']): ?><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a><?php endif; ?><?php if ($r['telefon']): ?><br><a href="tel:<?= e(preg_replace('~[^\d+]~', '', $r['telefon'])) ?>" style="color:var(--ink);text-decoration:none"><?= e($r['telefon']) ?></a><?php endif; ?></td>
<td><div style="display:flex;flex-wrap:wrap;gap:4px"><?php foreach (array_filter(explode(';;', (string)$r['podujatia'])) as $pp): [$sk, $fa, $pid, $pn] = array_pad(explode('|', $pp, 4), 4, ''); ?><a href="<?= url('podujatie', ['id' => $pid]) ?>" title="<?= e($pn) ?>" class="chip" style="background:<?= e($fa) ?>1F;color:<?= e($fa) ?>;text-decoration:none;white-space:nowrap;height:18px;padding:0 6px;font-size:11px"><?= e(preg_replace('~^Kam na vysokú |^Kam po strednej |^JobSpoT |^Interview Day ~u', ['KNV' => 'KNV ', 'KPS' => 'KPS ', 'JS' => 'JobSpoT ', 'ID' => 'ID '][$sk] ?? '', $pn)) ?></a><?php endforeach; ?></div></td><td class="r"><?= (int)$r['obj'] ?></td><?php if (can('financie')): ?><td class="r"><?= eur($r['trzby']) ?></td><?php endif; ?><td class="r" style="white-space:nowrap"><a class="btn sm" href="<?= url('klient', ['id' => $r['id']]) ?>">Upraviť</a><?php if (can('edit') && !(int)$r['obj']): ?> <form method="post" action="<?= url('klient', ['id' => $r['id']]) ?>" style="display:inline" onsubmit="return confirm('Zmazať klienta <?= e(addslashes($r['nazov'])) ?>?')"><?= csrf_field() ?><input type="hidden" name="akcia" value="zmaz"><button class="btn sm" title="Zmazať" aria-label="Zmazať">×</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</table></div><p class="muted">Zobrazených <?= count($rows) ?> organizácií.</p>
<?php card_end(); layout_bottom();
