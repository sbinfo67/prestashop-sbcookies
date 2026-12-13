# TESTING.md — recette d'intégration de sbcookies (pour l'agent testeur)

Le module a été écrit **sans** pouvoir tourner dans PrestaShop. Ont été exécutés : le lint PHP 8.1 à 8.5, les tests
unitaires PHPUnit des classes pures (94+ tests), les tests Node du bloc `<head>` (`tests/js/head.test.js`) et du JavaScript
du bandeau (`tests/js/sbcookies.test.js`), et le rendu de `head.tpl` / `cookies-table.tpl` avec Smarty 4.5.7. **Tout ce
qui touche PrestaShop (installation, hooks, ObjectModel, HelperForm/HelperList, contrôleurs, importateur sur de vraies
données) reste à vérifier dans le clone Docker (9.2.1)**, si possible aussi sur une copie 9.1.x ou 8.1.

## 0. Règles

- Travailler **uniquement** sur un clone de test neutralisé de la boutique (ici un clone Docker local). Rien vers la production ni
  Internet. Le clone n'a pas d'accès Internet : Google Tag Manager ne se charge pas, c'est attendu (on contrôle l'ordre
  et le contenu de `dataLayer`, pas la requête réseau).
- **Aucun secret** dans les rapports (ni `.env`, ni `app/config/parameters.php`).
- **Clean-room** : on a le droit de lire les **données** de Cookies Plus (tables `ps_cookiesplus_*`, clés `C_P_*`) pour
  comparer avec l'importation, mais **ne pas ouvrir** le code de `modules/cookiesplus/` ni sa surcharge
  `override/classes/Hook.php` (les noter comme « présents » suffit).
- Noter les écarts ; ne pas modifier le module sans en parler. Pas de `git commit`.
- Notation : `BASE=http://127.0.0.1:8088`, `PFX` = préfixe des tables (`ps_` ou autre ; le relever).

## 1. Installation et reprise de Cookies Plus

1. Relever l'état de départ (avant installation), **sans toucher** aux données de Cookies Plus :
   `SELECT COUNT(*) FROM PFXcookiesplus_finality; …_cookie; …_user_consent;` ; les finalités (id, active, technical,
   position) ; `SELECT name, value FROM PFXconfiguration WHERE name LIKE 'C_P_%'` (valeurs non secrètes ; empreinte
   `sha1` pour tout ce qui est long). Noter `C_P_ENABLE`, `C_P_COOKIES_POLICIES`, `C_P_EXPIRY`, `C_P_POSITION`.
2. Copier `sbcookies/` dans le clone (ou envoyer `dist/sbcookies.zip`) et l'installer
   (`bin/console prestashop:module install sbcookies` ou back-office). **Attendu** : aucune erreur, aucun avertissement PHP.
3. Hooks (`PFXhook_module` joint à `PFXhook` et `PFXmodule`) : `displayHeader`, `actionFrontControllerSetMedia`,
   `displayBeforeBodyClosingTag`, `displayCustomerAccount`, `displayMyAccountBlock`, `displayFooter`, `filterCmsContent`,
   `registerGDPRConsent`, `actionDeleteGDPRCustomer`, `actionExportGDPRData`, `displayBackOfficeHeader`.
   **`displayHeader` : sbcookies en position 1**, `rcpgtagmanager` plus loin (position strictement supérieure). Noter les
   positions de tous les modules du hook.
4. Onglets : *Paramètres avancés > SB Cookies* avec 4 sous-entrées (Réglages, Finalités, Cookies, Journal) ; **cliquer
   sur le regroupement « SB Cookies »** doit ouvrir les Réglages. Vérifier les droits (profil SuperAdmin).
   *À surveiller : onglet parent sans entrée de menu à lui seul, rendu du menu à 3 niveaux en 9.2.*
