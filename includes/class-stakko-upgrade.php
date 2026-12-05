<?php
/*
 * includes/class-stakko-upgrade.php
 * Solo gratuito: pagina "Stakko Pro" (WooCommerce → Stakko Pro) e un avviso che si chiude una volta per tutte.
 * Con Stakko Pro attiva non fa nulla.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Stakko_Upgrade
{
    /** Pagina di Stakko Pro sul sito di Nero Digitale. */
    const PRO_URL = 'https://nerodigitale.it';
    /** Meta dell'utente: avviso chiuso. */
    const DISMISSED_META = 'stakko_pro_notice_dismissed';

    public static function init()
    {
        if (class_exists('Stakko_Pro', false)) {
            return;
        }
        add_action('admin_menu', [__CLASS__, 'add_page'], 20);
        add_action('admin_init', [__CLASS__, 'handle_dismiss']);
        add_action('admin_notices', [__CLASS__, 'render_notice']);
    }

    public static function add_page()
    {
        // Subito dopo "Impostazioni Bundle" nel menu WooCommerce
        global $submenu;
        $position = null;
        foreach (array_values($submenu['woocommerce'] ?? []) as $index => $item) {
            if (($item[2] ?? '') === 'stakko-settings') {
                $position = $index + 1;
            }
        }
        add_submenu_page('woocommerce', __('Stakko Pro', 'stakko-bundle'), __('Stakko Pro', 'stakko-bundle'), 'manage_woocommerce', 'stakko-pro', [__CLASS__, 'render_page'], $position);
    }

    /** Funzioni della Pro, per area: [titolo dell'area, [funzioni]]. */
    private static function features()
    {
        return [
            [__('Groups', 'stakko-bundle'), [
                __('Quantity modes: the customer sets how many pieces of each product, up to an exact total or between a minimum and a maximum.', 'stakko-bundle'),
                __('Step and default quantity for each product.', 'stakko-bundle'),
            ]],
            [__('Prices', 'stakko-bundle'), [
                __('Percentage or fixed discount on the calculated price.', 'stakko-bundle'),
                __('A price for a product or for a whole group, valid only inside the bundle.', 'stakko-bundle'),
                __('Paid extra units, with your own label.', 'stakko-bundle'),
                __('A short label below the total price.', 'stakko-bundle'),
            ]],
            [__('Products', 'stakko-bundle'), [
                __('Personalisation fields for each chosen product, optional or required.', 'stakko-bundle'),
            ]],
            [__('Cart', 'stakko-bundle'), [
                __('Bundle products on separate cart lines, grouped in a frame, editable and removable as a whole.', 'stakko-bundle'),
                __('Shipping calculated on the bundle, and coupons applied to the whole bundle.', 'stakko-bundle'),
            ]],
            [__('Layout', 'stakko-bundle'), [
                __('Grid view, with a number of columns for each group.', 'stakko-bundle'),
                __('Full-width Hero header and summary position (bottom, fixed bar at the bottom or at the top).', 'stakko-bundle'),
                __('Modern style, and a different layout for each bundle.', 'stakko-bundle'),
            ]],
            [__('Management', 'stakko-bundle'), [
                __('Copy the groups of a bundle to another site.', 'stakko-bundle'),
                __('Direct support from Nero Digitale.', 'stakko-bundle'),
            ]],
        ];
    }

    public static function render_page()
    {
        $box = 'background: #fff; padding: 20px; border: 1px solid #ccd0d4; box-shadow: 0 1px 4px rgba(0,0,0,0.05); margin-top: 20px; max-width: 1000px;';
?>
<div class="wrap">
    <h1><?php esc_html_e('Stakko Pro', 'stakko-bundle'); ?></h1>
    <div style="<?php echo esc_attr($box); ?>">
        <p><?php esc_html_e('Stakko Pro is the complete version of Stakko. It replaces this plugin and uses the same data: your bundles, settings and orders stay as they are.', 'stakko-bundle'); ?></p>
        <?php foreach (self::features() as $area) : ?>
        <h3><?php echo esc_html($area[0]); ?></h3>
        <ul style="list-style: disc; padding-left: 20px;">
            <?php foreach ($area[1] as $feature) : ?>
            <li><?php echo esc_html($feature); ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endforeach; ?>
        <p><a class="button button-primary" href="<?php echo esc_url(self::PRO_URL); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Discover Stakko Pro', 'stakko-bundle'); ?></a></p>
        <p class="description"><?php esc_html_e('When you activate Stakko Pro, this plugin is deactivated automatically.', 'stakko-bundle'); ?></p>
    </div>
</div>
<?php
    }

    /** Link "Non mostrare più": salva la scelta per l'utente e torna alla pagina di prima. */
    public static function handle_dismiss()
    {
        if (empty($_GET['stakko_dismiss_pro_notice'])) {
            return;
        }
        check_admin_referer('stakko_dismiss_pro_notice');
        update_user_meta(get_current_user_id(), self::DISMISSED_META, 1);
        wp_safe_redirect(remove_query_arg(['stakko_dismiss_pro_notice', '_wpnonce']));
        exit;
    }

    /** Avviso nella pagina Plugin e nelle pagine di Stakko, finché l'utente non lo chiude. */
    public static function render_notice()
    {
        if (!current_user_can('manage_woocommerce') || get_user_meta(get_current_user_id(), self::DISMISSED_META, true)) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $screens = ['plugins', 'woocommerce_page_stakko-settings'];
        if (!$screen || !in_array($screen->id, $screens, true)) {
            return;
        }
        $dismiss_url = wp_nonce_url(add_query_arg('stakko_dismiss_pro_notice', '1'), 'stakko_dismiss_pro_notice');
?>
<div class="notice notice-info">
    <p>
        <?php esc_html_e('Stakko Pro adds quantity modes, price rules, personalisation fields, separate cart items and more layouts.', 'stakko-bundle'); ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page=stakko-pro')); ?>"><?php esc_html_e('Discover Stakko Pro', 'stakko-bundle'); ?></a>
        &nbsp;|&nbsp;
        <a href="<?php echo esc_url($dismiss_url); ?>"><?php esc_html_e('Don\'t show again', 'stakko-bundle'); ?></a>
    </p>
</div>
<?php
    }
}
