<?php

use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['mu_test_filters']    = [];
        $GLOBALS['mu_test_transients'] = [];
        $_SERVER['REMOTE_ADDR']        = '203.0.113.9';
        unset($_SERVER['HTTP_CF_CONNECTING_IP']);
    }

    public function test_client_ip_uses_remote_addr(): void
    {
        $this->assertSame('203.0.113.9', mu_get_client_ip());
    }

    public function test_forged_proxy_header_is_ignored_without_trusted_proxy(): void
    {
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1';
        add_filter('mu_config_trusted_proxy_header', static fn() => 'HTTP_CF_CONNECTING_IP');

        $this->assertSame('203.0.113.9', mu_get_client_ip());
    }

    public function test_proxy_header_is_used_from_a_trusted_proxy(): void
    {
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1, 10.0.0.1';
        add_filter('mu_config_trusted_proxy_header', static fn() => 'HTTP_CF_CONNECTING_IP');
        add_filter('mu_config_trusted_proxies', static fn() => ['203.0.113.9']);

        $this->assertSame('198.51.100.1', mu_get_client_ip());
    }

    public function test_invalid_ip_falls_back(): void
    {
        $_SERVER['REMOTE_ADDR'] = 'not-an-ip';

        $this->assertSame('0.0.0.0', mu_get_client_ip());
    }

    public function test_anonymize_ip(): void
    {
        $this->assertSame('203.0.113.xxx', mu_anonymize_ip('203.0.113.9'));
        $this->assertSame('2001:db8:85a3::/48', mu_anonymize_ip('2001:db8:85a3:8d3:1319:8a2e:370:7348'));
        $this->assertSame('unknown', mu_anonymize_ip('garbage'));
    }

    public function test_config_default_and_filter(): void
    {
        $this->assertSame(7, mu_config('does_not_exist', 7));

        add_filter('mu_config_does_not_exist', static fn() => 9);
        $this->assertSame(9, mu_config('does_not_exist', 7));
    }

    public function test_rate_limit_counts_up(): void
    {
        $this->assertSame(1, mu_rate_limit_hit('t', 'a', 60));
        $this->assertSame(2, mu_rate_limit_hit('t', 'a', 60));
        $this->assertSame(2, mu_rate_limit_count('t', 'a'));
        $this->assertSame(1, mu_rate_limit_hit('t', 'b', 60));
    }

    public function test_append_log_rotates(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'mu');
        file_put_contents($file, str_repeat('x', 100));

        $this->assertTrue(mu_append_log($file, 'new', 50));
        $this->assertFileExists($file . '.1');
        $this->assertSame("new\n", file_get_contents($file));

        @unlink($file);
        @unlink($file . '.1');
    }
}