5. Tables créées : `PFXsbcookies_finality(_lang)`, `_cookie(_lang)`, `_consent_log` (moteur/charset utf8mb4).
6. **Reprise** — comparer à l'état de départ :
   - finalités : mêmes **identifiants** (1, 2 inactive, 3, 4…), mêmes `active`/`technical`/ordre, noms et descriptions
     dans chaque langue ; `gcm_types` : 1 = `functionality_storage,personalization_storage,security_storage`,
     3 = `analytics_storage`, 4 = `ad_storage,ad_user_data,ad_personalization` (d'après `C_P_GTM_CONSENT`) ;
   - cookies : même nombre (les inactifs repris **inactifs**), `provider` sans tabulation en tête ;
   - réglages `SBC_*` selon la table de correspondance du README (`SBC_POLICY_CMS` = 7, `SBC_EXPIRY_DAYS` = 365 si
     `C_P_EXPIRY` = 365, `SBC_LAYOUT` = `modal` si `C_P_POSITION` = `center`, couleurs `#RRGGBB`, `SBC_TEXT` par langue) ;
     **signaler tout réglage `C_P_*` dont le nom attendu n'existe pas** (les noms `C_P_MORE_INFO_*` sont des hypothèses) ;
   - journal : `SELECT COUNT(*) FROM PFXsbcookies_consent_log WHERE action='import'` = nombre de lignes de
     `PFXcookiesplus_user_consent` (pour la/les boutique(s) importée(s)) ; `consent_id` = `sha1(hash)` ; IP tronquées
     (IPv4 `a.b.c.0`) ; `choices` JSON `{"1":1,"3":0,…}` ou `{}` ; `SBC_IMPORTED_AT` posé ; `SBC_IMPORT_CURSOR` = dernier
     identifiant repris.
   - **Aucune** table ni clé `C_P_*` de Cookies Plus modifiée (comparer les empreintes avant/après : `CHECKSUM TABLE`).
7. **Idempotence** : bouton « Réimporter depuis Cookies Plus » (réglages non réécrits) → aucune ligne en double
   (comptes identiques), message de reprise « 0 finalité(s), 0 cookie(s), … 0 ligne(s) ». Ajouter 3 lignes factices dans
   `cookiesplus_user_consent` (clone seulement), relancer : exactement 3 lignes ajoutées. Avec « Réimporter aussi les
   réglages » : les réglages `SBC_*` sont réécrits depuis `C_P_*`.
8. Installation « neuve » (variante, base sans tables Cookies Plus ou clone vierge) : 4 finalités par défaut
   (Nécessaires technique active, Préférences **inactive**, Statistiques, Marketing) avec noms FR/EN, 3 cookies
   techniques (`sbcookies`, `cookiesplus`, `PrestaShop-*`).

## 2. Back-office

Pour chaque page : aucune erreur PHP/JS (console), jetons CSRF présents dans les formulaires/liens (retirer `token`
à la main → page « jeton invalide »).

1. **Réglages** : avertissement tant que Cookies Plus est actif (« deux bandeaux et deux Consent Mode »). Cinq panneaux
   (Général, Apparence, Consent Mode v2, Journal et avancé, Maintenance). L'éditeur riche du texte se charge
   (TinyMCE) pour chaque langue ; les sélecteurs de couleur (`<input type="color">`) affichent les valeurs reprises.
   Enregistrer sans rien changer → « Réglages enregistrés » et valeurs identiques. Erreurs attendues (rien n'est alors
   enregistré) : couleur non `#RRGGBB`, opacité 2, durée 0 ou 5000, `SBC_BOTS` avec `<`, domaine `exemple.fr; x`, page CMS
   inexistante, texte vide dans la langue par défaut. `<script>` dans le CSS : nettoyé avec avertissement.
2. **Redemander le consentement à tous** : confirmation JS ; `SBC_POLICY_VERSION` +1 ; un navigateur ayant un choix
   voit de nouveau le bandeau (voir §4).
3. **Remettre en première position** : déplacer d'abord le module (module *Positions* du back-office, ou SQL sur le
   clone) puis cliquer : redevient position 1 ; l'avertissement « pas en première position » apparaît puis disparaît.
