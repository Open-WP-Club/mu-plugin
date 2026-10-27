<?php

/**
 * Rate-limit checkout abuse and card-testing bots
 *
 * Plugin name:       WooCommerce Card Testing Protection
 * Plugin URI:        https://openwpclub.com
 * Description:       Stops card-testing bots by limiting checkout attempts and failed payments per IP (classic and block checkout/Store API). After 8 attempts in 10 minutes or 3 failed payments in an hour an IP is blocked for an hour, an alert is sent, and the events appear in the Operations Center. Thresholds: MU_CARD_TEST_ATTEMPTS, MU_CARD_TEST_FAILURES, MU_CARD_TEST_BLOCK_SECONDS.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       wc-card-testing-protection
 */

defined('ABSPATH') or die();

const MU_CARD_TESTING_EVENTS_OPTION = 'mu_card_testing_events';

function mu_card_testing_event(string $event, string $ip): void
{
    $events   = get_option(MU_CARD_TESTING_EVENTS_OPTION, []);
    $events   = is_array($events) ? $events : [];
    $events[] = ['time' => time(), 'event' => $event, 'message' => mu_anonymize_ip($ip)];

    update_option(MU_CARD_TESTING_EVENTS_OPTION, array_slice($events, -100), false);
}

function mu_card_testing_blocked(string $ip): bool
{
    return false !== get_transient('mu_cardblock_' . md5($ip));
}

function mu_card_testing_block(string $ip, string $reason): void
{
    $duration = (int) mu_config('card_test_block_seconds', HOUR_IN_SECONDS);
    set_transient('mu_cardblock_' . md5($ip), 1, $duration);

    mu_card_testing_event('blocked_' . $reason, $ip);
    mu_alert(
        'Possible card-testing attack blocked',
        sprintf("IP %s was blocked from checkout for %d minutes (%s).", mu_anonymize_ip($ip), (int) ($duration / MINUTE_IN_SECONDS), $reason),
        'cardtest-' . md5($ip),
        HOUR_IN_SECONDS
    );
}

function mu_card_testing_exempt(): bool
{
    return current_user_can('manage_woocommerce') || (bool) apply_filters('mu_card_testing_exempt', false, mu_get_client_ip());
}

/**
 * Count one checkout attempt and decide whether it may continue.
 */
function mu_card_testing_allow_attempt(): bool
{
    $ip = mu_get_client_ip();

    if (mu_card_testing_exempt()) {
        return true;
    }

    if (mu_card_testing_blocked($ip)) {
        return false;
    }

    $attempts = mu_rate_limit_hit('card_attempts', $ip, 10 * MINUTE_IN_SECONDS);
    if ($attempts > (int) mu_config('card_test_attempts', 8)) {
        mu_card_testing_block($ip, 'attempts');
        return false;
    }

    return true;
}

// Classic checkout.
add_action(
    'woocommerce_checkout_process',
    static function () {
        if (!mu_card_testing_allow_attempt() && function_exists('wc_add_notice')) {
            wc_add_notice(__('Too many checkout attempts. Please try again later.', 'wc-card-testing-protection'), 'error');
        }
    }
);

// Checkout block (Store API).
add_filter(
    'rest_pre_dispatch',
    static function ($result, $server, $request) {
        if ('POST' === $request->get_method() && 0 === strpos($request->get_route(), '/wc/store/v1/checkout') && !mu_card_testing_allow_attempt()) {
            return new WP_Error('mu_checkout_rate_limited', __('Too many checkout attempts. Please try again later.', 'wc-card-testing-protection'), ['status' => 429]);
        }

        return $result;
    },
    5,
    3
);

// Failed payments are the strongest signal.
add_action(
    'woocommerce_order_status_failed',
    static function ($order_id) {
        $order = wc_get_order($order_id);
        $ip    = $order ? (string) $order->get_customer_ip_address() : '';
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = mu_get_client_ip();
        }

        $failures = mu_rate_limit_hit('card_failures', $ip, HOUR_IN_SECONDS);
        mu_card_testing_event('payment_failed', $ip);

        if ($failures >= (int) mu_config('card_test_failures', 3) && !mu_card_testing_blocked($ip)) {
            mu_card_testing_block($ip, 'failed_payments');
        }
    }
);

add_filter(
    'mu_operations_log_sources',
    static function ($sources) {
        $sources['card_testing'] = ['label' => 'Card-testing protection', 'option' => MU_CARD_TESTING_EVENTS_OPTION];
        return $sources;
    }
);
