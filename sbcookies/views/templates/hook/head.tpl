{**
 * sbcookies - bloc <head> : Google Consent Mode v2 + configuration du bandeau.
 *
 * Script en ligne, SYNCHRONE et AUTONOME (aucune dépendance) : il doit s'exécuter avant tout chargement de
 * Google Tag Manager. Il :
 *  1. définit window.dataLayer et gtag() s'ils n'existent pas ;
 *  2. pose le Consent Mode « par défaut » (tout refusé) si le Consent Mode est activé ;
 *  3. lit le cookie « sbcookies » (ou, à défaut, le cookie hérité « cookiesplus ») et envoie aussitôt
 *     gtag('consent', 'update', …) : selon le choix s'il en existe un de valide, sinon seulement les types des
 *     finalités TECHNIQUES (toujours accordées : comportement de Cookies Plus) ; aucun cookie n'est écrit ici
 *     (c'est le rôle de sbcookies.js) ;
 *  4. expose window.sbcookiesConfig.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 *}
<script id="sbcookies-head">
window.sbcookiesConfig = {$sbc_head.config_json nofilter};
{literal}
(function (w, d) {
  'use strict';
  var cfg = w.sbcookiesConfig || {};
  var gcm = cfg.gcm || {};
  var finalities = cfg.finalities || [];

  w.dataLayer = w.dataLayer || [];
  if (typeof w.gtag !== 'function') {
    w.gtag = function () { w.dataLayer.push(arguments); };
  }
  if (!gcm.enabled) { return; }

  var types = gcm.types || [
    'ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage',
    'functionality_storage', 'personalization_storage', 'security_storage'
  ];

  // 1. Par défaut : tout refusé, en attendant la mise à jour du bandeau (ou du cookie ci-dessous).
  var defaults = {};
  var i, j;
  for (i = 0; i < types.length; i++) { defaults[types[i]] = 'denied'; }
  if (gcm.waitForUpdate > 0) { defaults.wait_for_update = gcm.waitForUpdate; }
  w.gtag('consent', 'default', defaults);
  w.gtag('set', 'ads_data_redaction', !!gcm.adsRedaction);
  w.gtag('set', 'url_passthrough', !!gcm.urlPassthrough);

  // 2. Lecture minimale du cookie (aucune écriture).
  function readCookie(name) {
    var parts = d.cookie ? d.cookie.split('; ') : [];
    for (var k = 0; k < parts.length; k++) {
      if (parts[k].indexOf(name + '=') === 0) { return parts[k].substring(name.length + 1); }
    }
    return '';
  }
  function parse(raw) {
    if (!raw) { return null; }
    var value = null;
    try { value = JSON.parse(raw); } catch (e1) { value = null; }
    if (!value || typeof value !== 'object') {
      try { value = JSON.parse(decodeURIComponent(raw)); } catch (e2) { value = null; }
    }
    return value && typeof value === 'object' ? value : null;
  }

  var choices = null; // { "<id>": true|false }
  var now = Math.floor(Date.now() / 1000);

  var rawMain = readCookie(cfg.cookieName || 'sbcookies');
  var main = parse(rawMain);
  if (main && typeof main.v === 'number' && main.v >= cfg.policyVersion && typeof main.ts === 'number' &&
      main.ts + cfg.expiryDays * 86400 >= now && main.c && typeof main.c === 'object') {
    choices = {};
    for (var id in main.c) {
      if (Object.prototype.hasOwnProperty.call(main.c, id)) {
        choices[id] = main.c[id] === 1 || main.c[id] === true || main.c[id] === '1';
      }
    }
  } else if (!rawMain) {
    // Cookie hérité (lu même si SBC_LEGACY_COOKIE est désactivé : ce réglage ne gouverne que l'écriture) :
    // consulté seulement si « sbcookies » est ABSENT, et repris seulement s'il contient une clé pour au moins
    // une finalité active non technique.
    var legacy = parse(readCookie('cookiesplus'));
    var consents = legacy && legacy.consents && typeof legacy.consents === 'object' ? legacy.consents : null;
    if (consents) {
      var known = false;
      var tmp = {};
      for (i = 0; i < finalities.length; i++) {
        if (finalities[i].technical) { continue; }
        var key = 'cookiesplus-finality-' + finalities[i].id;
        if (Object.prototype.hasOwnProperty.call(consents, key)) {
          known = true;
          tmp[finalities[i].id] = consents[key] === 'on';
        } else {
          tmp[finalities[i].id] = false;
        }
      }
      if (known) { choices = tmp; }
    }
  }
  // Aucun choix valide : seules les finalités techniques sont accordées (update immédiat, juste après le default).
  if (!choices) { choices = {}; }

  // 3. Mise à jour immédiate : finalités techniques toujours accordées, les autres selon le cookie (refusées sans cookie).
  var update = {};
  for (i = 0; i < types.length; i++) { update[types[i]] = 'denied'; }
  for (i = 0; i < finalities.length; i++) {
    if (!finalities[i].technical && !choices[finalities[i].id]) { continue; }
    var list = finalities[i].gcm || [];
    for (j = 0; j < list.length; j++) { update[list[j]] = 'granted'; }
  }
  w.gtag('consent', 'update', update);
})(window, document);
{/literal}
</script>
