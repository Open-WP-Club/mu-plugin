<?php

/**
 * Preload critical fonts and images
 *
 * Plugin name:       Preload Critical Assets
 * Plugin URI:        https://openwpclub.com
 * Description:       Emits rel=preload hints for assets you list (usually the LCP image and the main web font) from the mu_preload_assets filter or the MU_PRELOAD_ASSETS constant, to improve Largest Contentful Paint. Uses same-origin URLs by default and never preloads on the admin.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       preload-critical-assets
 */

defined('ABSPATH') or die();

/**
 * Each entry: ['href' => url, 'as' => 'font'|'image'|'style'|'script', 'type' => mime (optional)]
 *
 *   define('MU_PRELOAD_ASSETS', [
 *       ['href' => '/wp-content/themes/x/fonts/inter.woff2', 'as' => 'font', 'type' => 'font/woff2'],
 *   ]);
 */
add_action(
    'wp_head',
    static function () {
        if (is_admin() || is_feed() || is_robots()) {
            return;
        }

        $assets = (array) mu_config('preload_assets', []);
        $assets = (array) apply_filters('mu_preload_assets', $assets);

        foreach ($assets as $asset) {
            if (empty($asset['href']) || empty($asset['as']) || !in_array($asset['as'], ['font', 'image', 'style', 'script', 'fetch'], true)) {
                continue;
            }

            $href = 0 === strpos($asset['href'], '/') && 0 !== strpos($asset['href'], '//') ? home_url($asset['href']) : $asset['href'];

            printf(
                '<link rel="preload" href="%s" as="%s"%s%s%s>' . "\n",
                esc_url($href),
                esc_attr($asset['as']),
                !empty($asset['type']) ? ' type="' . esc_attr($asset['type']) . '"' : '',
                'font' === $asset['as'] ? ' crossorigin' : '', // Fonts must be fetched in CORS mode to be reused.
                !empty($asset['media']) ? ' media="' . esc_attr($asset['media']) . '"' : ''
            );
        }
    },
    1
);
