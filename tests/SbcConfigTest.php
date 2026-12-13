<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SbcConfigTest extends TestCase
{
    public function testDefaultsAreCoherent(): void
    {
        $defaults = SbcConfig::defaults();
        foreach (SbcConfig::COLOR_KEYS as $key => $short) {
            $this->assertArrayHasKey($key, $defaults);
            $this->assertTrue(SbcConfig::isColor((string) $defaults[$key]), $key);
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $short);
        }
        $this->assertSame(9, count(SbcConfig::COLOR_KEYS));
        $this->assertSame('modal', $defaults[SbcConfig::LAYOUT]);
        $this->assertSame(180, $defaults[SbcConfig::EXPIRY_DAYS]);
        $this->assertSame(36, $defaults[SbcConfig::LOG_RETENTION]);
        $this->assertSame(SbcBotDetector::DEFAULT_LIST, $defaults[SbcConfig::BOTS]);
        foreach (array_keys($defaults) as $key) {
            $this->assertStringStartsWith('SBC_', $key);
        }
    }

    public function testDefaultTextIsLocalised(): void
    {
        $this->assertStringContainsString('cookies', SbcConfig::defaultText('fr'));
        $this->assertStringContainsString('Nous utilisons', SbcConfig::defaultText('FR'));
        $this->assertStringContainsString('We use cookies', SbcConfig::defaultText('en'));
    }

    public function testSanitizeColor(): void
    {
        $this->assertSame('#AABBCC', SbcConfig::sanitizeColor('#aabbcc', '#000000'));
        $this->assertSame('#112233', SbcConfig::sanitizeColor('#123', '#000000'));
        $this->assertSame('#000000', SbcConfig::sanitizeColor('red', '#000000'));
        $this->assertSame('#000000', SbcConfig::sanitizeColor('#12345', '#000000'));
        $this->assertSame('#000000', SbcConfig::sanitizeColor(false, '#000000'));
        $this->assertSame('#000000', SbcConfig::sanitizeColor('#fff;background:url(x)', '#000000'));
    }

    public function testClampInt(): void
    {
        $this->assertSame(5, SbcConfig::clampInt('5', 1, 10, 3));
        $this->assertSame(10, SbcConfig::clampInt('50', 1, 10, 3));
        $this->assertSame(1, SbcConfig::clampInt(-4, 1, 10, 3));
        $this->assertSame(3, SbcConfig::clampInt('abc', 1, 10, 3));
        $this->assertSame(3, SbcConfig::clampInt('1.5', 1, 10, 3));
    }

    public function testClampFloat(): void
    {
        $this->assertSame('0.5', SbcConfig::clampFloat('0,5', 0.0, 1.0, 0.1));
        $this->assertSame('1', SbcConfig::clampFloat('7', 0.0, 1.0, 0.1));
        $this->assertSame('0', SbcConfig::clampFloat('-2', 0.0, 1.0, 0.1));
        $this->assertSame('0.1', SbcConfig::clampFloat('abc', 0.0, 1.0, 0.1));
        $this->assertSame('0.35', SbcConfig::clampFloat(0.35, 0.0, 1.0, 0.1));
    }

    public function testSanitizeCookieDomain(): void
    {
        $this->assertSame('', SbcConfig::sanitizeCookieDomain(''));
        $this->assertSame('.produitsdelaruche.fr', SbcConfig::sanitizeCookieDomain(' .ProduitsDeLaRuche.fr '));
        $this->assertSame('www.exemple.fr', SbcConfig::sanitizeCookieDomain('www.exemple.fr'));
        $this->assertNull(SbcConfig::sanitizeCookieDomain('exemple'));
        $this->assertNull(SbcConfig::sanitizeCookieDomain('exemple.fr; path=/'));
        $this->assertNull(SbcConfig::sanitizeCookieDomain('http://exemple.fr'));
    }

    public function testSanitizeCss(): void
    {
        $this->assertSame('.a > .b{color:red}', SbcConfig::sanitizeCss(".a > .b{color:red}"));
        $this->assertStringNotContainsString('<', SbcConfig::sanitizeCss('</style><script>alert(1)</script>'));
        $this->assertStringNotContainsString('@import', SbcConfig::sanitizeCss('@import url(//evil.example/x.css); .a{}'));
        $this->assertStringNotContainsString('javascript:', SbcConfig::sanitizeCss('.a{background:url(javascript:alert(1))}'));
        $this->assertSame(20000, strlen(SbcConfig::sanitizeCss(str_repeat('a', 30000))));
    }
}
