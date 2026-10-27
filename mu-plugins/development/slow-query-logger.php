<?php

/**
 * Log slow database queries
 *
 * Plugin name:       Slow Query Logger
 * Plugin URI:        https://openwpclub.com
 * Description:       Opt-in (define MU_SLOW_QUERY_LOG as true) logger that records database queries slower than a threshold (default 100 ms) together with the calling code path, to a protected file. Enables the query log only while active, so it is meant for short diagnosis sessions.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       slow-query-logger
 */

defined('ABSPATH') or die();

if (!mu_config('slow_query_log', false)) {
    return;
}

// Query timing needs the query log; switch it on before the first query when possible.
if (!defined('SAVEQUERIES')) {
    define('SAVEQUERIES', true);
}
global $wpdb;
if (isset($wpdb) && property_exists($wpdb, 'save_queries')) {
    $wpdb->save_queries = true;
}

add_action(
    'shutdown',
    static function () {
        global $wpdb;

        if (empty($wpdb->queries) || !is_array($wpdb->queries)) {
            return;
        }

        $threshold = (float) mu_config('slow_query_ms', 100) / 1000;
        $lines     = [];
        $request   = isset($_SERVER['REQUEST_URI']) ? preg_replace('/[\x00-\x1F\x7F]+/', ' ', wp_unslash($_SERVER['REQUEST_URI'])) : (PHP_SAPI === 'cli' ? 'cli' : '');

        foreach ($wpdb->queries as $query) {
            if ((float) $query[1] < $threshold) {
                continue;
            }

            $lines[] = sprintf(
                '[%s] %.1f ms | %s | %s | %s',
                wp_date('Y-m-d H:i:s'),
                $query[1] * 1000,
                substr($request, 0, 200),
                substr(preg_replace('/\s+/', ' ', $query[0]), 0, 600),
                substr((string) ($query[2] ?? ''), -300)
            );
        }

        if ($lines) {
            mu_append_log(mu_private_dir('slow-queries') . '/slow-' . wp_date('Y-m-d') . '.log', implode("\n", $lines), 10 * MB_IN_BYTES);
        }
    },
    PHP_INT_MAX
);
