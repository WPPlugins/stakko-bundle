<?php
/*
 * includes/plugin/trait-stakko-assets.php
 * CSS e JavaScript: caricamento, versioni, traduzioni degli script, stile moderno.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Assets
{
    /** URL di un file della cartella assets del plugin. */
    private function asset_url($file)
    {
        return plugin_dir_url(STAKKO_PLUGIN_FILE) . 'assets/' . $file;
    }


    /**
     * Versione da passare a wp_enqueue_*: quella del plugin, così ogni aggiornamento cambia ?ver=.
     * Con SCRIPT_DEBUG (sviluppo) la data del file, perché la versione non cambia a ogni modifica.
     */
    private function asset_version($file)
    {
        if (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) {
            $mtime = @filemtime(plugin_dir_path(STAKKO_PLUGIN_FILE) . 'assets/' . $file);
            if ($mtime) {
                return STAKKO_VERSION . '.' . $mtime;
            }
        }
        return STAKKO_VERSION;
    }


    private function get_default_pricing_data()
    {
        return [
            'type' => 'calculated',
            'fixed_price' => 0,
            'discount_amount' => 0,
            'discount_percentage' => 0,
            'currency_symbol' => get_woocommerce_currency_symbol(),
            'decimal_separator' => wc_get_price_decimal_separator(),
            'thousand_separator' => wc_get_price_thousand_separator(),
            'currency_position' => get_option('woocommerce_currency_pos')
        ];
    }


    /**
     * Carrello a blocchi: lo script si carica solo se la pagina carrello usa il blocco
     * (contenuto della pagina o tema a blocchi, dove il carrello è nel template).
     */
    private function enqueue_blocks_cart_script()
    {
        $cart_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('cart') : 0;
        $uses_block = ($cart_page_id > 0 && has_block('woocommerce/cart', $cart_page_id))
            || (function_exists('wp_is_block_theme') && wp_is_block_theme());
        if (!$uses_block)
            return;
        $deps = [];
        foreach (['wc-blocks-checkout', 'wp-data', 'wc-blocks-data-store'] as $handle) {
            if (wp_script_is($handle, 'registered'))
                $deps[] = $handle;
        }
        $this->enqueue_translated_script('stakko-blocks-cart', 'frontend-blocks-cart.js', $deps);
    }


    /**
     * Carica uno script del plugin che usa wp.i18n (__(), _n(), sprintf()) e ne collega le traduzioni:
     * su WordPress.org arrivano dai pacchetti di lingua, altrimenti dai file JSON in languages/.
     */
    private function enqueue_translated_script($handle, $file, array $deps)
    {
        $deps[] = 'wp-i18n';
        wp_enqueue_script($handle, $this->asset_url($file), array_unique($deps), $this->asset_version($file), true);
        wp_set_script_translations($handle, 'stakko-bundle', plugin_dir_path(STAKKO_PLUGIN_FILE) . 'languages');
    }


    public function enqueue_admin_scripts($hook)
    {
        global $post;
        if ('post-new.php' == $hook || ('post.php' == $hook && isset($post->post_type) && 'product' == $post->post_type)) {
            wp_enqueue_style('stakko-admin-style', $this->asset_url('admin.css'), [], $this->asset_version('admin.css'));
            $this->enqueue_translated_script('stakko-admin-script', 'bundle-editor.js', ['jquery', 'wc-enhanced-select', 'jquery-ui-sortable', 'wp-hooks']);

            $bundle_groups_data = self::get_bundle_groups($post->ID, true);
            $preserve_pro_data = self::preserve_pro_group_data();
            $groups_for_js = [];
            foreach ($bundle_groups_data as $group) {
                if ($preserve_pro_data) {
                    // Senza la Pro: dati Pro del gruppo, rimandati con il salvataggio (vedi restore_pro_group_data())
                    $group['stakko_pro_data'] = wp_json_encode(self::get_pro_group_data($group), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                }
                $products_with_names = [];
                if (!empty($group['products'])) {
                    foreach ($group['products'] as $product_id) {
                        $product = wc_get_product($product_id);
                        if ($product) {
                            $image_id = $product->get_image_id();
                            $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : wc_placeholder_img_src('thumbnail');
                            $products_with_names[] = ['id' => $product_id, 'text' => wp_strip_all_tags($product->get_formatted_name()), 'image_url' => $image_url];
                        }
                    }
                }
                $group['products'] = $products_with_names;
                $groups_for_js[] = $group;
            }
            wp_localize_script('stakko-admin-script', 'stakko_bundle_data', ['groups' => $groups_for_js]);
            /** Dopo l'editor dei gruppi: i moduli caricano i loro script (che si agganciano con wp.hooks) e stili. */
            do_action('stakko_enqueue_editor_assets');
        }
    }


    public function enqueue_bundle_assets_for_product($product_id = 0)
    {
        $cache_key = $product_id ? (int) $product_id : 0;
        if (!empty($this->enqueued_bundles[$cache_key])) {
            return;
        }
        $this->enqueued_bundles[$cache_key] = true;

        wp_enqueue_style('stakko-frontend-style', $this->asset_url('frontend.css'), [], $this->asset_version('frontend.css'));
        $this->enqueue_translated_script('stakko-frontend-script', 'frontend.js', ['jquery', 'wp-hooks']);
        /** Dopo il configuratore: i moduli caricano i loro script (che si agganciano con wp.hooks). */
        do_action('stakko_enqueue_configurator_assets', $product_id);

        if (!$product_id && is_product()) {
            $product_id = get_the_ID();
        }

        if ($product_id) {
            $product_obj = wc_get_product($product_id);
            if ($product_obj) {
                $pricing_data = [
                    'type' => get_post_meta($product_id, '_stakko_pricing_type', true),
                    'fixed_price' => wc_get_price_to_display($product_obj),
                    'discount_amount' => floatval(get_post_meta($product_id, '_stakko_discount_amount', true)),
                    'discount_percentage' => floatval(get_post_meta($product_id, '_stakko_discount_percentage', true)),
                    'currency_symbol' => get_woocommerce_currency_symbol(),
                    'decimal_separator' => wc_get_price_decimal_separator(),
                    'thousand_separator' => wc_get_price_thousand_separator(),
                    'currency_position' => get_option('woocommerce_currency_pos')
                ];
            } else {
                $pricing_data = $this->get_default_pricing_data();
            }
        } else {
            $pricing_data = $this->get_default_pricing_data();
        }

        $edit_config = null;
        $edit_bundle_id = null;
        $enriched_config = [];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sola lettura: l'ID si confronta con i bundle del carrello del visitatore
        if (!empty($_GET['stakko_edit']) && WC()->cart) {
            $edit_bundle_id = sanitize_text_field(wp_unslash($_GET['stakko_edit'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $cart = WC()->cart->get_cart();
            foreach ($cart as $key => $item) {
                if (isset($item['stakko_bundle_part_of']) && $item['stakko_bundle_part_of'] === $edit_bundle_id) {
                    if (isset($item['stakko_bundle_configuration'])) {
                        $edit_config = $item['stakko_bundle_configuration'];
                        break;
                    }
                }
                // Bundle a riga unica: l'ID è la chiave della riga, le scelte hanno la stessa forma
                if ($key === $edit_bundle_id && self::is_single_line_bundle_item($item) && (int) $item['product_id'] === (int) $product_id) {
                    $edit_config = $item['stakko_bundle_selections'];
                    break;
                }
            }
            if ($edit_config) {
                foreach ($edit_config as $group_idx => $group_selections) {
                    foreach ($group_selections as $selection) {
                        $item_id = $selection['item_id'];
                        $product = wc_get_product($item_id);
                        $item_data = $selection;
                        if ($product && $product->is_type('variation')) {
                            $item_data['is_variation'] = true;
                            $item_data['parent_id'] = $product->get_parent_id();
                            $attributes = [];
                            foreach ($product->get_attributes() as $name => $value) {
                                $key = 'attribute_' . sanitize_title($name);
                                $attributes[$key] = $value;
                            }
                            $item_data['attributes'] = $attributes;
                        } else {
                            $item_data['is_variation'] = false;
                            $item_data['parent_id'] = $item_id;
                        }
                        $enriched_config[$group_idx][] = $item_data;
                    }
                }
            }
        }

        $layout_settings = Stakko_Settings::get_bundle_layout_settings($product_id);

        wp_localize_script('stakko-frontend-script', 'stakko_params', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('stakko-add-to-cart-nonce'),
            'pricing' => $pricing_data,
            'layout' => $layout_settings,
            'edit_mode' => ['active' => !empty($edit_config), 'bundle_id' => $edit_bundle_id, 'config' => $enriched_config],
        ]);

        /** Dopo i dati del configuratore: i moduli caricano gli stili del layout (per esempio lo stile moderno). */
        do_action('stakko_enqueue_configurator_style', $layout_settings, $product_id);
    }


    public function enqueue_frontend_scripts()
    {
        global $post;
        $should_enqueue = false;
        $product_id = 0;

        if (is_product() && get_the_ID() && wc_get_product(get_the_ID()) && wc_get_product(get_the_ID())->get_type() === 'stakko_bundle') {
            $should_enqueue = true;
            $product_id = get_the_ID();
        }
        elseif (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'stakko_bundle')) {
            $should_enqueue = true;
            if (preg_match('/\[stakko_bundle\s+.*?id=[\'"]?(\d+)[\'"]?.*?\]/', $post->post_content, $matches)) {
                $product_id = intval($matches[1]);
            }
        }

        if ($should_enqueue) {
            $this->enqueue_bundle_assets_for_product($product_id);
        }

        if (is_cart()) {
            $this->enqueue_blocks_cart_script();
            wp_enqueue_style('stakko-frontend-style', $this->asset_url('frontend.css'), [], $this->asset_version('frontend.css'));
            $this->enqueue_translated_script('stakko-frontend-script', 'frontend.js', ['jquery', 'wp-hooks']);
            wp_localize_script('stakko-frontend-script', 'stakko_params', [
                'ajax_url' => admin_url('admin-ajax.php'),
            ]);
            /** Pagina carrello: i moduli caricano i loro stili e script (per esempio lo stile moderno). */
            do_action('stakko_enqueue_cart_assets');
        }
    }


    // Funzioni per tema moderno (Spostate QUI dentro la classe)
    public function add_admin_modern_class($classes)
    {
        if (Stakko_Settings::get_global_style_mode() === 'modern') {
            $classes .= ' stakko-modern-theme';
        }
        return $classes;
    }


    public function add_frontend_modern_class($classes)
    {
        if (is_product() && get_the_ID()) {
            $product = wc_get_product(get_the_ID());
            if ($product && $product->get_type() === 'stakko_bundle') {
                $settings = Stakko_Settings::get_bundle_layout_settings($product->get_id());
                if ($settings['style_mode'] === 'modern') {
                    $classes[] = 'stakko-modern-theme';
                } elseif ($settings['style_mode'] === 'theme_native') {
                    $classes[] = 'stakko-theme-native';
                }
                if ($settings['header_style'] === 'hero') {
                    $classes[] = 'stakko-header-hero';
                } else {
                    $classes[] = 'stakko-header-wc-native';
                }
                if ($settings['summary_position'] === 'bottom_fixed') {
                    $classes[] = 'stakko-has-bottom-bar';
                } elseif ($settings['summary_position'] === 'top_fixed') {
                    $classes[] = 'stakko-has-top-bar';
                } elseif ($settings['summary_position'] === 'sidebar') {
                    $classes[] = 'stakko-has-mobile-bottom-bar';
                }
            }
        }
        return $classes;
    }
}
