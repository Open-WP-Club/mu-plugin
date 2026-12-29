<?php

/**
 * Turn off product reviews and ratings
 *
 * Plugin name:       Disable WooCommerce Reviews
 * Plugin URI:        https://openwpclub.com
 * Description:       Disables product reviews and star ratings: removes the Reviews tab, rating output, and closes comments on all products. Existing reviews stay in the database untouched.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       disable-wc-reviews
 */

defined('ABSPATH') or die();

add_filter('woocommerce_product_tabs', static function ($tabs) {
    unset($tabs['reviews']);
    return $tabs;
}, 98);

add_filter('wc_product_enable_review_rating', '__return_false');
add_filter('woocommerce_product_get_reviews_allowed', '__return_false');
add_filter('woocommerce_product_get_rating_counts', '__return_empty_array');
add_filter('woocommerce_product_get_average_rating', '__return_zero');
add_filter('woocommerce_product_get_review_count', '__return_zero');

add_filter('comments_open', static function ($open, $post_id) {
    return 'product' === get_post_type($post_id) ? false : $open;
}, 20, 2);

// Rating schema in JSON-LD
add_filter('woocommerce_structured_data_product', static function ($markup) {
    unset($markup['aggregateRating'], $markup['review']);
    return $markup;
});
