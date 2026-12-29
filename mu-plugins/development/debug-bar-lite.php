<?php

/**
 * Lightweight performance readout in the admin bar
 *
 * Plugin name:       Debug Bar Lite
 * Plugin URI:        https://openwpclub.com
 * Description:       Shows page generation time, database query count and peak memory in the admin bar for administrators on non-production environments (or when MU_DEBUG_BAR is true). No extra queries, no JavaScript, no external requests.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       debug-bar-lite
 */

defined('ABSPATH') or die();

function mu_debug_bar_enabled(): bool
{
    if (!current_user_can('manage_options')) {
        return false;
    }

    return (bool) mu_config('debug_bar', 'production' !== wp_get_environment_type());
}

add_action(
    'admin_bar_menu',
    static function (WP_Admin_Bar $bar) {
        if (!mu_debug_bar_enabled()) {
            return;
        }

        // The bar is built late in the request, so these numbers are close to the final ones.
        $time    = timer_stop(0, 3);
        $queries = get_num_queries();
        $memory  = size_format(memory_get_peak_usage(true), 1);

        $bar->add_node([
            'id'    => 'mu-debug-bar',
            'title' => esc_html(sprintf('%ss · %d q · %s', $time, $queries, $memory)),
            'meta'  => ['title' => 'Page time · database queries · peak memory'],
        ]);
    },
    PHP_INT_MAX
);
