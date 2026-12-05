<?php
/*
 * includes/plugin/trait-stakko-frontend.php
 * Pagina prodotto: configuratore, shortcode, temi a blocchi (FSE), prezzo delle varianti.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Frontend
{
    public function register_block_patterns()
    {
        if (!function_exists('register_block_pattern')) {
            return;
        }
        if (function_exists('register_block_pattern_category')) {
            register_block_pattern_category('stakko-bundles', [
                'label' => __('Stakko', 'stakko-bundle'),
            ]);
        }
        register_block_pattern('stakko-bundle/bundle-configurator', [
            'title' => __('Product bundle configurator', 'stakko-bundle'),
            'description' => __('Inserts the bundle configurator (works with the Site Editor and block themes).', 'stakko-bundle'),
            'categories' => ['stakko-bundles', 'woocommerce'],
            'content' => '<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} --><div class="wp-block-group alignwide"><!-- wp:shortcode -->[stakko_bundle]<!-- /wp:shortcode --></div><!-- /wp:group -->',
        ]);
    }


    public function setup_bundle_layout()
    {
        if (is_product()) {
            $product_id = get_the_ID();
            $product = wc_get_product($product_id);
            if ($product && $product->get_type() === 'stakko_bundle') {
                $settings = Stakko_Settings::get_bundle_layout_settings($product_id);

                /** Preparazione della pagina del bundle (es. intestazione Hero del modulo layout). */
                do_action('stakko_setup_bundle_layout', $settings, $product_id);

                $display_pos = $settings['display_position'];
                if ($display_pos === 'after_summary') {
                    add_action('woocommerce_after_single_product_summary', [$this, 'display_bundle_options_start'], 5);
                } elseif ($display_pos === 'inside_summary') {
                    add_action('woocommerce_single_product_summary', [$this, 'display_bundle_options_start'], 30);
                } elseif ($display_pos === 'after_tabs') {
                    add_action('woocommerce_after_single_product', [$this, 'display_bundle_options_start'], 10);
                }
            }
        }
    }


    public function track_fse_columns_start($parsed_block)
    {
        if (!is_admin() && isset($parsed_block['blockName']) && $parsed_block['blockName'] === 'core/columns') {
            $this->fse_columns_depth++;
        }
        return $parsed_block;
    }


    public function filter_fse_product_blocks($block_content, $block)
    {
        $block_name = $block['blockName'] ?? '';
        if (!is_admin() && $block_name === 'core/columns' && $this->fse_columns_depth > 0) {
            $this->fse_columns_depth--;
        }

        if (is_admin() || !is_product()) {
            return $block_content;
        }

        // 1. Tema a Blocchi (FSE) con il blocco a 2 colonne da sostituire (per esempio sotto l'intestazione Hero, vedi
        // stakko_fse_replace_product_columns): al posto di galleria e titolo/prezzo, il configuratore a tutta larghezza.
        if ($block_name === 'core/columns' && preg_match('/<!--STAKKO_FSE_HERO_COLUMNS_MARKER:(\d+)-->/', $block_content, $matches)
            && !empty($this->fse_markers['HERO_COLUMNS'][intval($matches[1])])) {
            $product_id = intval($matches[1]);
            $settings = Stakko_Settings::get_bundle_layout_settings($product_id);
            if (in_array($settings['display_position'], ['after_summary', 'inside_summary'], true)) {
                return $this->get_bundle_options_wrapper_html($product_id);
            }
            return '';
        }

        // 2. Caso Header Nativo WC + Dopo il Riepilogo su Tema a Blocchi (FSE):
        // mantiene il blocco a 2 colonne e aggiunge subito sotto il configuratore a tutta larghezza (alignwide).
        if ($block_name === 'core/columns' && preg_match('/<!--STAKKO_FSE_AFTER_SUMMARY_MARKER:(\d+)-->/', $block_content, $matches)
            && !empty($this->fse_markers['AFTER_SUMMARY'][intval($matches[1])])) {
            $product_id = intval($matches[1]);
            $clean_content = preg_replace('/<!--STAKKO_FSE_AFTER_SUMMARY_MARKER:\d+-->/', '', $block_content);
            return $clean_content . $this->get_bundle_options_wrapper_html($product_id);
        }

        // 3. Caso Dopo le Tab (after_tabs) su Tema a Blocchi (FSE):
        if ($block_name === 'woocommerce/product-details') {
            $product_id = get_the_ID();
            $product = $product_id ? wc_get_product($product_id) : null;
            if ($product && $product->get_type() === 'stakko_bundle' && empty($this->rendered_bundles[$product_id])) {
                $settings = Stakko_Settings::get_bundle_layout_settings($product_id);
                if ($settings['display_position'] === 'after_tabs') {
                    return $block_content . $this->get_bundle_options_wrapper_html($product_id);
                }
            }
        }

        return $block_content;
    }


    public function handle_wc_add_to_cart_action()
    {
        global $product;
        if (!$product || !is_a($product, 'WC_Product') || $product->get_type() !== 'stakko_bundle') {
            return;
        }
        $product_id = $product->get_id();
        if (!empty($this->rendered_bundles[$product_id])) {
            return;
        }

        $settings = Stakko_Settings::get_bundle_layout_settings($product_id);
        $display_pos = $settings['display_position'];

        // Se siamo in un Tema a Blocchi (FSE) che usa i blocchi singoli WooCommerce
        // (dove woocommerce_before_single_product_summary NON viene invocato):
        if ($settings['is_block_theme'] && !did_action('woocommerce_before_single_product_summary')) {
            if ($this->fse_columns_depth > 0 && $display_pos !== 'inside_summary') {
                /** true = il blocco a 2 colonne del prodotto va sostituito dal configuratore (il modulo layout: intestazione Hero). */
                if (apply_filters('stakko_fse_replace_product_columns', false, $settings, $product_id)) {
                    $this->fse_markers['HERO_COLUMNS'][$product_id] = true;
                    echo '<!--STAKKO_FSE_HERO_COLUMNS_MARKER:' . intval($product_id) . '-->';
                    return;
                }
                if ($display_pos === 'after_summary') {
                    $this->fse_markers['AFTER_SUMMARY'][$product_id] = true;
                    echo '<!--STAKKO_FSE_AFTER_SUMMARY_MARKER:' . intval($product_id) . '-->';
                    echo '<div class="stakko-fse-configure-cta" style="margin: 15px 0;"><a href="#stakko-bundle-configurator-' . esc_attr($product_id) . '" class="button alt wp-element-button">' . esc_html__('Build your bundle ↓', 'stakko-bundle') . '</a></div>';
                    return;
                }
                if ($display_pos === 'after_tabs') {
                    echo '<!--STAKKO_FSE_AFTER_TABS_MARKER:' . intval($product_id) . '-->';
                    echo '<div class="stakko-fse-configure-cta" style="margin: 15px 0;"><a href="#stakko-bundle-configurator-' . esc_attr($product_id) . '" class="button alt wp-element-button">' . esc_html__('Build your bundle ↓', 'stakko-bundle') . '</a></div>';
                    return;
                }
                if ($display_pos === 'manual') {
                    return;
                }
            }
            if ($display_pos !== 'manual') {
                $this->display_bundle_options_start();
            }
            return;
        }

        if ($display_pos === 'inside_summary') {
            $this->display_bundle_options_start();
        }
    }


    public function get_variation_price_handler()
    {
        check_ajax_referer('stakko-add-to-cart-nonce', 'security');
        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        // Attributi della variante (attribute_pa_color => blue): un livello di stringhe
        $attributes = isset($_POST['attributes']) && is_array($_POST['attributes'])
            ? array_map('sanitize_text_field', wp_unslash($_POST['attributes']))
            : [];
        if (!$product_id) {
            wp_send_json_error(['message' => __('Missing product ID.', 'stakko-bundle')]);
            return;
        }
        $product = wc_get_product($product_id);
        // Solo prodotti acquistabili: niente prezzi di bozze o prodotti privati agli ospiti
        if (!$product || !$product->is_type('variable') || !$product->is_purchasable()) {
            wp_send_json_error(['message' => __('Invalid product.', 'stakko-bundle')]);
            return;
        }
        $data_store = WC_Data_Store::load('product');
        $variation_id = $data_store->find_matching_product_variation($product, $attributes);
        if ($variation_id) {
            $variation = wc_get_product($variation_id);
            $price = wc_get_price_to_display($variation);
            wp_send_json_success(['price' => $price]);
        }
        else {
            wp_send_json_error(['message' => __('Variation not found.', 'stakko-bundle')]);
        }
    }


    /** Regola "Scegli N prodotti" di un gruppo a scelta multipla (minimo e massimo), o '' se non ci sono limiti. */
    public static function group_choice_rule($group)
    {
        $min = absint($group['min_qty'] ?? 0);
        $max = absint($group['max_qty'] ?? 0);
        if ($min > 0 && $max > 0) {
            if ($min === $max) {
                /* translators: %d: number of products to choose. */
                return sprintf(_n('Choose %d product', 'Choose %d products', $min, 'stakko-bundle'), $min);
            }
            /* translators: 1: minimum number of products, 2: maximum number of products. */
            return sprintf(__('Choose from %1$d to %2$d products', 'stakko-bundle'), $min, $max);
        }
        if ($min > 0) {
            /* translators: %d: minimum number of products. */
            return sprintf(_n('Choose at least %d product', 'Choose at least %d products', $min, 'stakko-bundle'), $min);
        }
        return '';
    }


    /** Stampa il configuratore del bundle (una sola volta per prodotto e per pagina). */
    public function render_bundle_options_wrapper($product_id, $force_position = '')
    {
        if (!empty($this->rendered_bundles[$product_id])) {
            return;
        }
        $this->rendered_bundles[$product_id] = true;

        $settings = Stakko_Settings::get_bundle_layout_settings($product_id);
        $pos = $force_position ?: $settings['display_position'];
        $wrapper_classes = [
            'stakko-wrapper',
            'stakko-position-' . $pos,
            'stakko-style-' . $settings['style_mode'],
            'stakko-view-' . $settings['items_layout'],
            'stakko-cols-' . $settings['grid_columns'],
            'stakko-summary-pos-' . $settings['summary_position'],
        ];
        if ($pos !== 'inside_summary') {
            $wrapper_classes[] = 'alignwide';
        }

        echo '<div id="stakko-bundle-configurator-' . esc_attr($product_id) . '" class="' . esc_attr(implode(' ', $wrapper_classes)) . '" style="--stakko-grid-cols: ' . esc_attr($settings['grid_columns']) . ';">';
        $this->render_bundle_options_html($product_id);
        echo '</div>';
    }


    /** Il configuratore come stringa: per lo shortcode e per i blocchi FSE, che devono restituire HTML. */
    public function get_bundle_options_wrapper_html($product_id, $force_position = '')
    {
        ob_start();
        $this->render_bundle_options_wrapper($product_id, $force_position);
        return ob_get_clean();
    }


    public function display_bundle_options_start()
    {
        global $product;
        if ($product && $product->get_type() === 'stakko_bundle') {
            $this->render_bundle_options_wrapper($product->get_id());
        }
    }


    public function bundle_shortcode_callback($atts)
    {
        $atts = shortcode_atts(['id' => 0], $atts, 'stakko_bundle');
        $product_id = absint($atts['id']);

        if (!$product_id && is_product()) {
            $product_id = get_the_ID();
        }

        if (!$product_id)
            return '';

        // Rimuovi hook automatici se presenti, per evitare duplicati
        remove_action('woocommerce_after_single_product_summary', [$this, 'display_bundle_options_start'], 5);
        remove_action('woocommerce_single_product_summary', [$this, 'display_bundle_options_start'], 30);
        remove_action('woocommerce_after_single_product', [$this, 'display_bundle_options_start'], 10);

        return $this->get_bundle_options_wrapper_html($product_id, 'manual');
    }


    public function render_bundle_options_html($product_id)
    {
        $product = wc_get_product($product_id);
        if (!$product || $product->get_type() !== 'stakko_bundle')
            return;

        // Garantisce che CSS/JS siano caricati anche se il bundle è renderizzato via Blocchi FSE o Page Builder
        $this->enqueue_bundle_assets_for_product($product_id);

        $bundle_groups_raw = self::get_bundle_groups($product->get_id());
        if (empty($bundle_groups_raw) || !is_array($bundle_groups_raw)) {
            if (current_user_can('edit_products')) {
                $edit_url = get_edit_post_link($product->get_id());
                echo '<div class="woocommerce-info" style="margin: 20px 0; padding: 20px; border-left: 4px solid #2271b1;">';
                echo '<strong>' . esc_html__('This bundle has not been set up yet.', 'stakko-bundle') . '</strong><br>';
                echo esc_html__('No product groups found for this bundle. If you imported the product with the WooCommerce CSV importer, the groups may not have been included: copy them with the groups JSON in the bundle panel.', 'stakko-bundle');
                if ($edit_url) {
                    echo '<br><a href="' . esc_url($edit_url) . '" class="button" style="margin-top: 10px;">✏️ ' . esc_html__('Set up or import the bundle groups', 'stakko-bundle') . '</a>';
                }
                echo '</div>';
            } else {
                echo '<p>' . esc_html__('Product not set up.', 'stakko-bundle') . '</p>';
            }
            return;
        }
        $bundle_groups_filtered = [];
        $missing_ids = [];
        foreach ($bundle_groups_raw as $group_index => $group) {
            $available_products = [];
            if (!empty($group['products'])) {
                foreach ($group['products'] as $p_id) {
                    $child_product = wc_get_product($p_id);
                    if ($child_product) {
                        $available_products[] = $p_id;
                    } else {
                        $missing_ids[] = intval($p_id);
                    }
                }
            }
            $group['products'] = $available_products;
            if (!empty($group['products']))
                $bundle_groups_filtered[$group_index] = $group;
        }

        if (empty($bundle_groups_filtered)) {
            if (current_user_can('edit_products')) {
                $edit_url = get_edit_post_link($product->get_id());
                echo '<div class="woocommerce-error" style="margin: 20px 0; padding: 20px;">';
                echo '<strong>' . esc_html__('Admin notice: the products linked to the groups of this bundle do not exist on this site.', 'stakko-bundle') . '</strong><br>';
                if (!empty($missing_ids)) {
                    /* translators: %s: comma-separated list of product IDs. */
                    echo esc_html(sprintf(__('Product IDs missing or changed after an import: %s.', 'stakko-bundle'), implode(', ', array_unique($missing_ids)))) . '<br>';
                }
                if ($edit_url) {
                    echo '<a href="' . esc_url($edit_url) . '" class="button" style="margin-top: 10px;">✏️ ' . esc_html__('Link the products again in the bundle tab', 'stakko-bundle') . '</a>';
                }
                echo '</div>';
            } else {
                echo '<p>' . esc_html__('Product not set up.', 'stakko-bundle') . '</p>';
            }
            return;
        }

        $layout_settings = Stakko_Settings::get_bundle_layout_settings($product_id);

        global $product;
        $original_product = $product;
        $product = wc_get_product($product_id); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $product globale di WooCommerce, ripristinato dopo il template

        wc_get_template(
            'single-product/add-to-cart/stakko-bundle.php',
            [
                'product' => $product,
                'bundle_groups' => $bundle_groups_filtered,
                'instructions' => get_post_meta($product->get_id(), '_stakko_instructions', true),
                'layout_settings' => $layout_settings,
            ],
            '',
            plugin_dir_path(STAKKO_PLUGIN_FILE) . 'templates/'
        );

        $product = $original_product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $product globale di WooCommerce
    }
}
