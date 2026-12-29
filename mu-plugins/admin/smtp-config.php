<?php

/**
 * Configure SMTP from wp-config.php constants
 *
 * Plugin name:       SMTP Config
 * Plugin URI:        https://openwpclub.com
 * Description:       Sends all WordPress mail through an SMTP server defined by constants (MU_SMTP_HOST, MU_SMTP_PORT, MU_SMTP_USER, MU_SMTP_PASS, MU_SMTP_SECURE, MU_SMTP_FROM, MU_SMTP_FROM_NAME). Does nothing until MU_SMTP_HOST is defined, keeps credentials out of the database, and works with the Mail Delivery Monitor.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       smtp-config
 */

defined('ABSPATH') or die();

add_action(
    'phpmailer_init',
    static function ($phpmailer) {
        $host = (string) mu_config('smtp_host', '');
        if ('' === $host) {
            return;
        }

        $secure = strtolower((string) mu_config('smtp_secure', 'tls'));
        $port   = (int) mu_config('smtp_port', 'ssl' === $secure ? 465 : 587);
        $user   = (string) mu_config('smtp_user', '');

        $phpmailer->isSMTP();
        $phpmailer->Host       = $host;
        $phpmailer->Port       = $port;
        $phpmailer->SMTPSecure = in_array($secure, ['tls', 'ssl'], true) ? $secure : '';
        $phpmailer->SMTPAutoTLS = in_array($secure, ['tls', 'ssl'], true);

        if ('' !== $user) {
            $phpmailer->SMTPAuth = true;
            $phpmailer->Username = $user;
            $phpmailer->Password = (string) mu_config('smtp_pass', '');
        }
    }
);

add_filter(
    'wp_mail_from',
    static function ($from) {
        $configured = (string) mu_config('smtp_from', '');
        return is_email($configured) ? $configured : $from;
    }
);

add_filter(
    'wp_mail_from_name',
    static function ($name) {
        $configured = (string) mu_config('smtp_from_name', '');
        return '' !== $configured ? $configured : $name;
    }
);
