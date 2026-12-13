<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SbcBotDetectorTest extends TestCase
{
    #[DataProvider('userAgents')]
    public function testDefaultList(string $userAgent, bool $expected): void
    {
        $this->assertSame($expected, (new SbcBotDetector())->isBot($userAgent), $userAgent);
    }

    /** @return array<string, array{string,bool}> */
    public static function userAgents(): array
    {
        return [
            'googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', true],
            'bing' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', true],
            'lighthouse' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome-Lighthouse', true],
            'pagespeed' => ['Mozilla/5.0 (Linux; Android 11) Chrome/119 Mobile Safari/537.36 PageSpeed', true],
            'gtmetrix' => ['Mozilla/5.0 GTmetrix', true],
            'ahrefs' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', true],
            'facebook' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', true],
            'casse mélangée' => ['GOOGLEBOT', true],
            'firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0', false],
            'safari mobile' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1', false],
            'chrome headless (tests)' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 HeadlessChrome/120.0 Safari/537.36', false],
            'vide' => ['', false],
        ];
    }

    public function testNullUserAgentIsNotABot(): void
    {
        $this->assertFalse((new SbcBotDetector())->isBot(null));
    }

    public function testCustomList(): void
    {
        $detector = new SbcBotDetector(' MonRobot | autre ||x');
        $this->assertTrue($detector->isBot('xx monrobot/1.0'));
        $this->assertTrue($detector->isBot('AUTRE'));
        // « x » (1 caractère) est ignoré : sinon tout User-Agent contenant un x serait pris pour un robot.
        $this->assertFalse($detector->isBot('Linux x86_64'));
    }

    public function testParseListDeduplicatesAndTrims(): void
    {
        $this->assertSame(['a1', 'b2'], SbcBotDetector::parseList(' a1 |b2| |a1|'));
    }

    public function testNormalizeList(): void
    {
        $this->assertSame('Googlebot|bingbot', SbcBotDetector::normalizeList(' Googlebot | bingbot ||Googlebot'));
        $this->assertSame('', SbcBotDetector::normalizeList(''));
        $this->assertNull(SbcBotDetector::normalizeList('ok|<script>'));
        $this->assertNull(SbcBotDetector::normalizeList('a(b)'));
    }

    public function testDefaultListIsValid(): void
    {
        $this->assertSame(SbcBotDetector::DEFAULT_LIST, SbcBotDetector::normalizeList(SbcBotDetector::DEFAULT_LIST));
    }

    public function testMergeWithDefaultsAddsLighthouseKeepsImportedOrder(): void
    {
        $merged = SbcBotDetector::mergeWithDefaults('Ahrefs|google|Bing');
        $this->assertStringStartsWith('Ahrefs|google|Bing|', $merged);
        $this->assertTrue((new SbcBotDetector($merged))->isBot('Mozilla/5.0 Chrome-Lighthouse'));
        $this->assertTrue((new SbcBotDetector($merged))->isBot('Googlebot/2.1'));
        $this->assertFalse((new SbcBotDetector($merged))->isBot('Mozilla/5.0 (X11; Linux x86_64) Chrome/130 Safari/537.36'));
        // pas de doublon, insensible à la casse
        $this->assertSame(1, substr_count(strtolower($merged), 'googlebot|') + (int) (substr(strtolower($merged), -9) === 'googlebot'));
        $this->assertSame($merged, SbcBotDetector::mergeWithDefaults($merged));
    }
}
