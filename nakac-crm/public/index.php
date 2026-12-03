<?php
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/layout.php';
migruj();
$p = preg_replace('~[^a-z_]~', '', (string)($_GET['p'] ?? 'prehlad')) ?: 'prehlad';
if (!user() && !in_array($p, ['prihlasenie', 'pozvanka'], true)) go('prihlasenie');
check_csrf();
if (user()) ulohy_generuj();
$f = APP_DIR . '/pages/' . $p . '.php';
if (!is_file($f)) { http_response_code(404); $p = 'prehlad'; $f = APP_DIR . '/pages/prehlad.php'; }
require $f;
