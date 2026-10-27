<?php

/**
 * Alert on inconsistent stock data
 *
 * Plugin name:       WooCommerce Stock Sync Alert
 * Plugin URI:        https://openwpclub.com
 * Description:       Daily check that finds managed-stock products with negative quantity, or with a status that contradicts the quantity (in stock at 0, out of stock above 0) - the typical symptom of a failed ERP/marketplace sync. Sends an alert listing up to 20 products and never edits stock.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       wc-stock-sync-alert
 */

defined('ABSPATH') or die();

const MU_WC_STOCK_REPORT_OPTION = 'mu_wc_stock_sync_report';

add_action(
    'init',
    static function () {
        if (class_exists('WooCommerce') && !wp_next_scheduled('mu_wc_stock_sync_check')) {
            wp_schedule_event(time() + 3 * HOUR_IN_SECONDS, 'daily', 'mu_wc_stock_sync_check');
        }
    },
    10,
    0
);

add_action(
    'mu_wc_stock_sync_check',
    static function () {
        global $wpdb;

        // Uses postmeta, which WooCommerce keeps in sync for products even with HPOS enabled.
        $rows = $wpdb->get_results(
            "SELECT p.ID, p.post_title, qty.meta_value AS qty, status.meta_value AS stock_status
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} manage ON manage.post_id = p.ID AND manage.meta_key = '_manage_stock' AND manage.meta_value = 'yes'
             INNER JOIN {$wpdb->postmeta} qty ON qty.post_id = p.ID AND qty.meta_key = '_stock'
             INNER JOIN {$wpdb->postmeta} status ON status.post_id = p.ID AND status.meta_key = '_stock_status'
             WHERE p.post_type IN ('product', 'product_variation') AND p.post_status IN ('publish', 'private')
               AND (
                    CAST(qty.meta_value AS SIGNED) < 0
                 OR (CAST(qty.meta_value AS SIGNED) <= 0 AND status.meta_value = 'instock')
                 OR (CAST(qty.meta_value AS SIGNED) > 0 AND status.meta_value = 'outofstock')
               )
             LIMIT 200"
        );

        $items = [];
        foreach ((array) $rows as $row) {
            $items[] = sprintf('#%d %s: qty %d, status %s', $row->ID, wp_strip_all_tags($row->post_title), (int) $row->qty, $row->stock_status);
        }

        update_option(MU_WC_STOCK_REPORT_OPTION, ['time' => time(), 'count' => count($items), 'sample' => array_slice($items, 0, 20)], false);

        if ($items) {
            mu_alert(
                'WooCommerce stock data is inconsistent',
                count($items) . " product(s) have contradictory stock data:\n\n" . implode("\n", array_slice($items, 0, 20)),
                'stock-sync-' . md5(implode('|', $items)),
                DAY_IN_SECONDS * 3
            );
        }
    },
    10,
    0
);

add_filter(
    'mu_operations_alerts',
    static function ($alerts) {
        $report = get_option(MU_WC_STOCK_REPORT_OPTION, []);
        if (!empty($report['count'])) {
            $alerts['stock_sync'] = (int) $report['count'] . ' WooCommerce product(s) with inconsistent stock';
        }
        return $alerts;
    }
);
