<?php
/**
 * sbcookies - lecture / écriture des réglages (Configuration, préfixe SBC_) et valeurs par défaut.
 *
 * Les méthodes statiques « pures » (defaults, sanitize*, clamp*) ne dépendent pas de PrestaShop ; seules
 * get(), set(), installDefaults() et uninstall() utilisent Configuration (appelées uniquement dans PrestaShop).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_') && !defined('SBCOOKIES_TESTING')) {
    exit;
}

final class SbcConfig
{
    public const ENABLED = 'SBC_ENABLED';
    public const TEXT = 'SBC_TEXT';
    public const POLICY_CMS = 'SBC_POLICY_CMS';
    public const LAYOUT = 'SBC_LAYOUT';
    public const OVERLAY = 'SBC_OVERLAY';
    public const OVERLAY_OPACITY = 'SBC_OVERLAY_OPACITY';
    public const EXPIRY_DAYS = 'SBC_EXPIRY_DAYS';
    public const POLICY_VERSION = 'SBC_POLICY_VERSION';
    public const GCM_ENABLED = 'SBC_GCM_ENABLED';
    public const GCM_WAIT = 'SBC_GCM_WAIT_FOR_UPDATE';
    public const GCM_ADS_REDACTION = 'SBC_GCM_ADS_REDACTION';
    public const GCM_URL_PASSTHROUGH = 'SBC_GCM_URL_PASSTHROUGH';
    public const LEGACY_COOKIE = 'SBC_LEGACY_COOKIE';
    public const BOTS = 'SBC_BOTS';
    public const HIDE_FOR_BOTS = 'SBC_HIDE_FOR_BOTS';
    public const FOOTER_LINK = 'SBC_FOOTER_LINK';
    public const LOG_ENABLED = 'SBC_LOG_ENABLED';
    public const LOG_RETENTION = 'SBC_LOG_RETENTION_MONTHS';
    public const CUSTOM_CSS = 'SBC_CUSTOM_CSS';
    /** Réglage supplémentaire (hors cahier des charges) : domaine du cookie, vide = domaine de la page. */
    public const COOKIE_DOMAIN = 'SBC_COOKIE_DOMAIN';
    /** Marqueurs internes. */
    public const IMPORTED_AT = 'SBC_IMPORTED_AT';
    public const IMPORT_CURSOR = 'SBC_IMPORT_CURSOR';
    public const LAST_PURGE = 'SBC_LAST_PURGE';

    /**
     * Clé du réglage de couleur => clé donnée au gabarit banner.tpl dans $sbc.colors.
     *
     * @var array<string, string>
     */
    public const COLOR_KEYS = [
        'SBC_COLOR_BG' => 'bg',
        'SBC_COLOR_TEXT' => 'text',
        'SBC_COLOR_ACCEPT_BG' => 'accept_bg',
        'SBC_COLOR_ACCEPT_TEXT' => 'accept_text',
        'SBC_COLOR_REJECT_BG' => 'reject_bg',
        'SBC_COLOR_REJECT_TEXT' => 'reject_text',
        'SBC_COLOR_CUSTOM_BG' => 'custom_bg',
        'SBC_COLOR_CUSTOM_TEXT' => 'custom_text',
        'SBC_COLOR_CUSTOM_BORDER' => 'custom_border',
    ];

    /**
     * Tous les réglages (hors texte multilingue et marqueurs) avec leur valeur par défaut.
     *
     * @return array<string, string|int>
     */
    public static function defaults(): array
    {
        return [
            self::ENABLED => 1,
            self::POLICY_CMS => 0,
            self::LAYOUT => 'modal',
            self::OVERLAY => 1,
            self::OVERLAY_OPACITY => '0.5',
            'SBC_COLOR_BG' => '#FFFFFF',
            'SBC_COLOR_TEXT' => '#1F2937',
            'SBC_COLOR_ACCEPT_BG' => '#20BF6B',
            'SBC_COLOR_ACCEPT_TEXT' => '#FFFFFF',
            'SBC_COLOR_REJECT_BG' => '#20BF6B',
            'SBC_COLOR_REJECT_TEXT' => '#FFFFFF',
            'SBC_COLOR_CUSTOM_BG' => '#FFFFFF',
            'SBC_COLOR_CUSTOM_TEXT' => '#000000',
            'SBC_COLOR_CUSTOM_BORDER' => '#7A7A7A',
            self::EXPIRY_DAYS => 180,
            self::POLICY_VERSION => 1,
            self::GCM_ENABLED => 1,
            self::GCM_WAIT => 500,
            self::GCM_ADS_REDACTION => 1,
            self::GCM_URL_PASSTHROUGH => 0,
            self::LEGACY_COOKIE => 1,
            self::BOTS => SbcBotDetector::DEFAULT_LIST,
            self::HIDE_FOR_BOTS => 1,
            self::FOOTER_LINK => 0,
            self::LOG_ENABLED => 1,
            self::LOG_RETENTION => 36,
            self::CUSTOM_CSS => '',
            self::COOKIE_DOMAIN => '',
        ];
    }

    /**
     * Texte du bandeau par défaut (HTML), selon le code ISO de la langue ('fr' => français, sinon anglais).
     */
    public static function defaultText(string $isoCode): string
    {
        if (strtolower($isoCode) === 'fr') {
            return '<p>Nous utilisons des cookies pour faire fonctionner la boutique et, avec votre accord, pour '
                . 'mesurer l\'audience et personnaliser la publicité. Vous pouvez tout accepter, tout refuser ou '
                . 'choisir finalité par finalité, et modifier votre choix à tout moment.</p>';
        }

        return '<p>We use cookies to run the shop and, with your consent, to measure audience and personalise '
            . 'advertising. You can accept all, refuse all or choose purpose by purpose, and change your mind at '
            . 'any time.</p>';
    }

    /* ------------------------------------------------------------------ */
    /* Assainissement (fonctions pures)                                    */
    /* ------------------------------------------------------------------ */

    public static function isColor(string $value): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $value);
    }

    /**
     * Normalise une couleur en #RRGGBB (majuscules). #RGB est étendu ; tout le reste retombe sur $default.
     */
    public static function sanitizeColor($value, string $default): string
    {
        if (!is_string($value)) {
            return $default;
        }
        $value = trim($value);
        if (preg_match('/^#([0-9A-Fa-f])([0-9A-Fa-f])([0-9A-Fa-f])$/', $value, $m)) {
            $value = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }

        return self::isColor($value) ? strtoupper($value) : $default;
    }

    /**
     * Nombre entier borné ; $default si la valeur n'est pas un entier.
     *
     * @param mixed $value
     */
    public static function clampInt($value, int $min, int $max, int $default): int
    {
        $int = filter_var(is_string($value) ? trim($value) : $value, FILTER_VALIDATE_INT);
        if ($int === false) {
            return $default;
        }

        return max($min, min($max, (int) $int));
    }

    /**
     * Nombre décimal borné (virgule ou point acceptés), rendu avec un point et au plus 2 décimales.
     *
     * @param mixed $value
     */
    public static function clampFloat($value, float $min, float $max, float $default): string
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if (!is_numeric($value)) {
            $float = $default;
        } else {
            $float = max($min, min($max, (float) $value));
        }

        return rtrim(rtrim(number_format($float, 2, '.', ''), '0'), '.') ?: '0';
    }

    /**
     * Domaine de cookie : vide (domaine de la page) ou nom d'hôte valide, éventuellement précédé d'un point.
     * Retourne null si la saisie est invalide.
     */
    public static function sanitizeCookieDomain(string $value): ?string
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return '';
        }
        if (strlen($value) > 253 || !preg_match('/^\.?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $value)) {
            return null;
        }

        return $value;
    }

    /**
     * CSS personnalisé : il est injecté dans un élément <style>, donc tout ce qui pourrait en sortir est retiré
     * (« < » en particulier) ainsi que @import et javascript:. Le CSS reste utilisable (« > » conservé).
     */
    public static function sanitizeCss(string $css): string
    {
        $css = str_replace(["\0", '<'], '', $css);
        $css = preg_replace('/@import\b[^;]*;?/i', '', $css) ?? '';
        $css = preg_replace('/javascript\s*:/i', '', $css) ?? '';
        $css = preg_replace('/expression\s*\(/i', '(', $css) ?? '';

        return trim(mb_substr($css, 0, 20000));
    }

    /* ------------------------------------------------------------------ */
    /* Accès Configuration (PrestaShop uniquement)                         */
    /* ------------------------------------------------------------------ */

    /**
     * @return mixed
     */
    public static function get(string $key, ?int $idLang = null)
    {
        $value = $idLang === null ? Configuration::get($key) : Configuration::get($key, $idLang);
        if ($value === false || $value === null) {
            $defaults = self::defaults();

            return $defaults[$key] ?? '';
        }

        return $value;
    }

    public static function getBool(string $key): bool
    {
        return (bool) (int) self::get($key);
    }

    public static function getInt(string $key): int
    {
        return (int) self::get($key);
    }

    /**
     * Couleurs du bandeau, dans le format attendu par banner.tpl ($sbc.colors).
     *
     * @return array<string, string>
     */
    public static function getColors(): array
    {
        $defaults = self::defaults();
        $colors = [];
        foreach (self::COLOR_KEYS as $key => $short) {
            $colors[$short] = self::sanitizeColor(Configuration::get($key), (string) $defaults[$key]);
        }

        return $colors;
    }

    /**
     * Écrit les réglages par défaut absents (sans écraser une valeur existante : réinstallation).
     */
    public static function installDefaults(): bool
    {
        $ok = true;
        foreach (self::defaults() as $key => $value) {
            if (Configuration::hasKey($key)) {
                continue;
            }
            $ok = Configuration::updateValue($key, $value) && $ok;
        }

        // Texte multilingue.
        if (!Configuration::hasKey(self::TEXT)) {
            $texts = [];
            foreach (Language::getLanguages(false) as $language) {
                $texts[(int) $language['id_lang']] = self::defaultText((string) $language['iso_code']);
            }
            $ok = Configuration::updateValue(self::TEXT, $texts, true) && $ok;
        }

        return $ok;
    }

    /**
     * Supprime toutes les clés SBC_* du module (jamais celles de Cookies Plus : C_P_*).
     */
    public static function uninstall(): bool
    {
        $keys = array_merge(
            array_keys(self::defaults()),
            [self::TEXT, self::IMPORTED_AT, self::IMPORT_CURSOR, self::LAST_PURGE]
        );
        foreach ($keys as $key) {
            Configuration::deleteByName($key);
        }

        return true;
    }
}
