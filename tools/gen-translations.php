<?php
/**
 * Génère sbcookies/translations/fr.php (format historique de PrestaShop) à partir des chaînes anglaises
 * {l s='…' mod='sbcookies'} des gabarits de views/templates/hook/.
 *
 * Usage : php tools/gen-translations.php
 * Toute chaîne sans traduction dans le dictionnaire ci-dessous est signalée (code de sortie 1) : ajoutez-la.
 *
 * Clé générée : <{sbcookies}prestashop>{gabarit}_{md5 de la chaîne, apostrophes précédées d'une barre oblique}
 * (voir Translate::getModuleTranslation du cœur).
 */
$root = dirname(__DIR__);

$fr = [
    'Cookie management' => 'Gestion des cookies',
    'Close' => 'Fermer',
    'Read our cookie policy' => 'Lire notre politique de cookies',
    '(opens in a new tab)' => '(s’ouvre dans un nouvel onglet)',
    'Accept all' => 'Tout accepter',
    'Reject all' => 'Tout refuser',
    'Customize' => 'Personnaliser',
    'Back' => 'Retour',
    'Choose the categories of cookies you accept. You can change your choices at any time.' => 'Choisissez les catégories de cookies que vous acceptez. Vous pouvez modifier vos choix à tout moment.',
    'Always active' => 'Toujours actif',
    'Details' => 'Détails',
    'Provider' => 'Fournisseur',
    'Purpose' => 'Finalité',
    'Duration' => 'Durée',
    'Save my choices' => 'Enregistrer mes choix',
    'Manage my cookies' => 'Gérer mes cookies',
];

// Source complémentaire : sbcookies/translations/fr-front.txt (« anglais => français », une ligne par chaîne).
$extra = $root . '/sbcookies/translations/fr-front.txt';
if (is_file($extra)) {
    foreach (file($extra, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if ($line === '' || $line[0] === '#' || strpos($line, ' => ') === false) {
            continue;
        }
        [$english, $french] = explode(' => ', $line, 2);
        $fr[trim($english)] = trim($french);
    }
}

$entries = [];
$missing = [];
foreach (glob($root . '/sbcookies/views/templates/hook/*.tpl') ?: [] as $file) {
    $source = strtolower(basename($file, '.tpl'));
    $content = (string) file_get_contents($file);
    if (!preg_match_all("/\\{l\\s+s='((?:[^'\\\\]|\\\\.)*)'[^}]*mod='sbcookies'/", $content, $matches)) {
        continue;
    }
    foreach ($matches[1] as $english) {
        $english = stripslashes($english);
        if (!isset($fr[$english])) {
            $missing[$english] = true;
            continue;
        }
        $key = '<{sbcookies}prestashop>' . $source . '_' . md5(preg_replace("/\\\\*'/", "\\'", $english));
        $entries[$key] = $fr[$english];
    }
}
ksort($entries);

$out = "<?php\n\nglobal \$_MODULE;\n\$_MODULE = [];\n";
foreach ($entries as $key => $value) {
    $out .= '$_MODULE[\'' . $key . '\'] = \'' . str_replace(['\\', "'"], ['\\\\', "\\'"], $value) . "';\n";
}
file_put_contents($root . '/sbcookies/translations/fr.php', $out);

echo count($entries) . " traduction(s) écrite(s) dans sbcookies/translations/fr.php\n";
if ($missing) {
    fwrite(STDERR, "Chaînes sans traduction :\n - " . implode("\n - ", array_keys($missing)) . "\n");
    exit(1);
}
