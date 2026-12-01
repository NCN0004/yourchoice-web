<?php
/* Your Choice – téma. Formuláre, merania a ďakovacia stránka. */
if (!defined('ABSPATH')) exit;

define('YC_GA4', 'G-XBMSY87KV3');

add_action('after_setup_theme', function () {
	add_theme_support('title-tag');
	add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
});

function yc_is_home() {
	return is_front_page() && !get_query_var('yc_page') && !get_query_var('yc_thanks');
}
function yc_anchor($id) {
	return esc_url((yc_is_home() ? '' : home_url('/')) . '#' . $id);
}
function yc_landing() {
	static $l = null;
	if ($l === null) $l = array_merge(include get_template_directory() . '/landing-data.php', include get_template_directory() . '/landing-en.php');
	return $l;
}
function yc_pages() {
	$p = [
		'sluzby' => ['Prekladové služby pre firmy', 'Odborné a úradné preklady, lokalizácia webov, dokumenty pre zamestnancov, technická dokumentácia a AI preklad s kontrolou. Cenová ponuka do 24 hodín.'],
		'cennik' => ['Cenník prekladov pre firmy 2026', 'Cenník odborných a úradných prekladov pre firmy: od 18,50 € za normostranu, úradný preklad od 25 €. Zľavy pri objeme, expres do 24 hodín, príklady výpočtu.'],
		'referencie' => ['Referencie a skúsenosti klientov', 'Čo hovoria klienti o prekladoch Your Choice: Arcadis, Slovenská pošta, ELPAM real. Odborné a úradné preklady pre firmy, 22 rokov praxe.'],
		'iso-certifikaty' => ['ISO 17100 a ISO 9001 – certifikované preklady', 'Your Choice má certifikáty ISO 17100 (prekladateľské služby) a ISO 9001 (manažérstvo kvality) platné do 19. 10. 2029. Čo to znamená pre vás ako klienta.'],
		'kontakt' => ['Kontakt a fakturačné údaje', 'Kontakt na prekladateľskú agentúru Your Choice v Trnave: telefón +421 915 343 261, e-mail, adresa Jazdecká 8686/65, otváracie hodiny a fakturačné údaje.'],
		'ochrana-osobnych-udajov' => ['Ochrana osobných údajov', 'Ako Your Choice – jazykové služby, s.r.o. spracúva osobné údaje klientov a návštevníkov webu, ako dlho ich uchováva a aké práva máte.'],
		'cookies' => ['Zásady používania cookies', 'Aké cookies používa web yourchoice.sk, na čo slúžia, ako dlho platia a ako môžete svoj súhlas kedykoľvek zmeniť alebo odvolať.'],
		'obchodne-podmienky' => ['Všeobecné obchodné podmienky', 'Všeobecné obchodné podmienky prekladateľskej agentúry Your Choice: objednávka, ceny, termíny, reklamácie a dôvernosť prekladov pre firmy.'],
	];
	$p['novinky'] = ['Odborné novinky pre firmy', 'Praktické články o prekladoch pre firmy: anglické zmluvy, dokumenty pre zahraničných zamestnancov, AI a strojový preklad.'];
	foreach (yc_articles() as $s => $a) $p[$s] = [$a['t'], $a['d']];
	$p['en/iso-certification'] = ['ISO 17100 and ISO 9001 certified translations', 'Your Choice is certified to ISO 17100 (translation services) and ISO 9001 (quality management), valid until 19 October 2029. What it means for you.'];
	$p['en/prices'] = ['Translation prices for companies 2026', 'Translation prices for companies in Slovakia: specialised translation from €18.50 per standard page, certified from €25. Volume discounts and express service.'];
	$p['en/translation-agency-bratislava'] = ['Translation agency for companies in Bratislava', 'Specialised and certified translations for companies in Bratislava: contracts, technical documents, HR. ISO 17100 certified, quote within 24 hours.'];
	$p['en/translation-agency-trnava'] = ['Translation agency in Trnava for companies', 'Translation agency based in Trnava: specialised and certified translations for companies in Trnava, Piešťany, Hlohovec, Senica and Pezinok. ISO 17100.'];
	$p['en'] = ['Translation services for companies in Slovakia', 'Specialised and certified translations to and from Slovak for companies: contracts, technical documents, HR, websites. 15 languages, quote within 24 h.'];
	foreach (yc_landing() as $s => $x) $p[$s] = [$x['t'], $x['d']];
	return $p;
}
/* Anglické statické stránky a ich slovenské náprotivky (hreflang, prepínač jazyka). */
function yc_en_pairs() { return ['en/iso-certification' => 'iso-certifikaty', 'en/prices' => 'cennik', 'en/translation-agency-bratislava' => 'preklady-bratislava', 'en/translation-agency-trnava' => 'preklady-trnava']; }
function yc_is_en() { if (get_query_var('yc_thanks') && ($_GET['typ'] ?? '') === 'en') return true; $pg = (string) get_query_var('yc_page'); return $pg === 'en' || strpos($pg, 'en/') === 0; }
function yc_email() { return yc_notify_email(); }
function yc_articles() {
	return [
		'anglicka-zmluva-5-viet' => ['cat' => 'ZMLUVY', 'min' => 6, 't' => '5 viet v anglickej zmluve, na ktorých sa firmy najčastejšie potknú', 'd' => 'Shall, best efforts, indemnify, consequential damages a including without limitation: čo znamenajú a ako ich správne preložiť.'],
		'dokumenty-pre-zahranicnych-zamestnancov' => ['cat' => 'HR', 'min' => 5, 't' => 'Zamestnávate cudzincov? Ktoré dokumenty im dať v ich jazyku', 'd' => 'BOZP, pracovná zmluva, pracovný poriadok a postupy: čo hovorí zákon a ktoré dokumenty preložiť zahraničným zamestnancom.'],
		'kolko-stoji-preklad' => ['cat' => 'CENY', 'min' => 5, 't' => 'Koľko stojí preklad pre firmu v roku 2026', 'd' => 'Ceny odborného a úradného prekladu za normostranu, čo cenu zvyšuje a ako ušetriť. S príkladmi výpočtu pre zmluvu, manuál aj výročnú správu.'],
		'strojovy-preklad-kedy-staci' => ['cat' => 'AI A PREKLAD', 'min' => 4, 't' => 'Kedy stačí strojový preklad a kedy firmu vyjde draho', 'd' => 'Kedy použiť AI a strojový preklad, kedy je potrebný človek a prečo zmluvy, úradné texty a marketing nepatria do bezplatného prekladača.'],
	];
}

