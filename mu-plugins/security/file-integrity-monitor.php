<?php

/**
 * Detect unexpected changes to core, plugin and theme files
 *
 * Plugin name:       File Integrity Monitor
 * Plugin URI:        https://openwpclub.com
 * Description:       Daily cron job that SHA-256 hashes every .php file under wp-admin, wp-includes, wp-content/plugins, themes, mu-plugins and uploads (plus wp-config.php and .htaccess) and compares against the previous run. Alerts when files change; after a WordPress core/plugin/theme update the baseline is refreshed silently. Detects malware droppers and unauthorized file edits.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.1.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       file-integrity-monitor
 */

defined('ABSPATH') or die();

/**
 * Remember that an update ran, so the next scan treats the changes as legitimate.
 */
add_action(
    'upgrader_process_complete',
    static function () {
        update_option('mu_file_integrity_rebaseline', time(), false);
    },
    10,
    0
);

add_action(
    'wp',
    static function () {
        if (!wp_next_scheduled('mu_file_integrity_scan')) {
            wp_schedule_event(time(), 'daily', 'mu_file_integrity_scan');
        }
    },
    10,
    0
);

/**
 * @return array<string,string> relative path => sha256
 */
function mu_file_integrity_collect(): array
{
    $dirs = apply_filters('mu_file_integrity_dirs', [
        ABSPATH . 'wp-admin',
        ABSPATH . 'wp-includes',
        WP_CONTENT_DIR . '/plugins',
        WP_CONTENT_DIR . '/themes',
        WPMU_PLUGIN_DIR,
        WP_CONTENT_DIR . '/uploads',
    ]);

    $files = apply_filters('mu_file_integrity_files', [
        ABSPATH . 'wp-config.php',
        dirname(ABSPATH) . '/wp-config.php',
        ABSPATH . '.htaccess',
        WP_CONTENT_DIR . '/uploads/.htaccess',
    ]);

    $extensions = apply_filters('mu_file_integrity_extensions', ['php', 'phtml', 'phar', 'php5', 'php7', 'inc']);
    $hashes     = [];

    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), $extensions, true)) {
                $files[] = $file->getPathname();
            }
        }
    }

    foreach (array_unique($files) as $path) {
        if (is_file($path) && is_readable($path)) {
            $hashes[str_replace(ABSPATH, '', $path)] = (string) hash_file('sha256', $path);
        }
    }

    return $hashes;
}

add_action(
    'mu_file_integrity_scan',
    static function () {
        @set_time_limit(300);

        $hashes     = mu_file_integrity_collect();
        $previous   = get_option('mu_file_integrity_hashes', []);
        $rebaseline = (int) get_option('mu_file_integrity_rebaseline', 0);

        update_option('mu_file_integrity_hashes', $hashes, false);
        delete_option('mu_file_integrity_rebaseline');

        if (empty($previous) || $rebaseline) {
            return; // First run or a legitimate update: nothing to compare.
        }

        $added    = array_diff_key($hashes, $previous);
        $removed  = array_diff_key($previous, $hashes);
        $modified = [];

        foreach (array_intersect_key($hashes, $previous) as $path => $hash) {
            if ($hash !== $previous[$path]) {
                $modified[] = $path;
            }
        }

        if (empty($added) && empty($removed) && empty($modified)) {
            return;
        }

        $list = static function (array $items): string {
            $items = array_slice(array_values($items), 0, 100);
            return $items ? implode("\n", $items) : '-';
        };

        $summary = sprintf(
            "File Integrity Monitor detected changes on %s:\n\nAdded (%d):\n%s\n\nRemoved (%d):\n%s\n\nModified (%d):\n%s\n\n(Lists are capped at 100 entries.)",
            home_url(),
            count($added),
            $list(array_keys($added)),
            count($removed),
            $list(array_keys($removed)),
            count($modified),
            $list($modified)
        );

        mu_log('fim', count($added) . ' added, ' . count($removed) . ' removed, ' . count($modified) . ' modified.');
        mu_alert('File changes detected', $summary, 'fim-' . md5($summary), DAY_IN_SECONDS);
    },
    10,
    0
);
