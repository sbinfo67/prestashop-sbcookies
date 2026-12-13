<?php
/**
 * Rend banner.tpl et link.tpl avec le vrai Smarty (celui du clone PrestaShop, lu seulement) et un faux {l}.
 * Usage : php render.php <fixture.json> <sortie.html> [fr|en]
 * Variable d'environnement SMARTY_DIR : dossier libs de Smarty (obligatoire).
 */
$smartyDir = getenv('SMARTY_DIR') ?: exit("Définir SMARTY_DIR (dossier libs de Smarty 4)\n");
require $smartyDir . '/Smarty.class.php';

[$self, $fixture, $out] = $argv + [null, null, null];
$lang = $argv[3] ?? 'fr';
$root = dirname(__DIR__, 2) . '/sbcookies';

$tr = [];
if ($lang === 'fr') {
    foreach (file($root . '/translations/fr-front.txt', FILE_IGNORE_NEW_LINES) as $line) {
        if ($line === '' || $line[0] === '#' || strpos($line, ' => ') === false) {
            continue;
        }
        [$en, $fr] = explode(' => ', $line, 2);
        $tr[trim($en)] = trim($fr);
    }
}
$missing = [];

$smarty = new Smarty();
// Réglage du front PrestaShop (config/smartyfront.config.inc.php + smarty.config.inc.php) : échappement automatique de
// toute variable affichée, et modificateur escape:'html'|'htmlall' neutralisé pour éviter le double échappement.
$smarty->escape_html = true;
$smarty->registerPlugin('modifier', 'escape', function ($string, $esc = 'html', $charset = null, $double = true) use ($smarty, $smartyDir) {
    require_once $smartyDir . '/plugins/modifier.escape.php';
    if (($esc === 'html' || $esc === 'htmlall') && $smarty->escape_html) {
        return $string;
    }
    return smarty_modifier_escape($string, $esc, $charset, $double);
});
$smarty->setCompileDir(sys_get_temp_dir() . '/sbc-smarty-' . getmypid());
@mkdir($smarty->getCompileDir(), 0777, true);
$smarty->registerPlugin('function', 'l', function ($p) use ($tr, $lang, &$missing) {
    $s = $p['s'];
    if ($lang === 'fr' && !isset($tr[$s])) {
        $missing[] = $s;
    }
    return $tr[$s] ?? $s;
});

$data = json_decode(file_get_contents($fixture), true);
$smarty->assign('sbc', $data['sbc']);
$html = $smarty->fetch($root . '/views/templates/hook/banner.tpl');

$links = '';
foreach (['account', 'account_block', 'footer', 'widget'] as $ctx) {
    $smarty->assign('sbc_link_context', $ctx);
    $smarty->assign('sbc_link_label', $ctx === 'footer' ? '' : null);
    $links .= "<!--ctx:$ctx-->" . $smarty->fetch($root . '/views/templates/hook/link.tpl');
}
file_put_contents($out, $html);
file_put_contents(preg_replace('/\.html$/', '', $out) . '.links.html', $links);
if ($missing) {
    fwrite(STDERR, "Traductions manquantes : " . implode(' | ', array_unique($missing)) . "\n");
    exit(2);
}
echo "OK $out\n";
