<?php

/**
 * Block installing and deleting plugins and themes from the admin
 *
 * Plugin name:       Disable Plugin & Theme Install
 * Plugin URI:        https://openwpclub.com
 * Description:       Removes the capabilities to install, delete and upload plugins and themes, while still allowing activation and updates. Meant for client sites where code changes go through version control. Narrower than DISALLOW_FILE_MODS, which also blocks updates.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       disable-plugin-theme-install
 */

defined('ABSPATH') or die();

add_filter(
    'user_has_cap',
    static function ($allcaps) {
        foreach ([
            'install_plugins', 'delete_plugins', 'upload_plugins',
            'install_themes', 'delete_themes', 'upload_themes',
        ] as $cap) {
            $allcaps[$cap] = false;
        }

        return $allcaps;
    },
    PHP_INT_MAX
);

// Tidy the menu: no "Add New" entries that would lead to a permission error.
add_action(
    'admin_menu',
    static function () {
        remove_submenu_page('plugins.php', 'plugin-install.php');
        remove_submenu_page('themes.php', 'theme-install.php');
    },
    999
);
