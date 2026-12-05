<?php
/*
 * uninstall.php
 * Eliminazione del plugin: toglie le impostazioni di Stakko (opzioni stakko_* e la scelta "Non mostrare più"
 * dell'avviso). I prodotti bundle e gli ordini restano.
 * Gratuito e Pro usano gli stessi dati: se è installata l'altra versione (per esempio si elimina il gratuito
 * dopo essere passati alla Pro), non si tocca niente.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (!function_exists('get_plugins')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
foreach (array_keys(get_plugins()) as $stakko_plugin_file) {
    if ($stakko_plugin_file !== WP_UNINSTALL_PLUGIN && basename($stakko_plugin_file) === 'stakko-bundle.php') {
        return;
    }
}

/** Toglie le opzioni di Stakko dal sito corrente. */
function stakko_uninstall_site_options()
{
    $options = [
        // Impostazioni generali
        'stakko_style_mode',
        'stakko_display_position',
        'stakko_header_style',
        'stakko_items_layout',
        'stakko_grid_columns',
        'stakko_summary_position',
        'stakko_hide_override_price',
        'stakko_unavailable_message',
        // Versione dei dati e migrazione dal vecchio plugin (solo Pro)
        'stakko_db_version',
        'stakko_legacy_migrating',
        'stakko_legacy_report',
        'stakko_legacy_notice_migrated',
        'stakko_legacy_notice_deactivated',
        // Licenza (solo Pro, pro/license): chiave e ultimo stato
        'stakko_pro_license',
    ];
    foreach ($options as $option) {
        delete_option($option);
    }
    delete_transient('stakko_pro_update_info');
    delete_transient('stakko_pro_product_info');
    wp_clear_scheduled_hook('stakko_pro_license_check');
}

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $stakko_site_id) {
        switch_to_blog($stakko_site_id);
        stakko_uninstall_site_options();
        restore_current_blog();
    }
} else {
    stakko_uninstall_site_options();
}

// Avviso "Stakko Pro" chiuso: meta degli utenti (tabella comune a tutta la rete)
delete_metadata('user', 0, 'stakko_pro_notice_dismissed', '', true);
