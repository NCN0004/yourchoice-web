<?php $u = get_template_directory_uri() . '/iso/'; $k = yc_anchor('kontakt');
$pdf = function ($f) use ($u) { return esc_url($u . rawurlencode($f)); }; ?>
<p class="yc-answer">Your Choice – jazykové služby, s.r.o. má dva medzinárodné certifikáty: <b>ISO 17100</b> pre prekladateľské služby a <b>ISO 9001</b> pre riadenie kvality. Vydal ich nezávislý certifikačný orgán CeMS, s.r.o. a platia od 20. 10. 2026 do 19. 10. 2029.</p>

<div class="yc-iso">
 <section class="yc-card yc-iso-c">
  <img src="<?php echo esc_url($u . '17100-SK.png'); ?>" width="200" height="140" alt="Odznak certifikátu ISO 17100" loading="lazy">
  <div><h2 style="margin-top:0">ISO 17100:2015</h2><p><b>Norma špeciálne pre prekladateľské služby.</b> Overuje, kto smie prekladať, ako vyberáme prekladateľov a ako prebieha zákazka od dopytu po odovzdanie.</p>
  <p class="yc-meta">Certifikát č. TPS 00226 · platný do 19. 10. 2029</p>
  <p><a href="<?php echo $pdf('TPS00126_ISO-17100_SK_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certifikát (PDF, SK)</a> · <a href="<?php echo $pdf('TPS00126_ISO-17100_EN_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certificate (PDF, EN)</a></p></div>
 </section>
 <section class="yc-card yc-iso-c">
  <img src="<?php echo esc_url($u . '9001-SK.png'); ?>" width="200" height="140" alt="Odznak certifikátu ISO 9001" loading="lazy">
  <div><h2 style="margin-top:0">ISO 9001:2015</h2><p><b>Svetovo najrozšírenejšia norma riadenia kvality.</b> Overuje, že máme popísané postupy, pracujeme podľa nich, vyhodnocujeme spätnú väzbu klientov a priebežne sa zlepšujeme.</p>
  <p class="yc-meta">Certifikát č. QMS 06926 · platný do 19. 10. 2029</p>
  <p><a href="<?php echo $pdf('QMS02126_ISO-9001_SK_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certifikát (PDF, SK)</a> · <a href="<?php echo $pdf('QMS02126_ISO-9001_EN_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certificate (PDF, EN)</a></p></div>
 </section>
</div>

<h2>Čo to znamená pre vás ako klienta</h2>
<div class="yc-local">
 <section class="yc-card"><h3 style="margin-top:0">Prekladá overený odborník</h3><p style="margin-bottom:0">Norma presne určuje, akú kvalifikáciu musí mať prekladateľ: prekladateľské vzdelanie alebo preukázanú prax. Nikto „náhodný“ vašu zmluvu neprekladá.</p></section>
 <section class="yc-card"><h3 style="margin-top:0">Rovnaký postup pri každej zákazke</h3><p style="margin-bottom:0">Od prvého e-mailu po odovzdanie má zákazka jasné kroky a jedného zodpovedného človeka. Výsledok nezávisí od toho, či mal niekto dobrý deň.</p></section>
 <section class="yc-card"><h3 style="margin-top:0">Dôvernosť a bezpečné dáta</h3><p style="margin-bottom:0">Norma vyžaduje pravidlá pre prácu s dôvernými dokumentmi. Súbory chránime a po dokončení zákazky ich mažeme najneskôr do 90 dní.</p></section>
 <section class="yc-card"><h3 style="margin-top:0">Splníte podmienky tendrov a auditov</h3><p style="margin-bottom:0">Verejné obstarávania a koncernoví zákazníci (napríklad v automotive) často chcú dodávateľa s ISO. Certifikát im jednoducho priložíte.</p></section>
 <section class="yc-card"><h3 style="margin-top:0">Kontrolu robí niekto zvonka</h3><p style="margin-bottom:0">Nejde o naše vlastné tvrdenie. Postupy každý rok preveruje nezávislý audítor a certifikát sa dá stratiť.</p></section>
 <section class="yc-card"><h3 style="margin-top:0">Reklamácia má jasný postup</h3><p style="margin-bottom:0">Ak niečo nesedí, viete, komu to povedať a čo sa stane ďalej. Každú pripomienku vyhodnotíme a opravu potvrdíme.</p></section>
</div>

<p class="yc-meta">Je to ako certifikát kvality v potravinárstve: zákazník nemusí kontrolovať kuchyňu sám, lebo to pravidelne robí niekto nezávislý.</p>

<section class="yc-card yc-nap"><h3 style="margin-top:0">Potrebujete certifikát do tendra alebo dodávateľského auditu?</h3><p style="margin-bottom:0">Stiahnite si ho vyššie v slovenčine aj angličtine, alebo napíšte na <a href="mailto:hello@yourchoice.sk">hello@yourchoice.sk</a> a pošleme vám ho. <a href="<?php echo $k; ?>">Poslať dopyt na preklad →</a></p></section>
<?php echo '<script type="application/ld+json">' . wp_json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => home_url('/#org'), 'name' => 'Your Choice – jazykové služby, s.r.o.', 'hasCredential' => [
	['@type' => 'EducationalOccupationalCredential', 'credentialCategory' => 'certification', 'name' => 'ISO 17100:2015 – prekladateľské služby', 'identifier' => 'TPS 00226', 'validFrom' => '2026-10-20', 'expires' => '2029-10-19', 'recognizedBy' => ['@type' => 'Organization', 'name' => 'CeMS, s.r.o.']],
	['@type' => 'EducationalOccupationalCredential', 'credentialCategory' => 'certification', 'name' => 'ISO 9001:2015 – systém manažérstva kvality', 'identifier' => 'QMS 06926', 'validFrom' => '2026-10-20', 'expires' => '2029-10-19', 'recognizedBy' => ['@type' => 'Organization', 'name' => 'CeMS, s.r.o.']],
]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>'; ?>
