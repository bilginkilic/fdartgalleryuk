<?php
/**
 * Plugin Name: FD Telegram Bildirim
 * Description: Yeni WooCommerce siparisi ve Fluent Forms talebi gelince Telegram'a mesaj atar.
 *   wp-config.php'de tanimlanir (repoya yazilmaz):
 *     define('FD_TELEGRAM_BOT_TOKEN', '123:ABC');
 *     define('FD_TELEGRAM_CHAT_ID', '123456789');   // virgulle birden fazla olabilir
 */
if (!defined('ABSPATH')) exit;

function fd_tg_send($text) {
    if (!defined('FD_TELEGRAM_BOT_TOKEN') || !defined('FD_TELEGRAM_CHAT_ID')) return;
    if (defined('WP_ENVIRONMENT_TYPE') && WP_ENVIRONMENT_TYPE === 'staging' && !defined('FD_TELEGRAM_STAGING_OK')) return;
    foreach (array_filter(array_map('trim', explode(',', FD_TELEGRAM_CHAT_ID))) as $chat) {
        $r = wp_remote_post('https://api.telegram.org/bot' . FD_TELEGRAM_BOT_TOKEN . '/sendMessage', [
            'timeout'  => 8,
            'blocking' => true,
            'body'     => ['chat_id' => $chat, 'text' => mb_substr($text, 0, 4000), 'disable_web_page_preview' => 1],
        ]);
        if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) {
            error_log('[fd-telegram] gonderilemedi: ' . (is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_body($r)));
        }
    }
}

/* Odenen / hazirlanan siparis: bir kez gonder */
function fd_tg_order($order_id) {
    $o = wc_get_order($order_id);
    if (!$o || $o->get_meta('_fd_tg_sent')) return;
    $lines = [];
    foreach ($o->get_items() as $i) $lines[] = '• ' . $i->get_name() . ' x' . $i->get_quantity() . ' = ' . wc_format_decimal($i->get_total(), 0) . ' ' . $o->get_currency();
    $addr = trim(implode(', ', array_filter([$o->get_shipping_address_1() ?: $o->get_billing_address_1(), $o->get_shipping_address_2() ?: $o->get_billing_address_2(), $o->get_shipping_postcode() ?: $o->get_billing_postcode(), $o->get_shipping_city() ?: $o->get_billing_city(), $o->get_shipping_state() ?: $o->get_billing_state()])));
    $msg = "🛒 YENİ SİPARİŞ #" . $o->get_order_number() . "\n"
         . $o->get_formatted_billing_full_name() . "\n"
         . "Tel: " . $o->get_billing_phone() . "\n"
         . "E-posta: " . $o->get_billing_email() . "\n"
         . "Adres: " . $addr . "\n"
         . implode("\n", $lines) . "\n"
         . "Toplam: " . wc_format_decimal($o->get_total(), 2) . ' ' . $o->get_currency() . " | " . $o->get_payment_method_title() . "\n"
         . "Durum: " . wc_get_order_status_name($o->get_status())
         . ($o->get_customer_note() ? "\nNot: " . $o->get_customer_note() : '')
         . "\n" . admin_url('post.php?post=' . $o->get_id() . '&action=edit');
    fd_tg_send($msg);
    $o->update_meta_data('_fd_tg_sent', time());
    $o->save_meta_data();
}
add_action('woocommerce_order_status_processing', 'fd_tg_order');
add_action('woocommerce_order_status_on-hold', 'fd_tg_order');
add_action('woocommerce_order_status_completed', 'fd_tg_order');

/* Fluent Forms talepleri (bulten aboneligi dahil) */
add_action('fluentform/submission_inserted', function ($entry_id, $data, $form) {
    $skip = ['cf-turnstile-response', '__fluent_form_embded_post_id', '_wp_http_referer'];
    $out = [];
    foreach ((array) $data as $k => $v) {
        if (in_array($k, $skip, true) || strpos($k, '_fluentform_') === 0) continue;
        if (is_array($v)) $v = implode(', ', array_map(fn($x) => is_array($x) ? implode(' ', $x) : $x, $v));
        if ($v === '' || $v === null) continue;
        $out[] = $k . ': ' . wp_strip_all_tags((string) $v);
    }
    fd_tg_send("📝 YENİ TALEP: " . ($form->title ?? 'Form') . " (#$entry_id)\n" . implode("\n", $out));
}, 20, 3);
