<?php
/**
 * sbcookies - cookie déclaré (ObjectModel multilingue), rattaché à une finalité.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SbcCookie extends ObjectModel
{
    /** @var int */
    public $id_shop;
    /** @var int */
    public $id_sbcookies_finality;
    /** @var bool */
    public $active = true;
    /** @var string */
    public $name;
    /** @var string */
    public $provider;
    /** @var string */
    public $provider_url;
    /** @var string */
    public $date_add;
    /** @var string */
    public $date_upd;

    /** @var string|array<int,string> */
    public $purpose;
    /** @var string|array<int,string> */
    public $expiry;

    /**
     * @var array<string, mixed>
     */
    public static $definition = [
        'table' => 'sbcookies_cookie',
        'primary' => 'id_sbcookies_cookie',
        'multilang' => true,
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'id_sbcookies_finality' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'name' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 128],
            'provider' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 255],
            'provider_url' => ['type' => self::TYPE_STRING, 'validate' => 'isAbsoluteUrl', 'size' => 512],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            // Champs multilingues.
            'purpose' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isString', 'size' => 4000],
            'expiry' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'size' => 128],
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
        if (!$this->id_shop) {
            $this->id_shop = (int) Context::getContext()->shop->id;
        }

        return parent::add($autoDate, $nullValues);
    }
}
