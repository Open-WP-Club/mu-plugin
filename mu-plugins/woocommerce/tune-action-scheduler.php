<?php

/**
 * Tune the Action Scheduler queue runner
 *
 * Plugin name:       Tune Action Scheduler
 * Plugin URI:        https://openwpclub.com
 * Description:       Shortens how long finished Action Scheduler rows are kept (default 7 days instead of 31), keeps the queue runner within safe time limits, and raises batch size moderately. All values can be overridden with MU_AS_RETENTION_DAYS, MU_AS_TIME_LIMIT, MU_AS_BATCH_SIZE and MU_AS_CONCURRENT_BATCHES.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       tune-action-scheduler
 */

defined('ABSPATH') or die();

add_filter(
    'action_scheduler_retention_period',
    static function () {
        return (int) mu_config('as_retention_days', 7) * DAY_IN_SECONDS;
    },
    PHP_INT_MAX
);

add_filter(
    'action_scheduler_queue_runner_time_limit',
    static function () {
        return (int) mu_config('as_time_limit', 30);
    },
    PHP_INT_MAX
);

add_filter(
    'action_scheduler_queue_runner_batch_size',
    static function () {
        return (int) mu_config('as_batch_size', 50);
    },
    PHP_INT_MAX
);

add_filter(
    'action_scheduler_queue_runner_concurrent_batches',
    static function () {
        return (int) mu_config('as_concurrent_batches', 2);
    },
    PHP_INT_MAX
);