add_action('wp_enqueue_scripts', function () {
	$v = wp_get_theme()->get('Version');
	wp_enqueue_style('yc-fonts', 'https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700;12..96,800&family=Inter:wght@400;500;600;700&display=swap', [], null);
	wp_enqueue_style('yc-style', get_stylesheet_uri(), [], $v);
	wp_enqueue_script('yc-site', get_template_directory_uri() . '/site.js', [], $v, true);
	wp_localize_script('yc-site', 'YC_CFG', ['ga' => YC_GA4, 'cookies' => home_url('/cookies/')]);
	wp_localize_script('yc-site', 'YC_DOCS', json_decode(file_get_contents(get_template_directory() . '/docs.json'), true));
});

add_action('wp_head', function () {
	$u = get_template_directory_uri();
	echo '<link rel="icon" href="' . esc_url($u . '/favicon.ico?v=4') . '" sizes="48x48">' . "\n";
	echo '<link rel="icon" href="' . esc_url($u . '/favicon.svg?v=4') . '" type="image/svg+xml">' . "\n";
	echo '<link rel="apple-touch-icon" href="' . esc_url($u . '/apple-touch-icon.png?v=4') . '">' . "\n";

	echo '<meta name="theme-color" content="#14213D">' . "\n";
	$pg = get_query_var('yc_page'); $pages = yc_pages();
	if ($pg && isset($pages[$pg])) {
		echo '<meta name="description" content="' . esc_attr($pages[$pg][1]) . '">' . "
";
	} elseif (yc_is_home()) {
		echo '<meta name="description" content="Prekladateľská agentúra z Trnavy pre firmy z Trnavy, Bratislavy a okolia: odborné a úradné preklady v 15 jazykoch. Cenová ponuka do 24 hodín.">' . "
";
	}
}, 1);

