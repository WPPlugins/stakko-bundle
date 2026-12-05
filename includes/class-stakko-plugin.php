<?php
/*
 * includes/class-stakko-plugin.php
 * Classe principale: proprietà condivise, avvio e registrazione degli hook. I metodi stanno nei trait di includes/plugin/.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// CLASSE PRINCIPALE FRAMEWORK
final class Stakko_Plugin
{
    use Stakko_Assets;
    use Stakko_Groups;
    use Stakko_Admin_Panel;
    use Stakko_Frontend;
    use Stakko_Add_To_Cart;
    use Stakko_Cart;
    use Stakko_Pricing;
    use Stakko_Orders;

    private static $instance;
    private $rendered_bundles = [];
    private $enqueued_bundles = [];
    private $fse_columns_depth = 0;
    // Marker FSE emessi in questa richiesta: un marker scritto da altri (es. nel contenuto) viene ignorato
    private $fse_markers = [];
    // true solo mentre il form del bundle valida l'acquisto: le aggiunte dirette del bundle (link, Store API) vengono rifiutate
    private $adding_bundle_from_form = false;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('plugins_loaded', [$this, 'init']);
    }

    public function debug_log($message)
    {
        if (defined('STAKKO_DEBUG') && STAKKO_DEBUG) {
            error_log($message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- solo con la costante STAKKO_DEBUG attiva
        }
    }

    public function init()
    {
        if (!class_exists('WooCommerce'))
            return;
        $bundle_class_file = plugin_dir_path(STAKKO_PLUGIN_FILE) . 'includes/class-stakko-product-bundle.php';
        if (!file_exists($bundle_class_file))
            return;
        require_once $bundle_class_file;

        add_action('init', [$this, 'register_block_patterns']);
        add_action('admin_body_class', [$this, 'add_admin_modern_class']);
        add_filter('body_class', [$this, 'add_frontend_modern_class']);
        add_filter('product_type_selector', [$this, 'add_bundle_product_type']);
        add_filter('woocommerce_product_class', [$this, 'load_bundle_product_class'], 10, 2);
        add_filter('woocommerce_product_data_tabs', [$this, 'add_bundle_options_tab']);
        add_action('woocommerce_product_data_panels', [$this, 'add_bundle_options_panel']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('woocommerce_product_options_general_product_data', [$this, 'add_bundle_pricing_fields']);
        add_action('woocommerce_process_product_meta_stakko_bundle', [$this, 'save_bundle_meta']);
        add_action('wp_ajax_stakko_custom_product_search', [$this, 'handle_custom_product_search']);

        // Supporto nativo per hook WooCommerce add-to-cart e Temi a Blocchi (FSE)
        add_action('woocommerce_stakko_bundle_add_to_cart', [$this, 'handle_wc_add_to_cart_action'], 10);
        add_filter('render_block_data', [$this, 'track_fse_columns_start'], 10, 1);
        add_filter('render_block', [$this, 'filter_fse_product_blocks'], 10, 2);

        // Supporto Esportazione / Importazione CSV nativa di WooCommerce per _stakko_groups
        add_filter('woocommerce_product_export_meta_value', [$this, 'export_bundle_meta_value'], 10, 4);
        add_action('woocommerce_product_import_inserted_product_object', [$this, 'import_bundle_meta_value'], 10, 2);

        add_action('template_redirect', [$this, 'setup_bundle_layout']);
        add_shortcode('stakko_bundle', [$this, 'bundle_shortcode_callback']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_scripts']);
        add_action('wp_ajax_stakko_add_bundle_to_cart', [$this, 'stakko_add_bundle_to_cart_handler']);
        add_action('wp_ajax_nopriv_stakko_add_bundle_to_cart', [$this, 'stakko_add_bundle_to_cart_handler']);
        add_filter('woocommerce_get_item_data', [$this, 'display_bundle_selections_in_cart'], 10, 2);
        add_filter('woocommerce_order_item_display_meta_key', [$this, 'legacy_bundle_meta_key'], 10, 2);
        add_filter('woocommerce_order_item_display_meta_value', [$this, 'bundle_contents_meta_value'], 10, 3);
        add_action('woocommerce_after_cart_item_name', [$this, 'add_single_line_edit_link'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'add_selections_to_order_items'], 10, 4);

        // PREZZI: bundle a riga unica (le righe separate sono nel loro modulo)
        add_action('woocommerce_before_calculate_totals', [$this, 'calculate_bundle_price_in_cart'], 99);

        // CARRELLO: il bundle si acquista solo dal suo form; prima del checkout via le righe non valide
        add_filter('woocommerce_add_to_cart_validation', [$this, 'block_direct_bundle_add_to_cart'], 10, 3);
        add_action('woocommerce_check_cart_items', [$this, 'remove_invalid_bundle_cart_items']);

        /** Qui si agganciano i moduli di Stakko Pro (pro/class-stakko-pro.php), dopo gli hook comuni. */
        do_action('stakko_register_modules', $this);

        // SCORTE (bundle a riga unica): agganciate al flusso di WooCommerce, che riduce una sola volta
        // per ordine (in attesa / in lavorazione / completato) e ripristina su annullato, in attesa di pagamento e fallito
        add_action('woocommerce_reduce_order_stock', [$this, 'reduce_stock_for_bundle_items']);
        add_action('woocommerce_restore_order_stock', [$this, 'restore_stock_for_bundle_items']);
        add_action('wp_ajax_stakko_get_variation_price', [$this, 'get_variation_price_handler']);
        add_action('wp_ajax_nopriv_stakko_get_variation_price', [$this, 'get_variation_price_handler']);
    }
}
