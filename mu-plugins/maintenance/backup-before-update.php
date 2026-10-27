<?php

/**
 * Database export before core, plugin and theme updates
 *
 * Plugin name:       Backup Before Update
 * Plugin URI:        https://openwpclub.com
 * Description:       Writes a gzip-compressed SQL export of the WordPress tables to a protected folder right before any core/plugin/theme update runs, keeps the last 3, and never blocks the update if the export fails. Skips databases larger than MU_BACKUP_MAX_MB (default 512). Not a replacement for off-site backups.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       backup-before-update
 */

defined('ABSPATH') or die();

function mu_backup_database_size_mb(): float
{
    global $wpdb;

    $bytes = $wpdb->get_var($wpdb->prepare(
        'SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s AND table_name LIKE %s',
        DB_NAME,
        $wpdb->esc_like($wpdb->base_prefix) . '%'
    ));

    return (float) $bytes / MB_IN_BYTES;
}

/**
 * @return string|WP_Error Path of the written file.
 */
function mu_backup_database()
{
    global $wpdb;

    if (!function_exists('gzopen')) {
        return new WP_Error('mu_backup_zlib', 'zlib is not available.');
    }

    $max = (float) mu_config('backup_max_mb', 512);
    if (mu_backup_database_size_mb() > $max) {
        return new WP_Error('mu_backup_size', sprintf('Database is larger than %d MB.', $max));
    }

    @set_time_limit(300);

    $dir  = mu_private_dir('db-backups');
    $file = sprintf('%s/%s-%s.sql.gz', $dir, wp_date('Ymd-His'), wp_generate_password(6, false));
    $gz   = @gzopen($file, 'wb6');
    if (!$gz) {
        return new WP_Error('mu_backup_write', 'Could not create the backup file.');
    }

    gzwrite($gz, "-- MU backup before update, " . gmdate('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->base_prefix) . '%'));
    foreach ($tables as $table) {
        $table  = str_replace('`', '', $table);
        $create = $wpdb->get_row("SHOW CREATE TABLE `{$table}`", ARRAY_N);
        gzwrite($gz, "DROP TABLE IF EXISTS `{$table}`;\n" . ($create[1] ?? '') . ";\n\n");

        $offset = 0;
        $chunk  = 500;
        do {
            $rows = $wpdb->get_results("SELECT * FROM `{$table}` LIMIT {$chunk} OFFSET {$offset}", ARRAY_A);
            foreach ((array) $rows as $row) {
                $values = array_map(static function ($value) use ($wpdb) {
                    return null === $value ? 'NULL' : "'" . $wpdb->remove_placeholder_escape(esc_sql((string) $value)) . "'";
                }, array_values($row));
                gzwrite($gz, "INSERT INTO `{$table}` VALUES (" . implode(',', $values) . ");\n");
            }
            $offset += $chunk;
        } while (count((array) $rows) === $chunk);

        gzwrite($gz, "\n");
    }

    gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($gz);

    // Keep only the newest backups.
    $keep  = (int) mu_config('backup_keep', 3);
    $files = (array) glob($dir . '/*.sql.gz');
    rsort($files);
    foreach (array_slice($files, $keep) as $old) {
        @unlink($old);
    }

    return $file;
}

add_filter(
    'upgrader_pre_install',
    static function ($response) {
        static $done = false;

        if ($done || is_wp_error($response)) {
            return $response;
        }
        $done = true;

        $result = mu_backup_database();
        if (is_wp_error($result)) {
            mu_log('backup', 'Skipped: ' . $result->get_error_message());
            update_option('mu_backup_last', ['time' => time(), 'ok' => false, 'message' => $result->get_error_message()], false);
        } else {
            update_option('mu_backup_last', ['time' => time(), 'ok' => true, 'message' => basename($result)], false);
        }

        return $response; // Never block the update itself.
    },
    5,
    1
);

add_filter(
    'mu_operations_status_rows',
    static function ($rows) {
        $last = get_option('mu_backup_last', []);
        if ($last) {
            $rows['Last pre-update backup'] = human_time_diff((int) $last['time'], time()) . ' ago - ' . ($last['ok'] ? 'ok' : 'skipped: ' . $last['message']);
        }
        return $rows;
    }
);
