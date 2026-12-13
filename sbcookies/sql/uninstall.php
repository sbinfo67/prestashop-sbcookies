<?php
/**
 * sbcookies - suppression des tables du module (jamais celles de Cookies Plus).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

return [
    'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'sbcookies_cookie_lang`',
    'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'sbcookies_cookie`',
    'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'sbcookies_finality_lang`',
    'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'sbcookies_finality`',
    'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'sbcookies_consent_log`',
];
