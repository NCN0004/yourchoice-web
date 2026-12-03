<?php
// Pozvánka: používateľ si cez jednorazový odkaz sám nastaví heslo
$t = (string)($_GET['t'] ?? '');
$u = preg_match('~^[a-f0-9]{64}$~', $t) ? q('SELECT * FROM pouzivatel WHERE pozvanka_token=? AND pozvanka_do > NOW() AND aktivny=1', [hash('sha256', $t)])->fetch() : null;
$err = '';
if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $h = (string)($_POST['heslo'] ?? ''); $h2 = (string)($_POST['heslo2'] ?? '');
  if (mb_strlen($h) < 10) $err = 'Heslo musí mať aspoň 10 znakov.';
  elseif ($h !== $h2) $err = 'Heslá sa nezhodujú.';
  else {
    q('UPDATE pouzivatel SET heslo_hash=?, pozvanka_token=NULL, pozvanka_do=NULL, zle_pokusy=0, zamknute_do=NULL WHERE id=?', [password_hash($h, PASSWORD_DEFAULT), $u['id']]);
    session_regenerate_id(true); $_SESSION['uid'] = $u['id']; log_akcia('pouzivatel', (int)$u['id'], 'heslo nastavené cez pozvánku');
    flash('Vitajte v CRM, ' . $u['meno'] . '! Odteraz sa prihlasujete e‑mailom ' . $u['email'] . ' a svojím heslom.'); go('prehlad');
  }
}
?><!doctype html><html lang="sk"><head><meta charset="utf-8"><link rel="icon" href="/favicon.ico" sizes="any"><link rel="icon" type="image/png" href="/favicon.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Nastavenie hesla – CRM NAKAC</title><link rel="stylesheet" href="/styl.css"></head>
<body class="login"><section class="card"><img src="/logo.png" alt="Národné kariérne centrum" style="background:#0F2A5C;padding:14px;border-radius:12px;box-sizing:content-box">
<?php if (!$u): ?><h1 style="font-size:20px;margin:0 0 10px;text-align:center">Odkaz už neplatí</h1><p class="muted" style="text-align:center">Pozvánka bola už použitá alebo jej vypršala platnosť (7 dní). Požiadajte Igora o novú, alebo sa <a href="/?p=prihlasenie">prihláste</a>, ak už heslo máte.</p>
<?php else: ?><h1 style="font-size:20px;margin:0 0 6px;text-align:center">Vitajte, <?= e($u['meno']) ?></h1><p class="muted" style="text-align:center;margin:0 0 14px">Nastavte si heslo do CRM. Prihlasovať sa budete e‑mailom <b><?= e($u['email']) ?></b>.</p>
<?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
<form method="post" class="f"><?= csrf_field() ?><input type="email" name="email" value="<?= e($u['email']) ?>" autocomplete="username" style="display:none">
<label class="fl w">Nové heslo (aspoň 10 znakov)<input type="password" name="heslo" minlength="10" required autocomplete="new-password"></label>
<label class="fl w">Zopakujte heslo<input type="password" name="heslo2" minlength="10" required autocomplete="new-password"></label><button class="btn pri" style="width:100%;justify-content:center">Uložiť heslo a vstúpiť</button></form><?php endif; ?></section></body></html>
