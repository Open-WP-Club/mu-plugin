<?php

/**
 * Verify WordPress core and plugin files against official checksums
 *
 * Plugin name:       Core & Plugin Checksum Verifier
 * Plugin URI:        https://openwpclub.com
 * Description:       Daily check of WordPress core files and wordpress.org-hosted plugins against the official checksums from api.wordpress.org. Unlike a plain hash diff it detects files that were already modified when the monitor was installed. Alerts by e-mail/webhook and reports in the Operations Center.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       core-checksum-verifier
 */

defined('ABSPATH') or die();

const MU_CHECKSUM_REPORT_OPTION = 'mu_checksum_report';

add_action(
    'init',
    static function () {
        if (!wp_next_scheduled('mu_checksum_verify')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'mu_checksum_verify');
        }
    },
    10,
    0
);

/**
 * @return array<string,string> relative path => problem
 */
function mu_checksum_verify_core(): array
{
    global $wp_version, $wp_local_package;

    $locale = $wp_local_package ?: 'en_US';
    $url    = add_query_arg(['version' => $wp_version, 'locale' => $locale], 'https://api.wordpress.org/core/checksums/1.0/');
    $res    = wp_remote_get($url, ['timeout' => 15]);

    if (is_wp_error($res) || 200 !== wp_remote_retrieve_response_code($res)) {
        return [];
    }

    $body      = json_decode(wp_remote_retrieve_body($res), true);
    $checksums = $body['checksums'][$wp_version] ?? ($body['checksums'] ?? []);
    if (!is_array($checksums)) {
        return [];
    }

    $problems = [];
    foreach ($checksums as $file => $md5) {
        // User content and generated files legitimately differ.
        if (0 === strpos($file, 'wp-content/') || 'wp-config-sample.php' === $file) {
            continue;
        }

        $path = ABSPATH . $file;
        if (!is_file($path)) {
            $problems[$file] = 'missing';
        } elseif (!hash_equals((string) $md5, md5_file($path))) {
            $problems[$file] = 'modified';
        }
    }

    return $problems;
}

/**
 * @return array<string,string>
 */
function mu_checksum_verify_plugins(): array
{
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $problems = [];
    $budget   = (int) apply_filters('mu_checksum_max_plugins', 40);

    foreach (get_plugins() as $plugin_file => $data) {
        $slug = dirname($plugin_file);
        if ('.' === $slug || empty($data['Version'])) {
            continue; // Single-file plugins have no per-plugin checksums.
        }

        // Only plugins hosted on wordpress.org have published checksums.
        $update_info = get_site_transient('update_plugins');
        $known       = isset($update_info->no_update[$plugin_file]) || isset($update_info->response[$plugin_file]);
        if (!$known || 0 === $budget--) {
            continue;
        }

        $url = 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode($slug) . '/' . rawurlencode($data['Version']) . '.json';
        $res = wp_remote_get($url, ['timeout' => 10]);
        if (is_wp_error($res) || 200 !== wp_remote_retrieve_response_code($res)) {
            continue;
        }

        $files = json_decode(wp_remote_retrieve_body($res), true)['files'] ?? [];
        foreach ((array) $files as $file => $sums) {
            $path = WP_PLUGIN_DIR . '/' . $slug . '/' . $file;
            if (!is_file($path)) {
                $problems['plugins/' . $slug . '/' . $file] = 'missing';
                continue;
            }

            $expected = is_array($sums['sha256'] ?? null) ? $sums['sha256'] : [(string) ($sums['sha256'] ?? '')];
            if (!in_array(hash_file('sha256', $path), $expected, true)) {
                $problems['plugins/' . $slug . '/' . $file] = 'modified';
            }
        }
    }

    return $problems;
}

add_action(
    'mu_checksum_verify',
    static function () {
        @set_time_limit(300);

        $problems = mu_checksum_verify_core() + mu_checksum_verify_plugins();

        update_option(MU_CHECKSUM_REPORT_OPTION, [
            'time'     => time(),
            'count'    => count($problems),
            'problems' => array_slice($problems, 0, 200, true),
        ], false);

        if ($problems) {
            $lines = [];
            foreach (array_slice($problems, 0, 50, true) as $file => $problem) {
                $lines[] = $problem . ': ' . $file;
            }
            mu_alert(
                'Files differ from official checksums',
                count($problems) . " file(s) differ from the official WordPress.org checksums:\n\n" . implode("\n", $lines),
                'checksums-' . md5(implode(',', array_keys($problems))),
                WEEK_IN_SECONDS
            );
        }
    },
    10,
    0
);

add_filter(
    'mu_operations_alerts',
    static function ($alerts) {
        $report = get_option(MU_CHECKSUM_REPORT_OPTION, []);
        if (!empty($report['count'])) {
            $alerts['checksums'] = (int) $report['count'] . ' core/plugin file(s) differ from official checksums';
        }
        return $alerts;
    }
);
