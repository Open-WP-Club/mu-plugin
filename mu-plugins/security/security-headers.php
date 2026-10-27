<?php

/**
 * Send baseline security-related HTTP headers
 *
 * Plugin name:       Security Headers
 * Plugin URI:        https://openwpclub.com
 * Description:       Sends X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, and (over HTTPS) Strict-Transport-Security headers on every response. Never overwrites a header that the web server or another plugin already set. HSTS defaults to one year without includeSubDomains; opt in with the 'mu_hsts_header' filter.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.2.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       security-headers
 */

defined('ABSPATH') or die();

/**
 * Whether a response header has already been queued.
 */
function mu_security_header_is_set(string $name): bool
{
    foreach (headers_list() as $header) {
        if (0 === stripos($header, $name . ':')) {
            return true;
        }
    }

    return false;
}

add_action(
    'send_headers',
    static function () {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'SAMEORIGIN',
            'Referrer-Policy'        => 'strict-origin-when-cross-origin',
            'Permissions-Policy'     => 'geolocation=(), microphone=(), camera=()',
        ];

        // Only sent over HTTPS: telling browsers to remember HTTP is unsafe here
        // would be actively wrong on a site not fully served over TLS.
        if (is_ssl()) {
            $headers['Strict-Transport-Security'] = apply_filters('mu_hsts_header', 'max-age=31536000');
        }

        $headers = apply_filters('mu_security_headers', $headers);

        foreach ($headers as $name => $value) {
            if ($value && !mu_security_header_is_set($name)) {
                header($name . ': ' . $value);
            }
        }
    }
);
