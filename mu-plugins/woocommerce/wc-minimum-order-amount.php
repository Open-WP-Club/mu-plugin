<?php

/**
 * Require a minimum cart total at checkout
 *
 * Plugin name:       WooCommerce Minimum Order Amount
 * Plugin URI:        https://openwpclub.com
 * Description:       Blocks checkout below a minimum cart subtotal set with MU_WC_MIN_ORDER (store currency). Does nothing when the constant is not defined. Works with the classic cart/checkout and shows a clear notice.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       wc-minimum-order-amount
 */

defined('ABSPATH') or die();

function mu_wc_min_order_amount(): float
{
    return (float) mu_config('wc_min_order', 0);
}

function mu_wc_min_order_shortfall(): float
{
    $min = mu_wc_min_order_amount();
    if ($min <= 0 || !function_exists('WC') || !WC()->cart) {
        return 0.0;
    }

    $total = (float) WC()->cart->get_displayed_subtotal();

    return max(0.0, $min - $total);
}

function mu_wc_min_order_message(): string
{
    return sprintf(
        /* translators: 1: minimum amount, 2: missing amount */
        __('The minimum order is %1$s. Add %2$s more to continue.', 'wc-minimum-order-amount'),
        wp_strip_all_tags(wc_price(mu_wc_min_order_amount())),
        wp_strip_all_tags(wc_price(mu_wc_min_order_shortfall()))
    );
}

add_action('woocommerce_checkout_process', static function () {
    if (mu_wc_min_order_shortfall() > 0) {
        wc_add_notice(mu_wc_min_order_message(), 'error');
    }
});

add_action('woocommerce_before_cart', static function () {
    if (mu_wc_min_order_shortfall() > 0) {
        wc_print_notice(mu_wc_min_order_message(), 'notice');
    }
});

// Block checkout / Store API
add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
    if ('POST' === $request->get_method() && 0 === strpos($request->get_route(), '/wc/store/v1/checkout')) {
        if (function_exists('wc_load_cart') && !WC()->cart) {
            wc_load_cart();
        }
        if (mu_wc_min_order_shortfall() > 0) {
            return new WP_Error('mu_min_order', mu_wc_min_order_message(), ['status' => 400]);
        }
    }

    return $result;
}, 6, 3);
