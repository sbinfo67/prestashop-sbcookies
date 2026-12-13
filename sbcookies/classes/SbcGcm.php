<?php
/**
 * sbcookies - Google Consent Mode v2 : types, lecture du réglage de Cookies Plus, calcul de la mise à jour
 * (classe pure, sans dépendance à PrestaShop).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_') && !defined('SBCOOKIES_TESTING')) {
    exit;
}

final class SbcGcm
{
    /** Les sept types du Consent Mode v2. */
    public const TYPES = [
        'ad_storage',
        'ad_user_data',
        'ad_personalization',
        'analytics_storage',
        'functionality_storage',
        'personalization_storage',
        'security_storage',
    ];

    /**
     * Ne garde que les types connus, sans doublon, dans l'ordre de TYPES.
     *
     * @param list<string>|string $types liste ou chaîne séparée par des virgules
     *
     * @return list<string>
     */
    public static function normalize($types): array
    {
        if (is_string($types)) {
            $types = explode(',', $types);
        }
        if (!is_array($types)) {
            return [];
        }
        $wanted = [];
        foreach ($types as $type) {
            if (is_string($type)) {
                $wanted[trim($type)] = true;
            }
        }

        return array_values(array_filter(self::TYPES, static fn (string $t): bool => isset($wanted[$t])));
    }

    /**
     * @param list<string>|string $types
     */
    public static function toCsv($types): string
    {
        return implode(',', self::normalize($types));
    }

    /**
     * Lit le réglage C_P_GTM_CONSENT de Cookies Plus (JSON) : {"<id>":{"gtmFinality":{"<type>":true,...},...},...}.
     * Retourne, par identifiant de finalité, la liste des types dont la valeur est true. Tout ce qui est
     * inattendu est ignoré (JSON invalide -> tableau vide).
     *
     * @return array<int, list<string>>
     */
    public static function fromCookiesPlusJson(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $key => $entry) {
            $id = filter_var($key, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0 || !is_array($entry)) {
                continue;
            }
            $flags = $entry['gtmFinality'] ?? null;
            if (!is_array($flags)) {
                continue;
            }
            $granted = [];
            foreach ($flags as $type => $value) {
                if ($value === true || $value === 1 || $value === '1' || $value === 'true') {
                    $granted[] = (string) $type;
                }
            }
            $out[$id] = self::normalize($granted);
        }

        return $out;
    }

    /**
     * Calcule l'état à envoyer par gtag('consent','update', …).
     * Un type est « granted » si au moins une finalité accordée (technique, ou cochée dans $choices) le porte.
     *
     * @param list<array{id:int, technical:bool, gcm:list<string>}> $finalities finalités actives
     * @param array<int, bool>                                      $choices    choix par identifiant de finalité
     *
     * @return array<string, string> les sept types => 'granted' | 'denied'
     */
    public static function updateState(array $finalities, array $choices): array
    {
        $state = array_fill_keys(self::TYPES, 'denied');
        foreach ($finalities as $finality) {
            $id = (int) $finality['id'];
            if (empty($finality['technical']) && empty($choices[$id])) {
                continue;
            }
            foreach (self::normalize($finality['gcm'] ?? []) as $type) {
                $state[$type] = 'granted';
            }
        }

        return $state;
    }
}
