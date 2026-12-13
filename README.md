# sbcookies — consentement RGPD et Google Consent Mode v2 pour PrestaShop

Module maison qui remplace **Cookies Plus** (idnovate) sur produitsdelaruche.fr : bandeau de consentement conforme CNIL,
Google Consent Mode v2, journal des consentements (preuve), reprise automatique des réglages et des données de
Cookies Plus. Code, textes et gabarits entièrement originaux (développement « propre », sans reprise de code d'un
module commercial). Licence AFL-3.0.

- PrestaShop **8.1 → 9.2** (cible : 9.2.1), PHP **8.1 → 8.5**.
- Sans Composer, **sans surcharge (`override/`)**, **sans modification de thème**. Thèmes visés : Classic, classic_child,
  Hummingbird 2.x.
- Front en **JavaScript natif** (ni jQuery, ni Bootstrap JS), CSS préfixé `.sbc-`, aucune ressource tierce.

## Fonctions

- **Bandeau** (fenêtre centrée ou barre en bas) : « Tout accepter », « Tout refuser », « Personnaliser » avec le même
  poids visuel (exigence CNIL) ; panneau de préférences finalité par finalité, détail des cookies ; accessible (dialogue
  modal, piège du focus, clavier, `prefers-reduced-motion`).
- **Google Consent Mode v2** : un script inline synchrone, placé en **position 1 du hook `displayHeader`** (donc avant
  Google Tag Manager chargé par `rcpgtagmanager`), pose les sept types à `denied` par défaut, puis envoie
  immédiatement `gtag('consent','update', …)` : selon le choix valide déjà enregistré (cookie `sbcookies`, ou cookie
  hérité `cookiesplus`) ou, sans choix valide, avec les seuls types des finalités techniques (`functionality_storage`,
  `personalization_storage`, `security_storage`) accordés. Les finalités techniques sont toujours accordées.
- **Cookies** : `sbcookies` (choix, durée réglable) et, si l'option est active, le cookie hérité `cookiesplus` écrit au
  format que lisent d'autres modules (ex. `openaiads` : `consents["cookiesplus-finality-4"] === "on"`).
- **Reprise** des finalités (mêmes identifiants), cookies, réglages et journal de Cookies Plus (lecture seule, par
  lots, relançable).
- **Journal des consentements** : identifiant aléatoire du visiteur, IP **tronquée** (IPv4 : dernier octet à 0 ; IPv6 :
  /48), agent utilisateur, choix, version de la politique, client connecté ; rétention réglable (36 mois par défaut)
  avec purge automatique (au plus une fois par jour) et manuelle ; export CSV.
- **Tableau des cookies** pour la page CMS de politique de cookies : le code `{sbcookies_cookies_table}` — et l'ancien
  `{cookiesplus_cookies_table}` — est remplacé par un tableau accessible (une section par finalité active).
- **Lien « Gérer mes cookies »** (rouvre le panneau de préférences) : compte client, bloc « mon compte », pied de page
  (option), widget `{widget name='sbcookies'}`, ou n'importe quel lien `href="#sbcookies"`, élément portant
  `data-sbcookies-open`, ou l'ancien `href="#cookiesplus-displaymodaladvanced"`.
- **RGPD** : déclaré auprès de `psgdpr` (hooks `registerGDPRConsent`, `actionExportGDPRData`,
  `actionDeleteGDPRCustomer`). L'effacement d'un client **détache** ses lignes du journal (`id_customer` mis à `NULL`)
  sans les supprimer : la preuve du consentement reste, sous forme pseudonyme.
- Activation différée de scripts : `<script type="text/plain" data-sbcookies-finality="4">…</script>` est exécuté
  quand la finalité est accordée.

## Installation

```
./build.sh                       # produit dist/sbcookies.zip (lint PHP puis zip)
```

Puis, dans *Modules > Gestionnaire de modules > Installer un module*, envoyer `dist/sbcookies.zip`.

À l'installation : création des tables (`sbcookies_*`), enregistrement des hooks, onglets
*Paramètres avancés > SB Cookies* (Réglages, Finalités, Cookies, Journal), mise en position 1 de `displayHeader`, reprise
de Cookies Plus (si présent) ou création de quatre finalités par défaut (Nécessaires technique ; Préférences inactive ;
Statistiques ; Marketing) et des cookies techniques.

### Ordre de bascule depuis Cookies Plus (production)

