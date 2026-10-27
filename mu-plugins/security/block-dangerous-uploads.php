<?php

/**
 * Block dangerous file extensions and double extensions on upload
 *
 * Plugin name:       Block Dangerous Uploads
 * Plugin URI:        https://openwpclub.com
 * Description:       Rejects uploads whose name contains a server-side script extension anywhere in the name (shell.php.jpg, x.phtml, .phar, .htaccess, .user.ini), and image uploads whose content starts with PHP code. Complements Block PHP Execution in Uploads.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       block-dangerous-uploads
 */

defined('ABSPATH') or die();

function mu_dangerous_upload_pattern(): string
{
    $extensions = (array) apply_filters('mu_dangerous_extensions', [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
        'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'sh', 'shtml', 'exe', 'bat', 'cmd',
    ]);

    return '/\.(' . implode('|', array_map('preg_quote', $extensions)) . ')(\.|$)/i';
}

add_filter(
    'wp_handle_upload_prefilter',
    static function ($file) {
        $name = (string) ($file['name'] ?? '');

        if (preg_match(mu_dangerous_upload_pattern(), $name) || preg_match('/^\.(htaccess|htpasswd|user\.ini)$/i', $name)) {
            $file['error'] = __('This file type is not allowed for security reasons.', 'block-dangerous-uploads');
            return $file;
        }

        // Polyglot check: an "image" that begins with PHP code.
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp && is_readable($tmp) && preg_match('/\.(jpe?g|png|gif|webp|ico|bmp|svg)$/i', $name)) {
            $head = (string) file_get_contents($tmp, false, null, 0, 4096);
            if (preg_match('/<\?(php|=)|<script[^>]*language\s*=\s*"?php/i', $head)) {
                $file['error'] = __('This file contains executable code and was rejected.', 'block-dangerous-uploads');
            }
        }

        return $file;
    }
);

// Defence in depth: sanitize_file_name also neutralises inner extensions.
add_filter(
    'sanitize_file_name',
    static function ($filename) {
        return preg_match(mu_dangerous_upload_pattern(), $filename)
            ? preg_replace(mu_dangerous_upload_pattern(), '-$1_$2', $filename)
            : $filename;
    },
    20
);
