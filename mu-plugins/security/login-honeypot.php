<?php

/**
 * Honeypot field and timing check on the login form
 *
 * Plugin name:       Login Honeypot
 * Plugin URI:        https://openwpclub.com
 * Description:       Adds a hidden field and a form-render timestamp to wp-login.php. Bots that fill the hidden field or submit faster than 2 seconds are rejected before the password is checked, cutting brute-force noise without CAPTCHAs.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       login-honeypot
 */

defined('ABSPATH') or die();

function mu_honeypot_token(int $time): string
{
    return $time . '.' . hash_hmac('sha256', (string) $time, wp_salt('nonce'));
}

add_action(
    'login_form',
    static function () {
        echo '<p style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden" aria-hidden="true">'
            . '<label for="mu_website">Website</label>'
            . '<input type="text" name="mu_website" id="mu_website" value="" tabindex="-1" autocomplete="off"></p>';
        echo '<input type="hidden" name="mu_ts" value="' . esc_attr(mu_honeypot_token(time())) . '">';
    }
);

add_filter(
    'authenticate',
    static function ($user, $username) {
        // Only the interactive login form carries these fields.
        if (empty($_POST['log']) || 'wp-login.php' !== ($GLOBALS['pagenow'] ?? '') || 'POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || mu_is_cli_or_cron()) {
            return $user;
        }

        $fail = new WP_Error('mu_honeypot', __('<strong>Error:</strong> Login request rejected.', 'login-honeypot'));

        if (!empty($_POST['mu_website'])) {
            return $fail;
        }

        $token = isset($_POST['mu_ts']) ? sanitize_text_field(wp_unslash($_POST['mu_ts'])) : '';
        $parts = explode('.', $token, 2);
        if (2 !== count($parts) || !ctype_digit($parts[0]) || !hash_equals(mu_honeypot_token((int) $parts[0]), $token)) {
            // A missing token usually means a script posting directly to wp-login.php.
            return $fail;
        }

        $age = time() - (int) $parts[0];
        if ($age < (int) apply_filters('mu_honeypot_min_seconds', 2) || $age > DAY_IN_SECONDS) {
            return $fail;
        }

        return $user;
    },
    1,
    2
);