4. **Finalités** : liste dans l'ordre (position), glisser-déposer (l'ordre persiste après rechargement), bascule
   « Active » (clic sur la coche), modification (nom/description par langue, éditeur riche, interrupteur technique, cases
   des 7 types Consent Mode pré-cochées selon `gcm_types`), création (position = dernière), suppression (supprime aussi ses
   cookies — sur une finalité créée pour le test seulement).
5. **Cookies** : liste filtrable (finalité, nom, fournisseur), création/modification (finalité, fournisseur, adresse
   `https://…` — refuser `javascript:alert(1)`, rôle et durée par langue), bascule actif.
6. **Journal** : liste triée par date décroissante ; filtres date et action ; **export CSV** : séparateur `;`, BOM UTF-8,
   en-têtes, une ligne par enregistrement, cellule commençant par `=` préfixée d'une apostrophe (insérer une ligne
   factice avec `user_agent` = `=cmd()`) ; **purge** : confirmation JS, ne supprime que les lignes plus vieilles que la
   rétention (modifier une date de ligne de test), message avec le nombre supprimé ; rétention 0 → avertissement.
7. Sur le tableau de bord, avertissement si Cookies Plus est actif (hook `displayBackOfficeHeader`).

## 3. Rendu front : `<head>`, bandeau, ordre

Désactiver d'abord **Cookies Plus** pour tous les tests de cette section (sinon deux bandeaux).

1. `curl -s $BASE/ | grep -n "sbcookies-head\|googletagmanager\|rcpgtagmanager\|dataLayer"` : le bloc
   `<script id="sbcookies-head">` apparaît **avant** tout script ou balise Google Tag Manager / `dataLayer` du module
   `rcpgtagmanager`. Contrôler dans la page de chaque thème (Classic, classic_child, Hummingbird).
   Relever aussi le **nom du data layer** de `rcpgtagmanager` (`rcpgtm_config.gtm.data_layer_name` dans la page) : il doit
   être `dataLayer`, sinon le Consent Mode de sbcookies n'est pas pris en compte par GTM. Chercher tout autre chargement
   de GTM plus haut dans le `<head>` (`displayAfterTitleTag`, thème) : il passerait avant.
2. `window.sbcookiesConfig` (console du navigateur) : `cookieName` = `sbcookies`, `legacyCookie`, `expiryDays` (= réglage),
   `policyVersion`, `domain` (vide par défaut), `secure` (vrai en https), `sameSite` = `Lax`, `consentUrl` (URL absolue du
   même hôte que la page, se terminant par `/module/sbcookies/consent`), `token` (32 caractères), `gcm.enabled`, `finalities`
   = **uniquement les finalités actives** `[{id,technical,gcm[]}]` (1, 3, 4 ; pas la 2), `logEnabled`. Le JSON est encodé en `JSON_HEX_*` (pas de `<`, `>`, `&`, `'` ni `"` bruts dans le script en ligne) : le `<head>` reste du HTML valide.
3. Sans cookie : `dataLayer[0..2]` = `['consent','default',{…7 types 'denied', wait_for_update:500}]`,
   `['set','ads_data_redaction',true]`, `['set','url_passthrough',false]`, puis `dataLayer[3]` = `['consent','update',{functionality_storage,
   personalization_storage,security_storage:'granted', ad_*/analytics_storage:'denied'}]` (types techniques accordés tout
   de suite, avant GTM). Avec `SBC_GCM_ENABLED=0` : aucune commande `consent`.
