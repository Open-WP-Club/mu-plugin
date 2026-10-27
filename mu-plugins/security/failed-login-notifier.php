<?php

/**
 * Alert on distributed brute-force and suspicious admin logins
 *
 * Plugin name:       Failed Login Notifier
 * Plugin URI:        https://openwpclub.com
 * Description:       Counts failed logins across all IPs and sends an e-mail/webhook alert when a spike suggests a distributed brute-force attack, and when an administrator logs in right after failed attempts. Stores a short event log shown in the Operations Center.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       failed-login-notifier
 */

defined('ABSPATH') or die();

const MU_LOGIN_EVENTS_OPTION = 'mu_login_events';

function mu_login_event(string $event, string $message): void
{
    $events   = get_option(MU_LOGIN_EVENTS_OPTION, []);
    $events   = is_array($events) ? $events : [];
    $events[] = ['time' => time(), 'event' => $event, 'message' => $message];

    update_option(MU_LOGIN_EVENTS_OPTION, array_slice($events, -100), false);
}

add_action(
    'wp_login_failed',
    static function ($username) {
        $threshold = (int) mu_config('login_spike_threshold', 20);
        $window    = (int) mu_config('login_spike_window', 10 * MINUTE_IN_SECONDS);
        $count     = mu_rate_limit_hit('login_spike', 'all', $window);

        // Remember who failed so a following success can be flagged.
        mu_rate_limit_hit('login_fail_ip', mu_get_client_ip(), HOUR_IN_SECONDS);

        if ($count >= $threshold) {
            mu_login_event('login_spike', sprintf('%d failed logins in %d minutes', $count, (int) ($window / MINUTE_IN_SECONDS)));
            mu_alert(
                'Possible brute-force attack',
                sprintf("%d failed login attempts were recorded in the last %d minutes (latest username: %s).\nIndividual IPs are limited by Limit Login Attempts; a spread-out attack may need a firewall/CDN rule.", $count, (int) ($window / MINUTE_IN_SECONDS), sanitize_user((string) $username, true)),
                'login-spike',
                HOUR_IN_SECONDS
            );
        }
    },
    10,
    1
);

add_action(
    'wp_login',
    static function ($user_login, $user) {
        if (!user_can($user, 'manage_options')) {
            return;
        }

        $previous = mu_rate_limit_count('login_fail_ip', mu_get_client_ip());
        if ($previous >= (int) mu_config('login_success_after_failures', 3)) {
            mu_login_event('admin_login_after_failures', sprintf('%s logged in after %d failed attempts from the same IP', $user_login, $previous));
            mu_alert(
                'Administrator login after failed attempts',
                sprintf("%s logged in from %s after %d failed attempts from the same address in the last hour.", $user_login, mu_anonymize_ip(mu_get_client_ip()), $previous),
                'admin-login-' . $user->ID,
                HOUR_IN_SECONDS
            );
        }
    },
    10,
    2
);

add_filter(
    'mu_operations_log_sources',
    static function ($sources) {
        $sources['login'] = ['label' => 'Login alerts', 'option' => MU_LOGIN_EVENTS_OPTION];
        return $sources;
    }
);
