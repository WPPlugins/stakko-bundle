<?php
/*
 * templates/single-product/add-to-cart/stakko-bundle.php - Versione 2.8.1
 * Author: Gianfranco Greco con Codice Sorgente
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

global $product;

// Ensure $product is valid. If global is null (e.g. shortcode in post), try to use the one passed to template args.
if ( ! is_a( $product, 'WC_Product' ) && isset( $args['product'] ) && is_a( $args['product'], 'WC_Product' ) ) {
    $product = $args['product']; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $product globale di WooCommerce
}

// Fallback: if still null, try to get from global post if it's a product
if ( ! is_a( $product, 'WC_Product' ) && get_post_type() === 'product' ) {
    $product = wc_get_product( get_the_ID() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $product globale di WooCommerce
}

if ( ! is_a( $product, 'WC_Product' ) ) {
    return;
}

$stakko_layout_settings = ( isset( $layout_settings ) && is_array( $layout_settings ) )
    ? $layout_settings
    : ( class_exists( 'Stakko_Settings' ) ? Stakko_Settings::get_bundle_layout_settings( $product->get_id() ) : [] );

$stakko_style_mode       = $stakko_layout_settings['style_mode'] ?? 'classic';
$stakko_items_layout     = $stakko_layout_settings['items_layout'] ?? 'list';
$stakko_grid_columns     = absint( $stakko_layout_settings['grid_columns'] ?? 3 );
if ( $stakko_grid_columns < 2 || $stakko_grid_columns > 4 ) {
    $stakko_grid_columns = 3;
}
$stakko_summary_position = $stakko_layout_settings['summary_position'] ?? 'sidebar';

$stakko_form_classes = implode( ' ', [
    'stakko-bundle-form',
    'cart',
    'stakko-style-' . esc_attr( $stakko_style_mode ),
    'stakko-view-' . esc_attr( $stakko_items_layout ),
    'stakko-cols-' . esc_attr( $stakko_grid_columns ),
    'stakko-summary-pos-' . esc_attr( $stakko_summary_position ),
] );

$stakko_form_pricing_data = [
    'type'                => get_post_meta( $product->get_id(), '_stakko_pricing_type', true ), // vuoto = calcolato, come nel carrello
    'fixed_price'         => wc_get_price_to_display( $product ),
    'discount_amount'     => 0.0,
    'discount_percentage' => 0.0,
    'currency_symbol'     => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
    'decimal_separator'   => wc_get_price_decimal_separator(),
    'thousand_separator'  => wc_get_price_thousand_separator(),
    'currency_position'   => get_option( 'woocommerce_currency_pos' ),
];
/** Dati per il totale calcolato nella pagina: i moduli possono aggiungere valori (es. sconti). */
$stakko_form_pricing_data = apply_filters( 'stakko_template_pricing_data', $stakko_form_pricing_data, $product );

?>

<div id="stakko-ajax-messages"></div>

<div id="stakko-lightbox" class="stakko-lightbox">
    <div class="stakko-lightbox-content">
        <span class="stakko-lightbox-close">&times;</span>
        <img class="stakko-lightbox-image" src="" alt="">
        <div class="stakko-lightbox-caption"></div>
    </div>
</div>

<dialog id="stakko-desc-modal" class="stakko-desc-modal" closedby="any" aria-labelledby="stakko-desc-modal-title">
    <div class="stakko-desc-modal-inner">
        <div class="stakko-desc-modal-header">
            <h3 id="stakko-desc-modal-title" class="stakko-desc-modal-title"></h3>
            <button type="button" class="stakko-desc-modal-close" aria-label="<?php esc_attr_e('Close', 'stakko-bundle' ); ?>">&times;</button>
        </div>
        <div class="stakko-desc-modal-body"></div>
    </div>
</dialog>

