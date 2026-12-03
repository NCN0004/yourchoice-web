<?php
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $u = q('SELECT * FROM pouzivatel WHERE email=? AND aktivny=1', [mb_strtolower(post('email'))])->fetch();
  if ($u && $u['zamknute_do'] && strtotime($u['zamknute_do']) > time()) $err = 'Účet je na chvíľu zamknutý po viacerých zlých pokusoch. Skúste o 15 minút.';
  elseif ($u && password_verify((string)($_POST['heslo'] ?? ''), $u['heslo_hash'])) {
    session_regenerate_id(true); $_SESSION['uid'] = $u['id'];
    q('UPDATE pouzivatel SET zle_pokusy=0, zamknute_do=NULL WHERE id=?', [$u['id']]);
    go('prehlad');
  } else {
    if ($u) { $n = $u['zle_pokusy'] + 1; q('UPDATE pouzivatel SET zle_pokusy=?, zamknute_do=? WHERE id=?', [$n >= 5 ? 0 : $n, $n >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $u['id']]); }
    usleep(400000); $err = 'Nesprávny e‑mail alebo heslo.';
  }
}
?><!doctype html><html lang="sk"><head><meta charset="utf-8"><link rel="icon" href="/favicon.ico" sizes="any"><link rel="icon" type="image/png" href="/favicon.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Prihlásenie – CRM NAKAC</title><link rel="stylesheet" href="/styl.css"></head>
<body class="login"><section class="card"><img src="/logo.png" alt="Národné kariérne centrum" style="background:#0F2A5C;padding:14px;border-radius:12px;box-sizing:content-box">
<h1 style="font-size:20px;margin:0 0 14px;text-align:center">Prihlásenie do CRM</h1>
<?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
<form method="post" class="f"><?= csrf_field() ?><label class="fl w">E‑mail<input type="email" name="email" required autocomplete="username" value="<?= e(post('email')) ?>"></label>
<label class="fl w">Heslo<input type="password" name="heslo" required autocomplete="current-password"></label><button class="btn pri" style="width:100%;justify-content:center">Prihlásiť</button></form></section></body></html>
