<?php
/**
 * sbcookies - reprise des données de Cookies Plus (lecture seule) et données par défaut.
 *
 * Principes :
 *  - les tables et réglages de Cookies Plus ne sont JAMAIS modifiés ni supprimés (lecture seule) ;
 *  - tout est idempotent : une finalité (même identifiant) ou un cookie (même finalité + même nom) déjà présent est
 *    laissé tel quel ; le journal est repris par lots de 1000 avec un curseur mémorisé (SBC_IMPORT_CURSOR), donc
 *    relançable après une interruption et capable de ne reprendre que les nouvelles lignes ;
 *  - la colonne « modules » de la table des finalités n'est pas reprise (sbcookies ne bloque aucun module).
 *
 * Les méthodes statiques (convertSetting, extractChoices, buildLogRow, cleanProvider…) sont pures et testées
 * sans PrestaShop ; les méthodes d'instance utilisent Db / Configuration.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_') && !defined('SBCOOKIES_TESTING')) {
    exit;
}

final class SbcImporter
{
    public const BATCH_SIZE = 1000;

    /**
     * Réglage SBC_* => réglages C_P_* candidats (le premier non vide est utilisé).
     *
     * @var array<string, list<string>>
     */
    public const SETTINGS_MAP = [
        SbcConfig::ENABLED => ['C_P_ENABLE'],
        SbcConfig::POLICY_CMS => ['C_P_COOKIES_POLICIES'],
        SbcConfig::LAYOUT => ['C_P_POSITION'],
        SbcConfig::OVERLAY => ['C_P_OVERLAY'],
        SbcConfig::OVERLAY_OPACITY => ['C_P_OVERLAY_OPACITY'],
        'SBC_COLOR_BG' => ['C_P_BACKGROUND_COLOR'],
        'SBC_COLOR_TEXT' => ['C_P_FONT_COLOR'],
        'SBC_COLOR_ACCEPT_BG' => ['C_P_ACCEPT_BACKGROUND_COLOR'],
        'SBC_COLOR_ACCEPT_TEXT' => ['C_P_ACCEPT_FONT_COLOR'],
        'SBC_COLOR_REJECT_BG' => ['C_P_REJECT_BACKGROUND_COLOR'],
        'SBC_COLOR_REJECT_TEXT' => ['C_P_REJECT_FONT_COLOR'],
        'SBC_COLOR_CUSTOM_BG' => ['C_P_MORE_INFO_BACKGROUND_COLOR'],
        'SBC_COLOR_CUSTOM_TEXT' => ['C_P_MORE_INFO_FONT_COLOR'],
        'SBC_COLOR_CUSTOM_BORDER' => ['C_P_MORE_INFO_BORDER_COLOR', 'C_P_MORE_INFO_BORDER'],
        SbcConfig::EXPIRY_DAYS => ['C_P_EXPIRY'],
        SbcConfig::GCM_ENABLED => ['C_P_GTM_ENABLE'],
        SbcConfig::GCM_ADS_REDACTION => ['C_P_GTM_ADS_DATA_REDACTION'],
        SbcConfig::GCM_URL_PASSTHROUGH => ['C_P_GTM_URL_PASSTHROUGH'],
        SbcConfig::BOTS => ['C_P_BOTS'],
        SbcConfig::CUSTOM_CSS => ['C_P_CSS'],
    ];

    /* ------------------------------------------------------------------ */
    /* Fonctions pures                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Convertit la valeur brute d'un réglage C_P_* vers la valeur du réglage SBC_* correspondant.
     * Retourne null si la valeur est vide ou inutilisable (le réglage est alors laissé tel quel).
     *
     * @param mixed $raw
     *
     * @return string|int|null
     */
    public static function convertSetting(string $sbcKey, $raw)
    {
        if ($raw === false || $raw === null) {
            return null;
        }
        $raw = is_scalar($raw) ? trim((string) $raw) : '';
        if ($raw === '') {
            return null;
        }
        $defaults = SbcConfig::defaults();

        switch ($sbcKey) {
            case SbcConfig::ENABLED:
            case SbcConfig::OVERLAY:
            case SbcConfig::GCM_ENABLED:
            case SbcConfig::GCM_ADS_REDACTION:
            case SbcConfig::GCM_URL_PASSTHROUGH:
                return in_array(strtolower($raw), ['1', 'true', 'on', 'yes'], true) ? 1 : 0;

            case SbcConfig::POLICY_CMS:
                $id = filter_var($raw, FILTER_VALIDATE_INT);

                return $id !== false && $id > 0 ? (int) $id : null;

            case SbcConfig::LAYOUT:
                return strtolower($raw) === 'center' ? 'modal' : 'bar';

            case SbcConfig::OVERLAY_OPACITY:
                if (!is_numeric(str_replace(',', '.', $raw))) {
                    return null;
                }
                $value = (float) str_replace(',', '.', $raw);
                if ($value > 1 && $value <= 100) {
                    $value /= 100; // exprimé en pourcentage
                }

                return SbcConfig::clampFloat($value, 0.0, 1.0, 0.5);

            case SbcConfig::EXPIRY_DAYS:
                $days = filter_var($raw, FILTER_VALIDATE_INT);

                return $days !== false && $days > 0 ? SbcConfig::clampInt($days, 1, 730, 180) : null;

            case SbcConfig::BOTS:
                $list = SbcBotDetector::normalizeList($raw);

                // Liste reprise + liste de base (Lighthouse, PageSpeed, GTmetrix… absents de celle de Cookies Plus).
                return $list !== null && $list !== '' ? SbcBotDetector::mergeWithDefaults($list) : null;

            case SbcConfig::CUSTOM_CSS:
                $css = SbcConfig::sanitizeCss($raw);

                return $css !== '' ? $css : null;
        }

        if (isset(SbcConfig::COLOR_KEYS[$sbcKey])) {
            if (preg_match('/^[0-9A-Fa-f]{3}$|^[0-9A-Fa-f]{6}$/', $raw)) {
                $raw = '#' . $raw;
            }
            $color = SbcConfig::sanitizeColor($raw, '');

            return $color !== '' ? $color : null;
        }

        return isset($defaults[$sbcKey]) ? $raw : null;
    }

    /**
     * Supprime espaces, tabulations (y compris en tête : présentes dans les données d'origine) et retours à la ligne.
     */
    public static function cleanProvider(string $provider): string
    {
        $provider = preg_replace('/[\s\x{00A0}]+/u', ' ', $provider) ?? $provider;

        return trim($provider);
    }

    /**
     * Rôle d'un cookie : texte brut (les balises éventuelles des données d'origine sont retirées).
     */
    public static function cleanPurpose(string $purpose): string
    {
        $purpose = html_entity_decode(strip_tags($purpose), ENT_QUOTES, 'UTF-8');
        $purpose = preg_replace('/[ \t\x{00A0}]+/u', ' ', $purpose) ?? $purpose;

        return trim($purpose);
    }

    /**
     * Extrait les choix d'une ligne du journal de Cookies Plus. Accepte les clés « cookiesplus-finality-N » ou
     * « N ». Retourne un JSON compact {"1":1,"3":0} ou « {} » si le contenu n'est pas exploitable.
     */
    public static function extractChoices(?string $data): string
    {
        if ($data === null || $data === '' || strlen($data) > 65535) {
            return '{}';
        }
        $decoded = json_decode($data, true);
        if (!is_array($decoded) || !isset($decoded['consents']) || !is_array($decoded['consents'])) {
            return '{}';
        }
        $choices = [];
        foreach ($decoded['consents'] as $key => $value) {
            $key = (string) $key;
            if (strpos($key, SbcConsentState::LEGACY_KEY_PREFIX) === 0) {
                $key = substr($key, strlen(SbcConsentState::LEGACY_KEY_PREFIX));
            }
            if ($key === '' || !ctype_digit($key) || (int) $key <= 0) {
                continue;
            }
            $choices[(int) $key] = ($value === 'on' || $value === 1 || $value === true || $value === '1') ? 1 : 0;
        }
        if (!$choices) {
            return '{}';
        }
        ksort($choices);
        $encoded = json_encode($choices, JSON_FORCE_OBJECT);

        return is_string($encoded) && strlen($encoded) <= 512 ? $encoded : '{}';
    }

    /**
     * Date « Y-m-d H:i:s » valide, sinon null.
     *
     * @param mixed $value
     */
    public static function validDate($value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $value, $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59) {
            return null;
        }

        return $value;
    }

    /**
     * Transforme une ligne de cookiesplus_user_consent en ligne de sbcookies_consent_log.
     *
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>
     */
    public static function buildLogRow(array $source, int $idShop, string $now): array
    {
        $date = self::validDate($source['date_add'] ?? null) ?? self::validDate($source['date'] ?? null) ?? $now;

        return [
            'id_shop' => $idShop,
            'consent_id' => sha1((string) ($source['hash'] ?? '')),
            'choices' => self::extractChoices(isset($source['data']) ? (string) $source['data'] : null),
            'action' => 'import',
            'policy_version' => 1,
            'ip' => SbcIp::truncate((string) ($source['ip'] ?? '')),
            'user_agent' => '',
            'id_customer' => null,
            'date_add' => $date,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Importation (PrestaShop)                                            */
    /* ------------------------------------------------------------------ */

    /**
     * @param array{settings?:bool, finalities?:bool, cookies?:bool, log?:bool, time_budget?:int} $options
     *
     * @return array{finalities:int, cookies:int, settings:int, log:int, log_complete:bool, source_found:bool, defaults_created:bool, messages:list<string>}
     */
    public function run(array $options = []): array
    {
        $options += ['settings' => true, 'finalities' => true, 'cookies' => true, 'log' => true, 'time_budget' => 20];
        $report = [
            'finalities' => 0, 'cookies' => 0, 'settings' => 0, 'log' => 0, 'log_complete' => true,
            'source_found' => false, 'defaults_created' => false, 'messages' => [],
        ];
        $started = microtime(true);
        $idShop = (int) Context::getContext()->shop->id;

        $report['source_found'] = $this->tableExists(_DB_PREFIX_ . 'cookiesplus_finality');

        if ($report['source_found']) {
            if ($options['finalities']) {
                $report['finalities'] = $this->importFinalities($idShop);
            }
            if ($options['cookies']) {
                $report['cookies'] = $this->importCookies($idShop);
            }
            if ($options['settings']) {
                $report['settings'] = $this->importSettings();
            }
        }

        // Installation neuve (rien à reprendre, rien de déjà créé) : jeu de finalités par défaut.
        if ($options['finalities'] && $this->countFinalities($idShop) === 0) {
            $this->createDefaults($idShop);
            $report['defaults_created'] = true;
        }

        if ($options['log'] && $this->tableExists(_DB_PREFIX_ . 'cookiesplus_user_consent')) {
            $remaining = max(1.0, (float) $options['time_budget'] - (microtime(true) - $started));
            [$report['log'], $report['log_complete']] = $this->importLog($idShop, $remaining);
            if (!$report['log_complete']) {
                $report['messages'][] = 'journal-partiel';
            }
        }

        return $report;
    }

    /**
     * Db::insert() n'échappe PAS les valeurs : tout texte passe par pSQL (pSQL($v, true) conserve le HTML).
     *
     * @param mixed $value
     */
    private static function esc($value, bool $html = false): string
    {
        return pSQL((string) $value, $html);
    }

    private function tableExists(string $table): bool
    {
        $rows = Db::getInstance()->executeS('SHOW TABLES LIKE \'' . pSQL(addcslashes($table, '_%')) . '\'');
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (strcasecmp((string) reset($row), $table) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function columns(string $table): array
    {
        $out = [];
        $rows = Db::getInstance()->executeS('SHOW COLUMNS FROM `' . bqSQL($table) . '`');
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = (string) $row['Field'];
        }

        return $out;
    }

    /**
     * Clé primaire à une seule colonne, ou null.
     */
    private function primaryKey(string $table): ?string
    {
        $rows = Db::getInstance()->executeS('SHOW KEYS FROM `' . bqSQL($table) . '` WHERE `Key_name` = \'PRIMARY\'');
        if (is_array($rows) && count($rows) === 1) {
            return (string) $rows[0]['Column_name'];
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function shopIds(): array
    {
        return array_map('intval', Shop::getShops(false, null, true));
    }

    /**
     * @return list<int>
     */
    private function languageIds(): array
    {
        return array_map('intval', Language::getIDs(false));
    }

    private function countFinalities(int $idShop): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'sbcookies_finality` WHERE `id_shop` = ' . $idShop
        );
    }

    /**
     * Complète les langues manquantes avec la langue par défaut (ou la première disponible).
     *
     * @param array<int, array<string, string>> $byLang
     *
     * @return array<int, array<string, string>>
     */
    private function fillLanguages(array $byLang): array
    {
        if (!$byLang) {
            return [];
        }
        $default = (int) Configuration::get('PS_LANG_DEFAULT');
        $fallback = $byLang[$default] ?? reset($byLang);
        $out = [];
        foreach ($this->languageIds() as $idLang) {
            $out[$idLang] = $byLang[$idLang] ?? $fallback;
        }

        return $out;
    }

    private function importFinalities(int $idShop): int
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'cookiesplus_finality';
        $langTable = $table . '_lang';
        $pk = 'id_cookiesplus_finality';
        $rows = $db->executeS('SELECT * FROM `' . bqSQL($table) . '` ORDER BY `position` ASC, `' . bqSQL($pk) . '` ASC');
        if (!is_array($rows)) {
            return 0;
        }
        $gcm = SbcGcm::fromCookiesPlusJson(Configuration::get('C_P_GTM_CONSENT') ?: null);
        $shops = $this->shopIds();
        $hasLang = $this->tableExists($langTable);
        $count = 0;

        foreach ($rows as $index => $row) {
            $id = (int) ($row[$pk] ?? 0);
            $rowShop = (int) ($row['id_shop'] ?? $idShop);
            if ($id <= 0 || !in_array($rowShop, $shops, true)) {
                continue;
            }
            $exists = (int) $db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'sbcookies_finality` WHERE `id_sbcookies_finality` = ' . $id
            );
            if ($exists > 0) {
                continue; // jamais d'écrasement : l'administrateur a pu modifier la finalité entre-temps
            }
            $now = date('Y-m-d H:i:s');
            $ok = $db->insert('sbcookies_finality', [
                'id_sbcookies_finality' => $id,
                'id_shop' => $rowShop,
                'active' => (int) !empty($row['active']),
                'technical' => (int) !empty($row['technical']),
                'gcm_types' => self::esc(SbcGcm::toCsv($gcm[$id] ?? [])),
                'position' => isset($row['position']) ? max(0, (int) $row['position']) : (int) $index,
                'date_add' => $now,
                'date_upd' => $now,
            ]);
            if (!$ok) {
                continue;
            }

            if ($hasLang) {
                $byLang = [];
                $langRows = $db->executeS(
                    'SELECT * FROM `' . bqSQL($langTable) . '` WHERE `' . bqSQL($pk) . '` = ' . $id
                );
                foreach (is_array($langRows) ? $langRows : [] as $langRow) {
                    $byLang[(int) $langRow['id_lang']] = [
                        'name' => (string) ($langRow['name'] ?? ''),
                        'description' => (string) ($langRow['description'] ?? ''),
                    ];
                }
                foreach ($this->fillLanguages($byLang) as $idLang => $texts) {
                    $db->insert('sbcookies_finality_lang', [
                        'id_sbcookies_finality' => $id,
                        'id_lang' => $idLang,
                        'name' => self::esc(mb_substr($texts['name'], 0, 128)),
                        'description' => self::esc($texts['description'], true),
                    ], false, true, Db::REPLACE);
                }
            }
            ++$count;
        }

        return $count;
    }

    private function importCookies(int $idShop): int
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'cookiesplus_cookie';
        if (!$this->tableExists($table)) {
            return 0;
        }
        $langTable = $table . '_lang';
        $pk = $this->primaryKey($table) ?? 'id_cookiesplus_cookie';
        $rows = $db->executeS('SELECT * FROM `' . bqSQL($table) . '` ORDER BY `' . bqSQL($pk) . '` ASC');
        if (!is_array($rows)) {
            return 0;
        }
        $shops = $this->shopIds();
        $hasLang = $this->tableExists($langTable) && in_array($pk, $this->columns($langTable), true);
        $count = 0;

        foreach ($rows as $row) {
            $sourceId = (int) ($row[$pk] ?? 0);
            $finality = (int) ($row['id_cookiesplus_finality'] ?? 0);
            $rowShop = (int) ($row['id_shop'] ?? $idShop);
            $name = trim((string) ($row['name'] ?? ''));
            if ($sourceId <= 0 || $name === '' || !in_array($rowShop, $shops, true)) {
                continue;
            }
            // La finalité doit exister dans sbcookies (mêmes identifiants que Cookies Plus).
            $finalityExists = (int) $db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'sbcookies_finality` WHERE `id_sbcookies_finality` = ' . $finality
            );
            if ($finalityExists === 0) {
                continue;
            }
            // Clé d'idempotence : boutique + finalité + nom + fournisseur (deux cookies de même nom, « uid » d'adform.net et de
            // Criteo par exemple, sont deux cookies distincts).
            $provider = mb_substr(self::cleanProvider((string) ($row['provider'] ?? '')), 0, 255);
            $duplicate = (int) $db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'sbcookies_cookie`
                 WHERE `id_shop` = ' . $rowShop . ' AND `id_sbcookies_finality` = ' . $finality . '
                   AND `name` = \'' . pSQL(mb_substr($name, 0, 128)) . '\'
                   AND `provider` = \'' . pSQL($provider) . '\''
            );
            if ($duplicate > 0) {
                continue;
            }
            $now = date('Y-m-d H:i:s');
            $ok = $db->insert('sbcookies_cookie', [
                'id_shop' => $rowShop,
                'id_sbcookies_finality' => $finality,
                'active' => (int) !empty($row['active']), // les cookies inactifs sont repris, en inactif
                'name' => self::esc(mb_substr($name, 0, 128)),
                'provider' => self::esc($provider),
                'provider_url' => self::esc(mb_substr(trim((string) ($row['provider_url'] ?? '')), 0, 512)),
                'date_add' => $now,
                'date_upd' => $now,
            ]);
            if (!$ok) {
                continue;
            }
            $newId = (int) $db->Insert_ID();

            if ($hasLang && $newId > 0) {
                $byLang = [];
                $langRows = $db->executeS(
                    'SELECT * FROM `' . bqSQL($langTable) . '` WHERE `' . bqSQL($pk) . '` = ' . $sourceId
                );
                foreach (is_array($langRows) ? $langRows : [] as $langRow) {
                    $byLang[(int) $langRow['id_lang']] = [
                        'purpose' => self::cleanPurpose((string) ($langRow['purpose'] ?? '')),
                        'expiry' => (string) ($langRow['expiry'] ?? ''),
                    ];
                }
                foreach ($this->fillLanguages($byLang) as $idLang => $texts) {
                    $db->insert('sbcookies_cookie_lang', [
                        'id_sbcookies_cookie' => $newId,
                        'id_lang' => $idLang,
                        'purpose' => self::esc($texts['purpose']),
                        'expiry' => self::esc(mb_substr($texts['expiry'], 0, 128)),
                    ], false, true, Db::REPLACE);
                }
            }
            ++$count;
        }

        return $count;
    }

    private function importSettings(): int
    {
        $count = 0;
        foreach (self::SETTINGS_MAP as $sbcKey => $candidates) {
            foreach ($candidates as $cpKey) {
                $value = self::convertSetting($sbcKey, Configuration::get($cpKey));
                if ($value === null) {
                    continue;
                }
                if ($sbcKey === SbcConfig::POLICY_CMS && !$this->cmsExists((int) $value)) {
                    continue;
                }
                Configuration::updateValue($sbcKey, $value, $sbcKey === SbcConfig::CUSTOM_CSS);
                ++$count;

                break;
            }
        }

        // Texte du bandeau (multilingue).
        $texts = [];
        foreach ($this->languageIds() as $idLang) {
            $text = Configuration::get('C_P_TEXT_BASIC', $idLang);
            if (is_string($text) && trim($text) !== '' && Validate::isCleanHtml($text)) {
                $texts[$idLang] = $text;
            }
        }
        if ($texts) {
            $current = [];
            foreach ($this->languageIds() as $idLang) {
                $current[$idLang] = $texts[$idLang]
                    ?? (string) Configuration::get(SbcConfig::TEXT, $idLang);
            }
            Configuration::updateValue(SbcConfig::TEXT, $current, true);
            ++$count;
        }

        return $count;
    }

    private function cmsExists(int $idCms): bool
    {
        return $idCms > 0 && (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cms` WHERE `id_cms` = ' . $idCms
        ) > 0;
    }

    /**
     * Reprise du journal par lots, avec curseur. Retourne [lignes importées, terminé ?].
     *
     * @return array{0:int, 1:bool}
     */
    private function importLog(int $idShop, float $timeBudget): array
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'cookiesplus_user_consent';
        $columns = $this->columns($table);
        $pk = $this->primaryKey($table);
        $offsetMode = $pk === null || !in_array($pk, $columns, true);
        $shops = $this->shopIds();
        $cursor = max(0, (int) Configuration::get(SbcConfig::IMPORT_CURSOR));
        $started = microtime(true);
        $imported = 0;
        $complete = false;

        if ($offsetMode) {
            // Sans clé primaire : ordre stable sur les colonnes connues, curseur = nombre de lignes déjà lues.
            $orderCols = array_values(array_intersect(['date_add', 'date', 'hash', 'ip'], $columns));
            $order = $orderCols ? implode(', ', array_map(static fn (string $c): string => '`' . bqSQL($c) . '`', $orderCols)) : '1';
        }

        while (true) {
            if ($offsetMode) {
                $rows = $db->executeS(
                    'SELECT * FROM `' . bqSQL($table) . '` ORDER BY ' . $order . ' LIMIT ' . $cursor . ', ' . self::BATCH_SIZE
                );
            } else {
                $rows = $db->executeS(
                    'SELECT * FROM `' . bqSQL($table) . '` WHERE `' . bqSQL((string) $pk) . '` > ' . $cursor
                    . ' ORDER BY `' . bqSQL((string) $pk) . '` ASC LIMIT ' . self::BATCH_SIZE
                );
            }
            if (!is_array($rows) || !$rows) {
                $complete = true;

                break;
            }

            $now = date('Y-m-d H:i:s');
            $batch = [];
            foreach ($rows as $row) {
                $rowShop = (int) ($row['id_shop'] ?? $idShop);
                if (in_array($rowShop, $shops, true)) {
                    $batch[] = self::buildLogRow($row, $rowShop, $now);
                }
                if (!$offsetMode) {
                    $cursor = max($cursor, (int) $row[(string) $pk]);
                }
            }
            // Chaîne vide = valeur réelle (pas NULL : user_agent et ip sont NOT NULL) ; id_customer prend son défaut NULL.
            $escaped = [];
            foreach ($batch as $logRow) {
                unset($logRow['id_customer']);
                foreach (['consent_id', 'choices', 'action', 'ip', 'user_agent'] as $field) {
                    $logRow[$field] = self::esc($logRow[$field]);
                }
                $escaped[] = $logRow;
            }
            if ($escaped && !$db->insert('sbcookies_consent_log', $escaped)) {
                break; // échec : le curseur n'avance pas, la reprise recommencera ce lot
            }
            $imported += count($batch);
            if ($offsetMode) {
                $cursor += count($rows);
            }
            Configuration::updateValue(SbcConfig::IMPORT_CURSOR, $cursor);

            if (count($rows) < self::BATCH_SIZE) {
                $complete = true;

                break;
            }
            if ((microtime(true) - $started) >= $timeBudget) {
                break;
            }
        }

        if ($complete) {
            Configuration::updateValue(SbcConfig::IMPORTED_AT, time());
        }

        return [$imported, $complete];
    }

    /* ------------------------------------------------------------------ */
    /* Données par défaut (installation neuve)                             */
    /* ------------------------------------------------------------------ */

    /**
     * Quatre finalités (Nécessaires, Préférences inactive, Statistiques, Marketing) et trois cookies techniques.
     */
    private function createDefaults(int $idShop): void
    {
        $db = Db::getInstance();
        $now = date('Y-m-d H:i:s');
        $languages = [];
        foreach (Language::getLanguages(false) as $language) {
            $languages[(int) $language['id_lang']] = strtolower((string) $language['iso_code']) === 'fr' ? 'fr' : 'en';
        }

        $finalities = [
            1 => ['active' => 1, 'technical' => 1, 'gcm' => ['functionality_storage', 'security_storage']],
            2 => ['active' => 0, 'technical' => 0, 'gcm' => ['personalization_storage']],
            3 => ['active' => 1, 'technical' => 0, 'gcm' => ['analytics_storage']],
            4 => ['active' => 1, 'technical' => 0, 'gcm' => ['ad_storage', 'ad_user_data', 'ad_personalization']],
        ];
        $texts = [
            1 => [
                'fr' => ['Nécessaires', '<p>Ces cookies sont indispensables au fonctionnement de la boutique (panier, session, sécurité, mémorisation de votre choix). Ils ne peuvent pas être désactivés.</p>'],
                'en' => ['Necessary', '<p>These cookies are required for the shop to work (cart, session, security, remembering your choice). They cannot be switched off.</p>'],
            ],
            2 => [
                'fr' => ['Préférences', '<p>Ces cookies mémorisent vos préférences d\'affichage et de personnalisation.</p>'],
                'en' => ['Preferences', '<p>These cookies remember your display and personalisation preferences.</p>'],
            ],
            3 => [
                'fr' => ['Statistiques', '<p>Ces cookies nous aident à comprendre comment la boutique est utilisée (pages vues, parcours) afin de l\'améliorer.</p>'],
                'en' => ['Statistics', '<p>These cookies help us understand how the shop is used (page views, journeys) so that we can improve it.</p>'],
            ],
            4 => [
                'fr' => ['Marketing', '<p>Ces cookies permettent de mesurer l\'efficacité de nos campagnes publicitaires et de vous proposer des publicités adaptées.</p>'],
                'en' => ['Marketing', '<p>These cookies measure the effectiveness of our advertising campaigns and let us show you relevant ads.</p>'],
            ],
        ];

        foreach ($finalities as $id => $data) {
            $db->insert('sbcookies_finality', [
                'id_sbcookies_finality' => $id,
                'id_shop' => $idShop,
                'active' => $data['active'],
                'technical' => $data['technical'],
                'gcm_types' => self::esc(SbcGcm::toCsv($data['gcm'])),
                'position' => $id - 1,
                'date_add' => $now,
                'date_upd' => $now,
            ]);
            foreach ($languages as $idLang => $iso) {
                $db->insert('sbcookies_finality_lang', [
                    'id_sbcookies_finality' => $id,
                    'id_lang' => $idLang,
                    'name' => self::esc($texts[$id][$iso][0]),
                    'description' => self::esc($texts[$id][$iso][1], true),
                ], false, true, Db::REPLACE);
            }
        }

        $shopName = mb_substr((string) Configuration::get('PS_SHOP_NAME'), 0, 255);
        $days = max(1, (int) SbcConfig::get(SbcConfig::EXPIRY_DAYS));
        $cookies = [
            ['sbcookies', [
                'fr' => ['Mémorise vos choix en matière de cookies.', $days . ' jours'],
                'en' => ['Remembers your cookie choices.', $days . ' days'],
            ]],
            ['cookiesplus', [
                'fr' => ['Copie de compatibilité de vos choix, lue par d\'autres modules de la boutique.', $days . ' jours'],
                'en' => ['Compatibility copy of your choices, read by other modules of the shop.', $days . ' days'],
            ]],
            ['PrestaShop-*', [
                'fr' => ['Session du visiteur : panier, connexion, langue et devise.', '20 jours'],
                'en' => ['Visitor session: cart, sign-in, language and currency.', '20 days'],
            ]],
        ];
        foreach ($cookies as [$name, $byIso]) {
            $db->insert('sbcookies_cookie', [
                'id_shop' => $idShop,
                'id_sbcookies_finality' => 1,
                'active' => 1,
                'name' => self::esc($name),
                'provider' => self::esc($shopName),
                'provider_url' => '',
                'date_add' => $now,
                'date_upd' => $now,
            ]);
            $newId = (int) $db->Insert_ID();
            foreach ($languages as $idLang => $iso) {
                $db->insert('sbcookies_cookie_lang', [
                    'id_sbcookies_cookie' => $newId,
                    'id_lang' => $idLang,
                    'purpose' => self::esc($byIso[$iso][0]),
                    'expiry' => self::esc($byIso[$iso][1]),
                ], false, true, Db::REPLACE);
            }
        }
    }
}
