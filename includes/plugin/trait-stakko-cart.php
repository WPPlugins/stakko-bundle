<?php
/*
 * includes/plugin/trait-stakko-cart.php
 * Carrello: sessione, righe del bundle, quantità bloccate, rimozione, controlli al checkout.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Cart
{
    /**
     * Il bundle si aggiunge solo dal suo form: un link ?add-to-cart=ID, la Store API o "Ordina di nuovo"
     * metterebbero nel carrello un bundle vuoto (con prezzo calcolato anche a 0 €).
     */
    public function block_direct_bundle_add_to_cart($passed, $product_id, $quantity = 1)
    {
        if (!$passed || $this->adding_bundle_from_form)
            return $passed;
        $product = wc_get_product($product_id);
        if ($product && $product->is_type('stakko_bundle')) {
            /* translators: %s: bundle product name. */
            wc_add_notice(sprintf(__('To buy "%s", choose the products on the bundle page.', 'stakko-bundle'), $product->get_name()), 'error');
            return false;
        }
        return $passed;
    }


    /**
     * Rete di sicurezza prima del checkout: toglie bundle senza prodotti scelti e righe
     * di bundle non più acquistabili (messi in bozza, privati o eliminati dopo l'aggiunta).
     */
    public function remove_invalid_bundle_cart_items()
    {
        if (!WC()->cart)
            return;
        $removed = [];
        foreach (WC()->cart->get_cart() as $key => $item) {
            if (empty($item['data']) || !is_a($item['data'], 'WC_Product'))
                continue;
            // Bundle a riga unica senza prodotti scelti
            $name = ($item['data']->is_type('stakko_bundle') && empty($item['stakko_bundle_selections'])) ? $item['data']->get_name() : null;
            // Righe separate di un bundle (messe nel carrello con la Pro) senza il modulo che le gestisce: prezzo,
            // cornice e quantità del bundle non si applicherebbero, quindi si tolgono
            if (null === $name && !apply_filters('stakko_handles_separate_items', false)) {
                $name = self::separate_item_bundle_name($item);
            }
            /** Altre righe da togliere (per esempio di un bundle non più acquistabile): restituire il nome da mostrare. */
            $name = apply_filters('stakko_invalid_cart_item', $name, $item);
            if (null !== $name && '' !== $name) {
                WC()->cart->remove_cart_item($key);
                $removed[$name] = true;
            }
        }
        foreach (array_keys($removed) as $name) {
            /* translators: %s: product name. */
            wc_add_notice(sprintf(__('"%s" is no longer available and has been removed from the cart.', 'stakko-bundle'), $name), 'error');
        }
    }


    /** Nome del bundle di una riga separata (null se la riga non fa parte di un bundle a righe separate). */
    private static function separate_item_bundle_name($cart_item)
    {
        $bundle_id = $cart_item['stakko_bundle_part_of'] ?? ($cart_item['stakko_data']['bundle_part_of'] ?? null);
        if (!$bundle_id) {
            return null;
        }
        $parent_id = $cart_item['stakko_parent_bundle_id'] ?? ($cart_item['stakko_data']['parent_bundle_id'] ?? 0);
        $parent = $parent_id ? wc_get_product($parent_id) : null;
        return $parent ? $parent->get_name() : $cart_item['data']->get_name();
    }


    /** Riga del carrello con un bundle a riga unica (le righe separate sono i prodotti del bundle). */
    public static function is_single_line_bundle_item($cart_item)
    {
        return !empty($cart_item['stakko_bundle_selections']) && !empty($cart_item['data'])
            && is_a($cart_item['data'], 'WC_Product') && $cart_item['data']->is_type('stakko_bundle');
    }


    /** Link "Modifica bundle" di un bundle a riga unica: la pagina del bundle con le scelte della riga (ID = chiave della riga). */
    public static function single_line_edit_url($cart_item, $cart_item_key)
    {
        return add_query_arg(['stakko_edit' => $cart_item_key, 'v' => time()], $cart_item['data']->get_permalink());
    }


    /**
     * Carrello classico (azione woocommerce_after_cart_item_name): "Modifica bundle" sotto il nome del bundle a riga
     * unica. Fuori dal nome, che WooCommerce usa anche nelle etichette per i lettori di schermo.
     */
    public function add_single_line_edit_link($cart_item, $cart_item_key)
    {
        if (!self::is_single_line_bundle_item($cart_item)) {
            return;
        }
        echo '<div class="stakko-cart-bundle-info stakko-single-line-actions"><span class="stakko-bundle-actions"><a href="'
            . esc_url(self::single_line_edit_url($cart_item, $cart_item_key)) . '" class="stakko-edit-bundle-link">'
            . esc_html__('Edit bundle', 'stakko-bundle') . '</a></span></div>';
    }


    public function display_bundle_selections_in_cart($item_data, $cart_item)
    {
        if (!empty($cart_item['stakko_bundle_selections'])) {
            $item_data = array_filter($item_data, function ($data) {
                return !isset($data['display']) || strpos($data['display'], 'stakko-bundle-item-meta') === false;
            });
            $item_data[] = ['key' => __('Bundle contents', 'stakko-bundle'), 'display' => '', 'display_class' => 'stakko-bundle-item-meta'];
            foreach ($cart_item['stakko_bundle_selections'] as $group_selections) {
                foreach ($group_selections as $selection) {
                    $product = wc_get_product($selection['item_id']);
                    if ($product) {
                        $product_line = $product->get_formatted_name();
                        $item_data[] = ['key' => '', 'display' => $product_line, 'display_class' => 'stakko-bundle-item-meta'];
                        /** Righe in più sotto il prodotto scelto (unità extra, personalizzazione): come elementi di woocommerce_get_item_data. */
                        foreach ((array) apply_filters('stakko_cart_selection_lines', [], $selection) as $line) {
                            $item_data[] = $line;
                        }
                    }
                }
            }
        }
        return $item_data;
    }


}
