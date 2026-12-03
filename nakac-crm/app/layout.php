<?php
function layout_top(string $title, string $active, string $sub = '', string $actions = ''): void {
  $u = user();
  $nav = [['prehlad', 'Prehľad'], ['klienti', 'Klienti'], ['podujatia', 'Podujatia'], ['objednavky', 'Objednávky'], ['cennik', 'Cenník'], ['skoly', 'Stredné školy'], ['vysledky', 'Výsledky'], ['import', 'Import']];
  if (can('admin')) $nav[] = ['pouzivatelia', 'Používatelia'];
  $f = flash();
  ?><!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> – CRM NAKAC</title><link rel="icon" href="/logo.png"><link rel="stylesheet" href="/styl.css"></head><body>
<div class="wrap"><aside class="side"><a href="/" class="brand"><img src="/logo.png" alt="Národné kariérne centrum"><span>CRM</span></a><nav>
<?php foreach ($nav as [$p, $t]): ?><a href="<?= url($p) ?>" class="<?= $p === $active ? 'on' : '' ?>"><?= e($t) ?></a><?php endforeach; ?>
</nav><div class="me"><div class="av"><?= e(mb_substr($u['meno'] ?? '', 0, 1)) ?></div><div><?= e($u['meno'] ?? '') ?><small><?= e($u['rola'] ?? '') ?> · <a href="<?= url('odhlasenie') ?>">odhlásiť</a></small></div></div></aside>
<main class="main"><header class="top"><div><div class="sub"><?= $sub ?></div><h1><?= e($title) ?></h1></div><div class="acts">
<form action="/" method="get" class="search"><input type="hidden" name="p" value="klienti"><input name="h" placeholder="Hľadať klienta…" aria-label="Hľadať" value="<?= e($_GET['h'] ?? '') ?>"></form><?= $actions ?></div></header>
<?php if ($f): ?><div class="flash"><?= e($f) ?></div><?php endif;
}
function layout_bottom(): void { echo '</main></div></body></html>'; }
function btn(string $t, string $href, bool $primary = false): string { return '<a class="btn' . ($primary ? ' pri' : '') . '" href="' . e($href) . '">' . e($t) . '</a>'; }
function card_start(string $title = '', string $right = ''): void { echo '<section class="card">'; if ($title) echo '<div class="ch"><h2>' . e($title) . '</h2><div>' . $right . '</div></div>'; }
function card_end(): void { echo '</section>'; }
