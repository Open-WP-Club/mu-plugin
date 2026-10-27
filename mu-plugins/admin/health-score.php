<?php

/**
 * Site health score dashboard widget
 *
 * Plugin name:       Site Health Score
 * Plugin URI:        https://openwpclub.com
 * Description:       Dashboard widget that scores the site 0-100 from practical checks: HTTPS, debug mode, file editing, PHP version, object cache, pending updates, default "admin" user, 2FA coverage, exposed files and open operational alerts. Each failed check explains how to fix it.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       health-score
 */

defined('ABSPATH') or die();

/**
 * @return array<int,array{label:string,ok:bool,weight:int,fix:string}>
 */
function mu_health_checks(): array
{
    global $wpdb;

    $checks   = [];
    $updates  = wp_get_update_data();
    $exposure = get_option('mu_exposure_report', []);
    $cache    = get_option('mu_object_cache_health', []);

    $checks[] = ['label' => 'Site is served over HTTPS', 'ok' => is_ssl() || 'https' === wp_parse_url(home_url(), PHP_URL_SCHEME), 'weight' => 15, 'fix' => 'Install a certificate and set the site URLs to https://.'];
    $checks[] = ['label' => 'Debug output is off in production', 'ok' => 'production' !== wp_get_environment_type() || !(defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_DISPLAY') && WP_DEBUG_DISPLAY), 'weight' => 10, 'fix' => "Set WP_DEBUG_DISPLAY to false in wp-config.php."];
    $checks[] = ['label' => 'Theme/plugin file editor is disabled', 'ok' => defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT, 'weight' => 5, 'fix' => "define('DISALLOW_FILE_EDIT', true);"];
    $checks[] = ['label' => 'PHP version is supported', 'ok' => version_compare(PHP_VERSION, '8.1', '>='), 'weight' => 10, 'fix' => 'Ask your host to move the site to PHP 8.2 or newer.'];
    $checks[] = ['label' => 'Persistent object cache works', 'ok' => !empty($cache['external']) && !empty($cache['working']), 'weight' => 5, 'fix' => 'Enable Redis/Memcached and the object-cache.php drop-in.'];
    $checks[] = ['label' => 'No pending updates', 'ok' => 0 === (int) ($updates['counts']['total'] ?? 0), 'weight' => 15, 'fix' => 'Apply the pending updates (or deploy them from version control).'];
    $checks[] = ['label' => 'No user named "admin"', 'ok' => !username_exists('admin'), 'weight' => 5, 'fix' => 'Create a differently named administrator and delete "admin".'];

    $admins     = get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 50]);
    $protected  = 0;
    foreach ($admins as $id) {
        if (function_exists('mu_totp_enabled') && mu_totp_enabled((int) $id)) {
            $protected++;
        }
    }
    $checks[] = ['label' => 'Administrators use an authenticator app', 'ok' => $admins && $protected === count($admins), 'weight' => 10, 'fix' => 'Each administrator should enrol an authenticator app under Users > Profile.'];
    $checks[] = ['label' => 'No sensitive files exposed', 'ok' => empty($exposure['exposed']), 'weight' => 10, 'fix' => 'See the notice from Debug Exposure Check.'];
    $checks[] = ['label' => 'No open operational alerts', 'ok' => !function_exists('mu_operations_collect_alerts') || !mu_operations_collect_alerts(), 'weight' => 15, 'fix' => 'Open Tools > OpenWP Operations.'];

    return apply_filters('mu_health_checks', $checks);
}

function mu_health_score(array $checks): int
{
    $total = array_sum(array_column($checks, 'weight')) ?: 1;
    $score = 0;
    foreach ($checks as $check) {
        $score += $check['ok'] ? $check['weight'] : 0;
    }

    return (int) round(100 * $score / $total);
}

add_action(
    'wp_dashboard_setup',
    static function () {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget('mu_health_score', 'Site Health Score', static function () {
            $checks = mu_health_checks();
            $score  = mu_health_score($checks);
            $color  = $score >= 85 ? '#1a7f37' : ($score >= 60 ? '#b26a00' : '#b32d2e');

            echo '<p style="font-size:32px;margin:0;color:' . esc_attr($color) . '"><strong>' . esc_html($score) . '</strong><span style="font-size:14px;color:#50575e"> / 100</span></p><ul style="margin-top:12px">';
            foreach ($checks as $check) {
                echo '<li>' . ($check['ok'] ? '&#10003; ' : '<strong style="color:#b32d2e">&#10007;</strong> ') . esc_html($check['label']);
                if (!$check['ok']) {
                    echo '<br><small>' . esc_html($check['fix']) . '</small>';
                }
                echo '</li>';
            }
            echo '</ul>';
        });
    }
);
