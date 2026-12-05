<?php
/**
 * Plugin Name:       Stakko – Product Bundles for WooCommerce
 * Description:       Build configurable product bundles: groups of products customers pick from, with fixed or calculated pricing.
 * Version:           1.0.0
 * Author:            Nero Digitale
 * Author URI:        https://nerodigitale.it
 * Copyright (c) 2025 Gianfranco Greco
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stakko-bundle
 * Domain Path:       /languages
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 */

if (!defined('ABSPATH'))
    exit;

// Stakko gratuito con Stakko Pro attiva: si carica solo la Pro (contiene tutto il gratuito).
if (!file_exists(__DIR__ . '/pro/class-stakko-pro.php')) {
    $stakko_active_plugins = (array) get_option('active_plugins', []);
    if (is_multisite()) {
        $stakko_active_plugins = array_merge($stakko_active_plugins, array_keys((array) get_site_option('active_sitewide_plugins', [])));
    }
    foreach ($stakko_active_plugins as $stakko_active_plugin) {
        if ($stakko_active_plugin !== plugin_basename(__FILE__) && basename($stakko_active_plugin) === 'stakko-bundle.php'
            && file_exists(WP_PLUGIN_DIR . '/' . dirname($stakko_active_plugin) . '/pro/class-stakko-pro.php')) {
            return;
        }
    }
    unset($stakko_active_plugins, $stakko_active_plugin);
}

// Solo Stakko Pro: all'attivazione disattiva Stakko gratuito (prima del controllo qui sotto, vedi pro/activation.php)
if (file_exists(__DIR__ . '/pro/activation.php')) {
    require_once __DIR__ . '/pro/activation.php';
    register_activation_hook(__FILE__, 'stakko_pro_deactivate_free_plugin');
}

// Se un'altra copia del plugin è già stata caricata, questa si ferma qui
if (defined('STAKKO_PLUGIN_LOADED') || class_exists('Stakko_Settings', false) || class_exists('Stakko_Plugin', false)) {
    return;
}
define('STAKKO_PLUGIN_LOADED', true);
define('STAKKO_VERSION', '1.0.0');
define('STAKKO_PLUGIN_FILE', __FILE__);
// Traduzioni: WordPress le carica da solo (intestazione "Domain Path: /languages"). Se esiste un pacchetto
// di lingua di WordPress.org per stakko-bundle, usa quello; altrimenti i file in languages/ del plugin.

// Compatibilità dichiarata a WooCommerce: tabelle ordini HPOS (il plugin usa solo le API CRUD degli ordini)
// e Carrello/Checkout a blocchi (dati del bundle via Store API, vedi frontend-blocks-cart.js)
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

if (!class_exists('Stakko_Settings', false)) :
require_once __DIR__ . '/includes/class-stakko-settings.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-assets.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-groups.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-admin.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-frontend.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-add-to-cart.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-cart.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-pricing.php';
require_once __DIR__ . '/includes/plugin/trait-stakko-orders.php';
require_once __DIR__ . '/includes/class-stakko-bundle-request.php';
require_once __DIR__ . '/includes/class-stakko-plugin.php';
require_once __DIR__ . '/includes/class-stakko-upgrade.php';

Stakko_Settings::get_instance();
// Pagina "Stakko Pro" e avviso: solo senza la Pro (il controllo è in init(), quando la Pro è già caricata)
add_action('plugins_loaded', ['Stakko_Upgrade', 'init']);

// Controllo Dipendenze
add_action('admin_init', 'stakko_dependency_check_on_plugins_page');
function stakko_dependency_check_on_plugins_page()
{
    if (!is_plugin_active('woocommerce/woocommerce.php')) {
        $plugin_basename = plugin_basename(__FILE__);
        add_action('after_plugin_row_' . $plugin_basename, 'stakko_show_wc_dependency_notice_row', 10, 2);
        add_filter('plugin_action_links_' . $plugin_basename, 'stakko_disable_activate_link_for_wc_dependency');
    }
}

function stakko_show_wc_dependency_notice_row($plugin_file, $plugin_data)
{
    $wp_list_table = _get_list_table('WP_Plugins_List_Table');
    $colspan = $wp_list_table->get_column_count();
?>
<tr class="plugin-update-tr active notice-error notice-alt">
    <td colspan="<?php echo absint($colspan); ?>" class="plugin-update colspanchange">
        <div class="update-message notice-error notice-alt inline">
            <p>
                <?php /* translators: %s: name of the required plugin (WooCommerce). */ printf(esc_html__('This plugin requires %s.', 'stakko-bundle'), '<strong>WooCommerce</strong>'); ?>
            </p>
        </div>
    </td>
</tr>
<?php
}

function stakko_disable_activate_link_for_wc_dependency($actions)
{
    if (isset($actions['activate']))
        $actions['activate'] = '<span>' . esc_html__('Activate', 'stakko-bundle') . '</span>';
    return $actions;
}

Stakko_Plugin::get_instance();

// Solo Stakko Pro: moduli delle funzioni Pro e migrazione dal vecchio plugin. Nel pacchetto gratuito la cartella pro/ non c'è.
if (file_exists(__DIR__ . '/pro/class-stakko-pro.php')) {
    require_once __DIR__ . '/pro/class-stakko-pro.php';
}
endif;
