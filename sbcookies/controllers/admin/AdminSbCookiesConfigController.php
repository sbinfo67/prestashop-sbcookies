<?php
/**
 * sbcookies - page « Réglages » du back-office (HelperForm).
 *
 * Quatre panneaux de réglages (général, apparence, Consent Mode v2, journal/avancé) enregistrés ensemble, puis un
 * panneau « Maintenance » (redemander le consentement, réimporter Cookies Plus, remettre le module en première
 * position de displayHeader). Les jetons CSRF sont ceux des contrôleurs d'administration (paramètre token).
 *
 * Choix : des panneaux empilés plutôt que des onglets (le mécanisme d'onglets de HelperForm n'est pas garanti en 9.2).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'sbcookies/classes/autoload.php';

class AdminSbCookiesConfigController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'sbcookies_settings';
        parent::__construct();
    }

    public function postProcess()
    {
        if (Tools::isSubmit('submitSbcSettings')) {
            $this->saveSettings();
        } elseif (Tools::isSubmit('submitSbcResetConsent')) {
            $version = SbcConfig::getInt(SbcConfig::POLICY_VERSION) + 1;
            Configuration::updateValue(SbcConfig::POLICY_VERSION, $version);
            $this->confirmations[] = $this->trans(
                'Le consentement sera redemandé à tous les visiteurs (version de la politique : %version%).',
                ['%version%' => $version],
                'Modules.Sbcookies.Admin'
            );
        } elseif (Tools::isSubmit('submitSbcReimport')) {
            $this->reimport();
        } elseif (Tools::isSubmit('submitSbcFixPosition')) {
            if ($this->module->moveToFirstPosition() && $this->module->isFirstInHeader()) {
                $this->confirmations[] = $this->trans('Le module est en première position de displayHeader.', [], 'Modules.Sbcookies.Admin');
            } else {
                $this->errors[] = $this->trans('Impossible de modifier la position du module.', [], 'Modules.Sbcookies.Admin');
            }
        }

        return parent::postProcess();
    }

    public function initContent()
    {
        foreach ($this->module->getAdminWarnings() as $warning) {
            $this->warnings[] = $warning;
        }
        $this->content = $this->renderSettingsForm() . $this->renderMaintenanceForm();
        parent::initContent();
    }

    /* ------------------------------------------------------------------ */
    /* Enregistrement                                                      */
    /* ------------------------------------------------------------------ */

    private function saveSettings(): void
    {
        $errors = [];
        $defaults = SbcConfig::defaults();
        $values = [];

        // Texte du bandeau (HTML, multilingue).
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $texts = [];
        foreach (Language::getIDs(false) as $idLang) {
            $text = (string) Tools::getValue('SBC_TEXT_' . $idLang);
            if ($text !== '' && !Validate::isCleanHtml($text)) {
                $errors[] = $this->trans('Le texte du bandeau contient du code HTML non autorisé.', [], 'Modules.Sbcookies.Admin');
            }
            $texts[(int) $idLang] = $text;
        }
        if (trim((string) ($texts[$defaultLang] ?? '')) === '') {
            $errors[] = $this->trans('Le texte du bandeau est obligatoire dans la langue par défaut.', [], 'Modules.Sbcookies.Admin');
        }

        foreach ([
            SbcConfig::ENABLED, SbcConfig::OVERLAY, SbcConfig::GCM_ENABLED, SbcConfig::GCM_ADS_REDACTION,
            SbcConfig::GCM_URL_PASSTHROUGH, SbcConfig::LEGACY_COOKIE, SbcConfig::HIDE_FOR_BOTS,
            SbcConfig::FOOTER_LINK, SbcConfig::LOG_ENABLED,
        ] as $key) {
            $values[$key] = (int) (bool) Tools::getValue($key);
        }

        $idCms = (int) Tools::getValue(SbcConfig::POLICY_CMS);
        if ($idCms > 0 && !(int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cms` WHERE `id_cms` = ' . $idCms)) {
            $errors[] = $this->trans('La page de politique de cookies choisie n\'existe pas.', [], 'Modules.Sbcookies.Admin');
        }
        $values[SbcConfig::POLICY_CMS] = $idCms;

        $layout = (string) Tools::getValue(SbcConfig::LAYOUT);
        if (!in_array($layout, ['modal', 'bar'], true)) {
            $errors[] = $this->trans('La disposition du bandeau est invalide.', [], 'Modules.Sbcookies.Admin');
        }
        $values[SbcConfig::LAYOUT] = $layout;

        $opacity = str_replace(',', '.', trim((string) Tools::getValue(SbcConfig::OVERLAY_OPACITY)));
        if (!is_numeric($opacity) || (float) $opacity < 0 || (float) $opacity > 1) {
            $errors[] = $this->trans('L\'opacité de la superposition doit être comprise entre 0 et 1.', [], 'Modules.Sbcookies.Admin');
        }
        $values[SbcConfig::OVERLAY_OPACITY] = SbcConfig::clampFloat($opacity, 0.0, 1.0, 0.5);

        foreach ([
            [SbcConfig::EXPIRY_DAYS, 1, 730, 'La durée de validité du choix doit être comprise entre 1 et 730 jours.'],
            [SbcConfig::GCM_WAIT, 0, 10000, 'Le délai d\'attente (wait_for_update) doit être compris entre 0 et 10000 ms.'],
            [SbcConfig::LOG_RETENTION, 0, 120, 'La rétention du journal doit être comprise entre 0 (illimitée) et 120 mois.'],
        ] as [$key, $min, $max, $message]) {
            $raw = trim((string) Tools::getValue($key));
            $int = filter_var($raw, FILTER_VALIDATE_INT);
            if ($int === false || $int < $min || $int > $max) {
                $errors[] = $this->trans($message, [], 'Modules.Sbcookies.Admin');
                $int = (int) $defaults[$key];
            }
            $values[$key] = (int) $int;
        }

        foreach (SbcConfig::COLOR_KEYS as $key => $short) {
            $color = trim((string) Tools::getValue($key));
            if (!SbcConfig::isColor($color)) {
                $errors[] = $this->trans('Couleur invalide (format attendu : #RRGGBB) : %key%', ['%key%' => $key], 'Modules.Sbcookies.Admin');
                $color = (string) $defaults[$key];
            }
            $values[$key] = strtoupper($color);
        }

        $bots = SbcBotDetector::normalizeList((string) Tools::getValue(SbcConfig::BOTS));
        if ($bots === null) {
            $errors[] = $this->trans('La liste des robots contient des caractères non autorisés (lettres, chiffres, espace et . _ / + - uniquement, séparés par « | »).', [], 'Modules.Sbcookies.Admin');
            $bots = (string) SbcConfig::get(SbcConfig::BOTS);
        }
        $values[SbcConfig::BOTS] = $bots;

        $domain = SbcConfig::sanitizeCookieDomain((string) Tools::getValue(SbcConfig::COOKIE_DOMAIN));
        if ($domain === null) {
            $errors[] = $this->trans('Le domaine du cookie est invalide (exemple : .exemple.fr, ou vide).', [], 'Modules.Sbcookies.Admin');
            $domain = '';
        }
        $values[SbcConfig::COOKIE_DOMAIN] = $domain;

        $rawCss = trim((string) Tools::getValue(SbcConfig::CUSTOM_CSS));
        $css = SbcConfig::sanitizeCss($rawCss);
        if ($css !== $rawCss) {
            $this->warnings[] = $this->trans('Le CSS personnalisé a été nettoyé (balises, @import et javascript: retirés).', [], 'Modules.Sbcookies.Admin');
        }
        $values[SbcConfig::CUSTOM_CSS] = $css;

        if ($errors) {
            $this->errors = array_merge($this->errors, array_unique($errors));

            return; // rien n'est enregistré tant que la saisie comporte une erreur
        }

        foreach ($values as $key => $value) {
            Configuration::updateValue($key, $value, $key === SbcConfig::CUSTOM_CSS);
        }
        Configuration::updateValue(SbcConfig::TEXT, $texts, true);
        $this->confirmations[] = $this->trans('Réglages enregistrés.', [], 'Modules.Sbcookies.Admin');
    }

    private function reimport(): void
    {
        $overwrite = (bool) Tools::getValue('SBC_IMPORT_OVERWRITE');
        try {
            $report = (new SbcImporter())->run(['settings' => $overwrite, 'time_budget' => 25]);
        } catch (Throwable $e) {
            $this->errors[] = $this->trans('La reprise a échoué : %message%', ['%message%' => $e->getMessage()], 'Modules.Sbcookies.Admin');

            return;
        }
        if (!$report['source_found']) {
            $this->warnings[] = $this->trans('Aucune table de Cookies Plus n\'a été trouvée : rien à reprendre.', [], 'Modules.Sbcookies.Admin');

            return;
        }
        $this->confirmations[] = $this->trans(
            'Reprise terminée : %f% finalité(s), %c% cookie(s), %s% réglage(s), %l% ligne(s) de journal ajoutée(s).',
            ['%f%' => $report['finalities'], '%c%' => $report['cookies'], '%s%' => $report['settings'], '%l%' => $report['log']],
            'Modules.Sbcookies.Admin'
        );
        if (!$report['log_complete']) {
            $this->warnings[] = $this->trans('Le journal est volumineux : la reprise est partielle, relancez-la pour continuer.', [], 'Modules.Sbcookies.Admin');
        }
    }

    /* ------------------------------------------------------------------ */
    /* Formulaires                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    private function getFieldsValues(): array
    {
        $values = [];
        foreach (array_keys(SbcConfig::defaults()) as $key) {
            $values[$key] = SbcConfig::get($key);
        }
        $texts = [];
        foreach (Language::getIDs(false) as $idLang) {
            $texts[(int) $idLang] = (string) Configuration::get(SbcConfig::TEXT, (int) $idLang);
        }
        $values[SbcConfig::TEXT] = $texts;
        $values['SBC_IMPORT_OVERWRITE'] = (int) Tools::getValue('SBC_IMPORT_OVERWRITE');

        return $values;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function switchInput(string $name, string $label, string $hint = ''): array
    {
        return [
            'type' => 'switch',
            'label' => $label,
            'name' => $name,
            'is_bool' => true,
            'hint' => $hint,
            'values' => [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->trans('Oui', [], 'Modules.Sbcookies.Admin')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->trans('Non', [], 'Modules.Sbcookies.Admin')],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function colorInput(string $name, string $label): array
    {
        return ['type' => 'color', 'label' => $label, 'name' => $name, 'class' => 'sbc-color'];
    }

    private function newHelper(string $submitAction): HelperForm
    {
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->module = $this->module;
        $helper->table = $this->table . ($submitAction === '' ? '_maintenance' : '');
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->submit_action = $submitAction;
        $helper->currentIndex = self::$currentIndex;
        $helper->token = Tools::getAdminTokenLite('AdminSbCookiesConfig');
        $helper->tpl_vars = [
            'fields_value' => $this->getFieldsValues(),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper;
    }

    private function renderSettingsForm(): string
    {
        $t = function (string $text): string {
            return $this->trans($text, [], 'Modules.Sbcookies.Admin');
        };
        $save = ['title' => $t('Enregistrer'), 'class' => 'btn btn-default pull-right'];

        $cmsOptions = [['id' => 0, 'name' => $t('— Aucune —')]];
        foreach (CMS::listCms((int) $this->context->language->id) as $cms) {
            $cmsOptions[] = ['id' => (int) $cms['id_cms'], 'name' => '#' . (int) $cms['id_cms'] . ' — ' . $cms['meta_title']];
        }

        $general = [
            'legend' => ['title' => $t('Général'), 'icon' => 'icon-cogs'],
            'input' => [
                $this->switchInput(SbcConfig::ENABLED, $t('Activer le bandeau'), $t('Désactivé : plus de bandeau ni de Consent Mode.')),
                [
                    'type' => 'textarea', 'label' => $t('Texte du bandeau'), 'name' => SbcConfig::TEXT,
                    'lang' => true, 'autoload_rte' => true, 'cols' => 60, 'rows' => 6,
                ],
                [
                    'type' => 'select', 'label' => $t('Page de politique de cookies'), 'name' => SbcConfig::POLICY_CMS,
                    'options' => ['query' => $cmsOptions, 'id' => 'id', 'name' => 'name'],
                    'hint' => $t('Page CMS vers laquelle pointe le lien du bandeau.'),
                ],
                [
                    'type' => 'select', 'label' => $t('Disposition'), 'name' => SbcConfig::LAYOUT,
                    'options' => [
                        'query' => [
                            ['id' => 'modal', 'name' => $t('Fenêtre centrée')],
                            ['id' => 'bar', 'name' => $t('Barre en bas de page')],
                        ],
                        'id' => 'id', 'name' => 'name',
                    ],
                ],
                $this->switchInput(SbcConfig::OVERLAY, $t('Superposition (fond assombri)')),
                [
                    'type' => 'text', 'label' => $t('Opacité de la superposition'), 'name' => SbcConfig::OVERLAY_OPACITY,
                    'class' => 'fixed-width-sm', 'hint' => $t('Entre 0 et 1 (exemple : 0.5).'),
                ],
                [
                    'type' => 'text', 'label' => $t('Durée de validité du choix (jours)'), 'name' => SbcConfig::EXPIRY_DAYS,
                    'class' => 'fixed-width-sm', 'suffix' => $t('jours'),
                    'hint' => $t('La CNIL recommande de redemander le choix au plus tard tous les 13 mois (395 jours).'),
                ],
                $this->switchInput(
                    SbcConfig::LEGACY_COOKIE,
                    $t('Écrire aussi le cookie hérité « cookiesplus »'),
                    $t('Nécessaire tant que d\'autres modules lisent le cookie de Cookies Plus (ex. conversions publicitaires).')
                ),
                $this->switchInput(SbcConfig::HIDE_FOR_BOTS, $t('Ne pas afficher le bandeau aux robots')),
                [
                    'type' => 'textarea', 'label' => $t('Robots (User-Agent)'), 'name' => SbcConfig::BOTS,
                    'cols' => 60, 'rows' => 3, 'hint' => $t('Fragments séparés par « | », sans distinction de casse.'),
                ],
                $this->switchInput(SbcConfig::FOOTER_LINK, $t('Lien « Gérer mes cookies » dans le pied de page')),
            ],
            'submit' => $save,
        ];

        $appearance = [
            'legend' => ['title' => $t('Apparence'), 'icon' => 'icon-paint-brush'],
            'input' => [
                $this->colorInput('SBC_COLOR_BG', $t('Fond du bandeau')),
                $this->colorInput('SBC_COLOR_TEXT', $t('Texte du bandeau')),
                $this->colorInput('SBC_COLOR_ACCEPT_BG', $t('Bouton « Tout accepter » : fond')),
                $this->colorInput('SBC_COLOR_ACCEPT_TEXT', $t('Bouton « Tout accepter » : texte')),
                $this->colorInput('SBC_COLOR_REJECT_BG', $t('Bouton « Tout refuser » : fond')),
                $this->colorInput('SBC_COLOR_REJECT_TEXT', $t('Bouton « Tout refuser » : texte')),
                $this->colorInput('SBC_COLOR_CUSTOM_BG', $t('Bouton « Personnaliser » : fond')),
                $this->colorInput('SBC_COLOR_CUSTOM_TEXT', $t('Bouton « Personnaliser » : texte')),
                $this->colorInput('SBC_COLOR_CUSTOM_BORDER', $t('Bouton « Personnaliser » : bordure')),
                [
                    'type' => 'textarea', 'label' => $t('CSS personnalisé'), 'name' => SbcConfig::CUSTOM_CSS,
                    'cols' => 60, 'rows' => 6,
                    'hint' => $t('Ajouté au bandeau. Les balises, @import et javascript: sont retirés. La CNIL exige trois boutons d\'importance égale.'),
                ],
            ],
            'submit' => $save,
        ];

        $gcm = [
            'legend' => ['title' => $t('Google Consent Mode v2'), 'icon' => 'icon-google'],
            'input' => [
                $this->switchInput(SbcConfig::GCM_ENABLED, $t('Activer le Consent Mode'), $t('Pose le consentement « refusé » par défaut, puis le met à jour selon le choix du visiteur.')),
                [
                    'type' => 'text', 'label' => $t('Délai d\'attente (wait_for_update)'), 'name' => SbcConfig::GCM_WAIT,
                    'class' => 'fixed-width-sm', 'suffix' => 'ms',
                ],
                $this->switchInput(SbcConfig::GCM_ADS_REDACTION, $t('Masquer les données publicitaires (ads_data_redaction)')),
                $this->switchInput(SbcConfig::GCM_URL_PASSTHROUGH, $t('Conserver les identifiants dans les URL (url_passthrough)')),
            ],
            'submit' => $save,
        ];

        $log = [
            'legend' => ['title' => $t('Journal et avancé'), 'icon' => 'icon-list'],
            'input' => [
                $this->switchInput(SbcConfig::LOG_ENABLED, $t('Journaliser les consentements'), $t('Preuve du consentement : identifiant aléatoire, IP tronquée, choix, version de la politique.')),
                [
                    'type' => 'text', 'label' => $t('Rétention du journal (mois)'), 'name' => SbcConfig::LOG_RETENTION,
                    'class' => 'fixed-width-sm', 'suffix' => $t('mois'), 'hint' => $t('0 = ne jamais purger. Défaut : 36 mois.'),
                ],
                [
                    'type' => 'text', 'label' => $t('Domaine du cookie'), 'name' => SbcConfig::COOKIE_DOMAIN,
                    'class' => 'fixed-width-xxl',
                    'hint' => $t('Vide = domaine de la page. Exemple : .exemple.fr pour partager le choix entre « www » et le domaine nu.'),
                ],
            ],
            'submit' => $save,
        ];

        return $this->newHelper('submitSbcSettings')->generateForm([
            ['form' => $general],
            ['form' => $appearance],
            ['form' => $gcm],
            ['form' => $log],
        ]);
    }

    private function renderMaintenanceForm(): string
    {
        $t = function (string $text): string {
            return $this->trans($text, [], 'Modules.Sbcookies.Admin');
        };

        $logCount = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'sbcookies_consent_log`');
        $importedAt = (int) Configuration::get(SbcConfig::IMPORTED_AT);
        $info = $this->trans(
            'Version de la politique : %v% — lignes du journal : %n% — dernière reprise du journal : %d%',
            [
                '%v%' => SbcConfig::getInt(SbcConfig::POLICY_VERSION),
                '%n%' => $logCount,
                '%d%' => $importedAt > 0 ? date('Y-m-d H:i', $importedAt) : $t('jamais'),
            ],
            'Modules.Sbcookies.Admin'
        );

        $maintenance = [
            'legend' => ['title' => $t('Maintenance'), 'icon' => 'icon-wrench'],
            'description' => htmlspecialchars($info, ENT_QUOTES, 'UTF-8'),
            'input' => [
                $this->switchInput(
                    'SBC_IMPORT_OVERWRITE',
                    $t('Réimporter aussi les réglages'),
                    $t('Écrase les réglages actuels par ceux de Cookies Plus. Sinon, seuls les finalités, cookies et lignes de journal manquants sont repris.')
                ),
            ],
            'buttons' => [
                [
                    'type' => 'submit', 'name' => 'submitSbcReimport', 'id' => 'sbc-reimport', 'icon' => 'process-icon-import',
                    'title' => $t('Réimporter depuis Cookies Plus'), 'class' => 'pull-left',
                ],
                [
                    'type' => 'submit', 'name' => 'submitSbcFixPosition', 'id' => 'sbc-fixposition', 'icon' => 'process-icon-refresh',
                    'title' => $t('Remettre en première position'), 'class' => 'pull-left',
                ],
                [
                    'type' => 'submit', 'name' => 'submitSbcResetConsent', 'id' => 'sbc-reset-consent', 'icon' => 'process-icon-refresh',
                    'title' => $t('Redemander le consentement à tous'), 'class' => 'pull-right btn-warning',
                ],
            ],
        ];

        $confirm = json_encode(
            $t('Tous les visiteurs devront refaire leur choix de cookies. Continuer ?'),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        $script = '<script>(function(){var b=document.getElementById("sbc-reset-consent");'
            . 'if(b){b.addEventListener("click",function(e){if(!window.confirm(' . $confirm . ')){e.preventDefault();}});}})();</script>';

        return $this->newHelper('')->generateForm([['form' => $maintenance]]) . $script;
    }
}
