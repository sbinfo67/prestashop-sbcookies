<?php
/**
 * sbcookies - détection des robots d'indexation / de mesure par leur User-Agent (classe pure).
 *
 * La liste est un texte « a|b|c » (réglage SBC_BOTS). La recherche est une simple recherche de sous-chaîne,
 * insensible à la casse : aucune expression régulière n'est construite à partir du réglage.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_') && !defined('SBCOOKIES_TESTING')) {
    exit;
}

final class SbcBotDetector
{
    /** Liste de base (réglage par défaut). « HeadlessChrome » n'y figure volontairement pas (tests automatisés). */
    public const DEFAULT_LIST = 'Googlebot|Google-InspectionTool|GoogleOther|AdsBot-Google|Mediapartners-Google|bingbot|BingPreview|DuckDuckBot|YandexBot|Baiduspider|Applebot|Slurp|Lighthouse|Chrome-Lighthouse|PageSpeed|GTmetrix|Pingdom|UptimeRobot|AhrefsBot|SemrushBot|MJ12bot|DotBot|facebookexternalhit|Twitterbot|LinkedInBot|Slackbot|Discordbot|GPTBot|ClaudeBot|PerplexityBot|CCBot|Amazonbot|Bytespider';

    /** @var list<string> motifs en minuscules */
    private array $needles;

    public function __construct(string $list = self::DEFAULT_LIST)
    {
        $this->needles = array_map('strtolower', self::parseList($list));
    }

    /**
     * Découpe « a|b|c » : espaces retirés, éléments vides ou trop courts (< 2 caractères) ignorés, doublons retirés.
     *
     * @return list<string>
     */
    public static function parseList(string $list): array
    {
        $out = [];
        foreach (explode('|', $list) as $item) {
            $item = trim($item);
            if (strlen($item) < 2 || in_array($item, $out, true)) {
                continue;
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Complète une liste (par exemple celle reprise de Cookies Plus, qui ne connaît ni Lighthouse ni PageSpeed) avec les
     * éléments de la liste de base qui lui manquent (comparaison insensible à la casse) ; l'ordre d'origine est gardé.
     */
    public static function mergeWithDefaults(string $list): string
    {
        $items = self::parseList($list);
        $seen = [];
        foreach ($items as $item) {
            $seen[strtolower($item)] = true;
        }
        foreach (self::parseList(self::DEFAULT_LIST) as $item) {
            if (!isset($seen[strtolower($item)])) {
                $items[] = $item;
                $seen[strtolower($item)] = true;
            }
        }

        return implode('|', $items);
    }

    /**
     * Valide et normalise la saisie du back-office. Retourne null si un élément contient des caractères interdits.
     */
    public static function normalizeList(string $list): ?string
    {
        $items = [];
        foreach (explode('|', $list) as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (!preg_match('~^[A-Za-z0-9 ._/+-]{2,64}$~', $item)) {
                return null;
            }
            $items[] = $item;
        }

        return implode('|', self::parseList(implode('|', $items)));
    }

    public function isBot(?string $userAgent): bool
    {
        $userAgent = strtolower(trim((string) $userAgent));
        if ($userAgent === '') {
            return false;
        }
        foreach ($this->needles as $needle) {
            if (strpos($userAgent, $needle) !== false) {
                return true;
            }
        }

        return false;
    }
}
