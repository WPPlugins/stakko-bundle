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


    /**
     * Contenuto del bundle a riga unica nel carrello (classico e a blocchi) e nel riepilogo del checkout:
     * una sola voce "Contenuto del bundle" con un prodotto per riga, e i titoli dei gruppi se i gruppi sono più di uno.
     * Righe separate da <br>, l'unico a capo che il carrello a blocchi lascia (elenchi HTML e CSS non servono).
     */
    public function display_bundle_selections_in_cart($item_data, $cart_item)
    {
        if (empty($cart_item['stakko_bundle_selections'])) {
            return $item_data;
        }
        $rows = [];
        foreach (self::get_bundle_contents_lines($cart_item['product_id'] ?? 0, $cart_item['stakko_bundle_selections']) as $line) {
            if ($line['type'] === 'group') {
                $rows[] = '<strong>' . esc_html($line['text']) . '</strong>';
                continue;
            }
            $rows[] = '&bull; ' . esc_html($line['text']);
            /** Righe in più sotto il prodotto scelto (unità extra, personalizzazione): elementi come quelli di woocommerce_get_item_data. */
            foreach ((array) apply_filters('stakko_cart_selection_lines', [], $line['selection']) as $extra) {
                $text = trim(wp_strip_all_tags((string) ($extra['display'] ?? $extra['value'] ?? '')));
                $label = trim((string) ($extra['key'] ?? ''));
                if ($text !== '') {
                    $rows[] = '<small>&nbsp;&nbsp;&nbsp;' . esc_html($label !== '' ? $label . ': ' . $text : $text) . '</small>';
                }
            }
        }
        if ($rows) {
            // Il <br> iniziale manda l'elenco sotto l'etichetta; dentro uno <span> perché wpautop() del carrello
            // classico toglie i <br> che seguono subito un tag di blocco come <p>
            $item_data[] = ['key' => __('Bundle contents', 'stakko-bundle'), 'display' => '<span class="stakko-bundle-contents"><br>' . implode('<br>', $rows) . '</span>'];
        }
        return $item_data;
    }


    /**
     * Righe del contenuto di un bundle a riga unica, come si mostrano al cliente (carrello, ordine, email).
     * Ogni riga: type 'group' (titolo del gruppo, solo se i gruppi con prodotti scelti sono più di uno) o 'item'
     * (text = nome del prodotto, con "× N" per più pezzi uguali dello stesso gruppo; selection = la scelta,
     * personalization_data, extra_units_info e quantity per i dettagli aggiunti dalla Pro).
     */
    public static function get_bundle_contents_lines($bundle_id, $selections)
    {
        $groups = $bundle_id ? self::get_bundle_groups($bundle_id) : [];
        $by_group = [];
        foreach ((array) $selections as $group_index => $group_selections) {
            $items = [];
            foreach ((array) $group_selections as $selection) {
                $product = wc_get_product($selection['item_id'] ?? 0);
                if (!$product) {
                    continue;
                }
                $key = $selection['item_id'] . '|' . wp_json_encode($selection['personalization_data'] ?? []);
                if (!isset($items[$key])) {
                    $items[$key] = [
                        'type' => 'item',
                        'product_name' => self::selection_product_name($product),
                        'quantity' => 0,
                        'selection' => $selection,
                        'personalization_data' => $selection['personalization_data'] ?? [],
                        'extra_units_info' => $selection['extra_units_info'] ?? null,
                    ];
                }
                $items[$key]['quantity']++;
                if (empty($items[$key]['extra_units_info']) && !empty($selection['extra_units_info'])) {
                    $items[$key]['extra_units_info'] = $selection['extra_units_info'];
                    $items[$key]['selection'] = $selection;
                }
            }
            if ($items) {
                $by_group[$group_index] = $items;
            }
        }
        $lines = [];
        foreach ($by_group as $group_index => $items) {
            $title = trim((string) ($groups[$group_index]['title'] ?? ''));
            if (count($by_group) > 1 && $title !== '') {
                $lines[] = ['type' => 'group', 'text' => $title];
            }
            foreach ($items as $item) {
                $item['text'] = $item['product_name'] . ($item['quantity'] > 1 ? ' × ' . $item['quantity'] : '');
                $lines[] = $item;
            }
        }
        return $lines;
    }


    /** Nome di un prodotto scelto: per le varianti il nome del prodotto e i valori degli attributi ("T-shirt – M, Rosso"). */
    private static function selection_product_name(WC_Product $product)
    {
        if (!$product->is_type('variation')) {
            return $product->get_name();
        }
        $parent = wc_get_product($product->get_parent_id());
        $name = $parent ? $parent->get_name() : $product->get_name();
        $attributes = wc_get_formatted_variation($product, true, false, false);
        return $attributes !== '' ? $name . ' – ' . $attributes : $name;
    }


}