1. **Sauvegarde** de la base et de `override/` (copie).
2. **Installer sbcookies** (Cookies Plus reste actif). Ouvrir *SB Cookies > Réglages* : un avertissement signale
   que Cookies Plus est encore actif — c'est normal à ce stade. Vérifier les finalités, les cookies, les couleurs, le
   texte et la page de politique (`SBC_POLICY_CMS`).
3. **Vérifier** (voir `TESTING.md`) : en navigation privée, le bandeau doit s'afficher ; choisir ; contrôler le cookie
   `sbcookies`, les événements `dataLayer` et le journal. Pendant ce test, deux bandeaux peuvent coexister : l'idéal est
   de tester sur le clone ou à une heure creuse.
4. **Désactiver Cookies Plus**, vérifier le site (un seul bandeau, un seul bloc Consent Mode dans le `<head>`), puis le
   **désinstaller**.
5. Vérifier que **`override/classes/Hook.php` ne contient plus le code de Cookies Plus** (la désinstallation d'un module à
   surcharge doit retirer ses méthodes ; sinon, les retirer à la main — jamais depuis sbcookies, qui ne touche pas à
   Cookies Plus ni à ses surcharges).
6. **Vider le cache** (Paramètres avancés > Performances) et le cache du CDN éventuel (Cloudflare) : le bloc `<head>`
   est dans le HTML des pages.
7. Ajuster si besoin : l'ordre dans `displayHeader` (bouton « Remettre en première position » des Réglages).

Pendant toute la bascule, le cookie `cookiesplus` des visiteurs est lu et converti : ils ne revoient pas le bandeau,
**sauf** si leur cookie ne contient que la finalité technique (cas courant : choix jamais fait).

### Retour arrière

Désactiver sbcookies (ou le désinstaller : seules les tables `sbcookies_*` et les clés `SBC_*` disparaissent), puis
réactiver Cookies Plus ; ses tables et réglages n'ont jamais été modifiés. Le cookie `cookiesplus` est resté
cohérent tant que l'option « Écrire aussi le cookie hérité » était active.

## Réglages

Page *Paramètres avancés > SB Cookies > Réglages* (panneaux : Général, Apparence, Consent Mode v2, Journal et
avancé, Maintenance). Clés `Configuration` préfixées `SBC_` :

