<?php $u = get_template_directory_uri() . '/iso/'; $pdf = function ($f) { return esc_url(home_url('/certifikaty/' . $f)); };
$ic = function ($d) { return '<span class="yc-ben-ic"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg></span>'; }; ?>
<p class="yc-answer">Your Choice – jazykové služby, s.r.o. holds two international certificates: <b>ISO 17100</b> for translation services and <b>ISO 9001</b> for quality management. They were issued by the independent certification body CeMS, s.r.o. and are valid from 20 October 2026 to 19 October 2029.</p>

<div class="yc-iso">
 <section class="yc-card yc-iso-c">
  <img src="<?php echo esc_url($u . '17100-EN.png'); ?>" width="200" height="140" alt="ISO 17100 certification badge" loading="lazy">
  <div><h2 style="margin-top:0">ISO 17100:2015</h2><p><b>The international standard written specifically for translation services.</b> It sets out who may translate, how translators are selected and how a job runs from enquiry to delivery.</p>
  <p class="yc-meta">Certificate no. TPS 00226 · valid until 19 October 2029</p>
  <p><a href="<?php echo $pdf('TPS00126_ISO-17100_EN_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certificate (PDF, EN)</a> · <a lang="sk" href="<?php echo $pdf('TPS00126_ISO-17100_SK_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certifikát (PDF, SK)</a></p></div>
  <a class="yc-iso-doc" href="<?php echo $pdf('TPS00126_ISO-17100_EN_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener" aria-label="Open the ISO 17100 certificate (PDF)"><img src="<?php echo esc_url($u . 'cert-17100-EN.jpg'); ?>" width="600" height="847" alt="ISO 17100 certificate of Your Choice – jazykové služby, s.r.o." loading="lazy"><span>View certificate</span></a>
 </section>
 <section class="yc-card yc-iso-c">
  <img src="<?php echo esc_url($u . '9001-EN.png'); ?>" width="200" height="140" alt="ISO 9001 certification badge" loading="lazy">
  <div><h2 style="margin-top:0">ISO 9001:2015</h2><p><b>The world's most widely used quality management standard.</b> It confirms that our processes are documented, that we follow them, evaluate client feedback and keep improving.</p>
  <p class="yc-meta">Certificate no. QMS 06926 · valid until 19 October 2029</p>
  <p><a href="<?php echo $pdf('QMS02126_ISO-9001_EN_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certificate (PDF, EN)</a> · <a lang="sk" href="<?php echo $pdf('QMS02126_ISO-9001_SK_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener">Certifikát (PDF, SK)</a></p></div>
  <a class="yc-iso-doc" href="<?php echo $pdf('QMS02126_ISO-9001_EN_CeMS-certifikat_scan.pdf'); ?>" target="_blank" rel="noopener" aria-label="Open the ISO 9001 certificate (PDF)"><img src="<?php echo esc_url($u . 'cert-9001-EN.jpg'); ?>" width="600" height="847" alt="ISO 9001 certificate of Your Choice – jazykové služby, s.r.o." loading="lazy"><span>View certificate</span></a>
 </section>
</div>

<h2>What it means for your company</h2>
<div class="yc-local">
 <section class="yc-card yc-ben"><?php echo $ic('<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/><path d="M15.5 4.5l1.5 1.5 3-3"/>'); ?><h3 style="margin-top:0">Qualified translators</h3><p style="margin-bottom:0">The standard defines the qualifications a translator must have: a translation degree or proven experience. No one "random" translates your contract.</p></section>
 <section class="yc-card yc-ben"><?php echo $ic('<path d="M4 6h10M4 12h16M4 18h10"/><circle cx="18" cy="6" r="2"/><circle cx="18" cy="18" r="2"/>'); ?><h3 style="margin-top:0">The same process every time</h3><p style="margin-bottom:0">From the first e-mail to delivery, every job follows clear steps with one responsible person. The result does not depend on someone having a good day.</p></section>
 <section class="yc-card yc-ben"><?php echo $ic('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><path d="M12 15v2"/>'); ?><h3 style="margin-top:0">Confidentiality and data security</h3><p style="margin-bottom:0">The standard requires rules for handling confidential documents. We protect your files and delete them within 90 days of completion.</p></section>
 <section class="yc-card yc-ben"><?php echo $ic('<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M10 14l2 2 4-4"/>'); ?><h3 style="margin-top:0">Ready for tenders and audits</h3><p style="margin-bottom:0">Public tenders and corporate customers, for example in automotive, often require an ISO-certified supplier. Simply attach our certificate.</p></section>
 <section class="yc-card yc-ben"><?php echo $ic('<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/><path d="M8.5 11l1.8 1.8 3.2-3.3"/>'); ?><h3 style="margin-top:0">Checked by someone outside</h3><p style="margin-bottom:0">It is not just our own claim. An independent auditor reviews our processes, and the certificate can be withdrawn.</p></section>
 <section class="yc-card yc-ben"><?php echo $ic('<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/>'); ?><h3 style="margin-top:0">A clear complaints procedure</h3><p style="margin-bottom:0">If something is not right, you know whom to tell and what happens next. We assess every comment and confirm the correction.</p></section>
</div>
<p class="yc-answer" style="font-size:17px">Think of it like a food safety certificate: you do not have to inspect the kitchen yourself, because someone independent does it for you.</p>

<?php include get_template_directory() . '/parts/en-form.php'; ?>
<?php echo '<script type="application/ld+json">' . wp_json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => home_url('/#org'), 'name' => 'Your Choice – jazykové služby, s.r.o.', 'hasCredential' => [
	['@type' => 'EducationalOccupationalCredential', 'credentialCategory' => 'certification', 'name' => 'ISO 17100:2015 – translation services', 'identifier' => 'TPS 00226', 'validFrom' => '2026-10-20', 'expires' => '2029-10-19', 'recognizedBy' => ['@type' => 'Organization', 'name' => 'CeMS, s.r.o.']],
	['@type' => 'EducationalOccupationalCredential', 'credentialCategory' => 'certification', 'name' => 'ISO 9001:2015 – quality management system', 'identifier' => 'QMS 06926', 'validFrom' => '2026-10-20', 'expires' => '2029-10-19', 'recognizedBy' => ['@type' => 'Organization', 'name' => 'CeMS, s.r.o.']],
]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>'; ?>
