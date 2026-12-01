<?php $u = get_template_directory_uri() . '/iso/'; $pdf = function ($f) { return esc_url(home_url('/certifikaty/' . $f)); }; ?>
<p class="yc-answer">Your Choice is a translation agency in Trnava, Slovakia, for companies. We provide <b>specialised and certified translations to and from Slovak</b> in 15 languages, with 22 years of experience and one project manager for your whole job. We are <b>certified to ISO 17100 and ISO 9001</b>.</p>
<p><span class="yc-price">specialised translation from €18.50 · certified translation from €25 per standard page · excl. VAT</span></p>
<p><a class="yc-btn" href="#quote">Get a quote within 24 h</a> <a href="tel:+421915343261" style="margin-left:12px;font-weight:600">+421 915 343 261</a></p>

<div class="yc-isohome">
<div class="yc-isohome-txt">
<span class="yc-isohome-k">CERTIFIED QUALITY · VALID UNTIL 2029</span>
<h2>Our translations passed an <span>independent audit</span></h2>
<p>We are certified to ISO 17100, the international standard for translation services, and ISO 9001 for quality management. The certificates were issued by the independent certification body CeMS, s.r.o.</p>
<ul><li>clear quality rules for every translation</li><li>the same process and one contact for every job</li><li>attach the certificate to your tender or supplier audit</li></ul>
<a href="<?php echo esc_url(home_url('/en/iso-certification/')); ?>" class="yc-isohome-btn">See the certificates →</a>
</div>
<a href="<?php echo esc_url(home_url('/en/iso-certification/')); ?>" class="yc-isohome-docs" aria-label="ISO 17100 and ISO 9001 certificates"><img src="<?php echo esc_url($u . 'cert-17100-EN.jpg'); ?>" width="600" height="847" alt="ISO 17100 certificate of Your Choice" loading="lazy"><img src="<?php echo esc_url($u . 'cert-9001-EN.jpg'); ?>" width="600" height="847" alt="ISO 9001 certificate of Your Choice" loading="lazy"></a>
</div>

<h2>What we translate</h2>
<ul class="yc-check">
<li>specialised translations: contracts, technical documentation, annual reports, tender documents</li>
<li>certified translations with the stamp of a Slovak official (sworn) translator, for courts, authorities, the Business Register and banks</li>
<li>website and e-shop localisation</li>
<li>documents for foreign employees: health &amp; safety, employment contracts, work rules</li>
<li>AI translation with expert review for large volumes</li>
</ul>

<h2 id="industries">Translations by industry</h2>
<div class="yc-links"><?php foreach (yc_landing() as $s => $x) if ($x['g'] === 'eo') echo '<a href="' . esc_url(home_url('/' . $s . '/')) . '">' . esc_html($x['n']) . '</a>'; ?></div>

<h2>Where we work</h2>
<p>Our office is in Trnava. Most jobs are handled by e-mail, so it makes no difference where your company is based. Originals for certified translations can be dropped off in Trnava by appointment or sent by post.</p>
<div class="yc-local">
 <section class="yc-card"><h3 style="margin-top:0"><a href="<?php echo esc_url(home_url('/en/translation-agency-bratislava/')); ?>">Bratislava</a></h3><p style="margin-bottom:0">Contracts, annual reports, tenders and HR documents for companies, law firms and shared service centres.</p></section>
 <section class="yc-card"><h3 style="margin-top:0"><a href="<?php echo esc_url(home_url('/en/translation-agency-trnava/')); ?>">Trnava</a></h3><p style="margin-bottom:0">Our home town. Technical and automotive documentation for manufacturers and suppliers in the region.</p></section>
 <section class="yc-card"><h3 style="margin-top:0">Pezinok, Hlohovec, Piešťany, Senica</h3><p style="margin-bottom:0">Manufacturing, logistics and spa industry in western Slovakia. Same prices, same 24-hour quote.</p></section>
</div>

<h2>Prices</h2>
<div class="yc-tablewrap"><table class="yc-table">
<thead><tr><th>Service</th><th>Price per standard page, excl. VAT</th></tr></thead>
<tbody>
<tr><td>Specialised translation</td><td>from €18.50</td></tr>
<tr><td>Certified translation with stamp</td><td>from €25</td></tr>
<tr><td>Volume discount</td><td>10% from 10 pages, 15% from 30 pages</td></tr>
<tr><td>Express within 24 hours (up to 5 pages)</td><td>+50%</td></tr>
</tbody></table></div>
<p class="yc-meta">A standard page is 1,800 characters including spaces. <a href="<?php echo esc_url(home_url('/en/prices/')); ?>">Full price list and examples →</a></p>

<h2>How it works</h2>
<section class="yc-card"><h3 style="margin-top:0">1. Send us the document</h3><p style="margin-bottom:0">By e-mail or the form below, in any common format. Tell us the target language and when you need it.</p></section>
<section class="yc-card"><h3 style="margin-top:0">2. You get a price and a deadline</h3><p style="margin-bottom:0">Within 24 hours on working days, with no obligation.</p></section>
<section class="yc-card"><h3 style="margin-top:0">3. Translation</h3><p style="margin-bottom:0">A qualified translator translates the text following the rules of ISO 17100. English translations are additionally checked by a second linguist.</p></section>

<h2>Frequently asked questions</h2>
<?php yc_faq([
	['What is a certified translation in Slovakia?', 'A certified (official) translation is made by an official translator registered with the Slovak Ministry of Justice. It is bound to the original or a copy, stamped and recorded. Slovak courts, authorities, the Business Register and banks usually require it.'],
	['Which languages do you work with?', '15 languages, always in combination with Slovak. Most often English, German, Hungarian, Polish, Czech, Ukrainian and Romanian.'],
	['Can we communicate in English?', 'Yes. Your project manager replies in English and sends the quote in English.'],
	['How do you handle confidential documents?', 'Files are transferred encrypted, only our team has access, and we delete them within 90 days of completion. We sign an NDA on request before you send documents.']
]); ?>

<?php include get_template_directory() . '/parts/en-form.php'; ?>
<p class="yc-meta"><a lang="sk" href="<?php echo esc_url(home_url('/')); ?>">Slovenská verzia webu</a></p>
