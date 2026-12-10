<?php
/*
Plugin Name: NAKAC – prepojenie s CRM
Description: Každú objednávku z formulára na nakac.sk (e-mail s predmetom „Objednávka: …“) pošle aj do CRM NAKAC (crm.nakac.sk). Formulár ani e-maily nemení – iba ich kópiu odovzdá CRM.
Version: 1.0
Author: Národné kariérne centrum
*/
if (!defined('ABSPATH')) exit;

const NAKAC_CRM_URL = 'https://crm.nakac.sk/prijem.php';

// keď web posiela e-mail „Objednávka: …“, kópiu textu pošle do CRM (e-mail odíde normálne aj vtedy, keď CRM neodpovie)
add_filter('wp_mail', function ($a) {
  try {
    $predmet = isset($a['subject']) ? (string)$a['subject'] : '';
    if (!preg_match('~^\s*Objedn[aá]vka\s*:~iu', $predmet)) return $a;
    $kluc = (string)get_option('nakac_crm_kluc', '');
    if ($kluc === '') return $a;
    static $poslane = [];
    $h = md5($predmet . '|' . (string)$a['message']);
    if (isset($poslane[$h])) return $a; // ten istý e-mail viacerým adresátom = jedna objednávka
    $poslane[$h] = true;
    $r = wp_remote_post(NAKAC_CRM_URL, [
      'timeout' => 8,
      'headers' => ['Content-Type' => 'application/json'],
      'body' => wp_json_encode(['kluc' => $kluc, 'predmet' => $predmet, 'text' => (string)$a['message']]),
    ]);
    $stav = is_wp_error($r) ? 'chyba: ' . $r->get_error_message() : wp_remote_retrieve_response_code($r) . ' ' . wp_remote_retrieve_body($r);
    update_option('nakac_crm_posledne', current_time('mysql') . ' · ' . $predmet . ' · ' . mb_substr($stav, 0, 200), false);
  } catch (\Throwable $e) {
    update_option('nakac_crm_posledne', current_time('mysql') . ' · chyba: ' . $e->getMessage(), false);
  }
  return $a;
});

// Nastavenia → NAKAC CRM: kľúč + skúška spojenia
add_action('admin_menu', function () {
  add_options_page('NAKAC CRM', 'NAKAC CRM', 'manage_options', 'nakac-crm', 'nakac_crm_stranka');
});
add_action('admin_init', function () {
  register_setting('nakac_crm', 'nakac_crm_kluc', ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
});
function nakac_crm_stranka() {
  if (!current_user_can('manage_options')) return;
  $test = '';
  if (isset($_POST['nakac_crm_test']) && check_admin_referer('nakac_crm_test')) {
    $r = wp_remote_post(NAKAC_CRM_URL, ['timeout' => 8, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode(['kluc' => (string)get_option('nakac_crm_kluc', ''), 'test' => 1])]);
    $kod = is_wp_error($r) ? 0 : (int)wp_remote_retrieve_response_code($r);
    $test = $kod === 422 ? '<div class="notice notice-success"><p><b>Spojenie funguje.</b> CRM kľúč prijalo.</p></div>'
      : ($kod === 403 ? '<div class="notice notice-error"><p>CRM kľúč neprijalo – skontrolujte, či je vložený celý a správny.</p></div>'
      : '<div class="notice notice-error"><p>CRM neodpovedá (' . esc_html(is_wp_error($r) ? $r->get_error_message() : $kod) . ').</p></div>');
  }
  ?>
  <div class="wrap"><h1>Prepojenie s CRM NAKAC</h1><?php echo $test; ?>
  <p>Každá objednávka z formulára na tomto webe sa okrem e-mailu zapíše aj do CRM (crm.nakac.sk) ako „Nová“. Kľúč nájdete v CRM: <b>Nastavenia → Formulár na nakac.sk → Kľúč → Zobraziť</b>.</p>
  <form method="post" action="options.php"><?php settings_fields('nakac_crm'); ?>
    <table class="form-table"><tr><th>Kľúč z CRM</th><td><input type="password" name="nakac_crm_kluc" value="<?php echo esc_attr(get_option('nakac_crm_kluc', '')); ?>" class="regular-text" autocomplete="off"></td></tr></table>
    <?php submit_button('Uložiť kľúč'); ?></form>
  <form method="post"><?php wp_nonce_field('nakac_crm_test'); ?><input type="hidden" name="nakac_crm_test" value="1"><?php submit_button('Vyskúšať spojenie s CRM', 'secondary'); ?></form>
  <p><b>Posledná odoslaná objednávka:</b> <?php echo esc_html(get_option('nakac_crm_posledne', 'zatiaľ žiadna')); ?></p></div>
  <?php
}
