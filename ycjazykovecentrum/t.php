<?php
// Vydá formuláru podpísanú „pečiatku času“. Robot si ju nevie vymyslieť, lebo nepozná tajný kód na serveri.
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$f = dirname(__DIR__) . '/formular-kluc.txt';   // tajný kód leží mimo verejného webu, vytvorí sa sám
if (!is_file($f)) @file_put_contents($f, bin2hex(random_bytes(32)));
$k = trim((string) @file_get_contents($f));
$t = time();
echo json_encode(['t' => $t, 's' => hash_hmac('sha256', (string) $t, $k)]);
