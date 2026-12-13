<?php
/**
 * sbcookies - journal des consentements : liste filtrable (date, action), export CSV, purge selon la rétention.
 *
 * Export : séparateur « ; », UTF-8 avec BOM (ouverture directe dans Excel), cellules neutralisées contre l'injection
 * de formules. La purge est un envoi POST protégé par le jeton d'administration.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'sbcookies/classes/autoload.php';

class AdminSbCookiesLogController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'sbcookies_consent_log';
        $this->identifier = 'id_sbcookies_consent_log';
        $this->className = 'SbcConsentLog';
        $this->lang = false;
        $this->context = Context::getContext();
        $this->_defaultOrderBy = 'date_add';
        $this->_defaultOrderWay = 'DESC';
        $this->list_no_link = true;

        parent::__construct();

        $this->_where = ' AND a.`id_shop` IN (' . implode(',', array_map('intval', Shop::getContextListShopID())) . ')';

        $actions = [];
        foreach (SbcConsentLog::ACTIONS as $action) {
            $actions[$action] = $action;
        }

        $this->fields_list = [
            'id_sbcookies_consent_log' => [
                'title' => $this->trans('ID', [], 'Modules.Sbcookies.Admin'),
                'align' => 'center', 'class' => 'fixed-width-xs',
            ],
            'date_add' => [
                'title' => $this->trans('Date', [], 'Modules.Sbcookies.Admin'),
                'type' => 'datetime', 'filter_key' => 'a!date_add',
            ],
            'action' => [
                'title' => $this->trans('Action', [], 'Modules.Sbcookies.Admin'),
                'type' => 'select', 'list' => $actions, 'filter_key' => 'a!action', 'filter_type' => 'string',
            ],
            'choices' => [
                'title' => $this->trans('Choix (finalité : 1 = accordée)', [], 'Modules.Sbcookies.Admin'),
                'orderby' => false, 'search' => false,
            ],
            'policy_version' => [
                'title' => $this->trans('Version', [], 'Modules.Sbcookies.Admin'),
                'align' => 'center', 'class' => 'fixed-width-xs', 'search' => false,
            ],
            'consent_id' => [
                'title' => $this->trans('Identifiant visiteur', [], 'Modules.Sbcookies.Admin'),
                'filter_key' => 'a!consent_id',
            ],
            'ip' => [
                'title' => $this->trans('IP (tronquée)', [], 'Modules.Sbcookies.Admin'),
                'filter_key' => 'a!ip',
            ],
            'id_customer' => [
                'title' => $this->trans('Client', [], 'Modules.Sbcookies.Admin'),
                'align' => 'center', 'class' => 'fixed-width-xs', 'search' => false,
            ],
        ];
    }

    public function postProcess()
    {
        if (Tools::isSubmit('submitSbcPurge')) {
            $months = SbcConfig::getInt(SbcConfig::LOG_RETENTION);
            if ($months <= 0) {
                $this->warnings[] = $this->trans('La rétention est illimitée (0 mois) : rien à purger.', [], 'Modules.Sbcookies.Admin');
            } else {
                $count = SbcConsentLog::purge($months);
                $this->confirmations[] = $this->trans(
                    '%n% ligne(s) de plus de %m% mois supprimée(s).',
                    ['%n%' => $count, '%m%' => $months],
                    'Modules.Sbcookies.Admin'
                );
            }
        }

        if (Tools::getIsset('exportCsv')) {
            $this->exportCsv(); // termine la requête
        }

        return parent::postProcess();
    }

    public function initToolbar()
    {
        parent::initToolbar();
        unset($this->toolbar_btn['new']);
        $this->toolbar_btn['export'] = [
            'href' => self::$currentIndex . '&token=' . $this->token . '&exportCsv=1',
            'desc' => $this->trans('Exporter en CSV', [], 'Modules.Sbcookies.Admin'),
        ];
    }

    public function initContent()
    {
        foreach ($this->module->getAdminWarnings() as $warning) {
            $this->warnings[] = $warning;
        }
        parent::initContent();
        $this->content .= $this->renderPurgeForm();
        $this->context->smarty->assign('content', $this->content);
    }

    private function renderPurgeForm(): string
    {
        $months = SbcConfig::getInt(SbcConfig::LOG_RETENTION);
        $url = self::$currentIndex . '&token=' . $this->token;
        $confirm = json_encode(
            $this->trans('Supprimer définitivement les lignes plus anciennes que la rétention ?', [], 'Modules.Sbcookies.Admin'),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return '<div class="panel"><div class="panel-heading"><i class="icon-trash"></i> '
            . htmlspecialchars($this->trans('Purge', [], 'Modules.Sbcookies.Admin'), ENT_QUOTES, 'UTF-8') . '</div>'
            . '<p>' . htmlspecialchars($this->trans(
                'Rétention actuelle : %m% mois (0 = illimitée). La purge automatique passe au plus une fois par jour.',
                ['%m%' => $months],
                'Modules.Sbcookies.Admin'
            ), ENT_QUOTES, 'UTF-8') . '</p>'
            . '<form method="post" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" id="sbc-purge-form">'
            . '<button type="submit" name="submitSbcPurge" value="1" class="btn btn-warning">'
            . htmlspecialchars($this->trans('Purger selon la rétention', [], 'Modules.Sbcookies.Admin'), ENT_QUOTES, 'UTF-8')
            . '</button></form></div>'
            . '<script>(function(){var f=document.getElementById("sbc-purge-form");'
            . 'if(f){f.addEventListener("submit",function(e){if(!window.confirm(' . $confirm . ')){e.preventDefault();}});}})();</script>';
    }

    /**
     * Neutralise l'injection de formules tableur : une cellule texte qui commence par = + - @ (ou tabulation/retour)
     * est préfixée d'une apostrophe.
     */
    private function csvCell(string $value): string
    {
        if ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Export complet du journal (par lots de 5000 lignes, sans charger la table en mémoire).
     */
    private function exportCsv(): void
    {
        $filename = 'sbcookies-journal-' . date('Ymd-His') . '.csv';
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Robots-Tag: noindex, nofollow', true);

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            exit;
        }
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8
        fputcsv($out, ['id', 'date', 'boutique', 'identifiant_visiteur', 'action', 'choix', 'version_politique', 'ip_tronquee', 'agent_utilisateur', 'client'], ';', '"', '\\');

        $db = Db::getInstance();
        $last = 0;
        $shops = implode(',', array_map('intval', Shop::getContextListShopID()));
        do {
            $rows = $db->executeS(
                'SELECT * FROM `' . _DB_PREFIX_ . 'sbcookies_consent_log`
                 WHERE `id_sbcookies_consent_log` > ' . $last . ' AND `id_shop` IN (' . $shops . ')
                 ORDER BY `id_sbcookies_consent_log` ASC LIMIT 5000'
            );
            $rows = is_array($rows) ? $rows : [];
            foreach ($rows as $row) {
                $last = (int) $row['id_sbcookies_consent_log'];
                fputcsv($out, [
                    $last,
                    $row['date_add'],
                    (int) $row['id_shop'],
                    $this->csvCell((string) $row['consent_id']),
                    $this->csvCell((string) $row['action']),
                    $this->csvCell((string) $row['choices']),
                    (int) $row['policy_version'],
                    $this->csvCell((string) $row['ip']),
                    $this->csvCell((string) $row['user_agent']),
                    $row['id_customer'] === null ? '' : (int) $row['id_customer'],
                ], ';', '"', '\\');
            }
        } while (count($rows) === 5000);

        fclose($out);
        exit;
    }
}
