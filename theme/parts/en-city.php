<?php /* Shared layout for English city pages. Expects $C = ['intro','items','why','local','nap']. */ ?>
<p class="yc-answer"><?php echo $C['intro']; ?></p>
<p><span class="yc-price">specialised translation from €18.50 · certified from €25 per standard page · excl. VAT</span></p>
<h2>What we translate for companies <?php echo esc_html($C['in']); ?></h2>
<ul class="yc-check"><?php foreach ($C['items'] as $i) echo '<li>' . esc_html($i) . '</li>'; ?></ul>
<h2>Why companies choose Your Choice</h2>
<div class="yc-local"><?php foreach ($C['why'] as $w) echo '<section class="yc-card"><h3 style="margin-top:0">' . esc_html($w[0]) . '</h3><p style="margin-bottom:0">' . esc_html($w[1]) . '</p></section>'; ?></div>
<h2><?php echo esc_html($C['localh']); ?></h2>
<div class="yc-local">
<?php foreach ($C['local'] as $w) echo '<section class="yc-card"><h3 style="margin-top:0">' . esc_html($w[0]) . '</h3><p style="margin-bottom:0">' . esc_html($w[1]) . '</p></section>'; ?>
<section class="yc-card yc-nap"><h3 style="margin-top:0">Where to find us</h3><p style="margin-bottom:0"><b>Your Choice – jazykové služby, s.r.o.</b><br>Jazdecká 8686/65, 917 08 Trnava, Slovakia<br>Tel. <a href="tel:+421915343261">+421 915 343 261</a><br><a href="mailto:<?php echo esc_attr(yc_email()); ?>"><?php echo esc_html(yc_email()); ?></a><br>Mon–Fri 8:00–18:00, visits by appointment</p></section>
</div>
<h2>Translations by industry</h2>
<div class="yc-links"><?php foreach (yc_landing() as $s => $x) if ($x['g'] === 'eo') echo '<a href="' . esc_url(home_url('/' . $s . '/')) . '">' . esc_html($x['n']) . '</a>'; ?><a href="<?php echo esc_url(home_url('/en/iso-certification/')); ?>">ISO certification</a><a href="<?php echo esc_url(home_url('/en/prices/')); ?>">Prices</a></div>
<h2>Questions</h2>
<?php yc_faq($C['faq']); ?>
<?php include get_template_directory() . '/parts/en-form.php'; ?>