4. Variante des cookies (poser à la main dans le navigateur, puis recharger) :
   - `sbcookies` valide `{"v":1,"ts":<maintenant>,"id":"<40 hex>","c":{"1":1,"3":1,"4":0}}` (valeur
     `encodeURIComponent`) → `update` immédiat avec `analytics_storage`/`functionality_storage`/`security_storage`/
     `personalization_storage` = `granted`, `ad_*` = `denied`, **sans** bandeau ;
   - `v` inférieur à la version courante, ou `ts` plus vieux que `expiryDays` → pas d'`update` publicitaire/statistique (seul l'`update` technique du §3.3), bandeau visible ;
   - cookie `sbcookies` **périmé** (ou d'une ancienne version) présent en même temps qu'un cookie `cookiesplus` valide : le
     cookie hérité n'est **pas** utilisé (bandeau affiché) ; il n'est lu que si `sbcookies` est absent, **même si**
     `SBC_LEGACY_COOKIE` vaut 0 (ce réglage ne gouverne que l'écriture) ;
   - cookie hérité `cookiesplus` = `{"consents":{"cookiesplus-finality-1":"on","cookiesplus-finality-3":"off","cookiesplus-finality-4":"on"}}`
     → `update` selon ces valeurs, pas de bandeau, et `sbcookies` créé par le JS **sans** envoi au journal
     (réseau : aucun POST) ;
   - cookie hérité observé en production `{"gtm_consent_mode":{…},"muet_consent_mode":[],"consents":{"cookiesplus-finality-1":"on"}}`
     → traité comme absent : bandeau affiché, seul l'`update` technique du §3.3.
5. `<head>` des robots : `curl -A "Mozilla/5.0 (compatible; Googlebot/2.1)" $BASE/` → le bloc `sbcookies-head` est présent ;
   **ni** `sbcookies.js`/`sbcookies.css` **ni** le bandeau (`id="sbcookies-root"`). Même requête avec un navigateur normal
   : présents. `SBC_HIDE_FOR_BOTS=0` : présents pour Googlebot aussi. (Le User-Agent « HeadlessChrome » n'est pas un robot.)
6. Fin de page : `id="sbcookies-root"` rendu, en `hidden`, juste avant `</body>` ; pas de décalage de mise en page.
7. Assets : `sbcookies.js` chargé en `defer` en bas de page, `sbcookies.css` dans `<head>` (avec le cache CCC de
   PrestaShop activé puis désactivé).
8. `SBC_ENABLED=0` : plus rien (ni bloc head, ni bandeau, ni assets, ni liens).
9. Pages de commande/connexion/produit/CMS : bandeau présent, aucun conflit avec les modules de paiement ; module
   `ps_onepagecheckout` si activé.

## 4. Comportement du bandeau (navigateur réel, 3 thèmes)

Pour Classic, classic_child et Hummingbird, mobile (375 px) et bureau :

- 1re visite : bandeau (modal centré ou barre selon `SBC_LAYOUT`), 3 boutons de même taille ; Échap **ne ferme pas**
  tant qu'aucun choix n'existe ; focus piégé dans le dialogue ; défilement du `body` bloqué.
- « Tout accepter » : cookie `sbcookies` (`v`, `ts`, `id` de 40 hex conservé d'une fois sur l'autre, `c` complet) **et**
  cookie `cookiesplus` (`consents` : `"on"`/`"off"`, `consent_date`) si `SBC_LEGACY_COOKIE`=1 ; `dataLayer` reçoit
  `['consent','update',…]` puis l'événement `sbcookies_consent_update` (`sbcookies_finalities:"1,3,4"`) ; événement
  `sbcookies:change` ; un POST vers `consentUrl` (voir §5) ; **aucun rechargement**.
- « Tout refuser » : `c` = `{"1":1,"3":0,"4":0}` (technique accordée) ; `update` avec `ad_*`/`analytics_storage` refusés.
- « Personnaliser » : interrupteurs non techniques **décochés** par défaut, technique coché+désactivé « Toujours actif »,
  détails dépliables (description + cookies), enregistrement.
- Réouverture : lien « Gérer mes cookies » (compte client), `href="#sbcookies"`, `[data-sbcookies-open]`, ancien
  `href="#cookiesplus-displaymodaladvanced"` (page CMS 7) → 2e couche pré-remplie avec le choix courant ; Échap ferme.
- Après « Redemander le consentement à tous » : le bandeau revient pour un visiteur déjà enregistré.
- `<script type="text/plain" data-sbcookies-finality="4">` (à ajouter dans un bloc de test) : exécuté après accord, jamais
  avant.
- Aucune erreur dans la console ; aucun CSS du thème « cassé » par `.sbc-` ; contraste lisible avec les couleurs reprises.

## 5. Point d'enregistrement (`consent`) — curl

```
BASE=http://127.0.0.1:8088
# attention : la page contient d'autres « "token":… » (PrestaShop) ; prendre celui de window.sbcookiesConfig
TOKEN=$(curl -s $BASE/ | grep -o 'sbcookiesConfig = {.*' | grep -o '"token":"[0-9a-f]*"' | head -1 | cut -d'"' -f4)
URL=$(curl -s $BASE/ | grep -o '"consentUrl":"[^"]*"' | head -1 | cut -d'"' -f4)
CID=0123456789abcdef0123456789abcdef01234567
curl -s -i -X POST "$URL" -d "token=$TOKEN&consent_id=$CID&choices=%7B%221%22%3A1%2C%223%22%3A0%2C%224%22%3A1%7D&action=custom&policy_version=1"
```

Attendu (code HTTP / corps JSON `{"success":…,"code":…}`) :

| Cas | Réponse |
|---|---|
| requête valide | 200 `ok`, une ligne ajoutée (action, `choices` triés `{"1":1,"3":0,"4":1}`, IP tronquée, `user_agent`) |
| GET | 405 `method_not_allowed`, en-tête `Allow: POST` |
| jeton absent / faux | 403 `invalid_token` |
| corps > 4096 octets | 413 `too_large` |
| `consent_id` non hexadécimal ou ≠ 40 | 400 `invalid_consent_id` |
| `action=import` ou inconnue | 400 `invalid_action` |
| `policy_version` 0, texte, ou > version courante | 400 `invalid_policy_version` |
| `choices` : JSON invalide, clé inconnue/inactive (`"2"`), valeur `2` ou `"on"` | 400 `invalid_choices` |
| champ manquant ou tableau (`choices[]=x`) | 400 `missing_field` |
| plus de 60 requêtes valides en 10 min depuis la même IP tronquée | 429 `rate_limited` (+ `Retry-After`) |
| `SBC_LOG_ENABLED=0` | 200 `disabled`, rien d'enregistré |
| client connecté (cookie de session) | `id_customer` renseigné ; visiteur : `NULL` |

Vérifier aussi : en-têtes `Cache-Control: no-store`, `Content-Type: application/json`, aucune sortie HTML parasite, pas
de `Set-Cookie` de panier inutile gênant, et qu'un envoi `Content-Type: application/json` (corps JSON brut) est refusé
(`missing_field`) : le JavaScript envoie un formulaire (`URLSearchParams`), c'est ce qui est contractuel.

Purge automatique : positionner `SBC_LAST_PURGE` à 0 et mettre une ligne de test à 40 mois, poster un consentement : la
ligne vieille disparaît, `SBC_LAST_PURGE` est mis à jour ; un 2e envoi immédiat ne repurge pas.

## 6. Page CMS et tableau des cookies

1. Page CMS 7 (contient `{cookiesplus_cookies_table}`) : le tableau s'affiche (sections par finalité **active**,
   `<caption>`, `<th scope>`), fournisseur en lien seulement pour une adresse `http(s)`, textes échappés. Test avec
   Cookies Plus **désactivé**.
2. Ajouter une page CMS de test avec `{sbcookies_cookies_table}` seul dans un paragraphe `<p>{…}</p>` : pas de `<p>`
   autour du tableau (HTML valide). Les deux codes dans la même page : remplacés tous les deux.
3. Page **catégorie CMS** listant ces pages : pas d'erreur (même hook, en boucle) ; le contenu des autres pages est inchangé.
4. Avec un autre module branché sur `filterCmsContent` après/avant sbcookies : le contenu final garde les modifications de
   chacun (hook en chaîne).
5. Une finalité désactivée ou un cookie inactif **n'apparaît pas** ; une finalité sans cookie affiche
   « Aucun cookie déclaré ».

## 7. Liens, widget, RGPD

- Compte client (`/mon-compte`) : lien « Gérer mes cookies » avec les deux thèmes (Classic : tuile `col-lg-4` ; Hummingbird :
  menu). Bloc « mon compte » du pied de page (`displayMyAccountBlock`). `SBC_FOOTER_LINK=1` : lien en pied de page.
- Widget : insérer `{widget name='sbcookies'}` dans un gabarit de test (clone, hors thème parent) ou via le module
  d'édition de blocs : un lien `href="#sbcookies"` qui ouvre le panneau.
- psgdpr (déjà dans le clone) : sbcookies apparaît dans la liste des modules « consentement » de psgdpr. Export d'un
  client ayant des lignes de journal (en créer une connecté) : JSON avec date, action, choix, version, IP tronquée, UA.
  Effacement du client : `id_customer` repasse à `NULL` (lignes conservées), l'export du client est ensuite vide.

## 8. API PHP

Script PHP de test dans le contexte PrestaShop du clone (ou petit contrôleur jetable **hors du module**) :

- (le module doit être instancié : `Module::getInstanceByName('sbcookies')`) `Sbcookies::hasConsent(1)` → `true` sans aucun cookie ; `hasConsent(3)` → `false` sans cookie ; `true` avec un cookie
  `sbcookies` accordant 3 ; `hasConsent(2)` (inactive) et `hasConsent(99)` → `false`.
- Avec seulement le cookie hérité `cookiesplus` (`-4` = `on`) : `hasConsent(4)` → `true` ; cookie hérité avec seulement
  `-1` → `hasConsent(4)` → `false`.
- `Sbcookies::isModuleAlwaysAllowed('sbcaptcha')` → `true` (pour n'importe quel nom).

## 9. Coexistence, désinstallation, réinstallation

1. Cookies Plus **activé** en même temps : avertissements visibles (Réglages, tableau de bord) ; relever ce qui entre en
   conflit (deux bandeaux, deux `consent default`). Noter, sans corriger.
2. Désinstaller sbcookies : les tables `sbcookies_*`, les clés `SBC_*` (dont `SBC_TEXT`), les onglets et les hooks
   disparaissent ; **tables et clés de Cookies Plus et `override/classes/Hook.php` strictement inchangés** (empreinte).
3. Réinstaller : reprise à nouveau complète (journal réimporté depuis zéro, cursor remis).
4. Vider les caches (`bin/console cache:clear`, cache Smarty) après chaque réinstallation et retester §3.

## 10. Versions de PHP et de PrestaShop

Relancer le lint (`php -l`) et, si possible, une installation + les §3 et §5 avec PHP 8.1 et 8.4 (images
`php:8.x-apache` ou le conteneur du clone en variant la version). Rechercher dans `var/logs` : `Deprecated`, `Warning`,
`Notice`. Sur PrestaShop 8.1 (si une copie existe) : installation, §2.1 (formulaires HelperForm), §3.1, §5.

## 11. Points à surveiller en priorité (hypothèses non vérifiées)

- onglet parent « SB Cookies » (regroupement) sans contrôleur propre dans le menu 9.2 ;
- chargement de TinyMCE dans un `ModuleAdminController` avec `autoload_rte` (champs multilingues) ;
- `type => 'color'` de HelperForm (champ `<input type="color">`) ;
- glisser-déposer des finalités (nom du paramètre `sbcookies_finality[]`, format des lignes `tr_<groupe>_<id>_<pos>`) ;
- bascule « Active » depuis la liste (`processStatus` sur la table sans boutique multiple) ;
- filtre « finalité » (liste déroulante) de la liste des cookies ;
- `SbcConsentLog::record()` : insertion de `id_customer = NULL` par `ObjectModel::add(true, true)` ;
- les noms `C_P_*` hypothétiques de l'importateur (`C_P_MORE_INFO_BACKGROUND_COLOR`, `_FONT_COLOR`, `_BORDER_COLOR`) ;
- la clé primaire de `cookiesplus_user_consent` (détectée par `SHOW KEYS`) et ses colonnes (`hash`, `data`, `ip`, `date`,
  `date_add`) ;
- position 1 de `displayHeader` après chaque installation/mise à jour d'un autre module ;
- clés de traduction legacy de `translations/fr.php` (`{l s='…' mod='sbcookies'}` des gabarits front) : les textes du
  bandeau s'affichent en français quand la langue du clone est le français.
