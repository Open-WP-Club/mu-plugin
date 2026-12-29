<?php

/**
 * Remove clutter from the admin bar
 *
 * Plugin name:       Admin Bar Cleanup
 * Plugin URI:        https://openwpclub.com
 * Description:       Removes the WordPress logo menu, the comments bubble, the Customize link and the "Howdy" greeting from the admin bar. Hides the admin bar on the frontend for users without edit capabilities (customers, subscribers).
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       admin-bar-cleanup
 */

defined('ABSPATH') or die();

add_action(
    'admin_bar_menu',
    static function (WP_Admin_Bar $bar) {
        $bar->remove_node('wp-logo');
        $bar->remove_node('comments');
        $bar->remove_node('customize');

        // "Howdy, <name>" -> "<name>"
        $account = $bar->get_node('my-account');
        if ($account) {
            $bar->add_node([
                'id'    => 'my-account',
                'title' => str_replace(sprintf(__('Howdy, %s'), ''), '', $account->title),
            ]);
        }
    },
    999
);

add_filter(
    'show_admin_bar',
    static function ($show) {
        return $show && (current_user_can('edit_posts') || current_user_can('manage_woocommerce'));
    }
);
