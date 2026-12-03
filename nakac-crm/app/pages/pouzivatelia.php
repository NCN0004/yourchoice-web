<?php
need('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = post('akcia');
  if ($a === 'novy') {
    $h = (string)($_POST['heslo'] ?? '');
    if (mb_strlen($h) < 10) { flash('Heslo musí mať aspoň 10 znakov.'); go('pouzivatelia'); }
    q('INSERT INTO pouzivatel (meno,email,heslo_hash,rola) VALUES (?,?,?,?)', [post('meno'), mb_strtolower(post('email')), password_hash($h, PASSWORD_DEFAULT), in_array(post('rola'), ['admin', 'obchod', 'prehliadanie'], true) ? post('rola') : 'prehliadanie']);
    flash('Používateľ pridaný. Heslo mu odovzdajte osobne alebo telefonicky.');
  }
  if ($a === 'stav' && (int)post('id') !== (int)user()['id']) q('UPDATE pouzivatel SET aktivny=1-aktivny WHERE id=?', [(int)post('id')]);
  if ($a === 'heslo') { $h = (string)($_POST['heslo'] ?? ''); if (mb_strlen($h) >= 10) { q('UPDATE pouzivatel SET heslo_hash=?, zle_pokusy=0, zamknute_do=NULL WHERE id=?', [password_hash($h, PASSWORD_DEFAULT), (int)post('id')]); flash('Heslo zmenené.'); } else flash('Heslo musí mať aspoň 10 znakov.'); }
  go('pouzivatelia');
}
layout_top('Používatelia', 'pouzivatelia', 'Kto má prístup do CRM');
card_start(); ?><div class="tw"><table><tr><th>Meno</th><th>E‑mail</th><th>Rola</th><th>Stav</th><th></th></tr>
<?php foreach (q('SELECT * FROM pouzivatel ORDER BY meno')->fetchAll() as $u): ?><tr><td><?= e($u['meno']) ?></td><td><?= e($u['email']) ?></td><td><?= e(['admin' => 'Admin – všetko', 'obchod' => 'Obchod – bez nastavení', 'prehliadanie' => 'Prehliadanie – bez financií'][$u['rola']]) ?></td><td><?= $u['aktivny'] ? 'aktívny' : 'vypnutý' ?></td>
<td style="display:flex;gap:6px;flex-wrap:wrap"><form method="post"><?= csrf_field() ?><input type="hidden" name="akcia" value="stav"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn sm"><?= $u['aktivny'] ? 'Vypnúť' : 'Zapnúť' ?></button></form>
<details><summary class="btn sm">Nové heslo</summary><form method="post" style="margin-top:6px;display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="akcia" value="heslo"><input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="password" name="heslo" minlength="10" required autocomplete="new-password"><button class="btn sm pri">Uložiť</button></form></details></td></tr><?php endforeach; ?></table></div><?php card_end();
card_start('Pridať používateľa'); ?><form method="post" class="f"><?= csrf_field() ?><input type="hidden" name="akcia" value="novy"><label class="fl">Meno<input name="meno" required></label><label class="fl">E‑mail<input type="email" name="email" required></label>
<label class="fl">Rola<select name="rola"><?= select_opts(['obchod' => 'Obchod', 'admin' => 'Admin', 'prehliadanie' => 'Prehliadanie'], 'obchod') ?></select></label><label class="fl">Úvodné heslo (min. 10 znakov)<input type="password" name="heslo" minlength="10" required autocomplete="new-password"></label><div style="display:flex;align-items:flex-end"><button class="btn pri">Pridať</button></div></form><?php card_end();
layout_bottom();
