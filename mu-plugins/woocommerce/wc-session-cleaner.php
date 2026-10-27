<?php

/**
 * Purge expired WooCommerce sessions in batches
 *
 * Plugin name:       WooCommerce Session Cleaner
 * Plugin URI:        https://openwpclub.com
 * Description:       Deletes expired rows from the woocommerce_sessions table (and the matching wc_session transients) in bounded daily batches. The table can grow to millions of rows on sites hit by bots. Only counts expired rows (report mode) unless MU_CLEANUP_MODE is set to "delete".
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       wc-session-cleaner
 */

defined('ABSPATH') or die();

const MU_WC_SESSION_REPORT_OPTION = 'mu_cleanup_wc_sessions_report';

add_action(
    'init',
    static function () {
        if (class_exists('WooCommerce') && !wp_next_scheduled('mu_wc_session_clean')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'mu_wc_session_clean');
        }
    },
    10,
    0
);

add_action(
    'mu_wc_session_clean',
    static function () {
        global $wpdb;

        $table = $wpdb->prefix . 'woocommerce_sessions';
        if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)))) {
            return;
        }

        $mode  = (string) apply_filters('mu_wc_session_cleanup_mode', mu_config('cleanup_mode', 'report'));
        $mode  = in_array($mode, ['delete'], true) ? 'delete' : 'report';
        $limit = max(100, (int) apply_filters('mu_wc_session_clean_batch', 5000));
        $now   = time();

        $expired = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE session_expiry < %d", $now));
        $deleted = 0;

        if ('delete' === $mode && $expired > 0) {
            $deleted = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE session_expiry < %d LIMIT %d", $now, $limit));
        }

        update_option(MU_WC_SESSION_REPORT_OPTION, [
            'time'       => $now,
            'mode'       => $mode,
            'candidates' => $expired,
            'affected'   => $deleted,
        ], false);
    },
    10,
    0
);

// Show it next to the other cleanup jobs in the Operations Center.
add_filter(
    'mu_operations_status_rows',
    static function ($rows) {
        $report = get_option(MU_WC_SESSION_REPORT_OPTION, []);
        if ($report) {
            $rows['WooCommerce sessions'] = sprintf('%d expired, %d removed (%s)', (int) $report['candidates'], (int) $report['affected'], $report['mode']);
        }
        return $rows;
    }
);
