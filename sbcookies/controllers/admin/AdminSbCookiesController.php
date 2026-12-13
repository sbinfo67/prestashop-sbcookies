<?php
/**
 * sbcookies - onglet de regroupement « SB Cookies » : redirige vers la page Réglages.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminSbCookiesController extends ModuleAdminController
{
    public function init()
    {
        parent::init();
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminSbCookiesConfig'));
    }
}
