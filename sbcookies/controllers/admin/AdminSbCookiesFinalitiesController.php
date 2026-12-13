<?php
/**
 * sbcookies - gestion des finalités (HelperList + HelperForm) : nom et description multilingues, finalité technique,
 * types Google Consent Mode v2, activation, ordre (glisser-déposer).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'sbcookies/classes/autoload.php';

class AdminSbCookiesFinalitiesController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'sbcookies_finality';
        $this->identifier = 'id_sbcookies_finality';
        $this->className = 'SbcFinality';
        $this->lang = true;
        $this->context = Context::getContext();
        $this->_defaultOrderBy = 'position';
        $this->_defaultOrderWay = 'ASC';
        $this->position_identifier = 'id_sbcookies_finality';
        $this->list_no_link = false;

        parent::__construct();

        $this->_where = ' AND a.`id_shop` IN (' . implode(',', array_map('intval', Shop::getContextListShopID())) . ')';

        $this->fields_list = [
            'id_sbcookies_finality' => [
                'title' => $this->trans('ID', [], 'Modules.Sbcookies.Admin'),
                'align' => 'center', 'class' => 'fixed-width-xs',
            ],
            'name' => [
                'title' => $this->trans('Nom', [], 'Modules.Sbcookies.Admin'),
                'filter_key' => 'b!name',
            ],
            'gcm_types' => [
                'title' => $this->trans('Types Consent Mode', [], 'Modules.Sbcookies.Admin'),
                'orderby' => false, 'search' => false,
            ],
            'technical' => [
                'title' => $this->trans('Technique', [], 'Modules.Sbcookies.Admin'),
                'type' => 'bool', 'align' => 'center', 'class' => 'fixed-width-sm', 'orderby' => false, 'search' => false,
            ],
            'active' => [
                'title' => $this->trans('Active', [], 'Modules.Sbcookies.Admin'),
                'active' => 'status', 'type' => 'bool', 'align' => 'center', 'class' => 'fixed-width-sm', 'orderby' => false,
            ],
            'position' => [
                'title' => $this->trans('Position', [], 'Modules.Sbcookies.Admin'),
                'position' => 'position', 'align' => 'center', 'class' => 'fixed-width-md',
            ],
        ];

        $this->addRowAction('edit');
        $this->addRowAction('delete');
        $this->bulk_actions = [
            'delete' => [
                'text' => $this->trans('Supprimer la sélection', [], 'Modules.Sbcookies.Admin'),
                'confirm' => $this->trans('Supprimer les finalités sélectionnées et leurs cookies ?', [], 'Modules.Sbcookies.Admin'),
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
        $types = [];
        foreach (SbcGcm::TYPES as $type) {
            $types[] = ['id' => $type, 'name' => $type];
        }

        $this->fields_form = [
            'legend' => ['title' => $this->trans('Finalité', [], 'Modules.Sbcookies.Admin'), 'icon' => 'icon-tag'],
            'input' => [
                [
                    'type' => 'text', 'label' => $this->trans('Nom', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'name', 'lang' => true, 'required' => true, 'maxlength' => 128,
                ],
                [
                    'type' => 'textarea', 'label' => $this->trans('Description', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'description', 'lang' => true, 'autoload_rte' => true, 'cols' => 60, 'rows' => 5,
                ],
                [
                    'type' => 'switch', 'label' => $this->trans('Technique (toujours accordée)', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'technical', 'is_bool' => true,
                    'hint' => $this->trans('Une finalité technique ne demande pas de consentement : le visiteur ne peut pas la refuser.', [], 'Modules.Sbcookies.Admin'),
                    'values' => [
                        ['id' => 'technical_on', 'value' => 1, 'label' => $this->trans('Oui', [], 'Modules.Sbcookies.Admin')],
                        ['id' => 'technical_off', 'value' => 0, 'label' => $this->trans('Non', [], 'Modules.Sbcookies.Admin')],
                    ],
                ],
                [
                    'type' => 'checkbox', 'label' => $this->trans('Types Consent Mode accordés', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'gcm_types',
                    'values' => ['query' => $types, 'id' => 'id', 'name' => 'name'],
                    'hint' => $this->trans('Types Google Consent Mode v2 passés à « granted » quand la finalité est accordée.', [], 'Modules.Sbcookies.Admin'),
                ],
                [
                    'type' => 'switch', 'label' => $this->trans('Active', [], 'Modules.Sbcookies.Admin'),
                    'name' => 'active', 'is_bool' => true,
                    'values' => [
                        ['id' => 'active_on', 'value' => 1, 'label' => $this->trans('Oui', [], 'Modules.Sbcookies.Admin')],
                        ['id' => 'active_off', 'value' => 0, 'label' => $this->trans('Non', [], 'Modules.Sbcookies.Admin')],
                    ],
                ],
            ],
            'submit' => ['title' => $this->trans('Enregistrer', [], 'Modules.Sbcookies.Admin')],
        ];

        /** @var SbcFinality|false $object */
        $object = $this->loadObject(true);
        $selected = $object && $object->gcm_types ? SbcGcm::normalize((string) $object->gcm_types) : [];
        foreach (SbcGcm::TYPES as $type) {
            $this->fields_value['gcm_types_' . $type] = in_array($type, $selected, true);
        }
        if (!$object || !$object->id) {
            $this->fields_value['active'] = 1;
        }

        return parent::renderForm();
    }

    /**
     * Les cases « types Consent Mode » ne correspondent à aucun champ de l'objet : on les relit ici.
     *
     * @param ObjectModel $object
     * @param string      $table
     */
    protected function copyFromPost(&$object, $table)
    {
        parent::copyFromPost($object, $table);
        $types = [];
        foreach (SbcGcm::TYPES as $type) {
            if (Tools::getValue('gcm_types_' . $type)) {
                $types[] = $type;
            }
        }
        $object->gcm_types = SbcGcm::toCsv($types);
    }

    /**
     * Ordre par glisser-déposer : la liste reçue donne le nouvel ordre complet ; positions renumérotées à partir de 0.
     */
    public function ajaxProcessUpdatePositions()
    {
        $posted = Tools::getValue($this->table);
        if (!is_array($posted)) {
            die(json_encode(['hasError' => true, 'errors' => 'invalid']));
        }
        $ids = [];
        foreach ($posted as $row) {
            // Format d'une ligne : tr_<groupe>_<id>_<position>
            $parts = explode('_', (string) $row);
            if (isset($parts[2]) && ctype_digit($parts[2]) && (int) $parts[2] > 0) {
                $ids[] = (int) $parts[2];
            }
        }
        $ids = array_values(array_unique($ids));
        foreach ($ids as $position => $id) {
            Db::getInstance()->update(
                'sbcookies_finality',
                ['position' => (int) $position, 'date_upd' => date('Y-m-d H:i:s')],
                '`id_sbcookies_finality` = ' . (int) $id
            );
        }
        die(json_encode(['success' => true]));
    }
}
