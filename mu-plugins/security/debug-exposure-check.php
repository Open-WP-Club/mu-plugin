<?php

/**
 * Warn when sensitive files are publicly reachable
 *
 * Plugin name:       Debug Exposure Check
 * Plugin URI:        https://openwpclub.com
 * Description:       Weekly (and on demand) requests debug.log, wp-config backups, .env, .git/HEAD and SQL dumps over HTTP and warns administrators when any of them is publicly readable. Uses only HEAD/GET requests to your own site.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       debug-exposure-check
 */

defined('ABSPATH') or die();

const MU_EXPOSURE_OPTION = 'mu_exposure_report';

function mu_exposure_candidates(): array
{
    return (array) apply_filters('mu_exposure_paths', [
        '/wp-content/debug.log',
        '/debug.log',
        '/wp-config.php.bak',
        '/wp-config.php~',
        '/wp-config.old',
        '/wp-config.txt',
        '/.env',
        '/.git/HEAD',
        '/backup.sql',
        '/database.sql',
        '/wp-content/uploads/error_log',
        '/wp-content/mu-private/404-logs/',
        '/phpinfo.php',
    ]);
}

function mu_exposure_scan(): array
{
    $exposed = [];

    foreach (mu_exposure_candidates() as $path) {
        $res = wp_remote_get(home_url($path), [
            'timeout'     => 5,
            'redirection' => 0,
            'sslverify'   => apply_filters('https_local_ssl_verify', false),
            'headers'     => ['Range' => 'bytes=0-255'],
        ]);

        if (is_wp_error($res)) {
            continue;
        }

        $code = wp_remote_retrieve_response_code($res);
        $body = wp_remote_retrieve_body($res);

        // 200/206 with real content; a theme's soft-404 usually contains HTML.
        if (in_array($code, [200, 206], true) && '' !== trim($body) && false === stripos($body, '<html')) {
            $exposed[] = $path;
        }
    }

    return $exposed;
}

add_action(
    'init',
    static function () {
        if (!wp_next_scheduled('mu_exposure_check')) {
            wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'weekly', 'mu_exposure_check');
        }
    },
    10,
    0
);

add_action(
    'mu_exposure_check',
    static function () {
        $exposed = mu_exposure_scan();
        update_option(MU_EXPOSURE_OPTION, ['time' => time(), 'exposed' => $exposed], false);

        if ($exposed) {
            mu_alert('Sensitive files are publicly reachable', "These URLs returned content to an anonymous request:\n\n" . implode("\n", $exposed), 'exposure-' . md5(implode(',', $exposed)), WEEK_IN_SECONDS);
        }
    },
    10,
    0
);

add_action(
    'admin_notices',
    static function () {
        $report = get_option(MU_EXPOSURE_OPTION, []);
        if (empty($report['exposed']) || !current_user_can('manage_options')) {
            return;
        }

        echo '<div class="notice notice-error"><p><strong>Security:</strong> these files are publicly reachable: <code>'
            . implode('</code>, <code>', array_map('esc_html', $report['exposed'])) . '</code>. Remove them or deny access in the web server.</p></div>';
    }
);

add_filter(
    'mu_operations_alerts',
    static function ($alerts) {
        $report = get_option(MU_EXPOSURE_OPTION, []);
        if (!empty($report['exposed'])) {
            $alerts['exposure'] = count($report['exposed']) . ' sensitive file(s) publicly reachable';
        }
        return $alerts;
    }
);