<form class="<?php echo esc_attr( $stakko_form_classes ); ?>" style="--stakko-grid-cols: <?php echo esc_attr( $stakko_grid_columns ); ?>;" data-pricing="<?php echo esc_attr( wp_json_encode( $stakko_form_pricing_data ) ); ?>" method="post" enctype="multipart/form-data">
    <input type="hidden" name="stakko_bundle_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
    
    <div class="stakko-bundle-layout">
        <div class="stakko-content-col">
            <?php if ( ! empty( $instructions ) ) : ?>
                <div class="stakko-bundle-instructions"><?php echo wp_kses_post( wpautop( $instructions ) ); ?></div>
            <?php endif; ?>

            <div class="stakko-bundle-container">
                <?php foreach ( $bundle_groups as $stakko_group_index => $stakko_group ) : ?>
                    <?php
                    $stakko_selection_mode = $stakko_group['selection_mode'] ?? 'multiple';
                    $stakko_is_required = ( $stakko_group['is_required'] ?? 'yes' ) === 'yes';
                    $stakko_products_in_group = $stakko_group['products'] ?? [];
                    /** Attributi data aggiuntivi del gruppo (nome => valore), stampati dopo quelli di base. */
                    $stakko_group_attributes = (array) apply_filters( 'stakko_template_group_attributes', [], $stakko_group, $stakko_group_index, $product );
                    ?>
                    <div class="stakko-bundle-group" 
                         data-group-index="<?php echo esc_attr( $stakko_group_index ); ?>" 
                         data-selection-mode="<?php echo esc_attr( $stakko_selection_mode ); ?>"
                         data-is-required="<?php echo esc_attr( $stakko_is_required ? 'true' : 'false' ); ?>"
                         data-min-qty="<?php echo esc_attr(absint($stakko_group['min_qty'] ?? 0)); ?>"
                         data-max-qty="<?php echo esc_attr(absint($stakko_group['max_qty'] ?? 0)); ?>"<?php foreach ( $stakko_group_attributes as $stakko_group_attr_name => $stakko_group_attr_value ) : /* la riga vuota qui sotto va a capo prima di ogni attributo */ ?>

                         <?php echo esc_attr( $stakko_group_attr_name ); ?>="<?php echo esc_attr( $stakko_group_attr_value ); ?>"<?php endforeach; ?>>
                        
                        <h3 class="stakko-group-title">
                            <?php echo esc_html( $stakko_group['title'] ); ?>
                            <?php /** Dopo il titolo del gruppo (es. prezzo del gruppo). */ do_action( 'stakko_template_group_title', $stakko_group, $stakko_group_index, $product ); ?>
                        </h3>
                        
                        <div class="stakko-group-description">
                            <?php
                                $stakko_rules = [];
                                if ($stakko_is_required) $stakko_rules[] = __('Selection required', 'stakko-bundle');
                                if ( 'multiple' === $stakko_selection_mode ) {
                                    $stakko_choice_rule = Stakko_Plugin::group_choice_rule( $stakko_group );
                                    if ( '' !== $stakko_choice_rule ) $stakko_rules[] = $stakko_choice_rule;
                                }
                                /** Regole mostrate sotto il titolo del gruppo: i moduli aggiungono quelle delle proprie modalità. */
                                $stakko_rules = (array) apply_filters( 'stakko_template_group_rules', $stakko_rules, $stakko_group, $stakko_selection_mode );
                                echo esc_html(implode('. ', $stakko_rules));
                            ?>
                        </div>

                        <?php if ( $stakko_selection_mode !== 'personalization_only' ) :
                            /** Classi e stile del contenitore dei prodotti del gruppo (es. colonne della griglia). */
                            $stakko_group_products_attributes = (array) apply_filters( 'stakko_template_group_products_attributes', [ 'class' => 'stakko-group-products', 'style' => '' ], $stakko_group, $stakko_grid_columns, $product );
                            ?>
                            <div class="<?php echo esc_attr( $stakko_group_products_attributes['class'] ?? 'stakko-group-products' ); ?>"<?php if ( ! empty( $stakko_group_products_attributes['style'] ) ) : ?> style="<?php echo esc_attr( $stakko_group_products_attributes['style'] ); ?>"<?php endif; ?>>
                                <?php foreach ( $stakko_products_in_group as $stakko_product_id ) :
                                    $stakko_child_product = wc_get_product( $stakko_product_id ); if ( ! $stakko_child_product ) continue;
                                    $stakko_variation_data = [];
                                    // Opzioni delle varianti che hanno almeno una combinazione disponibile:
                                    // [attribute_key => [valore => true]], oppure [attribute_key => true] se una variante disponibile accetta "qualsiasi"
                                    $stakko_available_variation_options = [];
                                    if ($stakko_child_product->is_type('variable')) {
                                        foreach ($stakko_child_product->get_available_variations() as $stakko_variation) {
                                            // Le varianti esaurite restano fuori: il JS non le propone tra le combinazioni possibili
                                            if (empty($stakko_variation['is_in_stock'])) continue;
                                            // '_price' viaggia insieme agli attributi: il JS lo usa per il totale live
                                            if (!empty($stakko_variation['attributes'])) $stakko_variation_data[] = array_merge($stakko_variation['attributes'], ['_price' => $stakko_variation['display_price']]);
                                            foreach ((array) $stakko_variation['attributes'] as $stakko_attr_key => $stakko_attr_value) {
                                                if ($stakko_attr_value === '' || $stakko_attr_value === null) {
                                                    $stakko_available_variation_options[$stakko_attr_key] = true;
                                                } elseif (($stakko_available_variation_options[$stakko_attr_key] ?? null) !== true) {
                                                    $stakko_available_variation_options[$stakko_attr_key][$stakko_attr_value] = true;
                                                }
                                            }
                                        }
                                    }
                                    // Esaurito: scorta a 0 / stato "Esaurito" (gli articoli in arretrato restano ordinabili),
                                    // oppure prodotto variabile senza nessuna variante disponibile
                                    $stakko_is_unavailable = ! $stakko_child_product->is_in_stock()
                                        || ( $stakko_child_product->is_type('variable') && empty($stakko_variation_data) );
                                    $stakko_variation_option_attrs = function ($stakko_attribute_name, $stakko_option) use ($stakko_available_variation_options, $stakko_is_unavailable) {
                                        $stakko_key = 'attribute_' . sanitize_title($stakko_attribute_name);
                                        $stakko_allowed = $stakko_available_variation_options[$stakko_key] ?? [];
                                        if ($stakko_is_unavailable || $stakko_allowed === true || isset($stakko_allowed[$stakko_option])) return [false, ''];
                                        return [true, ' – ' . __('out of stock', 'stakko-bundle')];
                                    };
                                    
                                    // Pezzi aggiunti scegliendo il prodotto (quantità predefinita): badge "2x" e totale nella pagina
                                    $stakko_item_pieces = Stakko_Plugin::item_quantity_multiplier($stakko_group, $stakko_product_id);
                                    /** Prezzo mostrato sotto il nome del prodotto (HTML). */
                                    $stakko_price_html = apply_filters( 'stakko_template_item_price_html', $stakko_child_product->get_price_html(), $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index );
                                    /** Attributi data del prodotto (nome => valore), uno per riga prima di data-default-qty. */
                                    $stakko_item_attributes = (array) apply_filters( 'stakko_template_item_attributes', [], $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index );
                                    /** Attributi data del prodotto (nome => valore) in fondo al tag. */
                                    $stakko_item_last_attributes = (array) apply_filters( 'stakko_template_item_last_attributes', [], $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index );
                                    ?>
                                    <div class="stakko-product-item<?php echo $stakko_is_unavailable ? ' stakko-out-of-stock' : ''; ?>"
                                        data-product-id="<?php echo esc_attr($stakko_product_id); ?>"
                                        <?php if ($stakko_is_unavailable) echo 'data-out-of-stock="true" aria-disabled="true"'; ?>
                                        data-base-price="<?php echo esc_attr( wc_get_price_to_display( $stakko_child_product ) ); ?>"
                                        <?php foreach ( $stakko_item_attributes as $stakko_item_attr_name => $stakko_item_attr_value ) : ?><?php echo esc_attr( $stakko_item_attr_name ); ?>="<?php echo esc_attr( $stakko_item_attr_value ); ?>"
                                        <?php endforeach; ?>data-default-qty="<?php echo esc_attr($stakko_item_pieces); ?>"
                                        <?php /** Attributi del prezzo del prodotto, stampati dai moduli con esc_attr(). */ do_action( 'stakko_template_item_price_attributes', $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index ); ?>
                                        <?php if(!empty($stakko_variation_data)) echo "data-variation-data='" . esc_attr(json_encode(array_values($stakko_variation_data))) . "'"; ?>
                                        <?php foreach ( $stakko_item_last_attributes as $stakko_item_attr_name => $stakko_item_attr_value ) : echo $stakko_item_attr_name !== array_key_first( $stakko_item_last_attributes ) ? ' ' : ''; ?><?php echo esc_attr( $stakko_item_attr_name ); ?>="<?php echo esc_attr( $stakko_item_attr_value ); ?>"<?php endforeach; ?>>                
                                        <label>
                                            <?php if ( in_array( $stakko_selection_mode, ['single', 'multiple'] ) ) : ?>
                                                <input type="<?php echo $stakko_selection_mode === 'single' ? 'radio' : 'checkbox'; ?>" 
                                                       name="bundle_selection<?php echo $stakko_selection_mode === 'single' ? '_radio' : ''; ?>[<?php echo esc_attr( $stakko_group_index ); ?>]<?php echo $stakko_selection_mode === 'multiple' ? '['.esc_attr($stakko_product_id).'][selected]' : ''; ?>"
                                                       value="<?php echo $stakko_selection_mode === 'single' ? esc_attr($stakko_product_id) : '1'; ?>"<?php echo $stakko_is_unavailable ? ' disabled' : ''; ?>>
                                            <?php endif; ?>
                                            
                                            <div class="stakko-product-thumbnail stakko-gallery-wrapper">
                                                <?php 
                                                $stakko_main_image_id = $stakko_child_product->get_image_id();
                                                $stakko_gallery_ids = $stakko_child_product->get_gallery_image_ids();
                                                $stakko_all_images = array_merge( $stakko_main_image_id ? [$stakko_main_image_id] : [], $stakko_gallery_ids );
                                                
                                                if ( count($stakko_all_images) > 0 ) : 
                                                    if ( count($stakko_all_images) > 1 ) : ?>
                                                        <span class="stakko-gallery-nav stakko-prev" title="<?php esc_attr_e( 'Previous image', 'stakko-bundle' ); ?>">&lsaquo;</span>
                                                        <span class="stakko-gallery-nav stakko-next" title="<?php esc_attr_e( 'Next image', 'stakko-bundle' ); ?>">&rsaquo;</span>
                                                        <span class="stakko-gallery-counter">1/<?php echo absint(count($stakko_all_images)); ?></span>
                                                    <?php endif;
                                                    foreach($stakko_all_images as $stakko_index => $stakko_img_id) :
                                                        $stakko_thumb_url = wp_get_attachment_image_url($stakko_img_id, 'woocommerce_thumbnail') ?: wp_get_attachment_image_url($stakko_img_id, 'thumbnail');
                                                        $stakko_full_url = wp_get_attachment_image_url($stakko_img_id, 'full');
                                                        $stakko_active_class = ($stakko_index === 0) ? 'active' : '';
                                                        ?>
                                                        <img src="<?php echo esc_url($stakko_thumb_url); ?>" alt="<?php echo esc_attr($stakko_child_product->get_name()); ?>" data-full-image="<?php echo esc_url($stakko_full_url); ?>" class="stakko-thumbnail-image <?php echo esc_attr($stakko_active_class); ?>" data-index="<?php echo absint($stakko_index); ?>" loading="lazy" decoding="async">
                                                    <?php endforeach;
                                                else: echo wp_kses_post(wc_placeholder_img('woocommerce_thumbnail')); endif; ?>
                                            </div>
                                            
                                            <div class="stakko-product-info">
                                                <?php 
                                                                                                $stakko_raw_short_desc = trim( strip_shortcodes( wp_strip_all_tags( $stakko_child_product->get_short_description() ) ) );
                                                $stakko_raw_long_desc_html = $stakko_child_product->get_description();
                                                $stakko_raw_long_desc_text = trim( strip_shortcodes( wp_strip_all_tags( $stakko_raw_long_desc_html ) ) );
                                                $stakko_excerpt_source = $stakko_raw_short_desc !== '' ? $stakko_raw_short_desc : $stakko_raw_long_desc_text;
                                                $stakko_product_snippet = $stakko_excerpt_source !== '' ? wp_trim_words( $stakko_excerpt_source, 18, '…' ) : '';
                                                $stakko_has_long_description = ( $stakko_raw_long_desc_text !== '' );
                                                ?>
                                                <span class="stakko-product-name"><span class="stakko-qty-badge"><?php echo absint( $stakko_item_pieces ); ?>x</span> <?php echo esc_html( $stakko_child_product->get_name() ); ?></span>
                                                <?php if ( $stakko_is_unavailable ) : ?>
                                                    <span class="stakko-stock-badge"><?php echo esc_html( apply_filters( 'stakko_out_of_stock_label', __('Currently unavailable', 'stakko-bundle' ), $stakko_child_product ) ); ?></span>
                                                <?php endif; ?>
                                                <?php if ( $stakko_product_snippet !== '' || $stakko_has_long_description ) : ?>
                                                    <div class="stakko-product-excerpt">
                                                        <?php if ( $stakko_product_snippet !== '' ) : ?>
                                                            <span class="stakko-product-excerpt-text"><?php echo esc_html( $stakko_product_snippet ); ?></span>
                                                        <?php endif; ?>
                                                        <?php if ( $stakko_has_long_description ) : ?>
                                                            <button type="button" class="stakko-open-desc-modal" data-product-id="<?php echo esc_attr( $stakko_product_id ); ?>" aria-haspopup="dialog">
                                                                <?php esc_html_e('Read full description', 'stakko-bundle' ); ?>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                                <span class="stakko-product-price price"><?php echo wp_kses_post( $stakko_price_html ); ?></span>
                                                <?php /** Dopo il prezzo del prodotto (es. campo quantità). */ do_action( 'stakko_template_item_info_after_price', $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index, $stakko_is_unavailable ); ?>
                                            </div>
                                        </label>

                                        <?php /** Dopo l'etichetta del prodotto (es. unità extra). */ do_action( 'stakko_template_item_after_label', $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index, $product ); ?>

                                        <?php /** Campi del prodotto scelto (es. personalizzazione). */ do_action( 'stakko_template_item_fields', $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index ); ?>
                                        <?php /** Contenitori nascosti del prodotto (es. pezzi delle modalità a quantità). */ do_action( 'stakko_template_item_containers', $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index ); ?>
                                        <div class="stakko-templates" style="display:none;">
                                            <?php if ( ! empty( $stakko_has_long_description ) ) : ?>
                                                <div class="stakko-full-description-template" data-product-title="<?php echo esc_attr( $stakko_child_product->get_name() ); ?>">
                                                    <?php echo wp_kses_post( wpautop( do_shortcode( $stakko_raw_long_desc_html ) ) ); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php /** Modelli nascosti usati dal JS (es. varianti per pezzo). */ do_action( 'stakko_template_item_templates', $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index, $stakko_variation_option_attrs ); ?>
                                            <?php /** Modelli nascosti dei campi (es. personalizzazione per pezzo). */ do_action( 'stakko_template_item_field_templates', $stakko_child_product, $stakko_product_id, $stakko_group, $stakko_group_index ); ?>
                                        </div>
                                        <?php if ( $stakko_child_product->is_type( 'variable' ) ) : ?>
                                            <div class="stakko-variation-container" style="display:none;">
                                                <?php foreach ( $stakko_child_product->get_variation_attributes() as $stakko_attribute_name => $stakko_options ) : ?>
                                                    <div class="stakko-variation-field"><label><?php echo esc_html( wc_attribute_label( $stakko_attribute_name ) ); ?>:</label><select class="stakko-variation-select" name="bundle_selection[<?php echo esc_attr( $stakko_group_index ); ?>][<?php echo esc_attr( $stakko_product_id ); ?>][attributes][attribute_<?php echo esc_attr( sanitize_title( $stakko_attribute_name ) ); ?>]" data-attribute-name="attribute_<?php echo esc_attr( sanitize_title( $stakko_attribute_name ) ); ?>" disabled><option value=""><?php esc_html_e('Choose an option', 'stakko-bundle'); ?></option><?php foreach ( $stakko_options as $stakko_option ) : list( $stakko_opt_disabled, $stakko_opt_suffix ) = $stakko_variation_option_attrs( $stakko_attribute_name, $stakko_option ); ?><option value="<?php echo esc_attr( $stakko_option ); ?>"<?php echo $stakko_opt_disabled ? ' disabled' : ''; ?>><?php echo esc_html( $stakko_option . $stakko_opt_suffix ); ?></option><?php endforeach; ?></select></div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div> 
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="stakko-sidebar-col">
            <div class="stakko-sticky-summary">
                <h3 class="stakko-summary-title"><?php esc_html_e('Bundle summary', 'stakko-bundle'); ?></h3>
                <div class="stakko-bundle-price">
                    <span class="stakko-price-label"><?php esc_html_e('Total:', 'stakko-bundle'); ?></span>
                    <span class="stakko-price-value"></span>
                </div>
                
                <?php /* Sotto il totale del riepilogo */ ?>
                <?php /** Sotto il totale (es. etichetta sotto il prezzo); contesto: 'summary' o 'mobile'. */ do_action( 'stakko_template_after_total', $product, 'summary' ); ?>

                <div class="stakko-summary-actions">
                    <button type="submit" class="single_add_to_cart_button button alt" disabled>
                        <?php echo esc_html( $product->single_add_to_cart_text() ); ?>
                    </button>
                </div>
            </div>
        </div>
    </div> 
    <div class="stakko-mobile-sticky-bar">
        <div class="stakko-mobile-price-col"> <div class="stakko-mobile-price">
                <span class="stakko-price-label"><?php esc_html_e('Total:', 'stakko-bundle'); ?></span>
                <span class="stakko-price-value"></span>
            </div>
            <?php /* Sotto il totale della barra mobile */ ?>
            <?php /** Vedi stakko_template_after_total qui sopra. */ do_action( 'stakko_template_after_total', $product, 'mobile' ); ?>
        </div>
        <button type="button" class="button alt stakko-mobile-submit-btn" disabled>
            <?php echo esc_html( $product->single_add_to_cart_text() ); ?>
        </button>
    </div>
</form>