| Réglage | Clé | Défaut |
|---|---|---|
| Activer le bandeau | `SBC_ENABLED` | oui |
| Texte du bandeau (HTML, multilingue) | `SBC_TEXT` | texte neutre |
| Page de politique | `SBC_POLICY_CMS` | aucune |
| Disposition / superposition / opacité | `SBC_LAYOUT` (`modal`/`bar`), `SBC_OVERLAY`, `SBC_OVERLAY_OPACITY` | modal / oui / 0,5 |
| Couleurs | `SBC_COLOR_BG`, `_TEXT`, `_ACCEPT_BG/_TEXT`, `_REJECT_BG/_TEXT`, `_CUSTOM_BG/_TEXT/_BORDER` | voir code |
| Durée de validité du choix | `SBC_EXPIRY_DAYS` | 180 jours |
| Version de la politique | `SBC_POLICY_VERSION` | 1 (le bouton « Redemander le consentement à tous » l'incrémente) |
| Consent Mode | `SBC_GCM_ENABLED`, `SBC_GCM_WAIT_FOR_UPDATE`, `SBC_GCM_ADS_REDACTION`, `SBC_GCM_URL_PASSTHROUGH` | oui / 500 ms / oui / non |
| Cookie hérité | `SBC_LEGACY_COOKIE` | oui |
| Robots | `SBC_BOTS` (`a|b|c`), `SBC_HIDE_FOR_BOTS` | liste de base / oui |
| Lien en pied de page | `SBC_FOOTER_LINK` | non |
| Journal | `SBC_LOG_ENABLED`, `SBC_LOG_RETENTION_MONTHS` | oui / 36 mois |
| CSS personnalisé | `SBC_CUSTOM_CSS` | vide (nettoyé : pas de `<`, `@import`, `javascript:`) |
| Domaine du cookie (ajout hors cahier des charges) | `SBC_COOKIE_DOMAIN` | vide = domaine de la page |

Remarque : la CNIL recommande de redemander le choix au plus tard tous les 13 mois (395 jours).

## Pour les autres modules (API stable 1.x)

```php
// La classe n'est chargée que si le module a été instancié pendant la requête (hooks) : un cron ou un contrôleur
// AJAX d'un autre module doit donc l'instancier d'abord.
if (Module::isEnabled('sbcookies') && Module::getInstanceByName('sbcookies') && class_exists('Sbcookies', false)) {
    // Le visiteur a-t-il accordé la finalité n° 4 (marketing) ? (lit les cookies de la requête)
    $ok = Sbcookies::hasConsent(4);

    // sbcookies ne bloque aucun module : cette réponse est toujours « true » en 1.x.
    $allowed = Sbcookies::isModuleAlwaysAllowed('sbcaptcha'); // true
}
```

- `Sbcookies::hasConsent(int $idFinality): bool` — vrai pour une finalité technique active ; vrai pour une autre finalité
  active seulement si le visiteur l'a accordée (cookie `sbcookies`, à défaut cookie hérité `cookiesplus`) ;
  faux pour une finalité inconnue ou inactive.
- `Sbcookies::isModuleAlwaysAllowed(string $moduleName): bool` — **sbcookies ne bloque aucun module** : il ne retire
  aucun hook, ne réécrit ni script ni iframe tiers, n'intercepte pas `createElement`, ne pose pas de CSP. Les modules
  comme `sbcaptcha` (anti-robot) n'ont donc rien à déclarer ni à attendre. Seules les balises
  `<script type="text/plain" data-sbcookies-finality="N">` écrites volontairement sont différées jusqu'au consentement, et
  le Consent Mode de Google dépend du choix.
- Côté navigateur : `window.sbcookies` (`hasConsent`, `getConsent`, `open`, `acceptAll`, `rejectAll`, `save`,
  `onChange`), événement `sbcookies:change` et événement `dataLayer` `sbcookies_consent_update`.
- L'importateur **ne reprend pas** la colonne `modules` de `cookiesplus_finality`.

## Architecture

```
sbcookies/
  sbcookies.php                 classe module : installation, hooks, API publique, widget, filterCmsContent, RGPD
  classes/                      autoloader paresseux ; SbcFinality, SbcCookie, SbcConsentLog (ObjectModel) ;
                                SbcConfig, SbcImporter, SbcBotDetector, SbcConsentState, SbcGcm, SbcIp (« pures » : testées sans PrestaShop)
  controllers/admin/            Config (réglages), Finalities, Cookies, Log (liste, CSV, purge), + onglet de regroupement
  controllers/front/consent.php enregistrement AJAX du consentement dans le journal
  sql/                          install.php, uninstall.php (retournent la liste des requêtes)
  views/templates/hook/         head.tpl, cookies-table.tpl (PHP) ; banner.tpl, link.tpl (front)
  views/js, views/css           sbcookies.js, sbcookies.css (front)
  translations/fr.php           généré par tools/gen-translations.php (chaînes anglaises des gabarits front)
```

Points de conception :

- **Pas de surcharge** : tout passe par les hooks. L'ordre de `displayHeader` est fixé par SQL à l'installation
  (position 1, les autres modules décalés d'un cran) et contrôlable/réparable depuis la page Réglages.
- **`filterCmsContent`** est un hook en chaîne : la méthode retourne toujours le tableau de paramètres complet ;
  seul `object['content']` est modifié (tableau, objet ou `ArrayAccess`). Le même hook s'exécute sur les pages de
  catégorie CMS.
- **Point d'enregistrement** (`/module/sbcookies/consent`) : POST seulement ; jeton statique (HMAC dérivé de la clé de
  cookie de la boutique, donc compatible avec des pages en cache) ; corps limité à 4 Ko ; `consent_id` = 40 hexadécimaux ;
  `action` ∈ `accept_all|reject_all|custom` ; `choices` = objet JSON dont les clés sont des finalités actives et les
  valeurs 0/1 ; version de politique entre 1 et la version courante ; limitation à 60 enregistrements / 10 min par IP
  tronquée (comptage dans le journal ; HTTP 429). Les champs doivent être envoyés en formulaire
  (`URLSearchParams`/`FormData`), pas en JSON brut.
- **Échappement** : tout est échappé dans les gabarits, sauf le HTML saisi par l'administrateur (texte du bandeau,
  description des finalités) et le JSON de configuration encodé en `JSON_HEX_*`.
- **Traductions** : textes français écrits dans le code (`trans()` avec les domaines `Modules.Sbcookies.Admin`/`.Shop`,
  sans catalogue) ; les gabarits front utilisent des chaînes anglaises `{l s='…' mod='sbcookies'}` traduites par
  `translations/fr.php` (régénérer avec `php tools/gen-translations.php` si les gabarits changent).

