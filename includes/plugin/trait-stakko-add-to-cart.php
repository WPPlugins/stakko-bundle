<?php
/*
 * includes/plugin/trait-stakko-add-to-cart.php
 * Aggiunta del bundle al carrello dal form: raccolta delle scelte, regole dei gruppi, scorte, varianti.
 *
 * Qui c'è solo il comportamento di base (scelta singola e multipla, bundle a riga unica). Il resto arriva
 * dai filtri, che i moduli usano per aggiungere le loro regole:
 *   stakko_collect_group_selections  scelte di un gruppo con una modalità diversa da singola/multipla
 *   stakko_selection_instance         dati in più su ogni prodotto scelto (personalizzazione, unità extra)
 *   stakko_group_rules_message        regole di un gruppo con un'altra modalità
 *   stakko_item_quantity_multiplier   pezzi aggiunti scegliendo un prodotto (quantità predefinita)
 *   stakko_add_bundle_to_cart         un altro modo di mettere il bundle nel carrello (righe separate)
 *
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Add_To_Cart
{
    public function stakko_add_bundle_to_cart_handler()
    {
        check_ajax_referer('stakko-add-to-cart-nonce', 'security');
        // Solo i campi previsti del form, con chiavi e valori puliti; più sotto ogni campo viene convertito
        // (absint) o confrontato con la configurazione del bundle e con gli attributi delle varianti.
        $form_data = self::read_bundle_form();

        $product_id = $form_data['add-to-cart'];
        $product = wc_get_product($product_id);
        // Solo bundle pubblicati (o visibili a chi può modificarli) e non protetti da password:
        // un ID di un bundle in bozza, privato o nel cestino non deve dare accesso ai suoi prezzi
        if (!$product || !$product->is_type('stakko_bundle') || !$product->is_purchasable() || post_password_required($product_id)) {
            wp_send_json_error(['messages' => [__('This bundle is not available.', 'stakko-bundle')]]);
            return;
        }

        $update_bundle_id = $form_data['stakko_update_bundle_id'];
        $request = new Stakko_Bundle_Request($product_id, self::get_bundle_groups($product_id), $form_data);
        $final_selections = [];

        foreach ($request->groups as $group_index => $group_config) {
            $is_required = ($group_config['is_required'] ?? 'no') === 'yes';
            $collected = $this->collect_group_selections($request, $group_index, $group_config);
            $selection_instances = $collected['instances'];
            $this->validate_group_rules($request, $group_config, $collected['selected_count']);
            if ($is_required && empty($selection_instances) && !$request->has_errors()) {
                /* translators: %s: group title. */
                $request->add_error(sprintf(__('Please make a selection for the group "%s".', 'stakko-bundle'), $group_config['title']));
            }
            if (!empty($selection_instances) && !$request->has_errors()) {
                $final_selections[$group_index] = $selection_instances;
            }
        }

        // DISPONIBILITÀ: il form disabilita i prodotti esauriti, ma il server non si fida del client
        // (pagina aperta da tempo, ultimo pezzo appena venduto, POST manipolato)
        $errors = $request->errors;
        if (empty($errors)) {
            $errors = $this->get_bundle_stock_errors($final_selections, $request->groups);
        }

        if (!empty($errors)) {
            wp_send_json_error(['messages' => array_unique($errors)]);
            return;
        }

        // Regole di acquisto di WooCommerce e di altri plugin (membership, prodotti riservati...)
        $this->adding_bundle_from_form = true;
        $passed_validation = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, 1); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filtro di WooCommerce
        $this->adding_bundle_from_form = false;
        if (!$passed_validation) {
            wp_send_json_error(['messages' => $this->collect_cart_error_notices(__('This bundle cannot be purchased.', 'stakko-bundle'))]);
            return;
        }

        // Modifica dal carrello: via le righe del bundle di prima. Per il bundle a riga unica l'ID è la chiave della
        // riga (vedi single_line_edit_url()); la quantità della riga resta quella di prima.
        $quantity = 1;
        if (!empty($update_bundle_id)) {
            $cart = WC()->cart;
            foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
                if (isset($cart_item['stakko_bundle_part_of']) && $cart_item['stakko_bundle_part_of'] === $update_bundle_id) {
                    $cart->remove_cart_item($cart_item_key);
                } elseif ($cart_item_key === $update_bundle_id && self::is_single_line_bundle_item($cart_item) && (int) $cart_item['product_id'] === $product_id) {
                    $quantity = max(1, absint($cart_item['quantity']));
                    $cart->remove_cart_item($cart_item_key);
                }
            }
        }

        /**
         * Permette a un modulo di mettere il bundle nel carrello in un altro modo (per esempio a righe separate).
         * null = non gestito: il bundle va nel carrello come riga unica. true = aggiunto. WP_Error = errore da mostrare.
         */
        $added = apply_filters('stakko_add_bundle_to_cart', null, $request, $final_selections);
        if (is_wp_error($added)) {
            wp_send_json_error(['messages' => $added->get_error_messages()]);
            return;
        }
        if (null === $added) {
            $cart_item_data = ['stakko_bundle_selections' => $final_selections];
            if (!WC()->cart->add_to_cart($product_id, $quantity, 0, [], $cart_item_data)) {
                wp_send_json_error(['messages' => $this->collect_cart_error_notices(__('The bundle could not be added to the cart.', 'stakko-bundle'))]);
                return;
            }
        }

        $message = !empty($update_bundle_id) ? __('Bundle updated.', 'stakko-bundle') : __('Products added to the cart.', 'stakko-bundle');
        wp_send_json_success(['cart_url' => wc_get_cart_url(), 'message' => $message]);
    }

    /**
     * Prodotti scelti in un gruppo.
     * @return array ['instances' => scelte, 'selected_count' => prodotti scelti (multipla) o pezzi (modalità a quantità)]
     */
    private function collect_group_selections(Stakko_Bundle_Request $request, $group_index, $group_config)
    {
        $selection_mode = $group_config['selection_mode'];
        $selection_instances = [];
        $selected_count = 0;
        $allowed_products = array_map('intval', $group_config['products'] ?? []);
        $posted_selections = $request->posted('bundle_selection');
        $posted_radio_selections = $request->posted('bundle_selection_radio');

        if ('single' === $selection_mode) {
            if (isset($posted_radio_selections[$group_index])) {
                $pid = absint($posted_radio_selections[$group_index]);
                if (!in_array($pid, $allowed_products, true)) {
                    $this->add_invalid_selection_error($request, $group_config);
                    $pid = 0;
                }
                $child_product = wc_get_product($pid);
                if ($child_product) {
                    $item_id = $pid;
                    if ($child_product->is_type('variable')) {
                        $attributes = $posted_selections[$group_index][$pid]['attributes'] ?? [];
                        $item_id = $this->find_variation_id_from_attributes($pid, $attributes, $request->errors);
                    }
                    if ($item_id > 0) {
                        $selection_instances[] = $this->new_selection_instance($request, $group_index, $pid, $item_id, 0, $child_product);
                    }
                }
            }
        }
        elseif ('multiple' === $selection_mode) {
            $group_selections = $posted_selections[$group_index] ?? [];
            foreach ($group_selections as $pid => $data) {
                if (isset($data['selected'])) {
                    $pid = absint($pid);
                    if (!in_array($pid, $allowed_products, true)) {
                        $this->add_invalid_selection_error($request, $group_config);
                        continue;
                    }
                    $selected_count++;
                    $child_product = wc_get_product($pid);
                    if ($child_product) {
                        $item_id = $pid;
                        if ($child_product->is_type('variable')) {
                            $attributes = $data['attributes'] ?? [];
                            $item_id = $this->find_variation_id_from_attributes($pid, $attributes, $request->errors);
                        }
                        if ($item_id > 0) {
                            $selection_instances[] = $this->new_selection_instance($request, $group_index, $pid, $item_id, 0, $child_product);
                        }
                    }
                }
            }
        }
        else {
            /**
             * Scelte di un gruppo con un'altra modalità (per esempio a quantità).
             * Restituire ['instances' => [...], 'selected_count' => n], oppure null se la modalità non è gestita.
             */
            $collected = apply_filters('stakko_collect_group_selections', null, $request, $group_index, $group_config);
            if (is_array($collected)) {
                return [
                    'instances' => (array) ($collected['instances'] ?? []),
                    'selected_count' => absint($collected['selected_count'] ?? 0),
                ];
            }
        }

        return ['instances' => $selection_instances, 'selected_count' => $selected_count];
    }

    /**
     * Un prodotto scelto: i moduli aggiungono i loro dati (personalizzazione, unità extra) con stakko_selection_instance.
     * $set_index è il pezzo dello stesso prodotto (0 per il primo) nelle modalità a quantità.
     */
    /** Campi a più livelli del form del bundle (gli altri campi inviati vengono ignorati). */
    const BUNDLE_FORM_FIELDS = ['bundle_selection_radio', 'bundle_selection', 'stakko_quantity', 'stakko_extra_units', 'stakko_personalization', 'stakko_variation_sets'];

    /**
     * Form del bundle da $_POST (il nonce lo verifica il chiamante): solo i campi previsti, ognuno pulito.
     * ID del bundle con absint(), ID della riga da modificare con sanitize_key(), campi a più livelli con
     * clean_form_array() (chiavi e valori). I valori si validano poi contro la configurazione del bundle.
     */
    private static function read_bundle_form()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verificato da stakko_add_bundle_to_cart_handler()
        $form = [
            // ID del bundle: campo stakko_bundle_id. Non "add-to-cart": WooCommerce lo intercetta in ogni richiesta
            // (WC_Form_Handler::add_to_cart_action, anche in admin-ajax.php) e lì il bundle viene rifiutato con un avviso
            'add-to-cart' => isset($_POST['stakko_bundle_id']) ? absint(wp_unslash($_POST['stakko_bundle_id'])) : 0,
            'stakko_update_bundle_id' => isset($_POST['stakko_update_bundle_id']) ? sanitize_key(wp_unslash($_POST['stakko_update_bundle_id'])) : '',
        ];
        foreach (self::BUNDLE_FORM_FIELDS as $field) {
            if (isset($_POST[$field]) && is_array($_POST[$field])) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- chiavi e valori puliti da clean_form_array()
                $form[$field] = self::clean_form_array(wp_unslash($_POST[$field]));
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return $form;
    }

    /** Campo a più livelli: chiavi pulite da clean_form_key(), valori con sanitize_text_field(); al massimo 5 livelli. */
    private static function clean_form_array(array $data, $depth = 0)
    {
        $clean = [];
        if ($depth > 5) {
            return $clean;
        }
        foreach ($data as $key => $value) {
            $key = self::clean_form_key($key);
            if (null === $key) {
                continue;
            }
            $clean[$key] = is_array($value) ? self::clean_form_array($value, $depth + 1) : sanitize_text_field((string) $value);
        }
        return $clean;
    }

    /**
     * Chiave di un campo del form: numeri (gruppo, prodotto, pezzo, campo) come interi, attributi delle varianti
     * come "attribute_" + sanitize_title() (lo stesso formato di WooCommerce), il resto con sanitize_key().
     * Null se dopo la pulizia non resta nulla.
     */
    private static function clean_form_key($key)
    {
        if (is_int($key) || ctype_digit((string) $key)) {
            return absint($key);
        }
        $key = (string) $key;
        if (strpos($key, 'attribute_') === 0) {
            $name = sanitize_title(substr($key, strlen('attribute_')));
            return $name === '' ? null : 'attribute_' . $name;
        }
        $key = sanitize_key($key);
        return $key === '' ? null : $key;
    }


    public function new_selection_instance(Stakko_Bundle_Request $request, $group_index, $pid, $item_id, $set_index, $child_product)
    {
        $instance = [
            'item_id' => $item_id,
            'personalization_data' => [],
            'extra_units' => 0,
            'extra_units_info' => null,
        ];
        return apply_filters('stakko_selection_instance', $instance, $request, $group_index, $pid, $set_index, $child_product);
    }

    // SICUREZZA: i product ID arrivano dal client; ogni selezione deve appartenere alla lista prodotti del gruppo.
    public function add_invalid_selection_error(Stakko_Bundle_Request $request, $group_config)
    {
        /* translators: %s: group title. */
        $request->add_error(sprintf(__('Invalid selection for the group "%s".', 'stakko-bundle'), $group_config['title'] ?? ''));
    }

    // SICUREZZA: le regole del gruppo valgono anche lato server (stessi controlli di getGroupIssue() in frontend.js)
    private function validate_group_rules(Stakko_Bundle_Request $request, $group_config, $selected_count)
    {
        $mode = $group_config['selection_mode'] ?? 'multiple';
        $is_required = ($group_config['is_required'] ?? 'no') === 'yes';
        if ($selected_count === 0 && !$is_required) {
            return;
        }
        $message = '';
        if ('multiple' === $mode) {
            $min = absint($group_config['min_qty'] ?? 0);
            $max = absint($group_config['max_qty'] ?? 0);
            if ($selected_count < $min) {
                $message = $min === 1
                    ? __('Choose at least one product.', 'stakko-bundle')
                    : /* translators: 1: minimum number of products, 2: number of products chosen. */ sprintf(_n('Choose at least %1$d products (you chose %2$d).', 'Choose at least %1$d products (you chose %2$d).', $selected_count, 'stakko-bundle'), $min, $selected_count);
            }
            elseif ($max !== 0 && $selected_count > $max) {
                /* translators: 1: maximum number of products, 2: number of products chosen. */
                $message = sprintf(_n('You can choose up to %1$d product (you chose %2$d).', 'You can choose up to %1$d products (you chose %2$d).', $max, 'stakko-bundle'), $max, $selected_count);
            }
        }
        /** Regole di un gruppo con un'altra modalità: restituire il messaggio d'errore, o '' se va bene. */
        $message = (string) apply_filters('stakko_group_rules_message', $message, $group_config, $selected_count);
        if ($message !== '') {
            /* translators: 1: group title, 2: what is wrong with the selection. */
            $request->add_error(sprintf(__('Group "%1$s": %2$s', 'stakko-bundle'), $group_config['title'] ?? '', $message));
        }
    }

    /**
     * Pezzi che finiscono nel carrello scegliendo un prodotto (1, oppure la quantità predefinita del modulo quantità).
     * Lo usano prezzo, scorte, righe separate e il template (badge "2x" e totale nella pagina).
     */
    public static function item_quantity_multiplier($group_config, $lookup_id)
    {
        return max(1, absint(apply_filters('stakko_item_quantity_multiplier', 1, $group_config, $lookup_id)));
    }

    /**
     * Verifica che ogni prodotto scelto sia disponibile e in quantità sufficiente.
     * La quantità tiene conto della "quantità predefinita" (badge 2x) e dello stesso
     * prodotto scelto in più gruppi. Gli articoli in arretrato restano ordinabili.
     */
    private function get_bundle_stock_errors($final_selections, $bundle_groups)
    {
        $needed = [];
        foreach ($final_selections as $group_idx => $group_selections) {
            $group_config = $bundle_groups[$group_idx] ?? [];
            foreach ($group_selections as $selection) {
                $item = wc_get_product($selection['item_id']);
                if (!$item)
                    continue;
                $lookup_id = $item->is_type('variation') ? $item->get_parent_id() : $item->get_id();
                $multiplier = self::item_quantity_multiplier($group_config, $lookup_id);
                $needed[$item->get_id()] = ($needed[$item->get_id()] ?? 0) + $multiplier;
            }
        }

        $errors = [];
        foreach ($needed as $item_id => $qty) {
            $item = wc_get_product($item_id);
            if (!$item)
                continue;
            if (!$item->is_in_stock()) {
                /* translators: %s: product name. */
                $errors[] = sprintf(__('"%s" is currently unavailable: remove it from the bundle and choose another product.', 'stakko-bundle'), $item->get_name());
            }
            elseif (!$item->has_enough_stock($qty)) {
                /* translators: 1: product name, 2: quantity needed, 3: quantity left in stock. */
                $errors[] = sprintf(__('Not enough stock for "%1$s": %2$d needed, %3$s left.', 'stakko-bundle'), $item->get_name(), $qty, wc_format_stock_quantity_for_display($item->get_stock_quantity(), $item));
            }
        }
        return $errors;
    }

    /**
     * Gli errori di WC()->cart->add_to_cart() finiscono nelle notice di sessione:
     * le riportiamo nella risposta AJAX e le togliamo, altrimenti ricomparirebbero alla pagina successiva.
     */
    public function collect_cart_error_notices($fallback)
    {
        $messages = [];
        foreach (wc_get_notices('error') as $notice) {
            $text = is_array($notice) ? ($notice['notice'] ?? '') : $notice;
            $text = trim(wp_strip_all_tags((string)$text));
            if ($text !== '')
                $messages[] = $text;
        }
        wc_clear_notices();
        return !empty($messages) ? array_values(array_unique($messages)) : [$fallback];
    }

    public function find_variation_id_from_attributes($product_id, $posted_attributes, &$errors_ref = null)
    {
        $product = wc_get_product($product_id);
        if (!$product || !$product->is_type('variable'))
            return 0;
        $posted_attributes = is_array($posted_attributes) ? $posted_attributes : [];
        // Solo gli attributi delle varianti di questo prodotto, ognuno con uno dei suoi valori: altre chiavi
        // o valori inventati non arrivano a WooCommerce
        $attributes_to_match = [];
        $invalid_value = false;
        foreach ($product->get_variation_attributes() as $attribute_name => $options) {
            $full_attribute_key = 'attribute_' . sanitize_title($attribute_name);
            $value = isset($posted_attributes[$full_attribute_key]) ? (string) $posted_attributes[$full_attribute_key] : '';
            if ('' !== $value) {
                if (in_array($value, array_map('strval', (array) $options), true)) {
                    $attributes_to_match[$full_attribute_key] = $value;
                } else {
                    $invalid_value = true;
                }
            }
            if (!isset($attributes_to_match[$full_attribute_key]) && !$invalid_value) {
                if (is_array($errors_ref)) {
                    /* translators: 1: product name, 2: attribute name (for example Size). */
                    $error_message = sprintf(__('Incomplete selection for "%1$s". Please choose an option for "%2$s".', 'stakko-bundle'), $product->get_name(), wc_attribute_label($attribute_name));
                    if (!in_array($error_message, $errors_ref))
                        $errors_ref[] = $error_message;
                }
                return 0;
            }
        }
        $data_store = WC_Data_Store::load('product');
        $variation_id = $invalid_value ? 0 : $data_store->find_matching_product_variation($product, $attributes_to_match);
        if (!$variation_id) {
            if (is_array($errors_ref)) {
                /* translators: %s: product name. */
                $error_message = sprintf(__('The option combination chosen for "%s" is not available or not valid.', 'stakko-bundle'), $product->get_name());
                if (!in_array($error_message, $errors_ref))
                    $errors_ref[] = $error_message;
            }
            return 0;
        }
        return $variation_id;
    }
}
