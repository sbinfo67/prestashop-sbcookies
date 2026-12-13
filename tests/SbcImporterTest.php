<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SbcImporterTest extends TestCase
{
    /**
     * @param mixed            $raw
     * @param string|int|null  $expected
     */
    #[DataProvider('settings')]
    public function testConvertSetting(string $key, $raw, $expected): void
    {
        $this->assertSame($expected, SbcImporter::convertSetting($key, $raw));
    }

    /** @return array<string, array{string, mixed, string|int|null}> */
    public static function settings(): array
    {
        return [
            'activé' => [SbcConfig::ENABLED, '1', 1],
            'désactivé' => [SbcConfig::ENABLED, '0', 0],
            'absent (false)' => [SbcConfig::ENABLED, false, null],
            'vide' => [SbcConfig::ENABLED, '', null],
            'null' => [SbcConfig::OVERLAY, null, null],
            'position centre' => [SbcConfig::LAYOUT, 'center', 'modal'],
            'position bas' => [SbcConfig::LAYOUT, 'bottom', 'bar'],
            'position haut' => [SbcConfig::LAYOUT, 'top', 'bar'],
            'cms' => [SbcConfig::POLICY_CMS, '7', 7],
            'cms nul' => [SbcConfig::POLICY_CMS, '0', null],
            'cms texte' => [SbcConfig::POLICY_CMS, 'x', null],
            'durée' => [SbcConfig::EXPIRY_DAYS, '365', 365],
            'durée absurde' => [SbcConfig::EXPIRY_DAYS, '99999', 730],
            'durée invalide' => [SbcConfig::EXPIRY_DAYS, 'abc', null],
            'opacité' => [SbcConfig::OVERLAY_OPACITY, '0.7', '0.7'],
            'opacité virgule' => [SbcConfig::OVERLAY_OPACITY, '0,3', '0.3'],
            'opacité en pourcentage' => [SbcConfig::OVERLAY_OPACITY, '60', '0.6'],
            'opacité texte' => [SbcConfig::OVERLAY_OPACITY, 'x', null],
            'couleur' => ['SBC_COLOR_BG', '#aabbcc', '#AABBCC'],
            'couleur sans dièse' => ['SBC_COLOR_BG', '20bf6b', '#20BF6B'],
            'couleur courte' => ['SBC_COLOR_TEXT', '#fff', '#FFFFFF'],
            'couleur invalide' => ['SBC_COLOR_TEXT', 'rouge', null],
            'robots (complétés par la liste de base)' => [SbcConfig::BOTS, 'Googlebot|bingbot', 'Googlebot|bingbot|' . implode('|', array_values(array_filter(SbcBotDetector::parseList(SbcBotDetector::DEFAULT_LIST), static fn (string $b): bool => !in_array(strtolower($b), ['googlebot', 'bingbot'], true))))],
            'robots invalides' => [SbcConfig::BOTS, 'Googlebot|<b>', null],
            'css' => [SbcConfig::CUSTOM_CSS, '.a{color:red}', '.a{color:red}'],
            'css dangereux nettoyé' => [SbcConfig::CUSTOM_CSS, '</style><script>x</script>', '/style>script>x/script>'],
            'css vide' => [SbcConfig::CUSTOM_CSS, '   ', null],
        ];
    }

    public function testEverySettingMapTargetIsAKnownSetting(): void
    {
        $defaults = SbcConfig::defaults();
        foreach (SbcImporter::SETTINGS_MAP as $sbcKey => $candidates) {
            $this->assertArrayHasKey($sbcKey, $defaults);
            $this->assertNotEmpty($candidates);
            foreach ($candidates as $cp) {
                $this->assertStringStartsWith('C_P_', $cp);
            }
        }
    }

    public function testCleanProviderRemovesLeadingTabs(): void
    {
        $this->assertSame('Google LLC', SbcImporter::cleanProvider("\t\t Google LLC \n"));
        $this->assertSame('Meta Platforms', SbcImporter::cleanProvider("Meta\u{00A0}\tPlatforms"));
        $this->assertSame('', SbcImporter::cleanProvider("\t \t"));
    }

    public function testCleanPurposeStripsMarkup(): void
    {
        $this->assertSame('Mesure d\'audience & statistiques', SbcImporter::cleanPurpose("<p>Mesure d&#039;audience &amp;\t statistiques</p>"));
        $this->assertSame('Texte simple', SbcImporter::cleanPurpose('  Texte simple '));
    }

    public function testExtractChoices(): void
    {
        $data = '{"consents":{"cookiesplus-finality-1":"on","cookiesplus-finality-4":"on","cookiesplus-finality-3":"off"}}';
        $this->assertSame('{"1":1,"3":0,"4":1}', SbcImporter::extractChoices($data));
        $this->assertSame('{"3":1}', SbcImporter::extractChoices('{"consents":{"3":"on","x":"on","0":"on"}}'));
    }

    public function testExtractChoicesFallsBackToEmptyObject(): void
    {
        foreach ([null, '', 'pas du json', '{"autre":1}', '{"consents":[]}', '{"consents":{"x":"on"}}', '"texte"'] as $data) {
            $this->assertSame('{}', SbcImporter::extractChoices($data), (string) $data);
        }
    }

    public function testValidDate(): void
    {
        $this->assertSame('2026-10-01 10:00:00', SbcImporter::validDate('2026-10-01 10:00:00'));
        $this->assertNull(SbcImporter::validDate('0000-00-00 00:00:00'));
        $this->assertNull(SbcImporter::validDate('2026-02-30 10:00:00'));
        $this->assertNull(SbcImporter::validDate('2026-10-01'));
        $this->assertNull(SbcImporter::validDate(null));
        $this->assertNull(SbcImporter::validDate('2026-10-01 25:00:00'));
    }

    public function testBuildLogRow(): void
    {
        $row = SbcImporter::buildLogRow([
            'id_shop' => 1,
            'hash' => 'abc',
            'data' => '{"consents":{"cookiesplus-finality-4":"on"}}',
            'date' => '2026-01-02 03:04:05',
            'ip' => '192.0.2.57',
            'date_add' => '0000-00-00 00:00:00',
        ], 1, '2026-12-13 12:00:00');

        $this->assertSame(sha1('abc'), $row['consent_id']);
        $this->assertSame('import', $row['action']);
        $this->assertSame('{"4":1}', $row['choices']);
        $this->assertSame('192.0.2.0', $row['ip']);
        $this->assertSame('2026-01-02 03:04:05', $row['date_add']); // date_add invalide -> « date »
        $this->assertNull($row['id_customer']);
        $this->assertSame(1, $row['id_shop']);
    }

    public function testBuildLogRowWithPoorData(): void
    {
        $row = SbcImporter::buildLogRow(['hash' => 'x', 'ip' => 'n/a'], 2, '2026-12-13 12:00:00');
        $this->assertSame('{}', $row['choices']);
        $this->assertSame('', $row['ip']);
        $this->assertSame('2026-12-13 12:00:00', $row['date_add']);
        $this->assertSame(2, $row['id_shop']);
        $this->assertSame(40, strlen($row['consent_id']));
    }
}
