<?php
// Kam majú chodiť dopyty z webu ycjazykovecentrum.sk – adresu môžete zmeniť tu:
$komu = 'igor.holeczy@yourchoice.sk';

// GET ?t=1 vydá formuláru podpísanú „pečiatku času“. Robot si ju nevie vymyslieť, lebo nepozná tajný kód na serveri.
function formular_kluc() {
	$f = dirname(__DIR__) . '/formular-kluc.txt';   // tajný kód leží mimo verejného webu, vytvorí sa sám
	if (!is_file($f)) @file_put_contents($f, bin2hex(random_bytes(32)));
	return trim((string) @file_get_contents($f));
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['t'])) {
	header('Content-Type: application/json; charset=UTF-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
	$t = time(); echo json_encode(['t' => $t, 's' => hash_hmac('sha256', (string) $t, formular_kluc())]); exit;
}
// GET ?stav=1 ukáže len čas a výsledok posledných pokusov (bez mien, e-mailov a textov) – na kontrolu doručovania
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['stav'])) {
	header('Content-Type: text/plain; charset=UTF-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
	$d = dirname(__DIR__) . '/dopyty';
	foreach (['dopyty.csv' => 'Dopyty', 'zablokovane.csv' => 'Zablokované'] as $f => $n) {
		$r = is_file("$d/$f") ? array_slice(file("$d/$f", FILE_IGNORE_NEW_LINES), -5) : [];
		echo "$n (posledné):\n";
		foreach ($r as $x) { $c = str_getcsv($x, ';'); echo '  ' . ($c[0] ?? '') . ' – ' . ($c[1] ?? '') . "\n"; }
	}
	echo 'mail(): ' . (function_exists('mail') ? 'dostupná' : 'NEDOSTUPNÁ') . ' · sendmail: ' . ini_get('sendmail_path') . "\n";
	exit;
}
// JEDNORAZOVÝ test doručovania (11. 12. 2026) – po použití sa zamkne a kód sa odstráni
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['test'] ?? '') === 'd148f7497eca941c') {
	header('Content-Type: text/plain; charset=UTF-8');
	$zamok = dirname(__DIR__) . '/dopyty/test-dorucenia.lock';
	if (is_file($zamok)) exit('test už bol použitý');
	@file_put_contents($zamok, date('c'));
	$od = 'info@ycjazykovecentrum.sk';
	$h = "From: =?UTF-8?B?" . base64_encode('Web YC jazykové centrum') . "?= <$od>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
	foreach (['igor.holeczy1@gmail.com', 'info@ycjazykovecentrum.sk'] as $kam) {
		$ok = mail($kam, '=?UTF-8?B?' . base64_encode('TEST doručenia z webu ycjazykovecentrum.sk → ' . $kam) . '?=', "Skúšobná správa z webu ycjazykovecentrum.sk (kontrola doručovania), prosím ignorovať.\nCiel: $kam\nČas: " . date('d.m.Y H:i:s') . "\n", $h, '-f' . $od);
		echo "$kam: " . ($ok ? 'odovzdané na odoslanie' : 'ZLYHALO') . "\n";
	}
	exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /'); exit; }

function pole($n) { return trim(strip_tags((string) ($_POST[$n] ?? ''))); }
$meno = pole('meno'); $email = pole('email'); $telefon = pole('telefon'); $zaujem = pole('zaujem'); $sprava = pole('sprava');
$dir = dirname(__DIR__) . '/dopyty';                 // mimo verejného webu
if (!is_dir($dir)) @mkdir($dir, 0700, true);
function riadok($v) { return implode(';', array_map(fn($x) => '"' . str_replace('"', "'", preg_replace('~\s+~', ' ', (string) $x)) . '"', $v)) . "\n"; }

// --- ochrana proti spamu ---
// Zablokovaný pokus sa nestratí: zapíše sa do dopyty/zablokovane.csv aj s dôvodom, aby sa dal skontrolovať.
function spam_stop($dovod) {
	global $dir, $meno, $email, $zaujem, $sprava;
	$ip = $_SERVER['REMOTE_ADDR'] ?? '';
	@file_put_contents($dir . '/zablokovane.csv', riadok([date('Y-m-d H:i:s'), $dovod, $ip, $meno, $email, $zaujem, mb_substr($sprava, 0, 500)]), FILE_APPEND);
	header('Location: /dakujeme.html'); exit;
}
if (!empty($_POST['bot-field']) || !empty($_POST['web'])) spam_stop('vyplnené skryté pole');
// správa musí prísť zo stránky tohto webu, nie z cudzieho servera
$zdroj = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
if ($zdroj !== '' && !preg_match('~^https?://(www\.)?ycjazykovecentrum\.sk(/|$)~i', $zdroj)) spam_stop('odoslané z cudzej stránky');
// rozumné dĺžky polí (robot často posiela romány alebo nezmysly)
if (mb_strlen($meno) > 80 || mb_strlen($telefon) > 30 || mb_strlen($sprava) > 3000 || mb_strlen($email) > 120) spam_stop('príliš dlhé polia');
if ($meno !== '' && $meno === $sprava) spam_stop('rovnaký text vo viacerých poliach');
// podpísaná pečiatka času (z t.php) – robot ju nevie sfalšovať
$k = formular_kluc();
$ts = (int) ($_POST['ts'] ?? 0);
// prechodné obdobie do 18. 12. 2026: návštevník môže mať v prehliadači uloženú staršiu verziu stránky (bez pečiatky)
$stara = empty($_POST['sig']) && ($_POST['chk'] ?? '') === 'ok-' . $ts && time() < strtotime('2026-12-19');
if (!$stara && ($k === '' || !hash_equals(hash_hmac('sha256', (string) $ts, $k), (string) ($_POST['sig'] ?? '')))) spam_stop('chýba platná pečiatka (odoslané mimo webu)');
$vek = time() - $ts;
if ($vek < 5) spam_stop('vyplnené za ' . $vek . ' s (príliš rýchlo)');
if ($vek > 86400) spam_stop('formulár otvorený viac ako deň');
if (!$stara && (int) ($_POST['ix'] ?? 0) < 1) spam_stop('žiadne písanie ani klikanie');
$vsetko = $meno . ' ' . $telefon . ' ' . $sprava;
if (preg_match_all('~https?://|www\.|\.(ru|cn|xyz|top|click)\b~i', $vsetko) > 0) spam_stop('odkaz v správe');
if (preg_match('~[\x{0400}-\x{04FF}\x{4E00}-\x{9FFF}\x{0E00}-\x{0E7F}\x{0600}-\x{06FF}]~u', $vsetko)) spam_stop('cudzie písmo');
if (preg_match('~\b(seo|backlinks?|ranking|crypto|bitcoin|casino|loan|viagra|investment|guest post|web ?design services|lead generation|dear (sir|madam)|your website|google (first|top) page)\b~i', $vsetko)) spam_stop('typické spamové slová');
$ip = preg_replace('~[^0-9a-f:.]~i', '', $_SERVER['REMOTE_ADDR'] ?? 'x');
$log = sys_get_temp_dir() . '/form_' . md5($ip . $_SERVER['HTTP_HOST']);
$casy = is_file($log) ? array_filter(explode(',', file_get_contents($log)), fn($c) => (int) $c > time() - 3600) : [];
if (count($casy) >= 5) spam_stop('viac ako 5 správ za hodinu');
$casy[] = time(); @file_put_contents($log, implode(',', $casy));
// --- koniec ochrany ---

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { header('Location: /?chyba=email#kontakt'); exit; }
$text = "Nový dopyt z webu ycjazykovecentrum.sk\n\nMeno: $meno\nE-mail: $email\nTelefón: $telefon\nZáujem: $zaujem\n\nSpráva:\n$sprava\n";
$od = 'info@ycjazykovecentrum.sk';   // odosielateľ musí byť adresa na tejto doméne
$predmet = 'Dopyt z webu – ' . $zaujem . ' – ' . ($meno !== '' ? $meno : $email);
$hlavicky = "From: =?UTF-8?B?" . base64_encode('Web YC jazykové centrum') . "?= <$od>\r\nReply-To: $email\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
$ok = mail($komu, '=?UTF-8?B?' . base64_encode($predmet) . '?=', $text, $hlavicky, '-f' . $od);
// každý dopyt sa uloží aj na server, aby sa nestratil, aj keby e-mail neprišiel
@file_put_contents($dir . '/dopyty.csv', riadok([date('Y-m-d H:i:s'), $ok ? 'e-mail odoslaný' : 'E-MAIL ZLYHAL', $meno, $email, $telefon, $zaujem, $sprava]), FILE_APPEND);
header('Location: /dakujeme.html');
exit;
