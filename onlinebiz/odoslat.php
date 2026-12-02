<?php
// Kam majú chodiť dopyty z webu onlinebiz.sk – adresu môžete zmeniť tu:
$komu = 'igor.holeczy1@gmail.com';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /'); exit; }
// ochrana proti robotom (skryté pole musí zostať prázdne)
if (!empty($_POST['bot-field'])) { header('Location: /dakujeme.html'); exit; }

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
