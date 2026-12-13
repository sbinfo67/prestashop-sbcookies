<?php
/**
 * sbcookies - traitement des adresses IP (classe pure, sans dépendance à PrestaShop).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_') && !defined('SBCOOKIES_TESTING')) {
    exit;
}

final class SbcIp
{
    /**
     * Tronque une adresse IP avant son enregistrement dans le journal (minimisation des données) :
     *  - IPv4 : le dernier octet est mis à 0 (192.0.2.57 -> 192.0.2.0) ;
     *  - IPv6 : seuls les 48 premiers bits sont conservés (2001:db8:1:2::9 -> 2001:db8:1::).
     * Une adresse IPv6 « IPv4 mappée » (::ffff:192.0.2.57) est traitée comme une IPv4.
     * Retourne une chaîne vide si l'adresse n'est pas valide.
     */
    public static function truncate(string $ip): string
    {
        $ip = trim($ip);
        // Identifiant de zone éventuel (fe80::1%eth0) : sans intérêt ici.
        $pos = strpos($ip, '%');
        if ($pos !== false) {
            $ip = substr($ip, 0, $pos);
        }
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return '';
        }

        $packed = @inet_pton($ip);
        if (!is_string($packed)) {
            return '';
        }

        if (strlen($packed) === 4) {
            $packed[3] = "\0";

            return (string) inet_ntop($packed);
        }

        // ::ffff:a.b.c.d (10 octets à zéro, 2 octets à 0xff, puis l'IPv4).
        if (substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
            $v4 = substr($packed, 12, 4);
            $v4[3] = "\0";

            return (string) inet_ntop($v4);
        }

        $kept = substr($packed, 0, 6) . str_repeat("\0", 10);

        return (string) inet_ntop($kept);
    }

    /**
     * Adresse du visiteur : l'en-tête CF-Connecting-IP (site derrière Cloudflare) s'il contient une IP valide,
     * sinon l'adresse fournie par le serveur / PrestaShop.
     */
    public static function resolve(?string $cloudflareHeader, string $fallback): string
    {
        if ($cloudflareHeader !== null) {
            $header = trim($cloudflareHeader);
            if ($header !== '' && filter_var($header, FILTER_VALIDATE_IP) !== false) {
                return $header;
            }
        }

        return trim($fallback);
    }
}
