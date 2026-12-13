// Génère les maquettes (Classic/BS4, Hummingbird/BS5, Classic en barre) à partir des vrais gabarits Smarty.
// Usage : node build-mock.mjs        (nécessite php ; copie les CSS des thèmes depuis le clone, lecture seule)
import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const MOD = path.resolve(HERE, '../../sbcookies/views');
const THEMES = process.env.PS_THEMES || (() => { throw new Error('Définir PS_THEMES (dossier themes/ d’une boutique PrestaShop de test)'); })();
fs.mkdirSync(path.join(HERE, 'assets'), { recursive: true });
fs.mkdirSync(path.join(HERE, 'out'), { recursive: true });

// 1. CSS des thèmes : polices et images relatives neutralisées (le but est la cascade, pas les ressources).
for (const t of ['classic', 'hummingbird']) {
  let css = fs.readFileSync(path.join(THEMES, t, 'assets/css/theme.css'), 'utf8');
  css = css.replace(/@font-face\s*\{[^}]*\}/g, '').replace(/url\((?!["']?data:)[^)]*\)/g, 'url(data:,)');
  fs.writeFileSync(path.join(HERE, `theme-${t}.css`), css);
}
// 2. Fichiers du module (copies fraîches).
fs.copyFileSync(path.join(MOD, 'js/sbcookies.js'), path.join(HERE, 'assets/sbcookies.js'));
fs.copyFileSync(path.join(MOD, 'css/sbcookies.css'), path.join(HERE, 'assets/sbcookies.css'));

// 3. Rendu Smarty du bandeau et des liens.
for (const [fx, out] of [['sbc', 'banner'], ['sbc-bar', 'banner-bar'], ['sbc-css', 'banner-css']]) {
  const r = spawnSync('php', [path.join(HERE, 'render.php'), path.join(HERE, `fixtures/${fx}.json`), path.join(HERE, `out/${out}.html`), 'fr'], { encoding: 'utf8' });
  if (r.status !== 0) { console.error(r.stdout, r.stderr); process.exit(1); }
}
const read = (f) => fs.readFileSync(path.join(HERE, 'out', f), 'utf8');
const links = Object.fromEntries(read('banner.links.html').split('<!--ctx:').slice(1).map((s) => [s.slice(0, s.indexOf('-->')), s.slice(s.indexOf('-->') + 3)]));

const CONFIG = {
  cookieName: 'sbcookies', legacyCookie: true, expiryDays: 180, policyVersion: 1, domain: '', secure: true, sameSite: 'Lax',
  consentUrl: '/module/sbcookies/consent', token: 'jeton-test', gcm: { enabled: true },
  finalities: [
    { id: 1, technical: true, gcm: ['functionality_storage', 'personalization_storage', 'security_storage'] },
    { id: 3, technical: false, gcm: ['analytics_storage'] },
    { id: 4, technical: false, gcm: ['ad_storage', 'ad_user_data', 'ad_personalization'] }
  ],
  logEnabled: true
};

// Bloc <head> simulé : ce que rendra head.tpl (Consent Mode par défaut puis update si cookie valide).
const headBlock = `<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'denied',personalization_storage:'denied',security_storage:'denied',wait_for_update:500});
gtag('set','ads_data_redaction',true);gtag('set','url_passthrough',false);
window.sbcookiesConfig = ${JSON.stringify(CONFIG)};
(function(){var C=window.sbcookiesConfig,m=document.cookie.match(/(?:^|; )sbcookies=([^;]*)/);if(!m)return;
try{var o=JSON.parse(decodeURIComponent(m[1])),u={};if(!o||!o.c||o.v<C.policyVersion)return;
['ad_storage','ad_user_data','ad_personalization','analytics_storage','functionality_storage','personalization_storage','security_storage'].forEach(function(t){u[t]='denied'});
C.finalities.forEach(function(f){if(f.technical||o.c[f.id]===1)f.gcm.forEach(function(t){u[t]='granted'})});gtag('consent','update',u);}catch(e){}})();
</script>`;

const deferred = `<script type="text/plain" data-sbcookies-finality="1">document.body.setAttribute('data-js-tech','1');</script>
<script type="text/plain" data-sbcookies-finality="3">document.body.setAttribute('data-js-stats','1');</script>
<script type="text/plain" data-sbcookies-finality="4">document.body.setAttribute('data-js-mkt','1');</script>`;

const products = (cls) => Array.from({ length: 8 }, (_, i) => `<article class="product-miniature ${cls}"><div class="thumbnail-container"><div style="height:180px;background:#eee"></div><h3 class="h3 product-title"><a href="#p${i}">Miel de fleurs n°${i + 1} - pot de 500 g</a></h3><div class="product-price-and-shipping"><span class="price">${(6.5 + i).toFixed(2).replace('.', ',')} €</span></div></div></article>`).join('\n');

const policy = `<section class="cms-policy"><h2>Politique de cookies</h2><p>Voir les <a id="cms-link" href="#cookiesplus-displaymodaladvanced">choix de cookies</a> ou <button id="open-btn" type="button" data-sbcookies-open>Gérer mes cookies</button>.</p></section>`;

const CLASSIC = (bannerFile, cssTheme = 'classic') => `<body id="index" class="lang-fr country-fr currency-eur layout-full-width page-index tax-display-enabled">
<main>
<header id="header"><div class="header-nav"><div class="container"><div class="row"><div class="hidden-md-up text-sm-center mobile"><a id="logo-link" href="#">Produits de la ruche</a></div></div></div></div>
<div class="header-top"><div class="container"><div class="row"><div class="col-md-12"><ul class="top-menu list-unstyled" style="display:flex;gap:16px"><li><a href="#a">Miels</a></li><li><a href="#b">Pollen</a></li><li><a href="#c">Gelée royale</a></li></ul></div></div></div></div></header>
<section id="wrapper"><div class="container"><div id="content-wrapper"><section id="main"><h1 class="h1">Nos produits de la ruche</h1>
<section id="products"><div class="products row">${products('col-xs-12 col-sm-6 col-xl-4')}</div></section>
${policy}
<div id="spacer" style="height:1800px"></div></section></div></div></section>
<footer id="footer" class="js-footer"><div class="footer-container"><div class="container"><div class="row">
<div class="col-md-6 links"><ul id="account-links">${links.account_block}</ul></div>
${links.footer}
</div><p class="text-sm-center">Widget : ${links.widget}</p></div></div></footer>
</main>
${deferred}
${read(bannerFile)}
<script src="assets/sbcookies.js" defer></script>
</body>`;

const HUMMING = (bannerFile) => `<body id="index" class="lang-fr country-fr currency-eur layout-full-width page-index tax-display-enabled">
<main>
<header id="header" class="header"><div class="header-top"><div class="container"><nav class="main-menu"><ul class="list-unstyled" style="display:flex;gap:16px;margin:0"><li><a href="#a">Miels</a></li><li><a href="#b">Pollen</a></li><li><a href="#c">Gelée royale</a></li></ul></nav></div></div></header>
<div id="wrapper" class="container"><div id="content-wrapper"><section id="main"><h1 class="h1">Nos produits de la ruche</h1>
<section id="products"><div class="products row row-cols-1 row-cols-md-2 row-cols-lg-4">${products('col')}</div></section>
${policy}
<div id="spacer" style="height:1800px"></div></section></div></div>
<footer id="footer" class="footer"><div class="footer__main"><div class="container"><div class="footer__main-top row"><div class="col-12"><ul class="list-unstyled">${links.account_block}</ul></div>${links.footer}</div><p>Widget : ${links.widget}</p></div></div></footer>
</main>
${deferred}
${read(bannerFile)}
<script src="assets/sbcookies.js" defer></script>
</body>`;

const page = (themeCss, body, title) => `<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title}</title>
${headBlock}
<link rel="stylesheet" href="${themeCss}">
<link rel="stylesheet" href="assets/sbcookies.css">
<style>.material-icons{font-size:0!important}</style>
</head>
${body}
</html>
`;

fs.writeFileSync(path.join(HERE, 'mock-classic.html'), page('theme-classic.css', CLASSIC('banner.html'), 'Maquette sbcookies - Classic (Bootstrap 4)'));
fs.writeFileSync(path.join(HERE, 'mock-hummingbird.html'), page('theme-hummingbird.css', HUMMING('banner.html'), 'Maquette sbcookies - Hummingbird (Bootstrap 5)'));
fs.writeFileSync(path.join(HERE, 'mock-classic-bar.html'), page('theme-classic.css', CLASSIC('banner-bar.html'), 'Maquette sbcookies - Classic, barre'));
fs.writeFileSync(path.join(HERE, 'mock-classic-css.html'), page('theme-classic.css', CLASSIC('banner-css.html'), 'Maquette sbcookies - CSS personnalisé'));
console.log('Maquettes générées.');
