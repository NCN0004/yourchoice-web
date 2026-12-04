<?php
// Kam majú chodiť dopyty z webu ycjazykovecentrum.sk – adresu môžete zmeniť tu:
$komu = 'igor.holeczy@yourchoice.sk';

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
$meno = pole('meno'); $email = pole('email'); $telefon = pole('telefon'); $zaujem = pole('zaujem'); $sprava = pole('sprava');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { header('Location: /#kontakt'); exit; }
$text = "Nový dopyt z webu ycjazykovecentrum.sk\n\nMeno: $meno\nE-mail: $email\nTelefón: $telefon\nZáujem: $zaujem\n\nSpráva:\n$sprava\n";
$od = 'info@ycjazykovecentrum.sk';   // odosielateľ musí byť adresa na tejto doméne
$predmet = 'Dopyt z webu – ' . $zaujem . ' – ' . $meno;
$hlavicky = "From: =?UTF-8?B?" . base64_encode('Web YC jazykové centrum') . "?= <$od>\r\nReply-To: $email\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
$ok = mail($komu, '=?UTF-8?B?' . base64_encode($predmet) . '?=', $text, $hlavicky, '-f' . $od);
// každý dopyt sa uloží aj na server (mimo verejného webu), aby sa nestratil, aj keby e-mail neprišiel
$dir = dirname(__DIR__) . '/dopyty';
if (!is_dir($dir)) @mkdir($dir, 0700, true);
@file_put_contents($dir . '/dopyty.csv', implode(';', array_map(fn($v) => '"' . str_replace('"', "'", preg_replace('~\s+~', ' ', $v)) . '"', [date('Y-m-d H:i:s'), $ok ? 'e-mail odoslaný' : 'E-MAIL ZLYHAL', $meno, $email, $telefon, $zaujem, $sprava])) . "\n", FILE_APPEND);
header('Location: /dakujeme.html');
exit;
