<?php
/*
 * includes/plugin/trait-stakko-orders.php
 * Ordini: dati del bundle nelle righe, riduzione e ripristino delle scorte.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Orders
{
    public function add_selections_to_order_items($item, $cart_item_key, $values, $order)
    {
        if (!empty($values['stakko_bundle_selections'])) {
            $item->add_meta_data('_stakko_selections', $values['stakko_bundle_selections'], true);
            // Pezzi di ogni prodotto in UN bundle, fissati al momento dell'ordine (la configurazione può cambiare dopo)
            $item->add_meta_data('_stakko_stock_quantities', self::get_bundle_selection_stock_quantities($values['product_id'] ?? 0, $values['stakko_bundle_selections']), true);
            // Una voce "Contenuto del bundle" con un prodotto per riga (ordine, email, account del cliente):
            // WooCommerce mostra gli a capo come <br>, nelle email di testo restano a capo
            $rows = [];
            foreach (self::get_bundle_contents_lines($values['product_id'] ?? 0, $values['stakko_bundle_selections']) as $line) {
                if ($line['type'] === 'group') {
                    $rows[] = $line['text'];
                    continue;
                }
                $rows[] = '• ' . $line['text'];
                /** Dettagli sotto il prodotto nell'ordine (unità extra, personalizzazione), come testo semplice. */
                foreach ((array) apply_filters('stakko_order_selection_details', [], $line) as $detail) {
                    $rows[] = '   – ' . $detail;
                }
            }
            if ($rows)
                $item->add_meta_data(__('Bundle contents', 'stakko-bundle'), implode("\n", $rows), true);
        }
    }


    /**
     * Contenuto del bundle nell'ordine: nel negozio e nelle email l'elenco parte sotto l'etichetta, come nel carrello.
     * Nella pagina dell'ordine in amministrazione no: lì etichetta e valore sono in due colonne.
     * Lo <span> serve perché wpautop() toglie un <br> che segue subito il <p> di apertura.
     */
    public function bundle_contents_meta_value($display_value, $meta, $item)
    {
        if (!is_a($item, 'WC_Order_Item_Product') || !isset($meta->key, $meta->value) || $meta->key === ':>' || !is_string($meta->value)
            || !$item->get_meta('_stakko_selections')) {
            return $display_value;
        }
        // Solo la voce con l'elenco (righe che iniziano con "• ")
        if (strpos($meta->value, '• ') !== 0 && strpos($meta->value, "\n• ") === false) {
            return $display_value;
        }
        if (is_admin() && !doing_action('woocommerce_email_order_details')) {
            return $display_value;
        }
        // L'a capo dopo <br /> tiene l'elenco sotto l'etichetta anche nelle email di solo testo (i tag si tolgono)
        return '<span class="stakko-bundle-contents"><br />' . "\n" . $display_value . '</span>';
    }


    /** Ordini creati prima della 1.0.1: le voci del bundle avevano l'etichetta ":>", ora mostrata come "Contenuto del bundle". */
    public function legacy_bundle_meta_key($display_key, $meta)
    {
        return (isset($meta->key) && $meta->key === ':>') ? __('Bundle contents', 'stakko-bundle') : $display_key;
    }


    /**
     * Pezzi di ogni prodotto contenuti in UN bundle a riga unica, compresa la "quantità predefinita" (badge 2x).
     * @return array [product_id => pezzi]
     */
    private static function get_bundle_selection_stock_quantities($bundle_id, $selections)
    {
        $groups = $bundle_id ? self::get_bundle_groups($bundle_id) : [];
        $quantities = [];
        foreach ((array)$selections as $group_idx => $group_selections) {
            $group_config = $groups[$group_idx] ?? [];
            foreach ((array)$group_selections as $selection) {
                $pid = absint($selection['item_id'] ?? 0);
                if (!$pid)
                    continue;
                $child = wc_get_product($pid);
                $lookup_id = ($child && $child->is_type('variation')) ? $child->get_parent_id() : $pid;
                $quantities[$pid] = ($quantities[$pid] ?? 0) + self::item_quantity_multiplier($group_config, $lookup_id);
            }
        }
        return $quantities;
    }


    /**
     * Riduce le scorte dei prodotti contenuti nei bundle a riga unica (le righe separate le gestisce WooCommerce).
     * Chiamata da wc_reduce_stock_levels(), una sola volta per ordine. Quanto ridotto resta sulla riga
     * dell'ordine (_stakko_reduced_stock): serve a ripristinare esattamente le stesse quantità e a non ridurre due volte.
     */
    public function reduce_stock_for_bundle_items($order)
    {
        $order = is_a($order, 'WC_Order') ? $order : wc_get_order($order);
        if (!$order)
            return;
        /** Prima di leggere i dati di scorta delle righe (Stakko Pro: converte gli ordini del vecchio plugin). */
        do_action('stakko_before_order_stock', $order);
        $changes = [];
        $notes = [];
        foreach ($order->get_items() as $item) {
            if (!is_a($item, 'WC_Order_Item_Product') || $item->get_meta('_stakko_reduced_stock'))
                continue;
            $selections = $item->get_meta('_stakko_selections');
            if (!$selections || !is_array($selections))
                continue;
            $per_bundle = $item->get_meta('_stakko_stock_quantities');
            if (!is_array($per_bundle) || empty($per_bundle)) {
                // Ordini creati prima della 2.8.3: quantità dalla configurazione attuale del bundle
                $per_bundle = self::get_bundle_selection_stock_quantities($item->get_product_id(), $selections);
            }
            $bundles_in_line = max(1, absint($item->get_quantity()));
            $reduced = [];
            foreach ($per_bundle as $pid => $qty) {
                $qty = absint($qty) * $bundles_in_line;
                $child = wc_get_product($pid);
                if ($qty <= 0 || !$child || !$child->managing_stock())
                    continue;
                $old_stock = $child->get_stock_quantity();
                $new_stock = wc_update_product_stock($child, $qty, 'decrease');
                if (!is_numeric($new_stock))
                    continue;
                $reduced[$pid] = $qty;
                $changes[] = ['product' => $child, 'from' => $old_stock, 'to' => $new_stock];
                $notes[] = sprintf('%s %s→%s', $child->get_formatted_name(), wc_stock_amount($old_stock), wc_stock_amount($new_stock));
            }
            if ($reduced) {
                $item->update_meta_data('_stakko_reduced_stock', $reduced);
                $item->save();
            }
        }
        if ($notes) {
            $order->add_order_note(__('Stock of the bundle products reduced:', 'stakko-bundle') . ' ' . implode(', ', $notes));
            // Email di scorta bassa / esaurita, come per i prodotti normali
            if (function_exists('wc_trigger_stock_change_notifications'))
                wc_trigger_stock_change_notifications($order, $changes);
        }
    }


    /** Ripristina quanto ridotto da reduce_stock_for_bundle_items() (chiamata da wc_increase_stock_levels()). */
    public function restore_stock_for_bundle_items($order)
    {
        $order = is_a($order, 'WC_Order') ? $order : wc_get_order($order);
        if (!$order)
            return;
        do_action('stakko_before_order_stock', $order);
        $notes = [];
        foreach ($order->get_items() as $item) {
            if (!is_a($item, 'WC_Order_Item_Product'))
                continue;
            $reduced = $item->get_meta('_stakko_reduced_stock');
            if (!is_array($reduced) || empty($reduced))
                continue;
            foreach ($reduced as $pid => $qty) {
                $child = wc_get_product($pid);
                if (!$child || !$child->managing_stock() || absint($qty) <= 0)
                    continue;
                $old_stock = $child->get_stock_quantity();
                $new_stock = wc_update_product_stock($child, absint($qty), 'increase');
                if (is_numeric($new_stock))
                    $notes[] = sprintf('%s %s→%s', $child->get_formatted_name(), wc_stock_amount($old_stock), wc_stock_amount($new_stock));
            }
            $item->delete_meta_data('_stakko_reduced_stock');
            $item->save();
        }
        if ($notes) {
            $order->add_order_note(__('Stock of the bundle products restored:', 'stakko-bundle') . ' ' . implode(', ', $notes));
        }
    }
}