/* Title for the homepage */
add_filter('pre_get_document_title', function ($t) {
	$pg = get_query_var('yc_page'); $pages = yc_pages();
	if ($pg && isset($pages[$pg])) { $t = $pages[$pg][0]; return mb_strlen($t) > 50 ? $t : $t . ' | Your Choice'; }
	if (get_query_var('yc_thanks')) return yc_is_en() ? 'Thank you | Your Choice' : 'Ďakujeme | Your Choice';
	if (is_front_page()) return 'Preklady pre firmy – odborné a úradné | Your Choice';
	return $t;
});

/* Thank-you page /dakujeme/ */
add_action('init', function () {
	add_rewrite_rule('^dakujeme/?$', 'index.php?yc_thanks=1', 'top');
	add_rewrite_rule('^(' . implode('|', array_keys(yc_pages())) . ')/?$', 'index.php?yc_page=$matches[1]', 'top');
	register_post_type('yc_dopyt', [
		'labels' => ['name' => 'Dopyty', 'singular_name' => 'Dopyt'],
		'public' => false, 'show_ui' => true, 'menu_icon' => 'dashicons-email-alt',
		'supports' => ['title', 'editor'], 'capability_type' => 'post',
	]);
});
add_filter('query_vars', function ($v) { $v[] = 'yc_thanks'; $v[] = 'yc_page'; return $v; });
add_action('init', function () {
	$v = wp_get_theme()->get('Version');
	if (get_option('yc_rules_ver') !== $v) { flush_rewrite_rules(); update_option('yc_rules_ver', $v); }
}, 20);
add_action('after_switch_theme', function () { flush_rewrite_rules(); });
add_filter('template_include', function ($t) {
	if (get_query_var('yc_thanks')) return get_template_directory() . '/dakujeme.php';
	$pg = get_query_var('yc_page');
	if ($pg && isset(yc_pages()[$pg])) return get_template_directory() . '/page-static.php';
	return $t;
});

/* Settings: where inquiries go */
function yc_notify_email() {
	$e = get_option('yc_notify_email');
	return is_email($e) ? $e : 'hello@yourchoice.sk';
}
add_action('admin_init', function () {
	register_setting('general', 'yc_notify_email', ['sanitize_callback' => 'sanitize_email']);
	add_settings_field('yc_notify_email', 'E-mail pre dopyty z webu', function () {
		echo '<input type="email" name="yc_notify_email" class="regular-text" value="' . esc_attr(yc_notify_email()) . '">';
	}, 'general');
});

/* Form handler */
add_action('admin_post_nopriv_yc_form', 'yc_handle_form');
add_action('admin_post_yc_form', 'yc_handle_form');
/* Ochrana formulárov pred robotmi: vráti dôvod, prečo ide o spam, alebo ''. */
function yc_spam_reason($kind) {
	if (!empty($_POST['yc_web'])) return 'pasca (skryté pole)';
	if (($_POST['yc_js'] ?? '') !== 'ok') return 'bez JavaScriptu';
	$dt = isset($_POST['yc_dt']) ? (int) $_POST['yc_dt'] : -1;
	$ix = isset($_POST['yc_ix']) ? (int) $_POST['yc_ix'] : -1;
	if ($dt < 0 || $ix < 0) return 'chýba kontrolný údaj';
	if ($dt < 4) return 'odoslané príliš rýchlo (' . $dt . ' s)';
	if ($ix < 2) return 'bez písania/klikania vo formulári';
	$ref = wp_parse_url((string) wp_get_referer(), PHP_URL_HOST);
	if ($ref && !preg_match('/(^|\.)yourchoice\.sk$/', $ref)) return 'cudzí odkazujúci web';
	$txt = strtolower(implode(' ', array_map(function ($v) { return is_string($v) ? $v : ''; }, $_POST)));
	if (preg_match_all('#https?://#', $txt) > 2) return 'veľa odkazov';
	foreach (['meno', 'firma', 'telefon', 'jazyk', 'jazyky', 'sluzba', 'termin'] as $k) {
		if (isset($_POST[$k]) && is_string($_POST[$k]) && preg_match('~https?://|www\.|\$\d|promo ?code~i', $_POST[$k])) return 'odkaz alebo reklama v políčku ' . $k;
	}
	if (preg_match('/[\x{0400}-\x{04FF}\x{4E00}-\x{9FFF}\x{0600}-\x{06FF}]/u', $txt)) return 'cudzie písmo';
	if (preg_match('/\b(seo|backlink|crypto|bitcoin|casino|viagra|loan offer|guest post)\b/', $txt)) return 'reklamné slová';
	$ip = preg_replace('/[^0-9a-f:.]/i', '', $_SERVER['REMOTE_ADDR'] ?? '');
	$key = 'yc_rl_' . md5($ip);
	$n = (int) get_transient($key);
	if ($n >= 5) return 'priveľa dopytov z jednej adresy';
	set_transient($key, $n + 1, HOUR_IN_SECONDS);
	return '';
}
function yc_spam_log($why) {
	$log = get_option('yc_spam_log', []);
	if (!is_array($log)) $log = [];
	array_unshift($log, ['t' => current_time('mysql'), 'why' => $why, 'email' => sanitize_text_field(wp_unslash($_POST['email'] ?? ''))]);
	update_option('yc_spam_log', array_slice($log, 0, 50), false);
}

