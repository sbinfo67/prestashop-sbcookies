<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SbcIpTest extends TestCase
{
    #[DataProvider('truncations')]
    public function testTruncate(string $input, string $expected): void
    {
        $this->assertSame($expected, SbcIp::truncate($input));
    }

    /** @return array<string, array{string,string}> */
    public static function truncations(): array
    {
        return [
            'ipv4' => ['192.0.2.57', '192.0.2.0'],
            'ipv4 déjà tronquée' => ['192.0.2.0', '192.0.2.0'],
            'ipv4 avec espaces' => [' 203.0.113.250 ', '203.0.113.0'],
            'ipv6 complète' => ['2001:db8:1:2:3:4:5:6', '2001:db8:1::'],
            'ipv6 abrégée' => ['2001:db8:abcd:12::9', '2001:db8:abcd::'],
            'ipv6 loopback' => ['::1', '::'],
            'ipv6 avec zone' => ['fe80::1%eth0', 'fe80::'],
            'ipv4 mappée' => ['::ffff:192.0.2.57', '192.0.2.0'],
            'invalide' => ['pas-une-ip', ''],
            'vide' => ['', ''],
            'ipv4 hors plage' => ['999.1.1.1', ''],
        ];
    }

    public function testIpv6Keeps48BitsAtMost(): void
    {
        $out = SbcIp::truncate('2a01:e0a:1234:5678:9abc:def0:1234:5678');
        $this->assertSame('2a01:e0a:1234::', $out);
        $this->assertLessThanOrEqual(45, strlen($out));
    }

    public function testResolvePrefersValidCloudflareHeader(): void
    {
        $this->assertSame('198.51.100.7', SbcIp::resolve('198.51.100.7', '10.0.0.1'));
        $this->assertSame('2001:db8::1', SbcIp::resolve(' 2001:db8::1 ', '10.0.0.1'));
    }

    public function testResolveFallsBackWhenHeaderMissingOrInvalid(): void
    {
        $this->assertSame('10.0.0.1', SbcIp::resolve(null, '10.0.0.1'));
        $this->assertSame('10.0.0.1', SbcIp::resolve('', '10.0.0.1'));
        $this->assertSame('10.0.0.1', SbcIp::resolve('<script>', '10.0.0.1'));
    }
}
