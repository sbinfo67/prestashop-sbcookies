<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SbcGcmTest extends TestCase
{
    /** Réglage tel qu'observé en production (C_P_GTM_CONSENT de Cookies Plus). */
    private const CP_JSON = '{"1":{"cookiesPlusFinality":"1","gtmFinality":{"functionality_storage":true,"personalization_storage":true,"security_storage":true},"firingEvent":""},"3":{"cookiesPlusFinality":"3","gtmFinality":{"analytics_storage":true},"firingEvent":""},"4":{"cookiesPlusFinality":"4","gtmFinality":{"ad_storage":true,"ad_user_data":true,"ad_personalization":true},"firingEvent":""}}';

    public function testNormalizeKeepsKnownTypesInCanonicalOrder(): void
    {
        $this->assertSame(
            ['ad_storage', 'analytics_storage'],
            SbcGcm::normalize('analytics_storage, ad_storage,inconnu,ad_storage')
        );
        $this->assertSame([], SbcGcm::normalize(''));
        $this->assertSame(['security_storage'], SbcGcm::normalize(['security_storage', 42]));
        $this->assertSame('ad_storage,ad_user_data', SbcGcm::toCsv(['ad_user_data', 'ad_storage']));
    }

    public function testImportOfCookiesPlusJson(): void
    {
        $map = SbcGcm::fromCookiesPlusJson(self::CP_JSON);
        $this->assertSame([1, 3, 4], array_keys($map));
        $this->assertSame(['functionality_storage', 'personalization_storage', 'security_storage'], $map[1]);
        $this->assertSame(['analytics_storage'], $map[3]);
        $this->assertSame(['ad_storage', 'ad_user_data', 'ad_personalization'], $map[4]);
    }

    public function testOnlyTrueFlagsAreImported(): void
    {
        $json = '{"3":{"gtmFinality":{"analytics_storage":false,"ad_storage":true,"inconnu":true}}}';
        $this->assertSame([3 => ['ad_storage']], SbcGcm::fromCookiesPlusJson($json));
    }

    public function testBrokenJsonGivesNothing(): void
    {
        $this->assertSame([], SbcGcm::fromCookiesPlusJson(null));
        $this->assertSame([], SbcGcm::fromCookiesPlusJson(''));
        $this->assertSame([], SbcGcm::fromCookiesPlusJson('{pas du json'));
        $this->assertSame([], SbcGcm::fromCookiesPlusJson('"texte"'));
        $this->assertSame([], SbcGcm::fromCookiesPlusJson('{"x":{"gtmFinality":{"ad_storage":true}},"0":{"gtmFinality":{"ad_storage":true}}}'));
    }

    /**
     * @return list<array{id:int, technical:bool, gcm:list<string>}>
     */
    private static function finalities(): array
    {
        return [
            ['id' => 1, 'technical' => true, 'gcm' => ['functionality_storage', 'personalization_storage', 'security_storage']],
            ['id' => 3, 'technical' => false, 'gcm' => ['analytics_storage']],
            ['id' => 4, 'technical' => false, 'gcm' => ['ad_storage', 'ad_user_data', 'ad_personalization']],
        ];
    }

    public function testUpdateStateRejectAllKeepsTechnicalGranted(): void
    {
        $state = SbcGcm::updateState(self::finalities(), [3 => false, 4 => false]);
        $this->assertCount(7, $state);
        $this->assertSame('granted', $state['functionality_storage']);
        $this->assertSame('granted', $state['security_storage']);
        $this->assertSame('denied', $state['analytics_storage']);
        $this->assertSame('denied', $state['ad_storage']);
    }

    public function testUpdateStateWithCustomChoices(): void
    {
        $state = SbcGcm::updateState(self::finalities(), [3 => true, 4 => false]);
        $this->assertSame('granted', $state['analytics_storage']);
        $this->assertSame('denied', $state['ad_user_data']);
        $this->assertSame('denied', $state['ad_personalization']);

        $all = SbcGcm::updateState(self::finalities(), [3 => true, 4 => true]);
        $this->assertSame(array_fill_keys(SbcGcm::TYPES, 'granted'), $all);
    }

    public function testUpdateStateWithNoChoiceAtAll(): void
    {
        $state = SbcGcm::updateState(self::finalities(), []);
        $this->assertSame('denied', $state['analytics_storage']);
        $this->assertSame('granted', $state['personalization_storage']);
    }
}