function yc_handle_form() {
	$kinds = ['rychly' => 'Rýchly dopyt', 'cennik' => 'Žiadosť o cenník', 'zavolajte' => 'Zavolajte mi', 'kontakt' => 'Dopyt z kontaktného formulára', 'en' => 'Dopyt z anglickej verzie (EN)'];
	$kind = isset($_POST['yc_kind'], $kinds[$_POST['yc_kind']]) ? $_POST['yc_kind'] : 'kontakt';
	$back = wp_get_referer() ?: home_url('/');
	// spam protection: honeypot + JS token
	$spam = yc_spam_reason($kind);
	if ($spam) { yc_spam_log($spam); wp_safe_redirect(home_url('/dakujeme/?typ=' . $kind)); exit; }
	$f = [];
	foreach (['meno', 'firma', 'email', 'telefon', 'jazyk', 'jazyky', 'sluzba', 'termin'] as $k) {
		if (isset($_POST[$k])) $f[$k] = sanitize_text_field(wp_unslash($_POST[$k]));
	}
	if (isset($_POST['sprava'])) $f['sprava'] = sanitize_textarea_field(wp_unslash($_POST['sprava']));
	if (isset($f['email']) && !is_email($f['email'])) { wp_safe_redirect(add_query_arg('yc_chyba', 'email', $back) . '#kontakt'); exit; }
	if ($kind === 'zavolajte' && empty($f['telefon'])) { wp_safe_redirect(add_query_arg('yc_chyba', 'telefon', $back) . '#kontakt'); exit; }

	// uploads
	$files = []; $paths = [];
	if (!empty($_FILES['subory']['name'][0])) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$allowed = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'txt' => 'text/plain', 'rtf' => 'application/rtf', 'odt' => 'application/vnd.oasis.opendocument.text', 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'zip' => 'application/zip', 'idml' => 'application/octet-stream', 'indd' => 'application/octet-stream'];
		$dir_filter = function ($d) { $d['subdir'] = '/yc-dopyty/' . date('Y/m'); $d['path'] = $d['basedir'] . $d['subdir']; $d['url'] = $d['baseurl'] . $d['subdir']; return $d; };
		add_filter('upload_dir', $dir_filter);
		$n = min(count($_FILES['subory']['name']), 10);
		for ($i = 0; $i < $n; $i++) {
			if ($_FILES['subory']['error'][$i] !== UPLOAD_ERR_OK || $_FILES['subory']['size'][$i] > 25 * 1024 * 1024) continue;
			$one = ['name' => $_FILES['subory']['name'][$i], 'type' => $_FILES['subory']['type'][$i], 'tmp_name' => $_FILES['subory']['tmp_name'][$i], 'error' => 0, 'size' => $_FILES['subory']['size'][$i]];
			$r = wp_handle_upload($one, ['test_form' => false, 'mimes' => $allowed]);
			if (empty($r['error'])) { $files[] = $r['url']; $paths[] = $r['file']; }
		}
		remove_filter('upload_dir', $dir_filter);
		$up = wp_upload_dir();
		$guard = $up['basedir'] . '/yc-dopyty/.htaccess';
		if (!file_exists($guard)) @file_put_contents($guard, "Options -Indexes\n");
	}

	$labels = ['meno' => 'Meno', 'firma' => 'Firma', 'email' => 'E-mail', 'telefon' => 'Telefón', 'jazyk' => 'Jazyk', 'jazyky' => 'Jazyky', 'sluzba' => 'Služba', 'termin' => 'Termín', 'sprava' => 'Správa'];
	$lines = [];
	foreach ($labels as $k => $l) if (!empty($f[$k])) $lines[] = $l . ': ' . $f[$k];
	if ($files) $lines[] = 'Súbory: ' . count($files) . ' (v prílohe e-mailu aj v administrácii → Dopyty)';
	$lines[] = 'Stránka: ' . esc_url_raw($back);
	$body = implode("\n", $lines);
	$who = $f['firma'] ?? ($f['email'] ?? ($f['telefon'] ?? ''));
	$subject = $kinds[$kind] . ($who ? ' – ' . $who : '');

	$post_id = wp_insert_post(['post_type' => 'yc_dopyt', 'post_status' => 'private', 'post_title' => $subject, 'post_content' => $body . ($files ? "\n\n" . implode("\n", $files) : '')]);
	if ($post_id) update_post_meta($post_id, 'yc_kind', $kind);

	$nr = 'YC-' . date('Y') . '-' . str_pad((string) ($post_id ?: wp_rand(1000, 9999)), 4, '0', STR_PAD_LEFT);
	if ($post_id) { update_post_meta($post_id, 'yc_nr', $nr); wp_update_post(['ID' => $post_id, 'post_title' => $nr . ' · ' . $subject]); }
	$headers = ['Content-Type: text/html; charset=UTF-8'];
	if (!empty($f['email'])) $headers[] = 'Reply-To: ' . (!empty($f['meno']) ? $f['meno'] . ' ' : '') . '<' . $f['email'] . '>';
	wp_mail(yc_notify_email(), '[yourchoice.sk] ' . $nr . ' · ' . $subject, yc_mail_team($kinds[$kind], $f, $nr, count($files), esc_url_raw($back), admin_url('edit.php?post_type=yc_dopyt')), $headers, $paths);

	if (!empty($f['email']) && $kind !== 'zavolajte') {
		list($csubj, $chtml) = $kind === 'en' ? yc_mail_customer_en($nr, count($files)) : yc_mail_customer($kind, $f, $nr, count($files));
		wp_mail($f['email'], $csubj, $chtml, ['Content-Type: text/html; charset=UTF-8', 'Reply-To: Your Choice <' . yc_notify_email() . '>']);
	}
	wp_safe_redirect(home_url('/dakujeme/?typ=' . $kind));
	exit;
}

