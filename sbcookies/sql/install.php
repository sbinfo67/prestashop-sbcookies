<?php
/**
 * sbcookies - création des tables. Retourne la liste des requêtes à exécuter (idempotentes).
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

$engine = defined('_MYSQL_ENGINE_') ? _MYSQL_ENGINE_ : 'InnoDB';
$charset = ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'sbcookies_finality` (
        `id_sbcookies_finality` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,
        `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
        `technical` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
        `gcm_types` VARCHAR(255) NOT NULL DEFAULT \'\',
        `position` INT NOT NULL DEFAULT 0,
        `date_add` DATETIME NOT NULL,
        `date_upd` DATETIME NOT NULL,
        PRIMARY KEY (`id_sbcookies_finality`),
        KEY `id_shop` (`id_shop`)
    ) ENGINE=' . $engine . $charset,

    'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'sbcookies_finality_lang` (
        `id_sbcookies_finality` INT UNSIGNED NOT NULL,
        `id_lang` INT UNSIGNED NOT NULL,
        `name` VARCHAR(128) NOT NULL DEFAULT \'\',
        `description` TEXT NULL,
        PRIMARY KEY (`id_sbcookies_finality`, `id_lang`)
    ) ENGINE=' . $engine . $charset,

    'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'sbcookies_cookie` (
        `id_sbcookies_cookie` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,
        `id_sbcookies_finality` INT UNSIGNED NOT NULL,
        `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
        `name` VARCHAR(128) NOT NULL DEFAULT \'\',
        `provider` VARCHAR(255) NOT NULL DEFAULT \'\',
        `provider_url` VARCHAR(512) NOT NULL DEFAULT \'\',
        `date_add` DATETIME NOT NULL,
        `date_upd` DATETIME NOT NULL,
        PRIMARY KEY (`id_sbcookies_cookie`),
        KEY `id_sbcookies_finality` (`id_sbcookies_finality`),
        KEY `id_shop` (`id_shop`)
    ) ENGINE=' . $engine . $charset,

    'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'sbcookies_cookie_lang` (
        `id_sbcookies_cookie` INT UNSIGNED NOT NULL,
        `id_lang` INT UNSIGNED NOT NULL,
        `purpose` TEXT NULL,
        `expiry` VARCHAR(128) NOT NULL DEFAULT \'\',
        PRIMARY KEY (`id_sbcookies_cookie`, `id_lang`)
    ) ENGINE=' . $engine . $charset,

    'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'sbcookies_consent_log` (
        `id_sbcookies_consent_log` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,
        `consent_id` CHAR(40) NOT NULL,
        `choices` VARCHAR(512) NOT NULL DEFAULT \'{}\',
        `action` VARCHAR(16) NOT NULL,
        `policy_version` INT UNSIGNED NOT NULL DEFAULT 1,
        `ip` VARCHAR(45) NOT NULL DEFAULT \'\',
        `user_agent` VARCHAR(255) NOT NULL DEFAULT \'\',
        `id_customer` INT UNSIGNED NULL DEFAULT NULL,
        `date_add` DATETIME NOT NULL,
        PRIMARY KEY (`id_sbcookies_consent_log`),
        KEY `date_add` (`date_add`),
        KEY `consent_id` (`consent_id`),
        KEY `id_customer` (`id_customer`)
    ) ENGINE=' . $engine . $charset,
];
