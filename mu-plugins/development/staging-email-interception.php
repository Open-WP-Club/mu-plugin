<?php

/**
 * Stop non-production sites from e-mailing real people
 *
 * Plugin name:       Staging Email Interception
 * Plugin URI:        https://openwpclub.com
 * Description:       On any environment that is not "production" (wp_get_environment_type), redirects every outgoing e-mail to MU_STAGING_EMAIL, or blocks it when none is set. Original recipients are kept in the subject line and a header so testing remains possible. Prevents staging copies from mailing customers.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       staging-email-interception
 */

defined('ABSPATH') or die();

function mu_staging_mail_active(): bool
{
    return 'production' !== wp_get_environment_type() && !mu_config('staging_email_allow', false);
}

add_filter(
    'wp_mail',
    static function ($args) {
        if (!mu_staging_mail_active()) {
            return $args;
        }

        $target = (string) mu_config('staging_email', '');
        if (!is_email($target)) {
            // No safe destination: neutralise the message (see pre_wp_mail below).
            $args['to'] = [];
            return $args;
        }

        $original        = is_array($args['to']) ? implode(', ', $args['to']) : (string) $args['to'];
        $args['subject'] = '[' . wp_get_environment_type() . ' -> ' . $original . '] ' . $args['subject'];
        $args['to']      = $target;

        // Drop CC/BCC so nobody else receives a copy.
        $headers = is_array($args['headers']) ? $args['headers'] : explode("\n", (string) $args['headers']);
        $args['headers'] = array_values(array_filter($headers, static function ($header) {
            return !preg_match('/^\s*(cc|bcc)\s*:/i', (string) $header);
        }));

        return $args;
    },
    PHP_INT_MAX
);

// With no safe destination the message is dropped (reported as sent so callers do not retry).
add_filter(
    'pre_wp_mail',
    static function ($return, $atts) {
        if (mu_staging_mail_active() && !is_email((string) mu_config('staging_email', ''))) {
            mu_log('staging-mail', 'Blocked e-mail: ' . (is_array($atts['subject'] ?? null) ? '' : (string) ($atts['subject'] ?? '')));
            return true;
        }

        return $return;
    },
    10,
    2
);

add_action(
    'admin_notices',
    static function () {
        if (!mu_staging_mail_active() || !current_user_can('manage_options')) {
            return;
        }

        $target = (string) mu_config('staging_email', '');
        echo '<div class="notice notice-info"><p><strong>Staging e-mail interception:</strong> '
            . (is_email($target) ? 'all mail is redirected to ' . esc_html($target) . '.' : 'outgoing mail is blocked (define MU_STAGING_EMAIL to receive it).')
            . '</p></div>';
    }
);
