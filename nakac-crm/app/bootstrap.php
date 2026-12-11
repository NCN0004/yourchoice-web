<?php
declare(strict_types=1);
const APP_DIR = __DIR__;
$CFG_FILE = APP_DIR . '/config.php';
if (!is_file($CFG_FILE)) { header('Location: /instalacia.php'); exit; }
$CFG = require $CFG_FILE;
set_exception_handler(function (Throwable $e) { error_log('CRM: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()); http_response_code(500);
  echo '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="/styl.css"><div style="padding:40px"><div class="err">Nastala chyba. Údaje neboli uložené. Skúste to znova, prípadne nám pošlite, čo ste práve robili.</div><a class="btn" href="javascript:history.back()">Späť</a></div>'; });
date_default_timezone_set('Europe/Bratislava');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function db(): PDO {
  static $pdo; global $CFG;
  if (!$pdo) {
    $d = $CFG['db'];
    $pdo = new PDO("mysql:host={$d['host']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'],
      [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
  }
  return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function eur($v): string { return number_format((float)$v, 2, ',', ' ') . ' €'; }
function datum($d): string { return $d ? date('j. n. Y', strtotime($d)) : '–'; }
function url(string $p, array $a = []): string { return '/?' . http_build_query(['p' => $p] + $a); }
function go(string $p, array $a = []): never { header('Location: ' . url($p, $a)); exit; }
function flash(?string $m = null) { if ($m !== null) { $_SESSION['flash'] = $m; return null; } $x = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $x; }
function post(string $k, $def = '') { return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $def; }
function num($v): float { return (float)str_replace([' ', ','], ['', '.'], (string)$v); }

session_name('nakaccrm');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
session_start();

function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function check_csrf(): void { if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Formulár vypršal. Obnovte stránku.'); } }

function user(): ?array {
  static $u = false;
  if ($u === false) { $u = !empty($_SESSION['uid']) ? (q('SELECT * FROM pouzivatel WHERE id=? AND aktivny=1', [$_SESSION['uid']])->fetch() ?: null) : null; }
  return $u;
}
function can(string $what): bool {
  $r = user()['rola'] ?? '';
  return match ($what) { 'admin' => $r === 'admin', 'edit' => in_array($r, ['admin', 'obchod'], true), 'financie' => $r !== 'prehliadanie', default => $r !== '' };
}
function need(string $what): void { if (!can($what)) { http_response_code(403); exit('Na toto nemáte oprávnenie.'); } }
function log_akcia(string $obj, int $id, string $akcia, string $detail = ''): void {
  q('INSERT INTO aktivita (pouzivatel_id,objekt,objekt_id,akcia,detail) VALUES (?,?,?,?,?)', [user()['id'] ?? null, $obj, $id, $akcia, $detail]);
}
function rocnik_aktualny(): string { $y = (int)date('Y'); $m = (int)date('n'); $a = $m >= 9 ? $y : $y - 1; return $a . '/' . substr((string)($a + 1), 2); }
const STAVY = ['nova' => 'Nová', 'potvrdena' => 'Potvrdená', 'fakturovana' => 'Fakturovaná', 'zaplatena' => 'Zaplatená', 'zrusena' => 'Zrušená', 'stornovana' => 'Stornovaná – nefakturuje sa', 'nefakturovat' => 'Nefakturuje sa', 'zaujem' => 'Záujem / rezervácia'];
const TYPY_ORG = ['vysoka_skola' => 'vysoká škola', 'fakulta' => 'fakulta', 'firma' => 'firma', 'stredna_skola' => 'stredná škola', 'institucia' => 'inštitúcia', 'ina' => 'iná'];
const KATEGORIE = ['priestor', 'technika', 'tlac', 'distribucia', 'reklama', 'ludia', 'catering', 'cestovne', 'ine'];
const KAT_NAZOV = ['priestor' => 'priestor', 'technika' => 'technika', 'tlac' => 'tlač', 'distribucia' => 'distribúcia', 'reklama' => 'reklama', 'ludia' => 'ľudia', 'catering' => 'catering', 'cestovne' => 'cestovné', 'ine' => 'iné'];
function chip(string $stav): string {
  $c = ['nova' => ['#E6EEF9', '#24508A'], 'potvrdena' => ['#EEEDFE', '#3C3489'], 'fakturovana' => ['#FBF1DC', '#7A5410'], 'zaplatena' => ['#E3F2E8', '#22663E'], 'zrusena' => ['#EEF0F1', '#55606A'], 'stornovana' => ['#EFE7FB', '#5B3A92'], 'nefakturovat' => ['#FDEBD3', '#8A4B08'], 'zaujem' => ['#E5F3FA', '#1F5E80']][$stav] ?? ['#EEF0F1', '#55606A'];
  return '<span class="chip" style="background:' . $c[0] . ';color:' . $c[1] . '">' . e(STAVY[$stav] ?? $stav) . '</span>';
}
function proj_dot(array $r): string { return '<span class="pj"><i style="background:' . e($r['farba']) . '"></i>' . e($r['projekt']) . '</span>'; }
function select_opts(array $opts, $sel): string { $o = ''; foreach ($opts as $k => $v) $o .= '<option value="' . e($k) . '"' . ((string)$k === (string)$sel ? ' selected' : '') . '>' . e($v) . '</option>'; return $o; }
require APP_DIR . '/doplnky.php';
