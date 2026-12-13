<?php
// Banc de test isolé : les classes pures du module n'ont pas besoin de PrestaShop.
// L'autoloader paresseux ne charge jamais les ObjectModel (SbcFinality, SbcCookie, SbcConsentLog) ici.
define('SBCOOKIES_TESTING', true);
require_once __DIR__ . '/../sbcookies/classes/autoload.php';
