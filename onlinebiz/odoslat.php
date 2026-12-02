<?php
// Kam majú chodiť dopyty z webu onlinebiz.sk – adresu môžete zmeniť tu:
$komu = 'igor.holeczy1@gmail.com';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /'); exit; }

// --- ochrana proti spamu ---
function spam_stop() { header('Location: /dakujeme.html'); exit; }
if (!empty($_POST['bot-field'])) spam_stop();                       // skryté pole vyplnil robot
$ts = (int)($_POST['ts'] ?? 0);
if (($_POST['chk'] ?? '') !== 'ok-' . $ts) spam_stop();             // formulár neodoslal prehliadač s JavaScriptom
$vek = time() - $ts;
if ($vek < 4 || $vek > 86400) spam_stop();                          // odoslané príliš rýchlo (robot) alebo starý formulár
$vsetko = implode(' ', array_map('strval', $_POST));
if (preg_match_all('~https?://|www\.~i', $vsetko) > 1 || preg_match('~\[url|<a\s~i', $vsetko)) spam_stop();  // veľa odkazov
$ip = preg_replace('~[^0-9a-f:.]~i', '', $_SERVER['REMOTE_ADDR'] ?? 'x');
$log = sys_get_temp_dir() . '/form_' . md5($ip . $_SERVER['HTTP_HOST']);
$casy = is_file($log) ? array_filter(explode(',', file_get_contents($log)), fn($c) => (int)$c > time() - 3600) : [];
if (count($casy) >= 5) spam_stop();                                  // max. 5 správ za hodinu z jednej adresy
$casy[] = time(); @file_put_contents($log, implode(',', $casy));
// --- koniec ochrany ---

function pole($n) { return trim(strip_tags($_POST[$n] ?? '')); }
$meno = pole('meno'); $firma = pole('firma'); $email = pole('email'); $web = pole('web'); $sprava = pole('sprava');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { header('Location: /#kontakt'); exit; }

$text = "Nový dopyt z webu onlinebiz.sk\n\n"
      . "Meno: $meno\nFirma: $firma\nE-mail: $email\nWeb: $web\n\nSpráva:\n$sprava\n";
$hlavicky = "From: Web Online Biz <noreply@onlinebiz.sk>\r\n"
          . "Reply-To: $email\r\n"
          . "Content-Type: text/plain; charset=UTF-8\r\n";
mail($komu, '=?UTF-8?B?' . base64_encode('Dopyt z webu onlinebiz.sk – ' . ($firma ?: $meno)) . '?=', $text, $hlavicky);
header('Location: /dakujeme.html');
exit;
