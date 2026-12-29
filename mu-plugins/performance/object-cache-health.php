<?php

/**
 * Verify that the persistent object cache really works
 *
 * Plugin name:       Object Cache Health
 * Plugin URI:        https://openwpclub.com
 * Description:       Checks daily whether a persistent object cache (Redis/Memcached) is installed and actually round-trips values, and shows the result in the Operations Center. Catches the common case of a drop-in that silently fell back to non-persistent mode.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       object-cache-health
 */

defined('ABSPATH') or die();

const MU_OBJECT_CACHE_OPTION = 'mu_object_cache_health';

function mu_object_cache_check(): array
{
    $external = wp_using_ext_object_cache();
    $working  = false;
    $probe    = 'mu_probe_' . wp_generate_password(8, false);

    if ($external) {
        wp_cache_set($probe, 'ok', 'mu_health', 60);
        $working = 'ok' === wp_cache_get($probe, 'mu_health');
        wp_cache_delete($probe, 'mu_health');
    }

    return [
        'time'     => time(),
        'external' => (bool) $external,
        'working'  => (bool) $working,
    ];
}

add_action(
    'init',
    static function () {
        if (!wp_next_scheduled('mu_object_cache_health')) {
            wp_schedule_event(time() + 600, 'daily', 'mu_object_cache_health');
        }
    },
    10,
    0
);

add_action(
    'mu_object_cache_health',
    static function () {
        $previous = get_option(MU_OBJECT_CACHE_OPTION, []);
        $result   = mu_object_cache_check();

        // Persistence proof: the marker set during the previous run must still be there.
        if ($result['external']) {
            $marker = wp_cache_get('mu_persist_marker', 'mu_health');
            $result['persistent'] = !empty($previous['time']) && (int) $marker === (int) $previous['time'];
            wp_cache_set('mu_persist_marker', $result['time'], 'mu_health', 0);
        } else {
            $result['persistent'] = false;
        }

        // "persistent" is only meaningful from the second run onwards.
        $lost_persistence = $result['external'] && !empty($previous['persistent_checked']) && !$result['persistent'];
        $result['persistent_checked'] = $result['external'];

        update_option(MU_OBJECT_CACHE_OPTION, $result, false);

        if ($result['external'] && (!$result['working'] || $lost_persistence)) {
            mu_alert('Object cache is not working', 'An object cache drop-in is installed but values are not kept between requests (or cannot be read back). Check the Redis/Memcached connection.', 'object-cache', DAY_IN_SECONDS);
        }
    },
    10,
    0
);

add_filter(
    'mu_operations_status_rows',
    static function ($rows) {
        $report = get_option(MU_OBJECT_CACHE_OPTION, []);
        if (!$report) {
            $rows['Object cache'] = 'Not checked yet';
        } elseif (!$report['external']) {
            $rows['Object cache'] = 'Not installed (no persistent cache)';
        } else {
            $rows['Object cache'] = !$report['working'] ? 'Installed but NOT responding' : (!empty($report['persistent']) ? 'Working (persistent)' : 'Installed (persistence not yet confirmed)');
        }
        return $rows;
    }
);

add_filter(
    'site_status_tests',
    static function ($tests) {
        $tests['direct']['mu_object_cache'] = [
            'label' => 'Persistent object cache',
            'test'  => static function () {
                $report = get_option(MU_OBJECT_CACHE_OPTION, []);
                $ok     = !empty($report['external']) && !empty($report['working']);
                return [
                    'label'       => $ok ? 'A persistent object cache is working' : 'No working persistent object cache',
                    'status'      => $ok ? 'good' : 'recommended',
                    'badge'       => ['label' => 'Performance', 'color' => $ok ? 'green' : 'orange'],
                    'description' => '<p>A Redis or Memcached object cache reduces database queries on every request.</p>',
                    'actions'     => '',
                    'test'        => 'mu_object_cache',
                ];
            },
        ];
        return $tests;
    }
);
