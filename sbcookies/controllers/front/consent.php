<?php
/**
 * sbcookies - point d'enregistrement du consentement dans le journal (appelé par sbcookies.js).
 *
 * POST /module/sbcookies/consent, champs : token, consent_id, choices (JSON), action, policy_version.
 * Réponse JSON. Protections : POST uniquement, jeton statique, taille bornée, validation stricte, limitation de
 * débit par IP tronquée (comptage dans le journal), aucune donnée personnelle écrite (IP tronquée).
 *
 * Les champs doivent être envoyés en application/x-www-form-urlencoded ou multipart (FormData / URLSearchParams) :
 * un corps JSON brut (Blob application/json) n'est PAS lu (il n'alimente pas $_POST).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'sbcookies/classes/autoload.php';

class SbcookiesConsentModuleFrontController extends ModuleFrontController
{
    /** Taille maximale du corps de la requête (octets). */
    private const MAX_BODY = 4096;

    public $auth = false;
    public $ajax = true;
    public $display_header = false;
    public $display_footer = false;
    public $content_only = true;

    public function postProcess()
    {
        $this->handleConsent();
    }

    /**
     * Le traitement n'a lieu que dans postProcess() ; display()/displayAjax() ne doivent rien rendre de plus.
     */
    public function display()
    {
    }

    public function displayAjax()
    {
    }

    private function handleConsent(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            $this->respond(405, 'method_not_allowed');
        }
        if (!SbcConfig::getBool(SbcConfig::ENABLED) || !SbcConfig::getBool(SbcConfig::LOG_ENABLED)) {
            // Journal désactivé : on répond « ok » sans rien enregistrer (le bandeau ne doit pas voir d'erreur).
            $this->respond(200, 'disabled');
        }

        $length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
        if ($length > self::MAX_BODY) {
            $this->respond(413, 'too_large');
        }

        $token = $this->postString('token', 64);
        if ($token === null || !hash_equals(Sbcookies::getConsentToken(), $token)) {
            $this->respond(403, 'invalid_token');
        }

        $consentId = $this->postString('consent_id', 40);
        $action = $this->postString('action', 16);
        $rawChoices = $this->postString('choices', 512);
        $rawVersion = $this->postString('policy_version', 10);
        if ($consentId === null || $action === null || $rawChoices === null || $rawVersion === null) {
            $this->respond(400, 'missing_field');
        }
        if (!preg_match('/^[0-9a-f]{40}$/', $consentId)) {
            $this->respond(400, 'invalid_consent_id');
        }
        if (!in_array($action, ['accept_all', 'reject_all', 'custom'], true)) {
            $this->respond(400, 'invalid_action');
        }
        if (!ctype_digit($rawVersion) || (int) $rawVersion < 1 || (int) $rawVersion > SbcConfig::getInt(SbcConfig::POLICY_VERSION)) {
            $this->respond(400, 'invalid_policy_version');
        }

        $choices = $this->validateChoices($rawChoices);
        if ($choices === null) {
            $this->respond(400, 'invalid_choices');
        }

        // Limitation de débit : trop d'enregistrements récents depuis la même IP tronquée.
        $rawIp = SbcIp::resolve(
            isset($_SERVER['HTTP_CF_CONNECTING_IP']) ? (string) $_SERVER['HTTP_CF_CONNECTING_IP'] : null,
            (string) Tools::getRemoteAddr()
        );
        $ip = SbcIp::truncate($rawIp);
        if (SbcConsentLog::countRecent($ip, Sbcookies::RATE_LIMIT_SECONDS) >= Sbcookies::RATE_LIMIT_COUNT) {
            header('Retry-After: 60');
            $this->respond(429, 'rate_limited');
        }

        $customer = $this->context->customer ?? null;
        $idCustomer = $customer instanceof Customer && $customer->isLogged() ? (int) $customer->id : null;

        $encoded = json_encode($choices, JSON_FORCE_OBJECT);
        $ok = SbcConsentLog::record(
            (int) $this->context->shop->id,
            $consentId,
            is_string($encoded) ? $encoded : '{}',
            $action,
            (int) $rawVersion,
            $ip,
            isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '',
            $idCustomer
        );

        // Rétention : purge quotidienne au plus.
        SbcConsentLog::purgeIfDue(SbcConfig::getInt(SbcConfig::LOG_RETENTION));

        $this->respond($ok ? 200 : 500, $ok ? 'ok' : 'error');
    }

    /**
     * Champ POST sous forme de chaîne (jamais un tableau), borné en longueur ; null si absent ou invalide.
     */
    private function postString(string $name, int $maxLength): ?string
    {
        if (!isset($_POST[$name]) || !is_string($_POST[$name])) {
            return null;
        }
        $value = trim($_POST[$name]);
        if ($value === '' || strlen($value) > $maxLength) {
            return null;
        }

        return $value;
    }

    /**
     * Validation stricte : objet JSON dont chaque clé est l'identifiant d'une finalité ACTIVE de la boutique
     * et chaque valeur 0, 1, true ou false. Retourne les choix normalisés {id => 0|1} (triés), ou null.
     *
     * @return array<int, int>|null
     */
    private function validateChoices(string $raw): ?array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        $active = [];
        foreach (SbcFinality::getFrontData((int) $this->context->language->id, (int) $this->context->shop->id) as $finality) {
            $active[(int) $finality['id']] = !empty($finality['technical']);
        }

        $choices = [];
        foreach ($decoded as $key => $value) {
            $id = filter_var($key, FILTER_VALIDATE_INT);
            if ($id === false || !isset($active[$id])) {
                return null;
            }
            if ($value === 1 || $value === true) {
                $choices[$id] = 1;
            } elseif ($value === 0 || $value === false) {
                $choices[$id] = 0;
            } else {
                return null;
            }
        }
        // Une finalité technique est toujours accordée : le journal ne doit pas dire le contraire.
        foreach ($choices as $id => $value) {
            if ($active[$id]) {
                $choices[$id] = 1;
            }
        }
        ksort($choices);

        return $choices;
    }

    /**
     * Répond en JSON et termine la requête.
     *
     * @return never
     */
    private function respond(int $status, string $code): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Robots-Tag: noindex, nofollow', true);
        echo json_encode(['success' => $status === 200, 'code' => $code]);
        exit;
    }
}
