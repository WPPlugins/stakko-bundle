<?php
/*
 * includes/plugin/trait-stakko-admin.php
 * Amministrazione: tipo di prodotto, scheda "Stakko", salvataggio, ricerca prodotti.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Admin_Panel
{
    public function add_bundle_product_type($types)
    {
        $types['stakko_bundle'] = __('Stakko', 'stakko-bundle');
        return $types;
    }


    public function load_bundle_product_class($classname, $product_type)
    {
        if ('stakko_bundle' == $product_type)
            return 'Stakko_Product_Bundle';
        return $classname;
    }


    public function add_bundle_options_tab($tabs)
    {
        $tabs['stakko_bundle'] = [
            'label' => __('Stakko', 'stakko-bundle'),
            'target' => 'stakko_bundle_options',
            'class' => ['show_if_stakko_bundle'],
            'priority' => 80,
        ];
        return $tabs;
    }


    public function handle_custom_product_search()
    {
        check_ajax_referer('search-products', 'security');
        if (!current_user_can('edit_products'))
            wp_die(-1);
        $term = isset($_GET['term']) ? sanitize_text_field(wp_unslash($_GET['term'])) : '';
        if (empty($term))
            wp_die();
        $exclude_ids = !empty($_GET['exclude']) ? array_map('absint', explode(',', sanitize_text_field(wp_unslash($_GET['exclude'])))) : [];
        $data_store = WC_Data_Store::load('product');
        $ids = $data_store->search_products($term, '', false, false, 30);
        $products = [];
        foreach ($ids as $id) {
            if (in_array($id, $exclude_ids))
                continue;
            $product = wc_get_product($id);
            if (!$product || $product->is_type('variation') || $product->is_type('stakko_bundle'))
                continue;
            $image_id = $product->get_image_id();
            $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : wc_placeholder_img_src('thumbnail');
            $products[] = ['id' => $id, 'text' => wp_strip_all_tags($product->get_formatted_name()), 'image_url' => $image_url];
        }
        wp_send_json($products);
    }


    public function add_bundle_options_panel()
    {
        global $post; ?>
<div id="stakko_bundle_options" class="panel woocommerce_options_panel">
    <div class="options_group">
        <div class="form-field">
            <div style="font-size:2em;font-weight:600;padding:10px;">
                <?php esc_html_e('Instructions for the customer', 'stakko-bundle'); ?>
            </div>
            <?php
        $content = get_post_meta($post->ID, '_stakko_instructions', true);
        wp_editor(wp_kses_post($content), '_stakko_instructions', ['textarea_name' => '_stakko_instructions', 'media_buttons' => true, 'textarea_rows' => 10]);
?>
        </div>
    </div>
    <div class="toolbar">
        <button type="button" class="button button-primary" id="add_bundle_group">
            <?php esc_html_e('Add group', 'stakko-bundle'); ?>
        </button>
        <button type="button" class="button" id="expand_all_groups">
            <?php esc_html_e('Expand all', 'stakko-bundle'); ?>
        </button>
        <button type="button" class="button" id="collapse_all_groups">
            <?php esc_html_e('Collapse all', 'stakko-bundle'); ?>
        </button>
    </div>
    <div style="font-size:2em;font-weight:600;padding:10px;">
        <?php esc_html_e('Bundle groups', 'stakko-bundle'); ?> <span class="description">(
            <?php esc_html_e('Drag to reorder', 'stakko-bundle'); ?>)
        </span>
    </div>
    <input type="hidden" name="stakko_bundle_panel_present" value="1">
    <div class="options_group" id="bundle_groups_container"></div>
    <?php
        /** Sotto l'editor dei gruppi: riquadri dei moduli (per esempio la copia dei gruppi in JSON). */
        do_action('stakko_admin_panel_after_groups', $post);
    ?>
    <div class="stakko-signature">
        <p><strong>Stakko</strong> by <em>Nero Digitale</em></p>
    </div>
