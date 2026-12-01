<div style="width: 100%; background: #FAF8F4; color: #14213D; font-family: Inter, system-ui, sans-serif">

<!-- B2C pointer -->
<div style="background: #14213D; color: #E7EBF3; font-size: 14px">
<div style="max-width: 1200px; margin: 0 auto; padding: 9px 24px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px">
<span class="yc-top-claims"><a href="<?php echo esc_url(home_url('/iso-certifikaty/')); ?>" style="color:inherit;text-decoration:none">ISO 17100 a ISO 9001</a> · 22 rokov praxe · 15 jazykov</span>
<span>Odborné a úradné preklady pre firmy · odpoveď do 24 hodín</span>
</div>
</div>

<!-- HEADER -->
<header style="position: relative; background: rgba(250,248,244,0.96); border-bottom: 1px solid #ECE7DC">
<div style="max-width: 1200px; margin: 0 auto; padding: 16px 24px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px">
<a href="<?php echo esc_url(home_url('/')); ?>" aria-label="Your Choice – domov" style="display: flex; align-items: center; gap: 10px; text-decoration: none">
<svg aria-hidden="true" viewBox="0 0 140 120" width="44" height="38"><path d="M10 14 h70 a12 12 0 0 1 12 12 v38 a12 12 0 0 1 -12 12 h-46 l-16 16 v-16 h-8 a12 12 0 0 1 -12 -12 v-38 a12 12 0 0 1 12 -12 z" fill="#14213D"></path><path d="M58 40 h70 a12 12 0 0 1 12 12 v38 a12 12 0 0 1 -12 12 h-8 v16 l-16 -16 h-46 a12 12 0 0 1 -12 -12 v-38 a12 12 0 0 1 12 -12 z" fill="#F59E1B" opacity="0.92"></path><path d="M60 62 L70 72 L88 52" fill="none" stroke="#FFFFFF" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span style="display: flex; flex-direction: column; gap: 3px"><span style="font-family: 'Bricolage Grotesque', sans-serif; font-weight: 800; font-size: 24px; line-height: 1; color: #14213D">your choice</span><span style="font-size: 9px; font-weight: 600; letter-spacing: 0.14em; color: #4A5468">PREKLADY PRE FIRMY</span></span>
</a>
<nav aria-label="Hlavné menu" style="display: flex; flex-wrap: wrap; gap: 26px; font-size: 15px; font-weight: 500">
<a href="<?php echo yc_anchor('sluzby'); ?>" style="text-decoration: none">Služby</a>
<a href="<?php echo yc_anchor('odvetvia'); ?>" style="text-decoration: none">Odvetvia</a>
<a href="<?php echo yc_anchor('proces'); ?>" style="text-decoration: none">Ako pracujeme</a>
<a href="<?php echo esc_url(home_url('/referencie/')); ?>" style="text-decoration: none">Referencie</a>
<?php if (!yc_is_en()): ?><a href="<?php echo esc_url(home_url('/iso-certifikaty/')); ?>" class="yc-navi" title="Certifikované podľa ISO 17100 a ISO 9001"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#2E9E6A"/><path d="M7.5 12.5l3 3 6-6.5" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>ISO certifikáty</a><?php endif; ?>
<a href="<?php echo esc_url(home_url('/novinky/')); ?>" style="text-decoration: none">Odborné novinky</a>
<a href="<?php echo yc_anchor('kontakt'); ?>" style="text-decoration: none">Kontakt</a>
<?php if (yc_is_en()): ?><a href="<?php echo esc_url(home_url('/')); ?>" lang="sk" style="text-decoration: none; font-weight: 700">SK</a><?php else: ?><a href="<?php echo esc_url(home_url('/en/')); ?>" lang="en" aria-label="English version" style="text-decoration: none; font-weight: 700">EN</a><?php endif; ?>
</nav>
<div style="display: flex; align-items: center; gap: 14px">
<a href="tel:+421915343261" style="font-weight: 600; font-size: 15px; text-decoration: none">+421 915 343 261</a>
<a href="<?php echo yc_anchor('kontakt'); ?>" style="background: #F59E1B; color: #14213D; text-decoration: none; padding: 12px 20px; border-radius: 12px; font-weight: 700; font-size: 15px; min-height: 44px; box-sizing: border-box; display: inline-flex; align-items: center">Dopyt<span class="yc-btn-long">&nbsp;– odpoveď do 24 h</span></a>
<details class="yc-mnav"><summary aria-label="Menu"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18" stroke="#14213D" stroke-width="2.2" stroke-linecap="round"/></svg></summary>
<div class="yc-mnav-panel">
<a href="<?php echo yc_anchor('sluzby'); ?>">Služby</a>
<a href="<?php echo yc_anchor('odvetvia'); ?>">Odvetvia</a>
<a href="<?php echo yc_anchor('proces'); ?>">Ako pracujeme</a>
<a href="<?php echo esc_url(home_url('/referencie/')); ?>">Referencie</a>
<?php if (!yc_is_en()): ?><a href="<?php echo esc_url(home_url('/iso-certifikaty/')); ?>">ISO certifikáty ✓</a><?php endif; ?>
<a href="<?php echo esc_url(home_url('/novinky/')); ?>">Odborné novinky</a>
<a href="<?php echo yc_anchor('kontakt'); ?>">Kontakt</a>
<a href="tel:+421915343261">+421 915 343 261</a>
<?php if (yc_is_en()): ?><a href="<?php echo esc_url(home_url('/')); ?>" lang="sk">Slovensky</a><?php else: ?><a href="<?php echo esc_url(home_url('/en/')); ?>" lang="en">English</a><?php endif; ?>
</div></details>
</div>
</div>
</header>
<main id="obsah">
