<?php
/**
 * sbcookies - lecture côté serveur du consentement : cookie « sbcookies », puis cookie hérité « cookiesplus »
 * (classe pure, sans dépendance à PrestaShop).
 *
 * Format du cookie principal (valeur décodée) :
 *   {"v":1,"ts":1760000000,"id":"<40 hex>","c":{"1":1,"3":0,"4":1}}
 * Format du cookie hérité (valeur décodée) :
 *   {"consents":{"cookiesplus-finality-1":"on","cookiesplus-finality-3":"off"},"consent_date":"2026-01-01 10:00:00"}
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_') && !defined('SBCOOKIES_TESTING')) {
    exit;
}

final class SbcConsentState
{
    public const COOKIE = 'sbcookies';
    public const LEGACY_COOKIE = 'cookiesplus';
    public const LEGACY_KEY_PREFIX = 'cookiesplus-finality-';

    /** Taille maximale acceptée pour une valeur de cookie (protection contre les valeurs absurdes). */
    private const MAX_LENGTH = 4096;

    /**
     * Décode la valeur d'un cookie : PHP a déjà décodé le pourcentage dans $_COOKIE, on essaie donc d'abord la
     * valeur telle quelle, puis après rawurldecode (valeur double-encodée ou lue autrement).
     *
     * @return array<mixed>|null
     */
    public static function decode(?string $raw): ?array
    {
        if ($raw === null || $raw === '' || strlen($raw) > self::MAX_LENGTH) {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = json_decode(rawurldecode($raw), true);
        }

        return is_array($data) ? $data : null;
    }

    /**
     * Lit le cookie principal. Retourne null s'il est absent, illisible, d'une version de politique antérieure
     * à la version courante, ou expiré.
     *
     * @return array{v:int, ts:int, id:string, choices:array<int,bool>}|null
     */
    public static function parseMain(?string $raw, int $policyVersion, int $expiryDays, int $now): ?array
    {
        $data = self::decode($raw);
        if ($data === null) {
            return null;
        }
        $v = $data['v'] ?? null;
        $ts = $data['ts'] ?? null;
        $c = $data['c'] ?? null;
        if (!is_int($v) && !(is_string($v) && ctype_digit($v))) {
            return null;
        }
        if (!is_int($ts) && !(is_string($ts) && ctype_digit($ts))) {
            return null;
        }
        if (!is_array($c)) {
            return null;
        }
        $v = (int) $v;
        $ts = (int) $ts;
        if ($v < $policyVersion) {
            return null;
        }
        if ($ts <= 0 || $ts + max(1, $expiryDays) * 86400 < $now) {
            return null;
        }

        $choices = [];
        foreach ($c as $key => $value) {
            $id = filter_var($key, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                continue;
            }
            $choices[$id] = ($value === 1 || $value === true || $value === '1');
        }
        $id = isset($data['id']) && is_string($data['id']) && preg_match('/^[0-9a-f]{40}$/', $data['id'])
            ? $data['id'] : '';

        return ['v' => $v, 'ts' => $ts, 'id' => $id, 'choices' => $choices];
    }

    /**
     * Lit le cookie hérité de Cookies Plus. La reprise n'a lieu que si « consents » contient une clé
     * « cookiesplus-finality-N » pour AU MOINS UNE finalité active non technique ; sinon (objet absent, ou seulement
     * la finalité technique) le cookie est traité comme absent.
     *
     * @param list<int> $activeNonTechnicalIds identifiants des finalités actives et non techniques
     *
     * @return array<int,bool>|null choix par identifiant de finalité ("on" => true, tout le reste => false)
     */
    public static function parseLegacy(?string $raw, array $activeNonTechnicalIds): ?array
    {
        $data = self::decode($raw);
        if ($data === null || !isset($data['consents']) || !is_array($data['consents'])) {
            return null;
        }

        $choices = [];
        foreach ($data['consents'] as $key => $value) {
            if (!is_string($key) || strpos($key, self::LEGACY_KEY_PREFIX) !== 0) {
                continue;
            }
            $suffix = substr($key, strlen(self::LEGACY_KEY_PREFIX));
            if ($suffix === '' || !ctype_digit($suffix)) {
                continue;
            }
            $choices[(int) $suffix] = ($value === 'on');
        }

        $known = false;
        foreach ($activeNonTechnicalIds as $id) {
            if (array_key_exists((int) $id, $choices)) {
                $known = true;
                break;
            }
        }

        return $known ? $choices : null;
    }

    /**
     * Résout l'état à partir des cookies reçus.
     *
     * Le cookie hérité n'est consulté que si le cookie « sbcookies » est ABSENT (reprise au premier passage,
     * comme le fait sbcookies.js) : un cookie « sbcookies » périmé ou d'une ancienne version de politique ne se
     * « répare » pas avec l'ancien cookie, le choix doit être redemandé. Le réglage SBC_LEGACY_COOKIE ne gouverne que
     * l'ÉCRITURE du cookie hérité, jamais sa lecture ($legacyAllowed reste à true côté module).
     *
     * @param array<string, mixed>                  $cookies    typiquement $_COOKIE
     * @param list<array{id:int, technical:bool}>   $finalities finalités actives
     *
     * @return array{source:string, choices:array<int,bool>}|null source = 'main' ou 'legacy'
     */
    public static function resolve(array $cookies, array $finalities, int $policyVersion, int $expiryDays, int $now, bool $legacyAllowed = true): ?array
    {
        $main = isset($cookies[self::COOKIE]) && is_string($cookies[self::COOKIE]) ? $cookies[self::COOKIE] : null;
        if ($main !== null && $main !== '') {
            $parsed = self::parseMain($main, $policyVersion, $expiryDays, $now);

            return $parsed !== null ? ['source' => 'main', 'choices' => $parsed['choices']] : null;
        }

        if ($legacyAllowed) {
            $legacy = isset($cookies[self::LEGACY_COOKIE]) && is_string($cookies[self::LEGACY_COOKIE])
                ? $cookies[self::LEGACY_COOKIE] : null;
            $ids = [];
            foreach ($finalities as $finality) {
                if (empty($finality['technical'])) {
                    $ids[] = (int) $finality['id'];
                }
            }
            $choices = self::parseLegacy($legacy, $ids);
            if ($choices !== null) {
                return ['source' => 'legacy', 'choices' => $choices];
            }
        }

        return null;
    }

    /**
     * La finalité est-elle accordée ? Une finalité technique l'est toujours ; une finalité inconnue (ou inactive,
     * donc absente de $finalities) ne l'est jamais.
     *
     * @param array{source:string, choices:array<int,bool>}|null $state
     * @param list<array{id:int, technical:bool}>                $finalities
     */
    public static function isGranted(?array $state, int $idFinality, array $finalities): bool
    {
        foreach ($finalities as $finality) {
            if ((int) $finality['id'] !== $idFinality) {
                continue;
            }
            if (!empty($finality['technical'])) {
                return true;
            }

            return $state !== null && !empty($state['choices'][$idFinality]);
        }

        return false;
    }
}
