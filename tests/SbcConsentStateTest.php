<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SbcConsentStateTest extends TestCase
{
    private const NOW = 1_760_000_000;
    private const ID = '0123456789abcdef0123456789abcdef01234567';

    /** @var list<array{id:int, technical:bool}> */
    private array $finalities = [
        ['id' => 1, 'technical' => true],
        ['id' => 3, 'technical' => false],
        ['id' => 4, 'technical' => false],
    ];

    private function main(int $v = 1, ?int $ts = null, array $c = ['1' => 1, '3' => 0, '4' => 1]): string
    {
        return (string) json_encode(['v' => $v, 'ts' => $ts ?? self::NOW - 100, 'id' => self::ID, 'c' => $c]);
    }

    public function testValidMainCookie(): void
    {
        $parsed = SbcConsentState::parseMain($this->main(), 1, 180, self::NOW);
        $this->assertNotNull($parsed);
        $this->assertSame([1 => true, 3 => false, 4 => true], $parsed['choices']);
        $this->assertSame(self::ID, $parsed['id']);
    }

    public function testMainCookieStillPercentEncoded(): void
    {
        $raw = rawurlencode($this->main());
        $this->assertNotNull(SbcConsentState::parseMain($raw, 1, 180, self::NOW));
    }

    public function testOldPolicyVersionIsIgnored(): void
    {
        $this->assertNull(SbcConsentState::parseMain($this->main(1), 2, 180, self::NOW));
        $this->assertNotNull(SbcConsentState::parseMain($this->main(3), 2, 180, self::NOW));
    }

    public function testExpiredCookieIsIgnored(): void
    {
        $old = self::NOW - 181 * 86400;
        $this->assertNull(SbcConsentState::parseMain($this->main(1, $old), 1, 180, self::NOW));
        $this->assertNotNull(SbcConsentState::parseMain($this->main(1, $old), 1, 365, self::NOW));
    }

    public function testGarbageIsIgnored(): void
    {
        foreach ([null, '', 'abc', '{', '[]', '{"v":1}', '{"v":"x","ts":1,"c":{}}', '{"v":1,"ts":' . self::NOW . ',"c":"1"}', str_repeat('a', 5000)] as $raw) {
            $this->assertNull(SbcConsentState::parseMain($raw, 1, 180, self::NOW), (string) $raw);
        }
    }

    public function testBadIdIsDroppedButCookieKept(): void
    {
        $raw = (string) json_encode(['v' => 1, 'ts' => self::NOW, 'id' => 'pas-hex', 'c' => ['3' => 1]]);
        $parsed = SbcConsentState::parseMain($raw, 1, 180, self::NOW);
        $this->assertNotNull($parsed);
        $this->assertSame('', $parsed['id']);
    }

    public function testLegacyCookieWithMarketingAndStatistics(): void
    {
        $raw = (string) json_encode(['consents' => [
            'cookiesplus-finality-1' => 'on',
            'cookiesplus-finality-3' => 'off',
            'cookiesplus-finality-4' => 'on',
        ], 'consent_date' => '2026-10-01 10:00:00']);
        $this->assertSame([1 => true, 3 => false, 4 => true], SbcConsentState::parseLegacy($raw, [3, 4]));
    }

    public function testLegacyCookieOnlyTechnicalIsTreatedAsAbsent(): void
    {
        // Cas réellement observé : seule la finalité technique est présente.
        $raw = '{"gtm_consent_mode":{"ad_storage":"denied"},"muet_consent_mode":[],"consents":{"cookiesplus-finality-1":"on"}}';
        $this->assertNull(SbcConsentState::parseLegacy($raw, [3, 4]));
    }

    public function testLegacyCookieWithoutConsentsObject(): void
    {
        $this->assertNull(SbcConsentState::parseLegacy('{"gtm_consent_mode":[]}', [3, 4]));
        $this->assertNull(SbcConsentState::parseLegacy('{"consents":[]}', [3, 4]));
        $this->assertNull(SbcConsentState::parseLegacy('pas du json', [3, 4]));
    }

    public function testLegacyCookieOneKnownFinalityIsEnough(): void
    {
        $raw = '{"consents":{"cookiesplus-finality-4":"off"}}';
        $this->assertSame([4 => false], SbcConsentState::parseLegacy($raw, [3, 4]));
    }

    public function testLegacyValuesOtherThanOnAreRefusals(): void
    {
        $raw = '{"consents":{"cookiesplus-finality-3":"yes","cookiesplus-finality-4":true,"autre":"on","cookiesplus-finality-x":"on"}}';
        $this->assertSame([3 => false, 4 => false], SbcConsentState::parseLegacy($raw, [3, 4]));
    }

    public function testResolvePrefersMainCookie(): void
    {
        $cookies = [
            'sbcookies' => $this->main(1, null, ['1' => 1, '3' => 1, '4' => 0]),
            'cookiesplus' => '{"consents":{"cookiesplus-finality-3":"off","cookiesplus-finality-4":"on"}}',
        ];
        $state = SbcConsentState::resolve($cookies, $this->finalities, 1, 180, self::NOW);
        $this->assertSame('main', $state['source']);
        $this->assertTrue(SbcConsentState::isGranted($state, 3, $this->finalities));
        $this->assertFalse(SbcConsentState::isGranted($state, 4, $this->finalities));
    }

    public function testResolveFallsBackToLegacy(): void
    {
        $cookies = ['cookiesplus' => '{"consents":{"cookiesplus-finality-3":"on","cookiesplus-finality-4":"off"}}'];
        $state = SbcConsentState::resolve($cookies, $this->finalities, 1, 180, self::NOW);
        $this->assertSame('legacy', $state['source']);
        $this->assertTrue(SbcConsentState::isGranted($state, 3, $this->finalities));
        $this->assertFalse(SbcConsentState::isGranted($state, 4, $this->finalities));

        $this->assertNull(SbcConsentState::resolve($cookies, $this->finalities, 1, 180, self::NOW, false));
    }

    public function testExpiredMainCookieIsNotReplacedByLegacy(): void
    {
        $cookies = [
            'sbcookies' => $this->main(1, self::NOW - 400 * 86400),
            'cookiesplus' => '{"consents":{"cookiesplus-finality-3":"on","cookiesplus-finality-4":"on"}}',
        ];
        $this->assertNull(SbcConsentState::resolve($cookies, $this->finalities, 1, 180, self::NOW));
    }

    public function testResolveWithNothing(): void
    {
        $this->assertNull(SbcConsentState::resolve([], $this->finalities, 1, 180, self::NOW));
    }

    public function testIsGranted(): void
    {
        // Technique : toujours, même sans cookie. Non technique sans cookie : jamais. Inconnue : jamais.
        $this->assertTrue(SbcConsentState::isGranted(null, 1, $this->finalities));
        $this->assertFalse(SbcConsentState::isGranted(null, 3, $this->finalities));
        $this->assertFalse(SbcConsentState::isGranted(['source' => 'main', 'choices' => [9 => true]], 9, $this->finalities));
    }
}
