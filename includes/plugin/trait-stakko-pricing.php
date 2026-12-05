<?php
/*
 * includes/plugin/trait-stakko-pricing.php
 * Prezzo del bundle a riga unica nel carrello: prezzo fisso, oppure somma dei prodotti scelti.
 *
 * I moduli cambiano il calcolo con questi filtri:
 *   stakko_bundle_line_surcharge     supplemento sulla riga (unità extra)
 *   stakko_group_price               prezzo fisso di un intero gruppo
 *   stakko_selection_unit_price      prezzo di un prodotto scelto
 *   stakko_bundle_calculated_price   prezzo calcolato finale (sconti)
 * Le righe separate hanno i loro prezzi nel modulo righe separate.
 *
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Pricing
{
    // Importo come testo semplice (carrello, meta d'ordine, email): senza tag né entità tipo &nbsp;&euro;
    public static function format_extra_amount($amount)
    {
        return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
    }

    /** Prezzo dei bundle a riga unica (hook woocommerce_before_calculate_totals). */
    public function calculate_bundle_price_in_cart($cart)
    {
        if (is_admin() && !defined('DOING_AJAX'))
            return;

        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            if ('stakko_bundle' !== $cart_item['data']->get_type() || empty($cart_item['stakko_bundle_selections'])) {
                continue;
            }
            $product_id = $cart_item['product_id'];
            $pricing_type = get_post_meta($product_id, '_stakko_pricing_type', true);
            $bundle_product = wc_get_product($product_id);
            $fixed_bundle_price = $bundle_product ? floatval($bundle_product->get_price()) : 0;
            $bundle_groups = self::get_bundle_groups($product_id);

            /** Supplemento sulla riga, sommato sia al prezzo fisso sia a quello calcolato. */
            $surcharge = floatval(apply_filters('stakko_bundle_line_surcharge', 0, $cart, $cart_item_key, $bundle_groups));

            if ('fixed' === $pricing_type && $fixed_bundle_price > 0) {
                $cart_item['data']->set_price($fixed_bundle_price + $surcharge);
                continue;
            }

            $calculated_price = 0;
            foreach ($cart_item['stakko_bundle_selections'] as $group_index => $group_selections) {
                $group_config = $bundle_groups[$group_index] ?? [];
                /** Prezzo fisso di tutto il gruppo, qualunque cosa sia stata scelta: null = somma dei prodotti. */
                $group_price = apply_filters('stakko_group_price', null, $group_config, $group_selections);
                if (null !== $group_price) {
                    $calculated_price += floatval($group_price);
                    continue;
                }
                foreach ($group_selections as $selection) {
                    $child_product = wc_get_product($selection['item_id']);
                    if (!$child_product)
                        continue;
                    $lookup_id = $child_product->is_type('variation') ? $child_product->get_parent_id() : $selection['item_id'];
                    // Pezzi di questo prodotto nel bundle (quantità predefinita, badge "2x"): come scorte e righe separate
                    $sel_qty = self::item_quantity_multiplier($group_config, $lookup_id);
                    /** Prezzo di un prodotto scelto: di base il suo prezzo attuale (in saldo, se c'è). */
                    $unit_price = floatval(apply_filters('stakko_selection_unit_price', floatval($child_product->get_price()), $selection, $group_config, $child_product, $lookup_id));
                    $calculated_price += $unit_price * $sel_qty;
                }
            }
            /** Prezzo calcolato del bundle prima del supplemento (per esempio dopo gli sconti). */
            $calculated_price = floatval(apply_filters('stakko_bundle_calculated_price', $calculated_price, $product_id));
            $cart_item['data']->set_price(max(0, $calculated_price) + $surcharge);
        }
    }
}
