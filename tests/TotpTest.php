<?php

use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/mu-plugins/security/totp-two-factor.php';
    }

    public function test_base32_round_trip(): void
    {
        $raw = random_bytes(20);

        $this->assertSame($raw, mu_totp_base32_decode(mu_totp_base32_encode($raw)));
    }

    /**
     * RFC 6238 appendix B (SHA-1): T=59 -> 94287082, T=1111111109 -> 07081804,
     * T=1234567890 -> 89005924. The plugin emits the last 6 digits.
     *
     * @dataProvider rfcVectors
     */
    public function test_matches_rfc_6238(int $time, string $expected): void
    {
        $secret = mu_totp_base32_encode('12345678901234567890');

        $this->assertSame($expected, mu_totp_code($secret, intdiv($time, 30)));
    }

    public static function rfcVectors(): array
    {
        return [
            'T=59'         => [59, '287082'],
            'T=1111111109' => [1111111109, '081804'],
            'T=1234567890' => [1234567890, '005924'],
        ];
    }

    public function test_match_accepts_adjacent_step_and_rejects_garbage(): void
    {
        $secret = mu_totp_base32_encode(random_bytes(20));
        $step   = (int) floor(time() / 30);

        $this->assertSame($step - 1, mu_totp_match($secret, mu_totp_code($secret, $step - 1)));
        $this->assertFalse(mu_totp_match($secret, '12345'));
        $this->assertFalse(mu_totp_match($secret, 'abcdef'));
    }
}