/* Show inquiry list nicely in admin */
add_filter('manage_yc_dopyt_posts_columns', function ($c) { return ['cb' => $c['cb'], 'title' => 'Dopyt', 'date' => 'Prijaté']; });
require_once __DIR__ . '/inc-extra.php';
require_once __DIR__ . '/inc-seo.php';
require_once __DIR__ . '/inc-mail.php';

/* V zozname Dopytov ukáž, koľko robotov formuláre zastavili. */
add_action('admin_notices', function () {
	$s = function_exists('get_current_screen') ? get_current_screen() : null;
	if (!$s || $s->id !== 'edit-yc_dopyt') return;
	$log = get_option('yc_spam_log', []);
	echo '<div class="notice notice-info"><p><b>Ochrana pred spamom je zapnutá.</b> Zastavené pokusy robotov: ' . (is_array($log) ? count($log) : 0) . ' (zobrazuje sa posledných 10).</p>';
	if ($log) { echo '<ul style="margin:0 0 8px 18px;list-style:disc">'; foreach (array_slice($log, 0, 10) as $r) echo '<li>' . esc_html($r['t'] . ' – ' . ($r['email'] ?: 'bez e-mailu') . ' – ' . $r['why']) . '</li>'; echo '</ul>'; }
	echo '</div>';
});

/* FAQ blok s FAQPage schémou (používajú anglické stránky). */
function yc_faq($items) {
	foreach ($items as $f) echo '<details class="yc-card"><summary style="font-weight:700;cursor:pointer">' . esc_html($f[0]) . '</summary><p style="margin-bottom:0">' . esc_html($f[1]) . '</p></details>';
	echo '<script type="application/ld+json">' . wp_json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) { return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]]; }, $items)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
}
