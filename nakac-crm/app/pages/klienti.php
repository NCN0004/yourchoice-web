<?php
$h = trim((string)($_GET['h'] ?? '')); $typ = $_GET['typ'] ?? ''; $mesto = trim((string)($_GET['mesto'] ?? ''));
$w = ["g.typ<>'stredna_skola'"]; $a = [];
if ($typ !== '' && isset(TYPY_ORG[$typ])) { $w = ['g.typ=?']; $a[] = $typ; }
if ($h !== '') { $w[] = '(g.nazov LIKE ? OR g.ico LIKE ? OR EXISTS(SELECT 1 FROM kontakt k WHERE k.organizacia_id=g.id AND k.meno LIKE ?) OR EXISTS(SELECT 1 FROM kontakt_udaj u WHERE u.organizacia_id=g.id AND u.hodnota LIKE ?))'; array_push($a, "%$h%", "%$h%", "%$h%", "%$h%"); $w[0] = '1=1'; }
if ($mesto !== '') { $w[] = 'g.mesto LIKE ?'; $a[] = "%$mesto%"; }
$rows = q("SELECT g.*, (SELECT meno FROM kontakt WHERE organizacia_id=g.id ORDER BY id LIMIT 1) kontakt, (SELECT COUNT(*) FROM objednavka WHERE organizacia_id=g.id) obj,
 (SELECT COALESCE(SUM(op.mnozstvo*op.cena_bez_dph*(1-op.zlava_pct/100)),0) FROM objednavka o JOIN objednavka_polozka op ON op.objednavka_id=o.id WHERE o.organizacia_id=g.id AND o.stav<>'zrusena') trzby
 FROM organizacia g WHERE " . implode(' AND ', $w) . " ORDER BY g.nazov LIMIT 500", $a)->fetchAll();
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="klienti.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Názov', 'Typ', 'Mesto', 'IČO', 'Kontakt', 'Objednávky', 'Tržby bez DPH'], ';');
  foreach ($rows as $r) fputcsv($o, [$r['nazov'], TYPY_ORG[$r['typ']], $r['mesto'], $r['ico'], $r['kontakt'], $r['obj'], number_format((float)$r['trzby'], 2, ',', '')], ';'); exit;
}
layout_top('Klienti', 'klienti', 'Vysoké školy, fakulty, firmy a inštitúcie', can('edit') ? btn('Nový klient', url('klient'), true) : '');
card_start(); ?>
<form class="f" method="get" style="margin-bottom:14px"><input type="hidden" name="p" value="klienti">
<label class="fl">Hľadať<input name="h" value="<?= e($h) ?>" placeholder="názov, IČO, meno, e‑mail"></label>
<label class="fl">Typ<select name="typ"><option value="">všetky okrem stredných škôl</option><?= select_opts(TYPY_ORG, $typ) ?></select></label>
<label class="fl">Mesto<input name="mesto" value="<?= e($mesto) ?>"></label>
<div style="display:flex;align-items:flex-end;gap:8px"><button class="btn pri">Filtrovať</button><a class="btn" href="<?= e($_SERVER['REQUEST_URI'] . '&export=1') ?>">Excel (CSV)</a></div></form>
<div class="tw"><table><tr><th>Organizácia</th><th>Typ</th><th>Mesto</th><th>Hlavný kontakt</th><th class="r">Objednávky</th><?php if (can('financie')): ?><th class="r">Tržby bez DPH</th><?php endif; ?></tr>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= url('klient', ['id' => $r['id']]) ?>" style="font-weight:600"><?= e($r['nazov']) ?></a></td><td><?= e(TYPY_ORG[$r['typ']]) ?></td><td><?= e($r['mesto']) ?></td><td><?= e($r['kontakt']) ?></td><td class="r"><?= (int)$r['obj'] ?></td><?php if (can('financie')): ?><td class="r"><?= eur($r['trzby']) ?></td><?php endif; ?></tr><?php endforeach; ?>
</table></div><p class="muted">Zobrazených <?= count($rows) ?> organizácií.</p>
<?php card_end(); layout_bottom();
