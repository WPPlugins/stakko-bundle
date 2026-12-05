<?php
/*
 * includes/plugin/trait-stakko-groups.php
 * Dati dei gruppi: pulizia, lettura, export/import CSV di WooCommerce.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Stakko_Groups
{
    /**
     * Normalizza e sanitizza i gruppi del bundle, da qualunque fonte arrivino:
     * form admin, JSON incollato nell'import, CSV/REST di WooCommerce.
     */
    public static function sanitize_groups($groups)
    {
        if (!is_array($groups)) {
            return [];
        }
        // Checkbox del form (valore "yes", assente se non spuntata) e valori "yes"/"no" del JSON
        $flag = function ($value) {
            return in_array($value, ['yes', 'on', '1', 1, true], true) ? 'yes' : 'no';
        };
        $modes = ['single', 'multiple', 'quantity', 'multiple_quantity'];

        $clean = [];
        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            $personalization_fields = [];
            foreach ((array) ($group['personalization_fields'] ?? []) as $field) {
                if (is_array($field)) {
                    $personalization_fields[] = ['label' => sanitize_text_field($field['label'] ?? ''), 'required' => $flag($field['required'] ?? 'no'), 'type' => 'text'];
                }
            }
            $products_settings = [];
            foreach ((array) ($group['products_settings'] ?? []) as $pid => $settings) {
                if (!is_array($settings) || !absint($pid)) {
                    continue;
                }
                $products_settings[absint($pid)] = [
                    'min_qty' => absint($settings['min_qty'] ?? 1),
                    'step' => absint($settings['step'] ?? 1),
                    'default_qty' => absint($settings['default_qty'] ?? 1),
                    'price' => wc_format_decimal($settings['price'] ?? ''),
                    'extra_unit_price' => wc_format_decimal($settings['extra_unit_price'] ?? ''),
                    'extra_unit_label' => sanitize_text_field($settings['extra_unit_label'] ?? ''),
                ];
            }
            $selection_mode = $group['selection_mode'] ?? 'multiple';
            $clean_group = [
                'title' => sanitize_text_field($group['title'] ?? ''),
                'products' => array_values(array_filter(array_map('absint', (array) ($group['products'] ?? [])))),
                'selection_mode' => in_array($selection_mode, $modes, true) ? $selection_mode : 'multiple',
                'min_qty' => absint($group['min_qty'] ?? 1),
                'max_qty' => absint($group['max_qty'] ?? 0),
                'total_qty' => absint($group['total_qty'] ?? 1),
                'is_required' => $flag($group['is_required'] ?? 'no'),
                'personalization_enabled' => $flag($group['personalization_enabled'] ?? 'no'),
                'personalization_fields' => $personalization_fields,
                'products_settings' => $products_settings,
                'price_override' => wc_format_decimal($group['price_override'] ?? ''),
                'show_price_behavior' => sanitize_text_field($group['show_price_behavior'] ?? 'default'),
                // Colonne della griglia per il gruppo: '' = come il bundle
                'grid_columns' => in_array((string) ($group['grid_columns'] ?? ''), ['auto', '1', '2', '3', '4'], true) ? (string) $group['grid_columns'] : '',
            ];
            // Mappa SKU/slug dell'export: serve a get_bundle_groups() per ritrovare i prodotti su un altro sito
            if (!empty($group['products_export_map']) && is_array($group['products_export_map'])) {
                $export_map = [];
                foreach ($group['products_export_map'] as $pid => $info) {
                    if (is_array($info) && absint($pid)) {
                        $export_map[absint($pid)] = [
                            'sku' => sanitize_text_field($info['sku'] ?? ''),
                            'slug' => sanitize_title($info['slug'] ?? ''),
                            'name' => sanitize_text_field($info['name'] ?? ''),
                        ];
                    }
                }
                $clean_group['products_export_map'] = $export_map;
            }
            $clean[] = $clean_group;
        }
        return $clean;
    }


    /** Modalità di scelta disponibili: singola e multipla; la Pro aggiunge quelle a quantità (filtro stakko_selection_modes). */
    public static function get_selection_modes()
    {
        return (array) apply_filters('stakko_selection_modes', ['single', 'multiple']);
    }


    /**
     * Campi del gruppo che l'editor del gratuito invia. Gli altri appartengono alle funzioni Pro: senza la Pro
     * l'editor li rimanda in un campo nascosto (stakko_pro_data) e restore_pro_group_data() li rimette al salvataggio.
     */
    private static function base_group_keys()
    {
        return ['title', 'products', 'is_required', 'min_qty', 'max_qty', 'products_export_map'];
    }


    /** Senza la Pro, salvare dall'editor conserva i dati Pro dei gruppi (la Pro restituisce false: i suoi campi sono nell'editor). */
    public static function preserve_pro_group_data()
    {
        return (bool) apply_filters('stakko_preserve_pro_group_data', true);
    }


    /** Dati Pro di un gruppo salvato (compresa la modalità), da rimandare con l'editor del gratuito. */
    public static function get_pro_group_data(array $group)
    {
        return array_diff_key($group, array_flip(self::base_group_keys()));
    }


    /**
     * Salvataggio dall'editor senza la Pro: rimette nei gruppi inviati i dati Pro del campo nascosto stakko_pro_data.
     * Solo i campi che l'editor non ha inviato; la modalità Pro torna se il gruppo è rimasto "multiple" (come
     * l'editor la mostra), e le impostazioni per prodotto restano solo per i prodotti ancora nel gruppo.
     * I valori passano poi da sanitize_groups() come tutti gli altri.
     */
    public static function restore_pro_group_data($groups)
    {
        if (!is_array($groups)) {
            return $groups;
        }
        foreach ($groups as &$group) {
            if (!is_array($group) || !isset($group['stakko_pro_data'])) {
                continue;
            }
            $pro_data = json_decode((string) $group['stakko_pro_data'], true);
            unset($group['stakko_pro_data']);
            if (!is_array($pro_data)) {
                continue;
            }
            $pro_mode = (string) ($pro_data['selection_mode'] ?? '');
            unset($pro_data['selection_mode']);
            if ($pro_mode !== '' && !in_array($pro_mode, self::get_selection_modes(), true) && ($group['selection_mode'] ?? '') === 'multiple') {
                $group['selection_mode'] = $pro_mode;
            }
            if (isset($pro_data['products_settings']) && is_array($pro_data['products_settings'])) {
                $products = array_map('absint', (array) ($group['products'] ?? []));
                $pro_data['products_settings'] = array_intersect_key($pro_data['products_settings'], array_flip($products));
            }
            $group += $pro_data;
        }
        unset($group);
        return $groups;
    }


    /** Gruppi come li usa il negozio: una modalità non disponibile (a quantità senza la Pro) vale come scelta multipla. */
    private static function apply_available_modes(array $groups)
    {
        $modes = self::get_selection_modes();
        foreach ($groups as &$group) {
            if (is_array($group) && !in_array($group['selection_mode'] ?? 'multiple', $modes, true)) {
                $group['selection_mode'] = 'multiple';
            }
        }
        unset($group);
        return $groups;
    }


    /**
     * Gruppi del bundle. $stored = true li restituisce come salvati, anche con modalità non disponibili (editor);
     * altrimenti come li usa il negozio (vedi apply_available_modes()).
     */
    public static function get_bundle_groups($product_id, $stored = false)
    {
        $raw = get_post_meta($product_id, '_stakko_groups', true);
        if (empty($raw)) {
            return [];
        }
        if (is_string($raw)) {
            // Niente oggetti: il valore può arrivare da CSV/REST di terzi (PHP Object Injection)
            $unserialized = is_serialized($raw) ? @unserialize($raw, ['allowed_classes' => false]) : false;
            if (is_array($unserialized)) {
                $raw = $unserialized;
            } else {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $raw = $decoded;
                } else {
                    $decoded_slashed = json_decode( wp_unslash($raw), true );
                    if (is_array($decoded_slashed)) {
                        $raw = $decoded_slashed;
                    }
                }
            }
            if (is_array($raw)) {
                $raw = self::sanitize_groups($raw);
                update_post_meta($product_id, '_stakko_groups', wp_slash($raw));
            }
        }
        if (!is_array($raw)) {
            return [];
        }

        // Risolve eventuali ID prodotti su siti di staging tramite SKU o slug se salvati nell'esportazione
        $needs_resave = false;
        foreach ($raw as $g_idx => &$group) {
            if (!empty($group['products']) && is_array($group['products'])) {
                $resolved_products = [];
                $new_settings = $group['products_settings'] ?? [];
                foreach ($group['products'] as $idx => $p_id) {
                    $p_id = intval($p_id);
                    $prod_obj = $p_id > 0 ? wc_get_product($p_id) : false;
                    // Se l'ID non esiste o appartiene a un altro prodotto su staging, prova tramite metadati esportati (SKU / slug)
                    if (!$prod_obj && !empty($group['products_export_map'][$p_id])) {
                        $map = $group['products_export_map'][$p_id];
                        $found_id = 0;
                        if (!empty($map['sku'])) {
                            $found_id = wc_get_product_id_by_sku($map['sku']);
                        }
                        if (!$found_id && !empty($map['slug'])) {
                            $post_obj = get_page_by_path($map['slug'], OBJECT, 'product');
                            if ($post_obj) {
                                $found_id = $post_obj->ID;
                            }
                        }
                        if ($found_id > 0) {
                            $resolved_products[] = $found_id;
                            if (isset($new_settings[$p_id]) && !isset($new_settings[$found_id])) {
                                $new_settings[$found_id] = $new_settings[$p_id];
                            }
                            $needs_resave = true;
                            continue;
                        }
                    }
                    $resolved_products[] = $p_id;
                }
                $group['products'] = $resolved_products;
                $group['products_settings'] = $new_settings;
            }
        }
        unset($group);

        if ($needs_resave) {
            update_post_meta($product_id, '_stakko_groups', $raw);
        }

        return $stored ? $raw : self::apply_available_modes($raw);
    }


    public function export_bundle_meta_value($meta_value, $meta, $product, $row)
    {
        if (isset($meta->key) && $meta->key === '_stakko_groups' && is_array($meta_value)) {
            foreach ($meta_value as &$group) {
                if (!empty($group['products']) && is_array($group['products'])) {
                    $export_map = [];
                    foreach ($group['products'] as $pid) {
                        $child = wc_get_product($pid);
                        if ($child) {
                            $export_map[$pid] = [
                                'sku' => $child->get_sku(),
                                'slug' => $child->get_slug(),
                                'name' => $child->get_name(),
                            ];
                        }
                    }
                    $group['products_export_map'] = $export_map;
                }
            }
            unset($group);
            return wp_json_encode($meta_value);
        }
        return $meta_value;
    }


    public function import_bundle_meta_value($product, $data)
    {
        if ($product && is_a($product, 'WC_Product')) {
            self::get_bundle_groups($product->get_id());
        }
    }
}
