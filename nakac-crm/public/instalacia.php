<?php
// Jednorazová inštalácia CRM NAKAC. Po dokončení sa sama zablokuje (existuje config.php).
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
$app = dirname(__DIR__) . '/app'; $cfg = $app . '/config.php';
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$msg = ''; $ok = false;
if (is_file($cfg)) { $ok = true; $msg = 'CRM je už nainštalované. Prihláste sa na úvodnej stránke.'; }
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $d = ['host' => trim($_POST['host'] ?? ''), 'name' => trim($_POST['name'] ?? ''), 'user' => trim($_POST['user'] ?? ''), 'pass' => (string)($_POST['pass'] ?? '')];
  $meno = trim($_POST['meno'] ?? ''); $email = mb_strtolower(trim($_POST['email'] ?? '')); $heslo = (string)($_POST['heslo'] ?? '');
  try {
    if (mb_strlen($heslo) < 10) throw new RuntimeException('Heslo do CRM musí mať aspoň 10 znakov.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $meno === '') throw new RuntimeException('Vyplňte meno a platný e‑mail.');
    $pdo = new PDO("mysql:host={$d['host']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if (!$pdo->query("SHOW TABLES LIKE 'pouzivatel'")->fetch()) {
      foreach (preg_split('~;\s*\n~', file_get_contents($app . '/schema.sql')) as $sql) {
        $sql = trim(preg_replace('~^\s*--.*$~m', '', $sql)); if ($sql !== '') $pdo->exec($sql);
      }
    }
    $pdo->prepare('INSERT INTO pouzivatel (meno,email,heslo_hash,rola) VALUES (?,?,?,?)')->execute([$meno, $email, password_hash($heslo, PASSWORD_DEFAULT), 'admin']);
    $conf = "<?php\n// CRM NAKAC – nastavenia servera. Nikdy nedávať na GitHub.\nreturn " . var_export(['db' => $d, 'app_url' => 'https://crm.nakac.sk', 'mail_from' => 'crm@nakac.sk', 'notif_to' => 'info@nakac.sk', 'superfaktura' => ['email' => '', 'apikey' => '', 'company_id' => ''], 'smartemailing' => ['user' => '', 'apikey' => ''], 'nakac_webhook_secret' => bin2hex(random_bytes(16))], true) . ";\n";
    @mkdir($app, 0755, true);
    if (file_put_contents($cfg, $conf, LOCK_EX) === false) throw new RuntimeException('Nepodarilo sa zapísať nastavenia na server.');
    @chmod($cfg, 0600);
    if (!is_file($app . '/.htaccess')) file_put_contents($app . '/.htaccess', "Require all denied\n");
    $ok = true; $msg = 'Hotovo. CRM je nainštalované a vy ste administrátor.';
  } catch (Throwable $e) { $msg = $e instanceof PDOException ? 'Nepodarilo sa pripojiť k databáze. Skontrolujte heslo k databáze.' : $e->getMessage(); }
}
?><!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Inštalácia – CRM NAKAC</title><link rel="stylesheet" href="/styl.css"></head>
<body class="login"><section class="card" style="width:min(520px,94vw)"><img src="/logo.png" alt="Národné kariérne centrum" style="background:#0F2A5C;padding:14px;border-radius:12px;box-sizing:content-box">
<h1 style="font-size:20px;margin:0 0 6px">Inštalácia CRM NAKAC</h1>
<?php if ($msg): ?><div class="<?= $ok ? 'flash' : 'err' ?>"><?= h($msg) ?></div><?php endif; ?>
<?php if ($ok): ?><a class="btn pri" href="/">Prejsť na prihlásenie</a><?php else: ?>
<form method="post" class="f"><p class="muted" style="flex-basis:100%;margin:0">Databáza (z Webglobe)</p>
<label class="fl">Server<input name="host" value="<?= h($_POST['host'] ?? 'db.dw003.nameserver.sk') ?>" required></label><label class="fl">Názov databázy<input name="name" value="<?= h($_POST['name'] ?? 'nakac_sk1') ?>" required></label>
<label class="fl">Používateľ databázy<input name="user" value="<?= h($_POST['user'] ?? 'nakac_sk1') ?>" required></label><label class="fl">Heslo k databáze<input type="password" name="pass" required autocomplete="off"></label>
<p class="muted" style="flex-basis:100%;margin:8px 0 0">Váš účet v CRM (administrátor)</p>
<label class="fl">Meno<input name="meno" value="<?= h($_POST['meno'] ?? 'Igor Holéczy') ?>" required></label><label class="fl">E‑mail<input type="email" name="email" value="<?= h($_POST['email'] ?? 'igor@nakac.sk') ?>" required></label>
<label class="fl w">Heslo do CRM (min. 10 znakov, iné ako k databáze)<input type="password" name="heslo" minlength="10" required autocomplete="new-password"></label>
<button class="btn pri" style="width:100%;justify-content:center">Nainštalovať</button></form><?php endif; ?></section></body></html>
