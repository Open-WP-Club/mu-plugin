<?php

/**
 * WooCommerce order auto-complete for virtual / downloadable products
 *
 * Plugin name:       WooCommerce Order Auto-Complete
 * Plugin URI:        https://openwpclub.com
 * Description:       Automatically transitions orders containing only virtual or downloadable products from 'processing' to 'completed' immediately after payment. Eliminates manual order management for digital-goods stores.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.1
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       wc-order-auto-complete
 */

defined('ABSPATH') or die();

// "processing" is reached by online payments and by offline gateways (BACS, COD, cheque) alike.
add_action(
    'woocommerce_order_status_processing',
    static function (int $order_id) {
        $order = wc_get_order($order_id);
        if (!$order || !$order->is_paid() && !apply_filters('mu_wc_auto_complete_unpaid', false, $order)) {
            return;
        }

        foreach ($order->get_items() as $item) {
            /** @var WC_Order_Item_Product $item */
            $product = $item->get_product();

            if (!$product || (!$product->is_virtual() && !$product->is_downloadable())) {
                return; // Physical item found — do not auto-complete
            }
        }

        $order->update_status(
            'completed',
            __('Order auto-completed: all items are virtual/downloadable.', 'wc-order-auto-complete')
        );
    },
    10,
    1
);
