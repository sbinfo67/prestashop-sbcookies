<?php
/**
 * sbcookies - consentement RGPD (bandeau) et Google Consent Mode v2 pour PrestaShop 8.1 à 9.2.
 *
 * Remplace Cookies Plus sans surcharge (override/) ni modification de thème :
 *  - bloc <head> autonome (Consent Mode par défaut + mise à jour immédiate si un choix valide existe) placé en
 *    première position du hook displayHeader, donc avant tout chargement de Google Tag Manager ;
 *  - bandeau et panneau de préférences rendus avant </body> (JavaScript natif) ;
 *  - journal des consentements (preuve), reprise des données de Cookies Plus.
 *
 * @author    sbinfo67
 * @copyright sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/autoload.php';

use PrestaShop\PrestaShop\Core\Module\WidgetInterface;

class Sbcookies extends Module implements WidgetInterface
{
    /** Nom du cookie principal et du cookie hérité (compatibilité). */
    public const COOKIE_NAME = 'sbcookies';

    /** Au-delà de ce nombre d'enregistrements par IP tronquée et par fenêtre, le journal refuse (HTTP 429). */
    public const RATE_LIMIT_COUNT = 60;
    public const RATE_LIMIT_SECONDS = 600;

    /** Hooks enregistrés à l'installation. */
    private const HOOKS = [
        'displayHeader',
        'actionFrontControllerSetMedia',
        'displayBeforeBodyClosingTag',
        'displayCustomerAccount',
        'displayMyAccountBlock',
        'displayFooter',
        'filterCmsContent',
        'registerGDPRConsent',
        'actionDeleteGDPRCustomer',
        'actionExportGDPRData',
        'displayBackOfficeHeader',
    ];

    /**
     * Onglets du back-office : classe => [parent, nom français, nom anglais].
     * AdminSbCookies est le regroupement (sous « Paramètres avancés »).
     *
     * @var array<string, array{0:string, 1:string, 2:string}>
     */
    private const TABS = [
        'AdminSbCookies' => ['AdminAdvancedParameters', 'SB Cookies', 'SB Cookies'],
        'AdminSbCookiesConfig' => ['AdminSbCookies', 'Réglages', 'Settings'],
        'AdminSbCookiesFinalities' => ['AdminSbCookies', 'Finalités', 'Purposes'],
        'AdminSbCookiesCookies' => ['AdminSbCookies', 'Cookies', 'Cookies'],
        'AdminSbCookiesLog' => ['AdminSbCookies', 'Journal', 'Log'],
    ];

    /** @var array<string, mixed> mémoïsation par requête */
    private static array $memo = [];

    public function __construct()
    {
        $this->name = 'sbcookies';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'sbinfo67';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->trans('SB Cookies — consentement RGPD', [], 'Modules.Sbcookies.Admin');
        $this->description = $this->trans(
            'Bandeau de consentement aux cookies conforme CNIL et Google Consent Mode v2, sans surcharge ni modification de thème. Reprend les réglages de Cookies Plus.',
            [],
            'Modules.Sbcookies.Admin'
        );
        $this->confirmUninstall = $this->trans(
            'Désinstaller SB Cookies ? Le bandeau, les finalités et le journal des consentements seront supprimés.',
            [],
            'Modules.Sbcookies.Admin'
        );
    }

    /* ------------------------------------------------------------------ */
    /* API publique (stable en 1.x)                                        */
    /* ------------------------------------------------------------------ */

    /**
     * La finalité est-elle accordée par le visiteur de la requête courante ? (lecture des cookies côté serveur :
     * « sbcookies », puis le cookie hérité « cookiesplus »). Une finalité technique l'est toujours ; une finalité
     * inconnue ou inactive ne l'est jamais.
     */
    public static function hasConsent(int $idFinality): bool
    {
        $context = Context::getContext();
        $finalities = self::loadFinalities((int) $context->language->id, (int) $context->shop->id);
        $basic = [];
        foreach ($finalities as $finality) {
            $basic[] = ['id' => $finality['id'], 'technical' => $finality['technical']];
        }
        $state = SbcConsentState::resolve(
            $_COOKIE,
            $basic,
            SbcConfig::getInt(SbcConfig::POLICY_VERSION),
            SbcConfig::getInt(SbcConfig::EXPIRY_DAYS),
            time()
        );

        return SbcConsentState::isGranted($state, $idFinality, $basic);
    }

    /**
     * API stable 1.x : sbcookies ne bloque aucun module.
     *
     * Les autres modules (par exemple sbcaptcha) peuvent l'interroger sans condition : la réponse est toujours
     * « true ». sbcookies n'enlève aucun hook, n'ajoute aucune CSP et ne réécrit aucun script tiers ; seul le
     * Consent Mode et l'activation différée de scripts marqués type="text/plain" dépendent du consentement.
     */
    public static function isModuleAlwaysAllowed(string $moduleName): bool
    {
        return true;
    }

    /* ------------------------------------------------------------------ */
    /* Installation / désinstallation                                      */
    /* ------------------------------------------------------------------ */

    public function install(): bool
    {
        if (!parent::install()) {
            return false;
        }
        if (!$this->runSqlFile('install.php')
            || !$this->registerHook(self::HOOKS)
            || !SbcConfig::installDefaults()
            || !$this->installTabs()
        ) {
            return false;
        }
        $this->moveToFirstPosition();

        // Reprise de Cookies Plus (lecture seule). Une erreur ici ne doit pas empêcher l'installation :
        // le bouton « Réimporter » du back-office permet de relancer.
        try {
            (new SbcImporter())->run(['time_budget' => 15]);
        } catch (Throwable $e) {
            $this->logError('Reprise de Cookies Plus interrompue : ' . $e->getMessage());
        }

        return true;
    }

    public function uninstall(): bool
    {
        // Seules les données de sbcookies sont supprimées ; celles de Cookies Plus ne sont jamais touchées.
        $this->uninstallTabs();
        $ok = $this->runSqlFile('uninstall.php');
        SbcConfig::uninstall();

        return parent::uninstall() && $ok;
    }

    /**
     * @return bool
     */
    private function runSqlFile(string $file): bool
    {
        $queries = require __DIR__ . '/sql/' . $file;
        if (!is_array($queries)) {
            return false;
        }
        foreach ($queries as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    private function installTabs(): bool
    {
        foreach (self::TABS as $class => [$parentClass, $nameFr, $nameEn]) {
            if ((int) Tab::getIdFromClassName($class) > 0) {
                continue;
            }
            $idParent = (int) Tab::getIdFromClassName($parentClass);
            if ($idParent <= 0) {
                return false;
            }
            $tab = new Tab();
            $tab->class_name = $class;
            $tab->module = $this->name;
            $tab->id_parent = $idParent;
            $tab->active = 1;
            $tab->name = [];
            foreach (Language::getLanguages(false) as $language) {
                $tab->name[(int) $language['id_lang']] = strtolower((string) $language['iso_code']) === 'fr' ? $nameFr : $nameEn;
            }
            if (!$tab->add()) {
                return false;
            }
        }

        return true;
    }

    private function uninstallTabs(): void
    {
        // Enfants d'abord, puis le regroupement.
        foreach (array_reverse(array_keys(self::TABS)) as $class) {
            $id = (int) Tab::getIdFromClassName($class);
            if ($id > 0) {
                (new Tab($id))->delete();
            }
        }
    }

    /**
     * Place le module en position 1 de displayHeader (devant rcpgtagmanager) : le Consent Mode « par défaut »
     * doit être posé avant le chargement de Google Tag Manager. Les autres modules sont décalés d'un cran.
     */
    public function moveToFirstPosition(): bool
    {
        $idHook = (int) Hook::getIdByName('displayHeader');
        if ($idHook <= 0) {
            return false;
        }
        $db = Db::getInstance();
        $ok = true;
        foreach (Shop::getShops(false, null, true) as $idShop) {
            $own = $db->getValue(
                'SELECT `position` FROM `' . _DB_PREFIX_ . 'hook_module`
                 WHERE `id_hook` = ' . $idHook . ' AND `id_module` = ' . (int) $this->id . ' AND `id_shop` = ' . (int) $idShop
            );
            if ($own === false || $own === null) {
                continue;
            }
            $before = (int) $db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hook_module`
                 WHERE `id_hook` = ' . $idHook . ' AND `id_shop` = ' . (int) $idShop . '
                   AND `id_module` != ' . (int) $this->id . ' AND `position` <= ' . (int) $own
            );
            if ((int) $own === 1 && $before === 0) {
                continue;
            }
            $ok = $db->execute(
                'UPDATE `' . _DB_PREFIX_ . 'hook_module` SET `position` = `position` + 1
                 WHERE `id_hook` = ' . $idHook . ' AND `id_shop` = ' . (int) $idShop . ' AND `id_module` != ' . (int) $this->id
            ) && $ok;
            $ok = $db->execute(
                'UPDATE `' . _DB_PREFIX_ . 'hook_module` SET `position` = 1
                 WHERE `id_hook` = ' . $idHook . ' AND `id_shop` = ' . (int) $idShop . ' AND `id_module` = ' . (int) $this->id
            ) && $ok;
            // Renumérotation contiguë 1..n (le décalage ci-dessus laisse un « trou » là où le module se trouvait).
            $ok = $db->execute('SET @sbc_pos := 0') && $ok;
            $ok = $db->execute(
                'UPDATE `' . _DB_PREFIX_ . 'hook_module` SET `position` = (@sbc_pos := @sbc_pos + 1)
                 WHERE `id_hook` = ' . $idHook . ' AND `id_shop` = ' . (int) $idShop . '
                 ORDER BY `position` ASC, `id_module` ASC'
            ) && $ok;
        }
        Cache::clean('hook_module_*');

        return $ok;
    }

    /**
     * Le module est-il bien le premier de displayHeader ?
     */
    public function isFirstInHeader(): bool
    {
        $idHook = (int) Hook::getIdByName('displayHeader');
        $idShop = (int) $this->context->shop->id;
        if ($idHook <= 0) {
            return false;
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `id_module` FROM `' . _DB_PREFIX_ . 'hook_module`
             WHERE `id_hook` = ' . $idHook . ' AND `id_shop` = ' . $idShop . ' ORDER BY `position` ASC, `id_module` ASC LIMIT 1'
        );

        return is_array($rows) && isset($rows[0]) && (int) $rows[0]['id_module'] === (int) $this->id;
    }

    /* ------------------------------------------------------------------ */
    /* Back-office                                                         */
    /* ------------------------------------------------------------------ */

    public function getContent(): void
    {
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminSbCookiesConfig'));
    }

    /**
     * Avertissements affichés en haut des pages de réglages.
     *
     * @return list<string>
     */
    public function getAdminWarnings(): array
    {
        $warnings = [];
        if (Module::isEnabled('cookiesplus')) {
            $warnings[] = $this->trans(
                'Cookies Plus est encore actif : désactivez-le, car deux bandeaux et deux Consent Mode seraient en concurrence.',
                [],
                'Modules.Sbcookies.Admin'
            );
        }
        if (SbcConfig::getBool(SbcConfig::ENABLED) && !$this->isFirstInHeader()) {
            $warnings[] = $this->trans(
                'Le module n\'est pas en première position du hook displayHeader : Google Tag Manager risque de se charger avant le Consent Mode. Utilisez le bouton « Remettre en première position » de la page Réglages.',
                [],
                'Modules.Sbcookies.Admin'
            );
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookDisplayBackOfficeHeader(array $params): string
    {
        $controller = $this->context->controller ?? null;
        // Pages du module : les avertissements sont déjà gérés par leurs contrôleurs.
        if ($controller instanceof AdminController
            && get_class($controller) === 'AdminDashboardController'
            && Module::isEnabled('cookiesplus')
        ) {
            $controller->warnings[] = $this->trans(
                'SB Cookies est installé alors que Cookies Plus est encore actif : désactivez Cookies Plus (deux bandeaux et deux Consent Mode seraient en concurrence).',
                [],
                'Modules.Sbcookies.Admin'
            );
        }

        return '';
    }

    /* ------------------------------------------------------------------ */
    /* Données de rendu                                                    */
    /* ------------------------------------------------------------------ */

    /**
     * @return list<array{id:int, name:string, description:string, technical:bool, gcm:list<string>, cookies:list<array{name:string, provider:string, provider_url:string, purpose:string, expiry:string}>}>
     */
    private static function loadFinalities(int $idLang, int $idShop): array
    {
        $key = 'finalities_' . $idLang . '_' . $idShop;
        if (!isset(self::$memo[$key])) {
            self::$memo[$key] = SbcFinality::getFrontData($idLang, $idShop);
        }

        return self::$memo[$key];
    }

    private function isActive(): bool
    {
        return SbcConfig::getBool(SbcConfig::ENABLED);
    }

    private function isBotRequest(): bool
    {
        if (!isset(self::$memo['bot'])) {
            $isBot = false;
            if (SbcConfig::getBool(SbcConfig::HIDE_FOR_BOTS)) {
                $detector = new SbcBotDetector((string) SbcConfig::get(SbcConfig::BOTS));
                $isBot = $detector->isBot(isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '');
            }
            self::$memo['bot'] = $isBot;
        }

        return (bool) self::$memo['bot'];
    }

    /**
     * Jeton statique du point d'enregistrement (rend les envois « à l'aveugle » moins triviaux ; la page reste
     * cachable, donc le jeton ne dépend ni de la session ni du visiteur).
     */
    public static function getConsentToken(): string
    {
        return substr(hash_hmac('sha256', 'sbcookies-consent-v1', (string) _COOKIE_KEY_), 0, 32);
    }

    /**
     * URL absolue, sur l'hôte courant, du point d'enregistrement (évite tout envoi inter-origine si la boutique
     * répond sur plusieurs noms de domaine).
     */
    private function getConsentUrl(): string
    {
        $link = $this->context->link->getModuleLink($this->name, 'consent', [], true);
        $path = (string) parse_url($link, PHP_URL_PATH);
        $query = (string) parse_url($link, PHP_URL_QUERY);
        $host = Tools::getHttpHost(false, false);
        if ($host === '' || $path === '') {
            return $link;
        }

        return (Tools::usingSecureMode() ? 'https://' : 'http://') . $host . $path . ($query !== '' ? '?' . $query : '');
    }

    /**
     * Contenu de window.sbcookiesConfig (contrat PHP -> JavaScript).
     *
     * @return array<string, mixed>
     */
    private function getFrontConfig(): array
    {
        if (isset(self::$memo['config'])) {
            return self::$memo['config'];
        }
        $finalities = [];
        foreach (self::loadFinalities((int) $this->context->language->id, (int) $this->context->shop->id) as $finality) {
            $finalities[] = [
                'id' => $finality['id'],
                'technical' => $finality['technical'],
                'gcm' => $finality['gcm'],
            ];
        }

        $domain = SbcConfig::sanitizeCookieDomain((string) SbcConfig::get(SbcConfig::COOKIE_DOMAIN)) ?? '';

        self::$memo['config'] = [
            'cookieName' => self::COOKIE_NAME,
            'legacyCookie' => SbcConfig::getBool(SbcConfig::LEGACY_COOKIE),
            'expiryDays' => max(1, SbcConfig::getInt(SbcConfig::EXPIRY_DAYS)),
            'policyVersion' => max(1, SbcConfig::getInt(SbcConfig::POLICY_VERSION)),
            'domain' => $domain,
            'secure' => (bool) Tools::usingSecureMode(),
            'sameSite' => 'Lax',
            'consentUrl' => $this->getConsentUrl(),
            'token' => self::getConsentToken(),
            'gcm' => [
                'enabled' => SbcConfig::getBool(SbcConfig::GCM_ENABLED),
                'waitForUpdate' => SbcConfig::clampInt(SbcConfig::get(SbcConfig::GCM_WAIT), 0, 10000, 500),
                'adsRedaction' => SbcConfig::getBool(SbcConfig::GCM_ADS_REDACTION),
                'urlPassthrough' => SbcConfig::getBool(SbcConfig::GCM_URL_PASSTHROUGH),
                'types' => SbcGcm::TYPES,
            ],
            'finalities' => $finalities,
            'logEnabled' => SbcConfig::getBool(SbcConfig::LOG_ENABLED),
            // Page de la politique des cookies : le bandeau y est affiché sans modale (le visiteur doit pouvoir la lire).
            'nonModal' => $this->isPolicyPage(),
        ];

        return self::$memo['config'];
    }

    /**
     * @param mixed $data
     */
    private function jsonForScript($data): string
    {
        $json = json_encode(
            $data,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        return is_string($json) ? $json : '{}';
    }

    private function getBannerText(): string
    {
        $idLang = (int) $this->context->language->id;
        $text = (string) Configuration::get(SbcConfig::TEXT, $idLang);
        if (trim($text) === '') {
            $text = (string) Configuration::get(SbcConfig::TEXT, (int) Configuration::get('PS_LANG_DEFAULT'));
        }
        if (trim($text) === '') {
            $text = SbcConfig::defaultText((string) $this->context->language->iso_code);
        }

        return $text;
    }

    /**
     * La page affichée est-elle la page CMS de la politique des cookies (SBC_POLICY_CMS) ?
     */
    private function isPolicyPage(): bool
    {
        $idPolicy = SbcConfig::getInt(SbcConfig::POLICY_CMS);
        if ($idPolicy <= 0) {
            return false;
        }
        $controller = $this->context->controller ?? null;
        if (!is_object($controller) || !($controller instanceof CmsController)) {
            return false;
        }
        $idCms = isset($controller->cms) && is_object($controller->cms) ? (int) ($controller->cms->id ?? 0) : 0;
        if ($idCms <= 0) {
            $idCms = (int) Tools::getValue('id_cms');
        }

        return $idCms === $idPolicy;
    }

    private function getPolicyUrl(): string
    {
        $idCms = SbcConfig::getInt(SbcConfig::POLICY_CMS);
        if ($idCms <= 0) {
            return '';
        }
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $cms = new CMS($idCms, $idLang, $idShop);
        if (!Validate::isLoadedObject($cms) || !$cms->active) {
            return '';
        }

        return (string) $this->context->link->getCMSLink($cms, null, null, $idLang, $idShop);
    }

    /**
     * Rend un gabarit de views/templates/hook/ ; ne casse jamais la page en cas d'erreur (retourne '').
     *
     * @param array<string, mixed> $vars
     */
    private function renderHookTemplate(string $template, array $vars): string
    {
        $relative = 'views/templates/hook/' . $template;
        if (!is_file(__DIR__ . '/' . $relative)) {
            return '';
        }
        try {
            $this->context->smarty->assign($vars);

            return (string) $this->fetch('module:' . $this->name . '/' . $relative);
        } catch (Throwable $e) {
            $this->logError('Gabarit ' . $template . ' : ' . $e->getMessage());

            return '';
        }
    }

    private function logError(string $message): void
    {
        if (class_exists('PrestaShopLogger')) {
            PrestaShopLogger::addLog('sbcookies : ' . $message, 3, null, 'Module', (int) $this->id, true);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Hooks d'affichage                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Bloc <head> : Consent Mode par défaut, mise à jour immédiate selon le cookie, window.sbcookiesConfig.
     *
     * @param array<string, mixed> $params
     */
    public function hookDisplayHeader(array $params): string
    {
        if (!$this->isActive()) {
            return '';
        }

        return $this->renderHookTemplate('head.tpl', [
            'sbc_head' => ['config_json' => $this->jsonForScript($this->getFrontConfig())],
        ]);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookActionFrontControllerSetMedia(array $params): void
    {
        if (!$this->isActive() || $this->isBotRequest()) {
            return;
        }
        $controller = $this->context->controller ?? null;
        if (!is_object($controller) || !method_exists($controller, 'registerJavascript')) {
            return;
        }
        $controller->registerStylesheet(
            'modules-sbcookies',
            'modules/' . $this->name . '/views/css/sbcookies.css',
            ['media' => 'all', 'priority' => 150]
        );
        $controller->registerJavascript(
            'modules-sbcookies',
            'modules/' . $this->name . '/views/js/sbcookies.js',
            ['position' => 'bottom', 'priority' => 150, 'attributes' => 'defer']
        );
    }

    /**
     * Bandeau + panneau de préférences : toujours rendus (le JavaScript décide de les afficher), sauf robots.
     *
     * @param array<string, mixed> $params
     */
    public function hookDisplayBeforeBodyClosingTag(array $params): string
    {
        if (!$this->isActive() || $this->isBotRequest()) {
            return '';
        }
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;

        return $this->renderHookTemplate('banner.tpl', [
            'sbc' => [
                'text' => $this->getBannerText(),
                'policy_url' => $this->getPolicyUrl(),
                'layout' => SbcConfig::get(SbcConfig::LAYOUT) === 'bar' ? 'bar' : 'modal',
                'overlay' => SbcConfig::getBool(SbcConfig::OVERLAY),
                'overlay_opacity' => SbcConfig::clampFloat(SbcConfig::get(SbcConfig::OVERLAY_OPACITY), 0.0, 1.0, 0.5),
                'colors' => SbcConfig::getColors(),
                'custom_css' => SbcConfig::sanitizeCss((string) SbcConfig::get(SbcConfig::CUSTOM_CSS)),
                'finalities' => self::loadFinalities($idLang, $idShop),
            ],
        ]);
    }

    private function renderLink(string $context): string
    {
        if (!$this->isActive() || $this->isBotRequest()) {
            return '';
        }

        return $this->renderHookTemplate('link.tpl', [
            'sbc_link_label' => $this->trans('Gérer mes cookies', [], 'Modules.Sbcookies.Shop'),
            'sbc_link_context' => $context,
            'sbc_theme' => $this->getThemeFamily(),
        ]);
    }

    /**
     * Famille de gabarits du thème actif : « hummingbird » (thème ou thème parent) ou « classic » (Classic,
     * classic_child et tout autre thème : mise en page du bloc « Mon compte » de Classic).
     */
    private function getThemeFamily(): string
    {
        $names = [];
        $theme = $this->context->shop->theme ?? null;
        if (is_object($theme)) {
            if (method_exists($theme, 'getName')) {
                $names[] = (string) $theme->getName();
            }
            if (method_exists($theme, 'get')) {
                $names[] = (string) $theme->get('parent');
                $names[] = (string) $theme->get('name');
            }
        }
        if (isset($this->context->shop->theme_name)) {
            $names[] = (string) $this->context->shop->theme_name;
        }
        foreach ($names as $name) {
            if (strtolower(trim($name)) === 'hummingbird') {
                return 'hummingbird';
            }
        }

        return 'classic';
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookDisplayCustomerAccount(array $params): string
    {
        return $this->renderLink('account');
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookDisplayMyAccountBlock(array $params): string
    {
        return $this->renderLink('account_block');
    }

    /**
     * @param array<string, mixed> $params
     */
    public function hookDisplayFooter(array $params): string
    {
        return SbcConfig::getBool(SbcConfig::FOOTER_LINK) ? $this->renderLink('footer') : '';
    }

    /* ------------------------------------------------------------------ */
    /* Widget : {widget name='sbcookies'}                                  */
    /* ------------------------------------------------------------------ */

    /**
     * @param string               $hookName
     * @param array<string, mixed> $configuration
     */
    public function renderWidget($hookName, array $configuration): string
    {
        return $this->renderLink('widget');
    }

    /**
     * @param string               $hookName
     * @param array<string, mixed> $configuration
     *
     * @return array<string, mixed>
     */
    public function getWidgetVariables($hookName, array $configuration): array
    {
        return [
            'sbc_link_label' => $this->trans('Gérer mes cookies', [], 'Modules.Sbcookies.Shop'),
            'sbc_link_context' => 'widget',
            'sbc_theme' => $this->getThemeFamily(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Pages CMS : tableau des cookies                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Rend le tableau des cookies (finalités actives, cookies actifs).
     */
    public function renderCookiesTable(): string
    {
        return $this->renderHookTemplate('cookies-table.tpl', [
            'sbc_table' => self::loadFinalities((int) $this->context->language->id, (int) $this->context->shop->id),
        ]);
    }

    /**
     * Hook en CHAÎNE (Hook::exec(..., $chain = true)) : on doit toujours retourner le tableau de paramètres complet,
     * sinon les modules suivants et le contrôleur CMS perdent l'objet. L'objet est la présentation de la page (tableau),
     * mais on accepte aussi ArrayAccess ou un objet. Seul le champ « content » est modifié.
     *
     * Remplace {sbcookies_cookies_table} ET l'ancien {cookiesplus_cookies_table}.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function hookFilterCmsContent(array $params): array
    {
        $object = $params['object'] ?? null;
        $content = null;
        if (is_array($object) || $object instanceof ArrayAccess) {
            $content = $object['content'] ?? null;
        } elseif (is_object($object)) {
            $content = $object->content ?? null;
        }
        if (!is_string($content)) {
            return $params;
        }

        $placeholders = ['{sbcookies_cookies_table}', '{cookiesplus_cookies_table}'];
        $found = false;
        foreach ($placeholders as $placeholder) {
            if (strpos($content, $placeholder) !== false) {
                $found = true;
            }
        }
        if (!$found) {
            return $params;
        }

        $table = $this->renderCookiesTable();
        foreach ($placeholders as $placeholder) {
            // L'éditeur enveloppe souvent le texte dans <p> : un tableau dans un <p> est invalide.
            $content = preg_replace_callback(
                '~<p(?:\s[^>]*)?>\s*' . preg_quote($placeholder, '~') . '\s*</p>~i',
                static fn (array $m): string => $table,
                $content
            ) ?? $content;
            $content = str_replace($placeholder, $table, $content);
        }

        if (is_array($object) || $object instanceof ArrayAccess) {
            $object['content'] = $content;
        } else {
            $object->content = $content;
        }
        $params['object'] = $object;

        return $params;
    }

    /* ------------------------------------------------------------------ */
    /* Module « RGPD » (psgdpr)                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Déclaration auprès de psgdpr : la seule présence du hook suffit (le module tiers liste les modules abonnés).
     *
     * @param array<string, mixed> $params
     */
    public function hookRegisterGDPRConsent(array $params = []): void
    {
    }

    /**
     * Droit à l'effacement : le journal est conservé (preuve du consentement) mais détaché du compte du client.
     *
     * @param array<string, mixed>|object $customer
     */
    public function hookActionDeleteGDPRCustomer($customer): string
    {
        $id = $this->customerIdFromGdpr($customer);
        if ($id <= 0) {
            return (string) json_encode($this->trans('SB Cookies : client inconnu, rien à effacer.', [], 'Modules.Sbcookies.Admin'));
        }
        SbcConsentLog::anonymizeCustomer($id);

        return (string) json_encode(true);
    }

    /**
     * Droit d'accès : consentements journalisés pour ce client.
     *
     * @param array<string, mixed>|object $customer
     */
    public function hookActionExportGDPRData($customer): string
    {
        $id = $this->customerIdFromGdpr($customer);
        $rows = $id > 0 ? SbcConsentLog::exportCustomer($id) : [];
        if (!$rows) {
            return (string) json_encode($this->trans('SB Cookies : aucun consentement journalisé pour ce client.', [], 'Modules.Sbcookies.Admin'));
        }

        return (string) json_encode($rows);
    }

    /**
     * @param array<string, mixed>|object $customer
     */
    private function customerIdFromGdpr($customer): int
    {
        $customer = (array) $customer;

        return (int) ($customer['id'] ?? $customer['id_customer'] ?? 0);
    }
}