</div>
<?php
    }


    /**
     * Salvataggio del pannello del bundle (hook woocommerce_process_product_meta_stakko_bundle).
     *
     * WooCommerce chiama questo hook da WC_Admin_Meta_Boxes::save_meta_boxes() dopo aver verificato
     * woocommerce_meta_nonce e il permesso edit_post; qui si ricontrollano entrambi, così la funzione
     * non scrive nulla se viene chiamata da altre parti.
     *
     * I valori vengono letti senza slash, puliti e poi passati a update_post_meta() con wp_slash():
     * update_post_meta() toglie a sua volta gli slash, e senza wp_slash() un "\" nel testo andrebbe perso.
     */
    public function save_bundle_meta($post_id)
    {
        $nonce = isset($_POST['woocommerce_meta_nonce']) ? sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'woocommerce_save_data') || !current_user_can('edit_post', $post_id)) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verificato qui sopra
        if (isset($_POST['_stakko_instructions']))
            update_post_meta($post_id, '_stakko_instructions', wp_slash(wp_kses_post(wp_unslash($_POST['_stakko_instructions']))));

        /** Gruppi presi da un'altra fonte invece che dall'editor (per esempio JSON incollato): array, oppure null. */
        $imported_groups = apply_filters('stakko_admin_imported_groups', null, $post_id);
        if (is_array($imported_groups) && !empty($imported_groups)) {
            update_post_meta($post_id, '_stakko_groups', wp_slash(self::sanitize_groups($imported_groups)));
            self::get_bundle_groups($post_id);
        } elseif (isset($_POST['_stakko_groups']) && is_array($_POST['_stakko_groups'])) {
            // Pulito alla lettura (ogni valore, compreso il JSON del campo nascosto stakko_pro_data), poi validato
            // campo per campo da sanitize_groups(): numeri interi, decimali, valori ammessi
            $posted_groups = map_deep(wp_unslash($_POST['_stakko_groups']), 'sanitize_text_field');
            if (self::preserve_pro_group_data()) {
                // Senza la Pro: i dati Pro dei gruppi tornano dal campo nascosto dell'editor
                $posted_groups = self::restore_pro_group_data($posted_groups);
            }
            $groups_data = self::sanitize_groups($posted_groups);
            update_post_meta($post_id, '_stakko_groups', wp_slash($groups_data));
        } elseif (!empty($_POST['stakko_bundle_panel_present'])) {
            delete_post_meta($post_id, '_stakko_groups');
        }

        // Valori a scelta fissa: un valore inatteso diventa quello predefinito
        $choice = function ($key, array $allowed, $default) {
            $value = isset($_POST[$key]) ? sanitize_key(wp_unslash($_POST[$key])) : $default;
            return in_array($value, $allowed, true) ? $value : $default;
        };

        update_post_meta($post_id, '_stakko_pricing_type', $choice('_stakko_pricing_type', ['fixed', 'calculated'], 'fixed'));

        /** I moduli salvano i loro campi (stessa verifica del nonce fatta da WooCommerce). */
        do_action('stakko_save_bundle_meta', $post_id);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }


    public function add_bundle_pricing_fields()
    {
        echo '<div class="options_group show_if_stakko_bundle">';
        woocommerce_wp_select(['id' => '_stakko_pricing_type', 'label' => __('Bundle price type', 'stakko-bundle'), 'options' => ['fixed' => __('Fixed price', 'stakko-bundle'), 'calculated' => __('Calculated price', 'stakko-bundle')], 'desc_tip' => true, 'description' => __('Choose how the bundle price is calculated.', 'stakko-bundle')]);
        echo '<div class="bundle_price_field_wrapper bundle_price_fixed_field"><p class="form-field"><em>' . esc_html__('Enter the total price of the bundle in the "Regular price" field of the "General" tab.', 'stakko-bundle') . '</em></p></div>';
        echo '<div class="bundle_price_field_wrapper bundle_price_calculated_field">';
        /** Campi del prezzo calcolato (per esempio gli sconti). */
        do_action('stakko_admin_calculated_price_fields');
        echo '</div>';
        /** Altri campi del bundle nella scheda Generale (righe separate, etichetta, layout per prodotto). */
        do_action('stakko_admin_bundle_fields');
        echo '</div>';
    }
}
