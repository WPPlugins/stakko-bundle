<?php
/*
 * includes/class-stakko-settings.php
 * Impostazioni: pagina "Bundle Settings", guida, scheda Bundle.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// Gestione Impostazioni & Documentazione
class Stakko_Settings
{
    private static $instance;
    /** Suffisso della pagina impostazioni restituito da add_submenu_page(). */
    private $settings_page_hook = '';

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_settings_page_script']);
        add_filter('plugin_action_links_' . plugin_basename(STAKKO_PLUGIN_FILE), [$this, 'add_settings_link']);
    }

    /** Script della pagina impostazioni (colonne della griglia, copia degli shortcode): solo su quella pagina. */
    public function enqueue_settings_page_script($hook_suffix)
    {
        if ($hook_suffix !== $this->settings_page_hook) {
            return;
        }
        wp_enqueue_script('stakko-admin-settings', plugins_url('assets/admin-settings.js', STAKKO_PLUGIN_FILE), [], STAKKO_VERSION, true);
    }

    /**
     * Dopo il salvataggio di un'impostazione grafica le pagine in cache vanno rigenerate (usata anche dalle
     * impostazioni registrate dai moduli). litespeed_purge_all è l'hook pubblico di LiteSpeed Cache per svuotare
     * tutta la cache: se LiteSpeed Cache non è installato nessuno lo ascolta e do_action() non fa nulla.
     */
    public static function flush_cache_after_save($clean)
    {
        wp_cache_delete('alloptions', 'options');
        do_action('litespeed_purge_all'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di LiteSpeed Cache
        return $clean;
    }

    /**
     * Impostazioni generali del gratuito: stile e posizione del configuratore. I moduli registrano le loro
     * (intestazione, vista, riepilogo, prezzi) con l'azione stakko_register_settings: senza i moduli quelle
     * opzioni non si salvano, quindi i valori già salvati restano.
     */
    public function register_settings()
    {
        register_setting('stakko_settings', 'stakko_style_mode', [
            'type' => 'string',
            'default' => 'classic',
            'sanitize_callback' => function ($val) {
                $clean = sanitize_text_field($val);
                $modes = self::get_style_modes();
                if (!in_array($clean, $modes, true)) {
                    $clean = 'classic';
                }
                // Lo stile moderno salvato, senza la Pro, la pagina lo mostra come classico: resta salvato
                if ($clean === 'classic' && get_option('stakko_style_mode', 'classic') === 'modern' && !in_array('modern', $modes, true)) {
                    $clean = 'modern';
                }
                return self::flush_cache_after_save($clean);
            }
        ]);
        register_setting('stakko_settings', 'stakko_display_position', ['type' => 'string', 'default' => 'after_summary', 'sanitize_callback' => function ($v) { return self::flush_cache_after_save(sanitize_text_field($v)); }]);
        /** Impostazioni generali dei moduli (register_setting() nel gruppo 'stakko_settings'). */
        do_action('stakko_register_settings');
    }

    /** Stili del configuratore disponibili: classico e del tema; la Pro aggiunge il moderno (filtro stakko_style_modes). */
    public static function get_style_modes()
    {
        return (array) apply_filters('stakko_style_modes', ['classic', 'theme_native']);
    }

    /** Stile generale salvato; uno stile non disponibile (moderno senza la Pro) vale come classico. */
    public static function get_global_style_mode()
    {
        $mode = get_option('stakko_style_mode', 'classic');
        if (!in_array($mode, ['classic', 'modern', 'theme_native'], true) || !in_array($mode, self::get_style_modes(), true)) {
            return 'classic';
        }
        return $mode;
    }

    /**
     * Layout del configuratore. Il gratuito usa le impostazioni generali con i valori di base (elenco, intestazione
     * standard, riepilogo a destra, stile classico o del tema); il filtro stakko_layout_settings riceve anche le
     * impostazioni generali salvate, così il modulo layout può applicare griglia, Hero, riepilogo, stile moderno
     * e le impostazioni del singolo bundle.
     */
    public static function get_bundle_layout_settings($product_id = 0)
    {
        $global_style = self::get_global_style_mode();
        $global_header = get_option('stakko_header_style', 'auto');
        if (!in_array($global_header, ['auto', 'hero', 'wc_native'], true)) {
            $global_header = 'auto';
        }

        $global_layout = get_option('stakko_items_layout', 'list');
        if (!in_array($global_layout, ['list', 'grid'], true)) {
            $global_layout = 'list';
        }

        $global_cols = absint(get_option('stakko_grid_columns', 3));
        if ($global_cols < 2 || $global_cols > 4) {
            $global_cols = 3;
        }

        $global_summary = get_option('stakko_summary_position', 'sidebar');
        if (!in_array($global_summary, ['sidebar', 'bottom', 'bottom_fixed', 'top_fixed'], true)) {
            $global_summary = 'sidebar';
        }

        $global_display_pos = get_option('stakko_display_position', 'after_summary');
        if (!in_array($global_display_pos, ['after_summary', 'inside_summary', 'after_tabs', 'manual'], true)) {
            $global_display_pos = 'after_summary';
        }

        $is_block_theme = function_exists('wp_is_block_theme') && wp_is_block_theme();

        // Impostazioni generali salvate (header_style non ancora risolto: 'auto', 'hero' o 'wc_native')
        $global_settings = [
            'style_mode' => $global_style,
            'header_style' => $global_header,
            'items_layout' => $global_layout,
            'grid_columns' => $global_cols,
            'summary_position' => $global_summary,
            'display_position' => $global_display_pos,
            'is_block_theme' => $is_block_theme,
        ];

        $settings = [
            'style_mode' => in_array($global_style, ['classic', 'theme_native'], true) ? $global_style : 'classic',
            'header_style' => 'wc_native',
            'raw_header_style' => 'wc_native',
            'items_layout' => 'list',
            'grid_columns' => 3,
            'summary_position' => 'sidebar',
            'display_position' => $global_display_pos,
            'is_block_theme' => $is_block_theme,
        ];

        /** Layout del configuratore: il modulo layout sostituisce i valori di base con quelli salvati. */
        return apply_filters('stakko_layout_settings', $settings, absint($product_id), $global_settings);
    }

    public function add_settings_page()
    {
        $this->settings_page_hook = add_submenu_page('woocommerce', __('Stakko Settings', 'stakko-bundle'), __('Bundle Settings', 'stakko-bundle'), 'manage_woocommerce', 'stakko-settings', [$this, 'render_settings_page']);
    }

    public function render_settings_page()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo la scheda da mostrare, nessuna modifica
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings';
        if (!in_array($active_tab, ['settings', 'bundles', 'guide'], true)) {
            $active_tab = 'settings';
        }
?>
<div class="wrap">
    <h1>
        <?php esc_html_e('Stakko settings', 'stakko-bundle'); ?>
        <span style="font-size: 13px; background: #2271b1; color: #fff; padding: 3px 10px; border-radius: 12px; vertical-align: middle; margin-left: 10px;">v<?php echo esc_html(STAKKO_VERSION); ?> (<?php echo esc_html(dirname(plugin_basename(STAKKO_PLUGIN_FILE))); ?>)</span>
    </h1>

    <h2 class="nav-tab-wrapper">
        <a href="?page=stakko-settings&tab=settings"
            class="nav-tab <?php echo $active_tab == 'settings' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('General settings', 'stakko-bundle'); ?></a>
        <a href="?page=stakko-settings&tab=bundles"
            class="nav-tab <?php echo $active_tab == 'bundles' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Bundles', 'stakko-bundle'); ?></a>
        <a href="?page=stakko-settings&tab=guide"
            class="nav-tab <?php echo $active_tab == 'guide' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Guide', 'stakko-bundle'); ?></a>
    </h2>

    <?php if ($active_tab == 'settings'):
        $current_style = self::get_global_style_mode();
        $current_display_pos = get_option('stakko_display_position', 'after_summary');
        /** Stili nel menu della pagina impostazioni: valore => etichetta (la Pro aggiunge il moderno). */
        $style_options = (array) apply_filters('stakko_style_mode_options', [
            'classic' => __('Plugin classic (clean and neutral)', 'stakko-bundle'),
            'theme_native' => __('WooCommerce and site theme default style', 'stakko-bundle'),
        ]);
    ?>
    <form method="post" action="options.php">
        <?php settings_fields('stakko_settings'); ?>
        <table class="form-table">
            <tr>
                <th scope="row"><strong><?php esc_html_e('Style and theme', 'stakko-bundle'); ?></strong></th>
                <td>
                    <p class="description"><?php echo esc_html(apply_filters('stakko_settings_style_description', __('Defaults for all bundles.', 'stakko-bundle'))); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="stakko_style_mode">
                        <?php esc_html_e('Front-end style', 'stakko-bundle'); ?>
                    </label></th>
                <td>
                    <select id="stakko_style_mode" name="stakko_style_mode">
                        <?php foreach ($style_options as $style_value => $style_label) : ?>
                        <option value="<?php echo esc_attr($style_value); ?>" <?php selected($current_style, $style_value); ?>>
                            <?php echo esc_html($style_label); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">
                        <?php esc_html_e('With "WooCommerce and theme default style", the bundle uses the colours, fonts, buttons and form styles of the active theme (block themes included).', 'stakko-bundle'); ?>
                    </p>
                </td>
            </tr>
            <?php /** Righe dopo lo stile (la Pro: intestazione della pagina). */ do_action('stakko_settings_style_rows'); ?>

            <tr>
                <th scope="row">
                    <hr><strong><?php esc_html_e('Products and summary layout', 'stakko-bundle'); ?></strong>
                </th>
                <td>
                    <hr>
                </td>
            </tr>
            <?php /** Righe della sezione layout prima della posizione del configuratore (la Pro: vista, colonne, riepilogo). */ do_action('stakko_settings_layout_rows'); ?>
            <tr>
                <th scope="row"><label for="stakko_display_position">
                        <?php esc_html_e('Configurator position on the product page', 'stakko-bundle'); ?>
                    </label></th>
                <td>
                    <select id="stakko_display_position" name="stakko_display_position">
                        <option value="after_summary" <?php selected($current_display_pos, 'after_summary'); ?>>
                            <?php esc_html_e('Below the image / after the summary (recommended)', 'stakko-bundle'); ?>
                        </option>
                        <option value="inside_summary" <?php selected($current_display_pos, 'inside_summary'); ?>>
                            <?php esc_html_e('Inside the summary / Add to cart block (native WooCommerce and block themes)', 'stakko-bundle'); ?>
                        </option>
                        <option value="after_tabs" <?php selected($current_display_pos, 'after_tabs'); ?>>
                            <?php esc_html_e('At the bottom of the page (after the description/reviews tabs)', 'stakko-bundle'); ?>
                        </option>
                        <option value="manual" <?php selected($current_display_pos, 'manual'); ?>>
                            <?php esc_html_e('Manual (with the shortcode only)', 'stakko-bundle'); ?>
                        </option>
                    </select>
                    <p class="description">
                        <?php esc_html_e('Choose where to show the bundle configurator on the product page. In block themes the native "Add to cart with options" block is supported too.', 'stakko-bundle'); ?><br>
                        <?php esc_html_e('Shortcode: [stakko_bundle]', 'stakko-bundle'); ?>
                    </p>
                </td>
            </tr>
            <?php /** Altre sezioni in fondo alla tabella (la Pro: prezzi). */ do_action('stakko_settings_rows'); ?>
        </table>
        <?php submit_button(); ?>
    </form>
    <?php
        elseif ($active_tab == 'bundles'): ?>
    <?php $this->render_bundles_tab(); ?>
    <?php
        elseif ($active_tab == 'guide'): ?>
    <?php $this->render_guide_tab(); ?>
    <?php
        endif; ?>
</div>
<?php
    }
    /**
     * Righe di un elenco del manuale: chiave => [titolo, spiegazione], già tradotti. Il filtro stakko_guide_items
     * permette ai moduli di aggiungere o cambiare righe ($section: groups, prices, cart, layout).
     */
    private static function guide_items($section, array $items)
    {
        $items = (array) apply_filters('stakko_guide_items', $items, $section);
        foreach ($items as $item) {
            echo '<li><strong>' . esc_html($item[0]) . '</strong> ' . esc_html($item[1]) . '</li>';
        }
    }

    private function render_guide_tab()
    {
        $box = 'background: #fff; padding: 20px; border: 1px solid #ccd0d4; box-shadow: 0 1px 4px rgba(0,0,0,0.05); margin-top: 20px; max-width: 1000px;';
        /** Modalità di scelta nella tabella del manuale: chiave => [nome, cosa fa il cliente, esempio] (la Pro aggiunge quelle a quantità). */
        $modes = (array) apply_filters('stakko_guide_selection_modes', [
            'single' => [__('Single', 'stakko-bundle'), __('Chooses exactly one product.', 'stakko-bundle'), __('One sweatshirt out of three models.', 'stakko-bundle')],
            'multiple' => [__('Multiple', 'stakko-bundle'), __('Chooses several products, between a minimum and a maximum.', 'stakko-bundle'), __('From 1 to 2 accessories.', 'stakko-bundle')],
        ]);
?>
<div style="<?php echo esc_attr($box); ?>">
    <h3><?php esc_html_e('Stakko guide', 'stakko-bundle'); ?></h3>
    <p><?php esc_html_e('A bundle is a product made of groups: in each group the customer chooses one or more products, and the bundle price is fixed or calculated from the choices.', 'stakko-bundle'); ?></p>

    <h4><?php esc_html_e('1. Create a bundle', 'stakko-bundle'); ?></h4>
    <ol>
        <li><?php esc_html_e('Go to Products → Add new product.', 'stakko-bundle'); ?></li>
        <li><?php esc_html_e('In the Product data box, choose the product type "Stakko".', 'stakko-bundle'); ?></li>
        <li><?php esc_html_e('Open the "Stakko" tab, add the groups and choose the products of each group.', 'stakko-bundle'); ?></li>
        <li><?php esc_html_e('Choose the price type in the General tab, then publish.', 'stakko-bundle'); ?></li>
    </ol>

    <h4><?php esc_html_e('2. Groups', 'stakko-bundle'); ?></h4>
    <table class="widefat fixed striped" style="margin-bottom: 20px;">
        <thead>
            <tr>
                <th><?php esc_html_e('Selection mode', 'stakko-bundle'); ?></th>
                <th><?php esc_html_e('What the customer does', 'stakko-bundle'); ?></th>
                <th><?php esc_html_e('Example', 'stakko-bundle'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($modes as $mode) : ?>
            <tr>
                <td><strong><?php echo esc_html($mode[0]); ?></strong></td>
                <td><?php echo esc_html($mode[1]); ?></td>
                <td><?php echo esc_html($mode[2]); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <ul>
        <?php
        self::guide_items('groups', [
            'required' => [__('Required group:', 'stakko-bundle'), __('the bundle cannot be added to the cart until the group is complete. The page shows the customer what is missing.', 'stakko-bundle')],
            'order' => [__('Order:', 'stakko-bundle'), __('drag the groups and the products to change their order.', 'stakko-bundle')],
        ]);
        ?>
    </ul>

    <h4><?php esc_html_e('3. Prices', 'stakko-bundle'); ?></h4>
    <ul>
        <?php
        self::guide_items('prices', [
            'fixed' => [__('Fixed price:', 'stakko-bundle'), __('the bundle costs the regular price set in the General tab, whatever the customer chooses.', 'stakko-bundle')],
            'calculated' => [__('Calculated price:', 'stakko-bundle'), __('the sum of the chosen products.', 'stakko-bundle')],
        ]);
        ?>
    </ul>

    <h4><?php esc_html_e('4. Cart and orders', 'stakko-bundle'); ?></h4>
    <ul>
        <?php
        self::guide_items('cart', [
            'single_line' => [__('Single line:', 'stakko-bundle'), __('by default the bundle is one cart line that lists the chosen products.', 'stakko-bundle')],
            'edit_from_cart' => [__('Edit from the cart:', 'stakko-bundle'), __('"Edit bundle" opens the bundle page with the choices already made; "Update bundle" replaces the cart line.', 'stakko-bundle')],
            'stock' => [__('Stock:', 'stakko-bundle'), __('out-of-stock products cannot be chosen. For single-line bundles the stock of the chosen products is reduced with the order and restored if the order is cancelled.', 'stakko-bundle')],
            'block_themes' => [__('Block themes:', 'stakko-bundle'), __('the Cart and Checkout blocks are supported.', 'stakko-bundle')],
        ]);
        ?>
    </ul>

    <h4><?php esc_html_e('5. Layout', 'stakko-bundle'); ?></h4>
    <p><?php echo esc_html(apply_filters('stakko_guide_layout_intro', __('The General settings tab sets the layout of every bundle.', 'stakko-bundle'))); ?></p>
    <ul>
        <?php
        self::guide_items('layout', [
            'style' => [__('Style:', 'stakko-bundle'), __('plugin classic or the style of your theme.', 'stakko-bundle')],
            'configurator_position' => [__('Configurator position:', 'stakko-bundle'), __('after the summary, inside the summary, after the tabs, or only where you place the shortcode.', 'stakko-bundle')],
        ]);
        ?>
    </ul>

    <h4><?php esc_html_e('6. Shortcode', 'stakko-bundle'); ?></h4>
    <p><?php esc_html_e('Show a bundle on any page, post or page builder element:', 'stakko-bundle'); ?></p>
    <p><code>[stakko_bundle id="123"]</code></p>
    <p><?php esc_html_e('On the page of the bundle itself, the id can be left out. The Bundles tab lists the shortcode of every bundle.', 'stakko-bundle'); ?></p>
<?php
        /** Altre sezioni in fondo al manuale (la Pro: copia dei gruppi su un altro sito). */
        do_action('stakko_guide_after_sections');
?>
</div>
<?php
    }
    private function render_bundles_tab()
    {
        $bundles = get_posts([
            'post_type' => 'product',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- solo nella pagina impostazioni
            'tax_query' => [
                [
                    'taxonomy' => 'product_type',
                    'field' => 'slug',
                    'terms' => 'stakko_bundle',
                ],
            ],
        ]);
?>
<div style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; box-shadow: 0 1px 4px rgba(0,0,0,0.05); margin-top: 20px; max-width: 1200px;">
    <h3><?php esc_html_e('Bundles', 'stakko-bundle'); ?></h3>
    <p><?php esc_html_e('Click a shortcode to copy it, then paste it into any page, post or page builder element.', 'stakko-bundle'); ?></p>

    <?php if (empty($bundles)): ?>
    <div style="background: #fff8e5; padding: 15px; border-left: 4px solid #ffb900; margin: 15px 0;">
        <?php esc_html_e('No bundles yet. Create one from Products → Add new product and choose the product type "Stakko".', 'stakko-bundle'); ?>
    </div>
    <?php else: ?>
    <table class="widefat fixed" style="margin-top: 20px;">
        <thead>
            <tr>
                <th style="width: 50px;"><?php esc_html_e('ID', 'stakko-bundle'); ?></th>
                <th><?php esc_html_e('Bundle', 'stakko-bundle'); ?></th>
                <th style="width: 300px;"><?php esc_html_e('Shortcode', 'stakko-bundle'); ?></th>
                <th style="width: 100px;"><?php esc_html_e('Actions', 'stakko-bundle'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($bundles as $bundle): ?>
            <tr>
                <td><strong><?php echo esc_html($bundle->ID); ?></strong></td>
                <td><?php echo esc_html($bundle->post_title); ?></td>
                <td>
                    <code class="stakko-shortcode-copy"
                        style="display: inline-block; background: #f0f0f1; padding: 8px 12px; border-radius: 4px; cursor: pointer; user-select: all; transition: background 0.2s;"
                        data-shortcode='[stakko_bundle id="<?php echo esc_attr($bundle->ID); ?>"]'
                        title="<?php esc_attr_e('Click to copy', 'stakko-bundle'); ?>">[stakko_bundle id="<?php echo esc_attr($bundle->ID); ?>"]</code>
                </td>
                <td>
                    <a href="<?php echo esc_url(get_edit_post_link($bundle->ID)); ?>" class="button button-small"><?php esc_html_e('Edit', 'stakko-bundle'); ?></a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php
    }

    public function add_settings_link($links)
    {
        array_unshift($links, '<a href="' . admin_url('admin.php?page=stakko-settings') . '">' . __('Settings', 'stakko-bundle') . '</a>');
        return $links;
    }
}
