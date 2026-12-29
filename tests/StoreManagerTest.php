<?php

use PHPUnit\Framework\TestCase;

if (!function_exists('is_admin')) {
    function is_admin()
    {
        return false;
    }
}

require_once __DIR__ . '/SqliteWpdb.php';
require_once dirname(__DIR__) . '/mu-plugins/woocommerce/store-manager.php';

final class StoreManagerTest extends TestCase
{
    private const FROM = 1767225600; // 2026-01-01 00:00:00 UTC
    private const TO   = 1767312000; // 2026-01-02 00:00:00 UTC

    public function test_hpos_revenue_sums_paid_orders_of_the_day(): void
    {
        $db = new SqliteWpdb();
        $db->insert('wp_wc_orders', ['type' => 'shop_order', 'status' => 'wc-completed', 'total_amount' => '10.50', 'date_created_gmt' => '2026-01-01 08:00:00']);
        $db->insert('wp_wc_orders', ['type' => 'shop_order', 'status' => 'wc-processing', 'total_amount' => '4.25', 'date_created_gmt' => '2026-01-01 23:59:59']);
        // Not counted: unpaid, the next day, the day before, a refund.
        $db->insert('wp_wc_orders', ['type' => 'shop_order', 'status' => 'wc-pending', 'total_amount' => '100', 'date_created_gmt' => '2026-01-01 09:00:00']);
        $db->insert('wp_wc_orders', ['type' => 'shop_order', 'status' => 'wc-completed', 'total_amount' => '100', 'date_created_gmt' => '2026-01-02 00:00:00']);
        $db->insert('wp_wc_orders', ['type' => 'shop_order', 'status' => 'wc-completed', 'total_amount' => '100', 'date_created_gmt' => '2025-12-31 23:59:59']);
        $db->insert('wp_wc_orders', ['type' => 'shop_order_refund', 'status' => 'wc-completed', 'total_amount' => '-3', 'date_created_gmt' => '2026-01-01 10:00:00']);

        $this->assertEqualsWithDelta(14.75, (float) $db->get_var(MU_Store_Manager_Mode::revenue_query($db, true, self::FROM, self::TO)), 0.001);
    }

    public function test_posts_revenue_sums_paid_orders_of_the_day(): void
    {
        $db = new SqliteWpdb();
        $this->postOrder($db, 'wc-completed', '2026-01-01 08:00:00', '20');
        $this->postOrder($db, 'wc-processing', '2026-01-01 12:00:00', '2.5');
        $this->postOrder($db, 'wc-cancelled', '2026-01-01 12:00:00', '50');
        $this->postOrder($db, 'wc-completed', '2026-01-02 00:00:00', '50');

        $this->assertEqualsWithDelta(22.5, (float) $db->get_var(MU_Store_Manager_Mode::revenue_query($db, false, self::FROM, self::TO)), 0.001);
    }

    public function test_no_orders_gives_zero(): void
    {
        $db = new SqliteWpdb();
        $this->assertSame(0.0, (float) $db->get_var(MU_Store_Manager_Mode::revenue_query($db, true, self::FROM, self::TO)));
        $this->assertSame(0.0, (float) $db->get_var(MU_Store_Manager_Mode::revenue_query($db, false, self::FROM, self::TO)));
    }

    private function postOrder(SqliteWpdb $db, string $status, string $date, string $total): void
    {
        $id = $db->insert('wp_posts', ['post_type' => 'shop_order', 'post_status' => $status, 'post_date_gmt' => $date]);
        $db->insert('wp_postmeta', ['post_id' => $id, 'meta_key' => '_order_total', 'meta_value' => $total]);
    }
}
