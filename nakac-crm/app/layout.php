<?php
const IKONY = [
  'home' => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
  'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c1.8.8 3 2.6 3.5 5.2"/>',
  'cal' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  'cart' => '<path d="M4 5h2l2 11h10l2-8H7"/><circle cx="10" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/>',
  'doc' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
  'check' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 12l3 3 5-6"/>',
  'school' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.5 2.7 3 6 3s6-1.5 6-3v-5"/>',
  'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
  'tag' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/>',
  'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 3 15H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 10 4.1V4a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4z"/>',
  'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
  'dl' => '<path d="M12 4v11M7 10l5 5 5-5M4 20h16"/>',
  'plus' => '<path d="M12 5v14M5 12h14"/>',
  'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
];
function ikona(string $k): string { return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . (IKONY[$k] ?? '') . '</svg>'; }
function inicialy(string $m): string { $p = preg_split('~\s+~u', trim($m)); $i = ''; foreach (array_slice($p, 0, 2) as $s) $i .= mb_strtoupper(mb_substr($s, 0, 1)); return $i ?: '?'; }
const ROLY = ['admin' => 'Admin', 'obchod' => 'Obchod', 'prehliadanie' => 'Len prezeranie'];
function layout_top(string $title, string $active, string $sub = '', string $actions = ''): void {
  $u = user();
  $nav = [['prehlad', 'Prehľad', 'home'], ['klienti', 'Klienti', 'users'], ['podujatia', 'Podujatia', 'cal'], ['objednavky', 'Objednávky', 'cart'], ['faktury', 'Faktúry', 'doc'], ['ulohy', 'Úlohy', 'check'], ['skoly', 'Stredné školy', 'school'], ['vysledky', 'Výsledky', 'chart'], ['cennik', 'Cenník', 'tag'], ['nastavenia', 'Nastavenia', 'gear']];
  if (in_array($active, ['import', 'pouzivatelia'], true)) $active = 'nastavenia';
  $f = flash();
  ?><!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> – CRM NAKAC</title><link rel="icon" href="/favicon.ico" sizes="any"><link rel="icon" type="image/png" href="/favicon.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png"><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="/styl.css?v=2"></head><body>
<div class="wrap"><aside class="side"><a href="/" class="brand"><img src="/logo.png" alt="Národné kariérne centrum"><span>CRM</span></a><nav>
<?php foreach ($nav as [$p, $t, $i]): ?><a href="<?= url($p) ?>" class="<?= $p === $active ? 'on' : '' ?>"><span class="ic"><?= ikona($i) ?></span><?= e($t) ?></a><?php endforeach; ?>
</nav><div class="me"><div class="av"><?= e(inicialy($u['meno'] ?? '')) ?></div><div><?= e($u['meno'] ?? '') ?><small><?= e(ROLY[$u['rola'] ?? ''] ?? '') ?> · <a href="<?= url('odhlasenie') ?>">odhlásiť</a></small></div></div></aside>
<main class="main"><header class="top"><div><div class="sub"><?= $sub ?></div><h1><?= e($title) ?></h1></div><div class="acts">
<form action="/" method="get" class="search"><input type="hidden" name="p" value="hladat"><label><?= ikona('search') ?><input name="q" placeholder="Hľadať klienta, objednávku, faktúru…" aria-label="Hľadať" value="<?= e($_GET['q'] ?? '') ?>"></label></form>
<?php $z = upozornenia(); $zs = $z['nove'] + $z['po_splatnosti'] + $z['ulohy']; ?><details class="zvon"><summary aria-label="Upozornenia"><?= ikona('bell') ?><?php if ($zs): ?><b><?= $zs > 99 ? '99+' : $zs ?></b><?php endif; ?></summary><div>
<a href="<?= url('objednavky', ['stav' => 'nova']) ?>"><span>Nové objednávky na potvrdenie</span><b><?= $z['nove'] ?></b></a>
<a href="<?= url('faktury', ['f' => 'po_splatnosti']) ?>"><span>Faktúry po splatnosti</span><b><?= $z['po_splatnosti'] ?></b></a>
<a href="<?= url('ulohy', ['ja' => 1]) ?>"><span>Moje úlohy na dnes a skôr</span><b><?= $z['ulohy'] ?></b></a></div></details><?= $actions ?></div></header>
<?php if ($f): ?><div class="flash"><?= e($f) ?></div><?php endif;
}
function layout_bottom(): void { echo '</main></div></body></html>'; }
function btn(string $t, string $href, bool $primary = false): string { return '<a class="btn' . ($primary ? ' pri' : '') . '" href="' . e($href) . '">' . e($t) . '</a>'; }
function card_start(string $title = '', string $right = ''): void { echo '<section class="card">'; if ($title) echo '<div class="ch"><h2>' . e($title) . '</h2><div>' . $right . '</div></div>'; }
function card_end(): void { echo '</section>'; }
