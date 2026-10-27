<?php

/**
 * Content-Security-Policy in report-only mode
 *
 * Plugin name:       CSP Report-Only
 * Plugin URI:        https://openwpclub.com
 * Description:       Sends a Content-Security-Policy-Report-Only header on the frontend and collects violation reports at /wp-json/mu/v1/csp-report so a real policy can be built without breaking the site. Nothing is blocked. Configure the policy with the mu_csp_report_only_policy filter or MU_CSP_POLICY.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       csp-report-only
 */

defined('ABSPATH') or die();

const MU_CSP_REPORTS_OPTION = 'mu_csp_reports';

/**
 * Default policy: deliberately permissive about inline code, strict about origins
 * (the usual WordPress baseline). Tighten it as the reports come in.
 */
function mu_csp_policy(): string
{
    $default = "default-src 'self' https: data: blob:; script-src 'self' https: 'unsafe-inline' 'unsafe-eval'; style-src 'self' https: 'unsafe-inline'; img-src 'self' https: data: blob:; frame-ancestors 'self'; object-src 'none'; base-uri 'self'";
    $policy  = (string) mu_config('csp_policy', $default);

    return (string) apply_filters('mu_csp_report_only_policy', $policy);
}

add_action(
    'send_headers',
    static function () {
        if (is_admin() || headers_sent()) {
            return;
        }

        $endpoint = rest_url('mu/v1/csp-report');
        header("Content-Security-Policy-Report-Only: " . mu_csp_policy() . '; report-uri ' . esc_url_raw($endpoint));
    }
);

add_action(
    'rest_api_init',
    static function () {
        register_rest_route('mu/v1', '/csp-report', [
            'methods'             => 'POST',
            'permission_callback' => '__return_true', // Browsers send reports unauthenticated.
            'callback'            => static function (WP_REST_Request $request) {
                $ip = mu_get_client_ip();
                if (mu_rate_limit_hit('csp', $ip, MINUTE_IN_SECONDS) > 30) {
                    return new WP_REST_Response(null, 429);
                }

                $raw = $request->get_body();
                if (strlen($raw) > 8192) {
                    return new WP_REST_Response(null, 413);
                }

                $data   = json_decode($raw, true);
                $report = is_array($data) && isset($data['csp-report']) && is_array($data['csp-report']) ? $data['csp-report'] : [];
                if (!$report) {
                    return new WP_REST_Response(null, 204);
                }

                $directive = sanitize_text_field((string) ($report['effective-directive'] ?? $report['violated-directive'] ?? 'unknown'));
                $blocked   = sanitize_text_field((string) ($report['blocked-uri'] ?? 'inline'));
                $blocked   = $blocked ? (wp_parse_url($blocked, PHP_URL_HOST) ?: $blocked) : 'inline';
                $key       = md5($directive . '|' . $blocked);

                $reports = get_option(MU_CSP_REPORTS_OPTION, []);
                $reports = is_array($reports) ? $reports : [];

                $count = isset($reports[$key]) ? (int) $reports[$key]['count'] + 1 : 1;
                unset($reports[$key]);
                $reports[$key] = [
                    'time'    => time(),
                    'event'   => $directive,
                    'message' => sprintf('%s (%d×) on %s', $blocked, $count, sanitize_text_field((string) wp_parse_url((string) ($report['document-uri'] ?? ''), PHP_URL_PATH))),
                    'count'   => $count,
                ];

                update_option(MU_CSP_REPORTS_OPTION, array_slice($reports, -100, null, true), false);

                return new WP_REST_Response(null, 204);
            },
        ]);
    }
);

// Surface the reports in the OpenWP Operations Center log viewer.
add_filter(
    'mu_operations_log_sources',
    static function ($sources) {
        $sources['csp'] = ['label' => 'CSP violation reports', 'option' => MU_CSP_REPORTS_OPTION];
        return $sources;
    }
);
