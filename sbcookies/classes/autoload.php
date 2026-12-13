<?php
/**
 * sbcookies - chargement manuel des classes (pas de Composer).
 *
 * Chargement paresseux : une classe n'est lue que lorsqu'elle est utilisée. Les classes « pures »
 * (SbcBotDetector, SbcConsentState, SbcGcm, SbcIp, SbcConfig, SbcImporter) ne dépendent pas de PrestaShop au
 * chargement, ce qui permet de les tester avec PHPUnit sans le cœur ; les ObjectModel ne sont chargés que
 * dans PrestaShop.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_') && !defined('SBCOOKIES_TESTING')) {
    exit;
}

if (!function_exists('sbcookiesAutoload')) {
    /**
     * @param string $class
     */
    function sbcookiesAutoload($class): void
    {
        static $known = [
            'SbcFinality', 'SbcCookie', 'SbcConsentLog', 'SbcConfig', 'SbcImporter',
            'SbcBotDetector', 'SbcConsentState', 'SbcGcm', 'SbcIp',
        ];
        if (is_string($class) && in_array($class, $known, true)) {
            require_once __DIR__ . '/' . $class . '.php';
        }
    }

    spl_autoload_register('sbcookiesAutoload');
}
