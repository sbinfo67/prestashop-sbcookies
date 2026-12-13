<?php
/**
 * sbcookies - journal des consentements (preuve), ObjectModel.
 *
 * Le journal ne contient aucune donnée directement identifiante : identifiant aléatoire du visiteur (sha1),
 * IP tronquée (SbcIp::truncate), agent utilisateur et, pour un client connecté, son identifiant client.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SbcConsentLog extends ObjectModel
{
    public const ACTIONS = ['accept_all', 'reject_all', 'custom', 'import'];

    /** @var int */
    public $id_shop;
    /** @var string */
    public $consent_id;
    /** @var string */
    public $choices;
    /** @var string */
    public $action;
    /** @var int */
    public $policy_version = 1;
    /** @var string */
    public $ip;
    /** @var string */
    public $user_agent;
    /** @var int|null */
    public $id_customer;
    /** @var string */
    public $date_add;

    /**
     * @var array<string, mixed>
     */
    public static $definition = [
        'table' => 'sbcookies_consent_log',
        'primary' => 'id_sbcookies_consent_log',
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'consent_id' => ['type' => self::TYPE_STRING, 'validate' => 'isSha1', 'required' => true, 'size' => 40],
            'choices' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 512],
            'action' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'required' => true, 'size' => 16],
            'policy_version' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'ip' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 45],
            'user_agent' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 255],
            'id_customer' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'allow_null' => true],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    /**
     * Enregistre un consentement (l'IP doit déjà être tronquée).
     */
    public static function record(
        int $idShop,
        string $consentId,
        string $choicesJson,
        string $action,
        int $policyVersion,
        string $truncatedIp,
        string $userAgent,
        ?int $idCustomer
    ): bool {
        $log = new self();
        $log->id_shop = $idShop;
        $log->consent_id = $consentId;
        $log->choices = $choicesJson;
        $log->action = $action;
        $log->policy_version = $policyVersion;
        $log->ip = $truncatedIp;
        $log->user_agent = mb_substr($userAgent, 0, 255);
        $log->id_customer = $idCustomer !== null && $idCustomer > 0 ? $idCustomer : null;

        // add(true, true) : date_add automatique, NULL accepté pour id_customer.
        return (bool) $log->add(true, true);
    }

    /**
     * Nombre d'enregistrements récents pour une même IP tronquée (limitation de débit simple).
     */
    public static function countRecent(string $truncatedIp, int $seconds): int
    {
        // Coupure calculée en PHP : date_add est écrit avec le fuseau de PHP, pas celui de MySQL (NOW()).
        $since = date('Y-m-d H:i:s', time() - max(1, $seconds));

        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'sbcookies_consent_log`
             WHERE `ip` = \'' . pSQL($truncatedIp) . '\' AND `date_add` > \'' . pSQL($since) . '\''
        );
    }

    /**
     * Supprime les enregistrements plus anciens que la rétention (en mois). 0 = pas de purge.
     *
     * @return int nombre de lignes supprimées
     */
    public static function purge(int $months): int
    {
        if ($months <= 0) {
            return 0;
        }
        $db = Db::getInstance();
        // Coupure calculée en PHP (même fuseau que l'écriture de date_add).
        $cutoff = date('Y-m-d H:i:s', (int) strtotime('-' . $months . ' months'));
        $db->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'sbcookies_consent_log` WHERE `date_add` < \'' . pSQL($cutoff) . '\''
        );

        return (int) $db->Affected_Rows();
    }

    /**
     * Purge automatique : au plus une fois par jour (appelée à chaque enregistrement).
     */
    public static function purgeIfDue(int $months): void
    {
        if ($months <= 0) {
            return;
        }
        $last = (int) Configuration::get(SbcConfig::LAST_PURGE);
        if ($last > time() - 86400) {
            return;
        }
        // Marqueur posé d'abord : deux requêtes simultanées ne purgent pas deux fois.
        Configuration::updateValue(SbcConfig::LAST_PURGE, time());
        self::purge($months);
    }

    /**
     * Détache les enregistrements d'un client (droit à l'effacement) : on conserve la preuve du consentement,
     * désormais pseudonyme (identifiant aléatoire, IP tronquée), mais on retire le lien avec le compte.
     */
    public static function anonymizeCustomer(int $idCustomer): int
    {
        if ($idCustomer <= 0) {
            return 0;
        }
        $db = Db::getInstance();
        $db->execute(
            'UPDATE `' . _DB_PREFIX_ . 'sbcookies_consent_log` SET `id_customer` = NULL WHERE `id_customer` = ' . $idCustomer
        );

        return (int) $db->Affected_Rows();
    }

    /**
     * Enregistrements d'un client (droit d'accès).
     *
     * @return list<array<string, mixed>>
     */
    public static function exportCustomer(int $idCustomer): array
    {
        if ($idCustomer <= 0) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `date_add`, `action`, `choices`, `policy_version`, `ip`, `user_agent`
             FROM `' . _DB_PREFIX_ . 'sbcookies_consent_log` WHERE `id_customer` = ' . $idCustomer . ' ORDER BY `date_add` ASC'
        );

        return is_array($rows) ? $rows : [];
    }
}
