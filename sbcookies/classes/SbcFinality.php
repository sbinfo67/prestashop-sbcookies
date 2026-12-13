<?php
/**
 * sbcookies - finalité de cookies (ObjectModel multilingue).
 *
 * Une finalité regroupe des cookies, est accordée ou refusée d'un bloc par le visiteur et porte la liste des types
 * Google Consent Mode v2 qu'elle autorise (gcm_types, CSV).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SbcFinality extends ObjectModel
{
    /** @var int */
    public $id_shop;
    /** @var bool */
    public $active = true;
    /** @var bool */
    public $technical = false;
    /** @var string liste CSV de types Consent Mode */
    public $gcm_types = '';
    /** @var int */
    public $position = 0;
    /** @var string */
    public $date_add;
    /** @var string */
    public $date_upd;

    /** @var string|array<int,string> */
    public $name;
    /** @var string|array<int,string> */
    public $description;

    /**
     * @var array<string, mixed>
     */
    public static $definition = [
        'table' => 'sbcookies_finality',
        'primary' => 'id_sbcookies_finality',
        'multilang' => true,
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'technical' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'gcm_types' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 255],
            'position' => ['type' => self::TYPE_INT, 'validate' => 'isInt'],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            // Champs multilingues.
            'name' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'required' => true, 'size' => 128],
            'description' => ['type' => self::TYPE_HTML, 'lang' => true, 'validate' => 'isCleanHtml'],
        ],
    ];

    public function __construct($id = null, $idLang = null, $idShop = null, $translator = null)
    {
        parent::__construct($id, $idLang, $idShop, $translator);
        if (!$this->id) {
            $this->id_shop = (int) Context::getContext()->shop->id;
        }
    }

    public function add($autoDate = true, $nullValues = false)
    {
        $this->gcm_types = SbcGcm::toCsv((string) $this->gcm_types);
        if (!$this->id_shop) {
            $this->id_shop = (int) Context::getContext()->shop->id;
        }
        // Nouvelle finalité : placée en dernier (positions numérotées à partir de 0).
        $this->position = self::getNextPosition((int) $this->id_shop);

        return parent::add($autoDate, $nullValues);
    }

    public function update($nullValues = false)
    {
        $this->gcm_types = SbcGcm::toCsv((string) $this->gcm_types);

        return parent::update($nullValues);
    }

    /**
     * Supprime la finalité et ses cookies déclarés.
     */
    public function delete()
    {
        $id = (int) $this->id;
        $result = parent::delete();
        if ($result && $id > 0) {
            $rows = Db::getInstance()->executeS(
                'SELECT `id_sbcookies_cookie` FROM `' . _DB_PREFIX_ . 'sbcookies_cookie` WHERE `id_sbcookies_finality` = ' . $id
            );
            foreach (is_array($rows) ? $rows : [] as $row) {
                $cookie = new SbcCookie((int) $row['id_sbcookies_cookie']);
                $cookie->delete();
            }
        }

        return $result;
    }

    public static function getNextPosition(int $idShop): int
    {
        $max = Db::getInstance()->getValue(
            'SELECT MAX(`position`) FROM `' . _DB_PREFIX_ . 'sbcookies_finality` WHERE `id_shop` = ' . $idShop
        );

        return $max === false || $max === null ? 0 : ((int) $max) + 1;
    }

    /**
     * Liste (id => nom) des finalités de la boutique, pour les menus déroulants du back-office.
     *
     * @return array<int, string>
     */
    public static function getNamesList(int $idLang, int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT f.`id_sbcookies_finality` AS id, fl.`name`
             FROM `' . _DB_PREFIX_ . 'sbcookies_finality` f
             LEFT JOIN `' . _DB_PREFIX_ . 'sbcookies_finality_lang` fl
                ON fl.`id_sbcookies_finality` = f.`id_sbcookies_finality` AND fl.`id_lang` = ' . $idLang . '
             WHERE f.`id_shop` = ' . $idShop . ' ORDER BY f.`position` ASC, f.`id_sbcookies_finality` ASC'
        );
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id']] = (string) $row['name'];
        }

        return $out;
    }

    /**
     * Finalités ACTIVES de la boutique avec leurs cookies ACTIFS, prêtes pour les gabarits.
     * Si le nom (ou la description) manque dans la langue demandée, la langue par défaut de la boutique sert de secours.
     *
     * @return list<array{id:int, name:string, description:string, technical:bool, gcm:list<string>, cookies:list<array{name:string, provider:string, provider_url:string, purpose:string, expiry:string}>}>
     */
    public static function getFrontData(int $idLang, int $idShop): array
    {
        $idDefault = (int) Configuration::get('PS_LANG_DEFAULT');
        $db = Db::getInstance();

        $rows = $db->executeS(
            'SELECT f.`id_sbcookies_finality` AS id, f.`technical`, f.`gcm_types`,
                    fl.`name` AS name, fl.`description` AS description,
                    fd.`name` AS name_default, fd.`description` AS description_default
             FROM `' . _DB_PREFIX_ . 'sbcookies_finality` f
             LEFT JOIN `' . _DB_PREFIX_ . 'sbcookies_finality_lang` fl
                ON fl.`id_sbcookies_finality` = f.`id_sbcookies_finality` AND fl.`id_lang` = ' . $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'sbcookies_finality_lang` fd
                ON fd.`id_sbcookies_finality` = f.`id_sbcookies_finality` AND fd.`id_lang` = ' . $idDefault . '
             WHERE f.`active` = 1 AND f.`id_shop` = ' . $idShop . '
             ORDER BY f.`position` ASC, f.`id_sbcookies_finality` ASC'
        );
        if (!is_array($rows) || !$rows) {
            return [];
        }

        $cookieRows = $db->executeS(
            'SELECT c.`id_sbcookies_cookie` AS id, c.`id_sbcookies_finality` AS id_finality, c.`name`, c.`provider`, c.`provider_url`,
                    cl.`purpose`, cl.`expiry`, cd.`purpose` AS purpose_default, cd.`expiry` AS expiry_default
             FROM `' . _DB_PREFIX_ . 'sbcookies_cookie` c
             LEFT JOIN `' . _DB_PREFIX_ . 'sbcookies_cookie_lang` cl
                ON cl.`id_sbcookies_cookie` = c.`id_sbcookies_cookie` AND cl.`id_lang` = ' . $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'sbcookies_cookie_lang` cd
                ON cd.`id_sbcookies_cookie` = c.`id_sbcookies_cookie` AND cd.`id_lang` = ' . $idDefault . '
             WHERE c.`active` = 1 AND c.`id_shop` = ' . $idShop . '
             ORDER BY c.`name` ASC, c.`id_sbcookies_cookie` ASC'
        );
        $byFinality = [];
        foreach (is_array($cookieRows) ? $cookieRows : [] as $row) {
            $byFinality[(int) $row['id_finality']][] = [
                'name' => (string) $row['name'],
                'provider' => trim((string) $row['provider']),
                // Seules les adresses http(s) sont conservées (jamais de « javascript: »).
                'provider_url' => preg_match('~^https?://~i', (string) $row['provider_url']) ? (string) $row['provider_url'] : '',
                'purpose' => (string) ($row['purpose'] !== null && $row['purpose'] !== '' ? $row['purpose'] : $row['purpose_default']),
                'expiry' => (string) ($row['expiry'] !== null && $row['expiry'] !== '' ? $row['expiry'] : $row['expiry_default']),
            ];
        }

        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $out[] = [
                'id' => $id,
                'name' => (string) ($row['name'] !== null && $row['name'] !== '' ? $row['name'] : $row['name_default']),
                'description' => (string) ($row['description'] !== null && $row['description'] !== '' ? $row['description'] : $row['description_default']),
                'technical' => (bool) $row['technical'],
                'gcm' => SbcGcm::normalize((string) $row['gcm_types']),
                'cookies' => $byFinality[$id] ?? [],
            ];
        }

        return $out;
    }
}
