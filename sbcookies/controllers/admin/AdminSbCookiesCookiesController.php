<?php
/**
 * sbcookies - gestion des cookies déclarés (HelperList + HelperForm) : nom, fournisseur, finalité, durée,
 * activation. Ils alimentent le panneau du bandeau et le tableau de la page de politique de cookies.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'sbcookies/classes/autoload.php';

class AdminSbCookiesCookiesController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'sbcookies_cookie';
        $this->identifier = 'id_sbcookies_cookie';
        $this->className = 'SbcCookie';
        $this->lang = true;
        $this->context = Context::getContext();
        $this->_defaultOrderBy = 'name';
        $this->_defaultOrderWay = 'ASC';

        parent::__construct();

        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;

        $this->_select = 'fl.`name` AS finality_name';
        $this->_join = 'LEFT JOIN `' . _DB_PREFIX_ . 'sbcookies_finality_lang` fl
            ON (fl.`id_sbcookies_finality` = a.`id_sbcookies_finality` AND fl.`id_lang` = ' . $idLang . ')';
        $this->_where = ' AND a.`id_shop` IN (' . implode(',', array_map('intval', Shop::getContextListShopID())) . ')';

        $this->fields_list = [
            'id_sbcookies_cookie' => [
                'title' => $this->trans('ID', [], 'Modules.Sbcookies.Admin'),
                'align' => 'center', 'class' => 'fixed-width-xs',
            ],
            'name' => [
                'title' => $this->trans('Cookie', [], 'Modules.Sbcookies.Admin'),
                'filter_key' => 'a!name',
            ],
            'finality_name' => [
                'title' => $this->trans('Finalité', [], 'Modules.Sbcookies.Admin'),
                'type' => 'select',
                'list' => SbcFinality::getNamesList($idLang, $idShop),
                'filter_key' => 'a!id_sbcookies_finality',
                'filter_type' => 'int',
                'order_key' => 'finality_name',
            ],
            'provider' => [
                'title' => $this->trans('Fournisseur', [], 'Modules.Sbcookies.Admin'),
                'filter_key' => 'a!provider',
            ],
            'active' => [
                'title' => $this->trans('Actif', [], 'Modules.Sbcookies.Admin'),
                'active' => 'status', 'type' => 'bool', 'align' => 'center', 'class' => 'fixed-width-sm', 'orderby' => false,
            ],
        ];

        $this->addRowAction('edit');
        $this->addRowAction('delete');
        $this->bulk_actions = [
            'delete' => [
                'text' => $this->trans('Supprimer la sélection', [], 'Modules.Sbcookies.Admin'),
                'confirm' => $this->trans('Supprimer les cookies sélectionnés ?', [], 'Modules.Sbcookies.Admin'),
                'icon' => 'icon-trash',
            ],
        ];
    }

    public function initContent()
    {
        foreach ($this->module->getAdminWarnings() as $warning) {
            $this->warnings[] = $warning;
        }
        parent::initContent();
    }

    public function renderForm()
    {
        $finalities = [];
        foreach (SbcFinality::getNamesList((int) $this->context->language->id, (int) $this->context->shop->id) as $id => $name) {
            $finalities[] = ['id' => $id, 'name' => '#' . $id . ' — ' . $name];
        }

        $this->fields_form = [
            'legend' => ['title' => $this->trans('Cookie', [], 'Modules.Sbcookies.Admin'), 'icon' => 'icon-tag'],
            'input' => [
                [
                    'type' => 'text', 'label' => $this->trans('Nom du cookie', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'name', 'required' => true, 'maxlength' => 128,
                    'hint' => $this->trans('Le caractère * est accepté (exemple : PrestaShop-*).', [], 'Modules.Sbcookies.Admin'),
                ],
                [
                    'type' => 'select', 'label' => $this->trans('Finalité', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'id_sbcookies_finality', 'required' => true,
                    'options' => ['query' => $finalities, 'id' => 'id', 'name' => 'name'],
                ],
                [
                    'type' => 'text', 'label' => $this->trans('Fournisseur', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'provider', 'maxlength' => 255,
                ],
                [
                    'type' => 'text', 'label' => $this->trans('Adresse du fournisseur', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'provider_url', 'maxlength' => 512,
                    'hint' => $this->trans('Adresse http(s) de la politique de confidentialité du fournisseur (facultatif).', [], 'Modules.Sbcookies.Admin'),
                ],
                [
                    'type' => 'textarea', 'label' => $this->trans('Rôle du cookie', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'purpose', 'lang' => true, 'cols' => 60, 'rows' => 3,
                ],
                [
                    'type' => 'text', 'label' => $this->trans('Durée de conservation', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'expiry', 'lang' => true, 'maxlength' => 128,
                    'hint' => $this->trans('Exemple : 13 mois, session.', [], 'Modules.Sbcookies.Admin'),
                ],
                [
                    'type' => 'switch', 'label' => $this->trans('Actif', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'active', 'is_bool' => true,
                    'values' => [
                        ['id' => 'active_on', 'value' => 1, 'label' => $this->trans('Oui', [], 'Modules.Sbcookies.Admin')],
                        ['id' => 'active_off', 'value' => 0, 'label' => $this->trans('Non', [], 'Modules.Sbcookies.Admin')],
                    ],
                ],
            ],
            'submit' => ['title' => $this->trans('Enregistrer', [], 'Modules.Sbcookies.Admin')],
        ];

        $object = $this->loadObject(true);
        if (!$object || !$object->id) {
            $this->fields_value['active'] = 1;
            $preset = (int) Tools::getValue('id_sbcookies_finality');
            if ($preset > 0) {
                $this->fields_value['id_sbcookies_finality'] = $preset;
            }
        }

        return parent::renderForm();
    }
}
