<?php

/**
 * Log 404 errors for monitoring
 *
 * Plugin name:       404 Logger
 * Plugin URI:        https://openwpclub.com
 * Description:       Logs 404 errors to a protected file for security monitoring and broken link detection. IP addresses are anonymized for GDPR compliance, writes are rate-limited per IP and log files are size-capped and rotated.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.1.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       404-logger
 */

// Prevent direct access
defined('ABSPATH') or die();

/**
 * Directory that holds the 404 logs (see mu_private_dir() for protection notes).
 */
function mu_404_log_dir(): string
{
    return mu_private_dir('404-logs');
}

/**
 * Log 404 errors to a file with daily rotation.
 */
add_action(
    'template_redirect',
    static function () {
        if (!is_404()) {
            return;
        }

        $ip = mu_get_client_ip();

        // Scanners can generate thousands of 404s; cap what one IP may write.
        $limit = (int) apply_filters('mu_404_logger_per_ip_per_minute', 30);
        if (mu_rate_limit_hit('404log', $ip, MINUTE_IN_SECONDS) > $limit) {
            return;
        }

        $uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
        $ref = isset($_SERVER['HTTP_REFERER']) ? wp_unslash($_SERVER['HTTP_REFERER']) : 'Direct';
        $ua  = isset($_SERVER['HTTP_USER_AGENT']) ? wp_unslash($_SERVER['HTTP_USER_AGENT']) : 'Unknown';

        // Strip control characters so a request cannot forge extra log lines.
        $clean = static function ($value, $max) {
            return substr(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $value), 0, $max);
        };

        $line = sprintf(
            '[%s] IP: %s | URI: %s | Referer: %s | UA: %s',
            wp_date('Y-m-d H:i:s'),
            mu_anonymize_ip($ip),
            $clean($uri, 500),
            $clean($ref, 300),
            $clean($ua, 200)
        );

        mu_append_log(mu_404_log_dir() . '/404-' . wp_date('Y-m-d') . '.log', $line);

        // Prune old logs at most once a day.
        if (false === get_transient('mu_404_logger_pruned')) {
            set_transient('mu_404_logger_pruned', 1, DAY_IN_SECONDS);
            $retention = (int) apply_filters('mu_404_logger_retention_days', 30);
            $threshold = time() - $retention * DAY_IN_SECONDS;

            foreach ((array) glob(mu_404_log_dir() . '/404-*.log*') as $file) {
                if (filemtime($file) < $threshold) {
                    @unlink($file);
                }
            }
        }
    },
    1
);

/**
 * Add dashboard widget showing recent 404s
 */
add_action(
    'wp_dashboard_setup',
    static function () {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            '404_logger_widget',
            '404 Errors (Today)',
            static function () {
                $log_file = mu_404_log_dir() . '/404-' . wp_date('Y-m-d') . '.log';

                if (!is_readable($log_file)) {
                    echo '<p>No 404 errors logged today.</p>';
                    return;
                }

                $lines  = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                $recent = array_slice($lines, -10);

                echo '<p><strong>' . esc_html(count($lines)) . '</strong> errors today.</p>';

                if ($recent) {
                    echo '<div style="max-height: 200px; overflow-y: auto; font-size: 11px; font-family: monospace;">';
                    foreach (array_reverse($recent) as $line) {
                        if (preg_match('/URI: ([^|]+)/', $line, $matches)) {
                            echo '<div style="padding: 2px 0; border-bottom: 1px solid #eee;">' . esc_html(trim($matches[1])) . '</div>';
                        }
                    }
                    echo '</div>';
                }
            }
        );
    }
);
