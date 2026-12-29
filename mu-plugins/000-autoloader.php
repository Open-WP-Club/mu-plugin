<?php
/**
 * Plugin Name: MU-Plugins Autoloader
 * Description: Automatically loads all PHP files from all subdirectories
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Version: 2.1.0
 * Author: OpenWP Club
 * Author URI: https://openwpclub.com
 * License: Apache-2.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Shared helpers must exist before any plugin is loaded.
require_once __DIR__ . '/000-helpers.php';

/**
 * MU-Plugins Autoloader Class
 *
 * Loads every PHP file from every subdirectory. To skip plugins without
 * deleting files (so updates do not bring them back), list them in wp-config.php:
 *
 *   define('MU_DISABLED_PLUGINS', ['security/two-factor-email-otp', 'disable/disable-comments']);
 *   define('MU_DISABLED_PLUGINS', ['performance']); // a whole category
 *
 * A plugin that throws a Throwable while loading is skipped and reported in
 * the admin instead of taking the whole site down.
 */
class MU_Plugins_Autoloader {

    /** @var string[] */
    private static $loaded = [];

    /** @var array<string,string> */
    private static $failed = [];

    public static function init() {
        self::load_plugins();

        if (is_admin()) {
            add_action('admin_notices', [__CLASS__, 'show_failures']);
            add_action('admin_footer', [__CLASS__, 'show_loaded_plugins']);
        }
    }

    /**
     * @return string[] normalised "category" and "category/file" identifiers
     */
    private static function disabled_list() {
        $list = defined('MU_DISABLED_PLUGINS') ? (array) MU_DISABLED_PLUGINS : [];
        $list = (array) apply_filters('mu_disabled_plugins', $list);

        return array_map(static function ($item) {
            return strtolower(preg_replace('/\.php$/', '', trim((string) $item, '/ ')));
        }, $list);
    }

    private static function load_plugins() {
        $directories = glob(__DIR__ . '/*', GLOB_ONLYDIR);
        if (!$directories) {
            return;
        }

        $disabled = self::disabled_list();

        foreach ($directories as $directory) {
            $category = basename($directory);
            if (in_array(strtolower($category), $disabled, true)) {
                continue;
            }

            foreach ((array) glob($directory . '/*.php') as $file) {
                $id = $category . '/' . basename($file, '.php');
                if (in_array(strtolower($id), $disabled, true)) {
                    continue;
                }

                try {
                    require_once $file;
                    self::$loaded[] = $id;
                } catch (\Throwable $e) {
                    self::$failed[$id] = $e->getMessage();
                    error_log(sprintf('[mu:autoloader] %s failed to load: %s', $id, $e->getMessage()));
                }
            }
        }
    }

    public static function show_failures() {
        if (!self::$failed || !current_user_can('manage_options')) {
            return;
        }

        echo '<div class="notice notice-error"><p><strong>MU-Plugins:</strong> these files failed to load and were skipped:</p><ul>';
        foreach (self::$failed as $id => $message) {
            echo '<li><code>' . esc_html($id) . '</code> &mdash; ' . esc_html($message) . '</li>';
        }
        echo '</ul></div>';
    }

    public static function show_loaded_plugins() {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<!-- MU-Plugins: ' . count(self::$loaded) . ' loaded -->';
    }

    /**
     * @return string[]
     */
    public static function loaded() {
        return self::$loaded;
    }
}

MU_Plugins_Autoloader::init();
