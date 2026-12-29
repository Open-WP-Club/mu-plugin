<?php
/**
 * Plugin Name: MU-Plugins Shared Helpers
 * Description: Shared helper functions (client IP, configuration, private log directories, rate limiting, alerts) used by the other MU plugins.
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Version: 1.0.0
 * Author: OpenWP Club
 * Author URI: https://openwpclub.com
 * License: Apache-2.0
 */

defined('ABSPATH') or die();

/**
 * Read a configuration value.
 *
 * Lookup order: the MU_CONFIG array constant, a MU_<KEY> constant, the default.
 * The result is passed through the "mu_config_<key>" filter.
 *
 *   define('MU_CONFIG', ['login_attempts_max' => 6, 'cleanup_mode' => 'report']);
 *
 * @param mixed $default
 * @return mixed
 */
if (!function_exists('mu_config')) {
    function mu_config(string $key, $default = null)
    {
        $key   = strtolower($key);
        $value = $default;

        if (defined('MU_CONFIG') && is_array(MU_CONFIG) && array_key_exists($key, MU_CONFIG)) {
            $value = MU_CONFIG[$key];
        } elseif (defined('MU_' . strtoupper($key))) {
            $value = constant('MU_' . strtoupper($key));
        }

        return apply_filters('mu_config_' . $key, $value);
    }
}

/**
 * Whether the request runs in WP-CLI or WP-Cron.
 */
if (!function_exists('mu_is_cli_or_cron')) {
    function mu_is_cli_or_cron(): bool
    {
        return (defined('WP_CLI') && WP_CLI) || (defined('DOING_CRON') && DOING_CRON) || PHP_SAPI === 'cli';
    }
}

/**
 * Get the visitor IP address.
 *
 * Uses REMOTE_ADDR only. A proxy header is honoured solely when REMOTE_ADDR is
 * a configured trusted proxy:
 *
 *   define('MU_TRUSTED_PROXIES', ['10.0.0.5']);
 *   define('MU_TRUSTED_PROXY_HEADER', 'HTTP_CF_CONNECTING_IP');
 *
 * The legacy "mu_get_user_ip" filter is still applied.
 */
if (!function_exists('mu_get_client_ip')) {
    function mu_get_client_ip(): string
    {
        $ip      = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $proxies = (array) mu_config('trusted_proxies', []);
        $header  = (string) mu_config('trusted_proxy_header', '');

        if ($header && $proxies && in_array($ip, $proxies, true) && !empty($_SERVER[$header])) {
            $candidate = trim(explode(',', (string) $_SERVER[$header])[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $ip = $candidate;
            }
        }

        $ip = (string) apply_filters('mu_get_user_ip', $ip);
        $ip = filter_var(trim($ip), FILTER_VALIDATE_IP);

        return $ip ?: '0.0.0.0';
    }
}

/**
 * Mask the host part of an IP address (GDPR-friendly).
 */
if (!function_exists('mu_anonymize_ip')) {
    function mu_anonymize_ip(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.xxx', $ip);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            if (false !== $packed) {
                return inet_ntop(substr($packed, 0, 6) . str_repeat("\0", 10)) . '/48';
            }
        }

        return 'unknown';
    }
}

/**
 * Write a line to the PHP error log when WP_DEBUG_LOG is on.
 */
if (!function_exists('mu_log')) {
    function mu_log(string $channel, string $message): void
    {
        if (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            error_log('[mu:' . $channel . '] ' . $message);
        }
    }
}

/**
 * Create (once) and return a directory under wp-content that is closed to
 * direct web access on Apache, IIS, and (via index.php) generic listings.
 * nginx still needs a server-level "deny" rule for this path; if possible,
 * point it outside the web root with MU_PRIVATE_DIR.
 */
if (!function_exists('mu_private_dir')) {
    function mu_private_dir(string $name): string
    {
        $base = (string) mu_config('private_dir', WP_CONTENT_DIR . '/mu-private');
        $dir  = rtrim($base, '/') . '/' . sanitize_file_name($name);

        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        $guards = [
            $base . '/.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n",
            $base . '/web.config' => '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
            $base . '/index.php'  => "<?php\n// Silence is golden.\n",
        ];
        foreach ($guards as $file => $contents) {
            if (!file_exists($file)) {
                @file_put_contents($file, $contents);
            }
        }

        return $dir;
    }
}

/**
 * Append a line to a log file, rotating it when it exceeds $max_bytes.
 */
if (!function_exists('mu_append_log')) {
    function mu_append_log(string $file, string $line, int $max_bytes = 5242880): bool
    {
        if (is_file($file) && filesize($file) > $max_bytes) {
            @rename($file, $file . '.1');
        }

        return false !== @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
    }
}

/**
 * Increment and return a fixed-window counter.
 */
if (!function_exists('mu_rate_limit_hit')) {
    function mu_rate_limit_hit(string $bucket, string $id, int $window): int
    {
        $key   = 'mu_rl_' . md5($bucket . '|' . $id);
        $count = (int) get_transient($key) + 1;
        set_transient($key, $count, $window);

        return $count;
    }
}

/**
 * Current value of a fixed-window counter without incrementing it.
 */
if (!function_exists('mu_rate_limit_count')) {
    function mu_rate_limit_count(string $bucket, string $id): int
    {
        return (int) get_transient('mu_rl_' . md5($bucket . '|' . $id));
    }
}

/**
 * Send an operational alert by e-mail and, optionally, to a webhook.
 *
 *   define('MU_ALERT_WEBHOOK', 'https://hooks.slack.com/services/...');
 *
 * Alerts with the same $dedupe_key are sent at most once per $throttle seconds.
 */
if (!function_exists('mu_alert')) {
    function mu_alert(string $subject, string $message, string $dedupe_key = '', int $throttle = 3600): bool
    {
        if ($dedupe_key) {
            $key = 'mu_alert_' . md5($dedupe_key);
            if (false !== get_transient($key)) {
                return false;
            }
            set_transient($key, 1, $throttle);
        }

        $title = '[' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . '] ' . $subject;
        $sent  = false;

        if (mu_config('alert_email', true)) {
            $to   = (string) mu_config('alert_email_to', get_option('admin_email'));
            $sent = wp_mail($to, $title, $message);
        }

        $webhook = (string) mu_config('alert_webhook', '');
        if ($webhook && wp_http_validate_url($webhook)) {
            $text = $title . "\n" . $message;
            wp_remote_post($webhook, [
                'timeout'  => 5,
                'blocking' => false,
                'headers'  => ['Content-Type' => 'application/json'],
                // "text" is understood by Slack and Mattermost, "content" by Discord.
                'body'     => wp_json_encode(['text' => $text, 'content' => $text]),
            ]);
            $sent = true;
        }

        return $sent;
    }
}