## Développement

```
./build.sh                       # lint PHP (si php présent) puis dist/sbcookies.zip
bash tests/run-all.sh            # (si présent) enchaîne les tests
```

Tests unitaires PHP (classes pures ; PHPUnit 11, PHP 8.2+) :

```
php /chemin/vers/vendor/phpunit/phpunit/phpunit -c phpunit.xml --do-not-cache-result
# ou sans rien installer, avec un PHPUnit déjà présent :
docker run --rm -v "$PWD":/app:ro -v /chemin/vers/vendor:/vendor-ro:ro -w /app php:8.4-cli \
  php /vendor-ro/phpunit/phpunit/phpunit -c phpunit.xml --do-not-cache-result
```

Tests JavaScript (Node ≥ 20) : `node --test tests/js/` (logique du bloc `<head>` : `tests/js/head.test.js`).

Tests navigateur sur maquettes (`tests/browser/`, Chromium via Playwright) : définir `PS_THEMES` (dossier `themes/` d'une
boutique de test, pour copier les CSS Classic et Hummingbird), `SMARTY_DIR` (dossier `libs` de Smarty 4) et
`PLAYWRIGHT_CORE` (chemin de `playwright-core/index.mjs`), puis `bash tests/run-all.sh`.

Lint : `docker run --rm -v "$PWD":/app:ro -w /app php:8.1-cli sh -c 'find sbcookies tests tools -name "*.php" -exec php -l {} \;'`
(contrôlé en PHP 8.1, 8.2, 8.3, 8.4 et 8.5).

## Limites connues

- **Ordre avec Google Tag Manager** : le bloc Consent Mode est en position 1 de `displayHeader`, et `rcpgtagmanager`
  (qui charge GTM depuis ce même hook, en ajoutant à `window[nom_du_data_layer]` sans le réinitialiser) passe après. En
  revanche : (1) si le **nom du data layer** de `rcpgtagmanager` n'est pas `dataLayer`, le Consent Mode de sbcookies
  (qui écrit dans `window.dataLayer`) ne sera pas vu de GTM ; (2) tout code qui charge GTM plus haut dans la page
  (`displayAfterTitleTag`, script en dur du thème) passerait avant. À contrôler après la bascule (TESTING §3.1).

- Le module doit être **installé** dans PrestaShop pour être testé : les classes qui touchent la base ou le cœur
  (ObjectModel, importateur, contrôleurs, hooks) n'ont pas de test unitaire (voir `TESTING.md`, recette d'intégration).
- Le Consent Mode « par défaut » met les sept types à `denied`, mais le bloc `<head>` envoie aussitôt (même tour de
  boucle, avant GTM) une mise à jour qui accorde les types des finalités techniques ; `ad_*` et `analytics_storage`
  restent refusés jusqu'au choix du visiteur.
- **Page de la politique** (`SBC_POLICY_CMS`) : ouverte directement par un visiteur sans choix, le bandeau s'affiche en
  barre **non modale** (pas de fond, pas de piège du focus, page utilisable et lisible) ; l'information passe par
  `window.sbcookiesConfig.nonModal`. Le panneau de préférences, lui, reste modal.
- **Lien « Gérer mes cookies » de `/mon-compte`** : le gabarit suit le thème actif (Classic / classic_child : tuile
  `col-lg-4 … link-item` ; Hummingbird : lien `account-menu__link`) ; tout autre thème reçoit la tuile Classic. Le lien n'a
  pas d'`id` (Hummingbird appelle le hook deux fois dans la page : barre latérale et tuiles).
- **Reprise des réglages de Cookies Plus** : la liste de robots reprise est complétée par la liste de base (Lighthouse,
  PageSpeed, GTmetrix… que Cookies Plus ne connaît pas) ; les cookies sont repris sans perte même quand deux cookies de
  même nom ont des fournisseurs différents (clé : finalité + nom + fournisseur).
- Le point d'enregistrement accepte une charge partielle (finalité absente = non journalisée) et enregistre toujours à
  `1` les finalités techniques.
- Un robot qui se présente avec un User-Agent absent ou inconnu voit le bandeau ; un robot connu (liste réglable) n'en
  reçoit ni le HTML ni le JavaScript, et le Consent Mode reste « refusé ».
- Les titres du bandeau et de ses boutons viennent des gabarits front (anglais + `translations/fr.php`) ; pour une autre
  langue que le français, compléter `translations/<iso>.php`.
