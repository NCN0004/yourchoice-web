<?php
need('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = post('akcia');
  if ($a === 'novy') {
    $h = (string)($_POST['heslo'] ?? '');
    if (mb_strlen($h) < 10) { flash('Heslo musí mať aspoň 10 znakov.'); go('pouzivatelia'); }
    q('INSERT INTO pouzivatel (meno,email,heslo_hash,rola) VALUES (?,?,?,?)', [post('meno'), mb_strtolower(post('email')), password_hash($h, PASSWORD_DEFAULT), in_array(post('rola'), ['admin', 'obchod', 'citatel', 'prehliadanie'], true) ? post('rola') : 'prehliadanie']);
    flash('Používateľ pridaný. Heslo mu odovzdajte osobne alebo telefonicky.');
  }
  if ($a === 'pozvat' || $a === 'pozvat_znova') {
    $tok = bin2hex(random_bytes(32)); $do = date('Y-m-d H:i:s', time() + 7 * 86400);
    if ($a === 'pozvat') {
      $em = mb_strtolower(trim(post('email')));
      if (!filter_var($em, FILTER_VALIDATE_EMAIL) || q('SELECT 1 FROM pouzivatel WHERE email=?', [$em])->fetchColumn()) { flash('Neplatný e‑mail alebo používateľ už existuje.'); go('pouzivatelia'); }
      q('INSERT INTO pouzivatel (meno,email,heslo_hash,rola,pozvanka_token,pozvanka_do) VALUES (?,?,?,?,?,?)', [post('meno'), $em, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), in_array(post('rola'), ['admin', 'obchod', 'citatel', 'prehliadanie'], true) ? post('rola') : 'obchod', hash('sha256', $tok), $do]);
      $uid = (int)db()->lastInsertId();
    } else { $uid = (int)post('id'); q('UPDATE pouzivatel SET pozvanka_token=?, pozvanka_do=? WHERE id=?', [hash('sha256', $tok), $do, $uid]); }
    $pu = q('SELECT meno,email FROM pouzivatel WHERE id=?', [$uid])->fetch();
    $link = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'crm.nakac.sk') . '/?p=pozvanka&t=' . $tok;
    $_SESSION['pozv_link'] = ['meno' => $pu['meno'], 'email' => $pu['email'], 'link' => $link];
    $ok = posli_email($pu['email'], 'Pozvánka do CRM NAKAC', "Dobrý deň, {$pu['meno']},\n\nmáte prístup do CRM Národného kariérneho centra.\nKliknite na odkaz, nastavte si vlastné heslo a hneď sa prihlásite:\n$link\n\nOdkaz platí 7 dní. Ďalej sa prihlasujete na https://crm.nakac.sk e‑mailom a svojím heslom.\n");
    log_akcia('pouzivatel', $uid, 'pozvánka', $pu['email']);
    flash($ok ? 'Pozvánka odoslaná na ' . $pu['email'] . '.' : 'Pozvánka je pripravená – odkaz nižšie pošlite ' . $pu['meno'] . ' e‑mailom (CRM zatiaľ nemá nastavené odosielanie).');
    go('pouzivatelia');
  }
  if ($a === 'meno' && trim(post('meno')) !== '') { q('UPDATE pouzivatel SET meno=? WHERE id=?', [trim(post('meno')), (int)post('id')]); log_akcia('pouzivatel', (int)post('id'), 'zmena mena', trim(post('meno'))); flash('Meno zmenené.'); }
  if ($a === 'rola' && (int)post('id') !== (int)user()['id'] && in_array(post('rola'), ['admin', 'obchod', 'citatel', 'prehliadanie'], true)) { q('UPDATE pouzivatel SET rola=? WHERE id=?', [post('rola'), (int)post('id')]); log_akcia('pouzivatel', (int)post('id'), 'zmena roly', post('rola')); flash('Rola zmenená.'); }
  if ($a === 'stav' && (int)post('id') !== (int)user()['id']) q('UPDATE pouzivatel SET aktivny=1-aktivny WHERE id=?', [(int)post('id')]);
  if ($a === 'heslo') { $h = (string)($_POST['heslo'] ?? ''); if (mb_strlen($h) >= 10) { q('UPDATE pouzivatel SET heslo_hash=?, zle_pokusy=0, zamknute_do=NULL WHERE id=?', [password_hash($h, PASSWORD_DEFAULT), (int)post('id')]); flash('Heslo zmenené.'); } else flash('Heslo musí mať aspoň 10 znakov.'); }
  go('pouzivatelia');
}
layout_top('Používatelia', 'pouzivatelia', 'Kto má prístup do CRM');
if (!empty($_SESSION['pozv_link'])) { $pl = $_SESSION['pozv_link']; unset($_SESSION['pozv_link']); echo '<section class="card" style="border-color:#9DB6E8"><h2 style="margin:0 0 6px;font-size:14px">Odkaz na pozvánku pre ' . e($pl['meno']) . ' (' . e($pl['email']) . ')</h2><p class="muted" style="margin:0 0 8px">Platí 7 dní a dá sa použiť iba raz. Po kliknutí si nastaví vlastné heslo.</p><input readonly value="' . e($pl['link']) . '" onclick="this.select()" style="width:100%;font-family:monospace;font-size:12px"></section>'; }
card_start(); ?><div class="tw"><table><tr><th>Meno</th><th>E‑mail</th><th>Rola</th><th>Stav</th><th></th></tr>
<?php foreach (q('SELECT * FROM pouzivatel ORDER BY meno')->fetchAll() as $u): ?><tr><td><details class="zz" style="border:0;padding:0"><summary style="cursor:pointer"><?= e($u['meno']) ?> <span class="muted" style="font-size:11.5px">upraviť</span></summary><form method="post" style="margin-top:6px;display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="akcia" value="meno"><input type="hidden" name="id" value="<?= $u['id'] ?>"><input name="meno" required value="<?= e($u['meno']) ?>"><button class="btn sm pri">Uložiť</button></form></details></td><td><?= e($u['email']) ?></td><td><?= e(['admin' => 'Admin – všetko', 'obchod' => 'Obchod – bez nastavení', 'citatel' => 'Všetko vidí, nič nemení', 'prehliadanie' => 'Prehliadanie – bez financií'][$u['rola']] ?? $u['rola']) ?></td><td><?= $u['aktivny'] ? (!empty($u['pozvanka_token']) ? 'pozvaný – ešte si nenastavil heslo' : 'aktívny') : 'vypnutý' ?></td>
<td style="display:flex;gap:6px;flex-wrap:wrap"><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn sm"><?= $u['aktivny'] ? 'Vypnúť' : 'Zapnúť' ?></button></form>
<?php if ((int)$u['id'] !== (int)user()['id']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="rola"><input type="hidden" name="id" value="<?= $u['id'] ?>"><select name="rola" onchange="this.form.submit()" style="height:30px;font-size:12.5px;width:auto"><?= select_opts(['admin' => 'Admin – všetko', 'obchod' => 'Obchod – bez nastavení', 'citatel' => 'Všetko vidí, nič nemení', 'prehliadanie' => 'Prehliadanie – bez financií'], $u['rola']) ?></select></form><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="pozvat_znova"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn sm" title="Vytvorí nový odkaz na nastavenie hesla">Poslať pozvánku</button></form>
<details><summary class="btn sm">Nové heslo</summary><form method="post" style="margin-top:6px;display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="akcia" value="heslo"><input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="password" name="heslo" minlength="10" required autocomplete="new-password"><button class="btn sm pri">Uložiť</button></form></details></td></tr><?php endforeach; ?></table></div><?php card_end();
card_start('Pozvať nového používateľa'); ?><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="pozvat"><label class="fl">Meno<input name="meno" required></label><label class="fl">E‑mail<input type="email" name="email" required></label>
<label class="fl">Rola<select name="rola"><?= select_opts(['obchod' => 'Obchod – pracuje s dátami, bez nastavení', 'citatel' => 'Všetko vidí, nič nemení', 'admin' => 'Admin – všetko', 'prehliadanie' => 'Prehliadanie – bez financií'], 'obchod') ?></select></label><div style="display:flex;align-items:flex-end"><button class="btn pri">Pozvať</button></div></form><p class="muted" style="margin:8px 0 0">Používateľ dostane odkaz, cez ktorý si sám nastaví heslo. Nikto iný jeho heslo nepozná.</p><?php card_end();
card_start('Pridať používateľa s heslom'); ?><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="novy"><label class="fl">Meno<input name="meno" required></label><label class="fl">E‑mail<input type="email" name="email" required></label>
<label class="fl">Rola<select name="rola"><?= select_opts(['obchod' => 'Obchod – pracuje s dátami, bez nastavení', 'citatel' => 'Všetko vidí, nič nemení', 'admin' => 'Admin – všetko', 'prehliadanie' => 'Prehliadanie – bez financií'], 'obchod') ?></select></label><label class="fl">Úvodné heslo (min. 10 znakov)<input type="password" name="heslo" minlength="10" required autocomplete="new-password"></label><div style="display:flex;align-items:flex-end"><button class="btn pri">Pridať</button></div></form><?php card_end();
layout_bottom();
