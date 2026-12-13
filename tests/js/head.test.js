// Test de la logique du bloc <head> (head.tpl) avec Node : node --test tests/js/
'use strict';
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const tpl = fs.readFileSync(path.join(__dirname, '../../sbcookies/views/templates/hook/head.tpl'), 'utf8');

/** Reproduit le rendu Smarty minimal : retire le commentaire, {literal}, et injecte la configuration. */
function renderScript(config) {
  let s = tpl.replace(/^\{\*\*[\s\S]*?\*\}\s*/, '');
  s = s.replace('{$sbc_head.config_json nofilter}', JSON.stringify(config));
  s = s.replace('{literal}', '').replace('{/literal}', '');
  const m = s.match(/<script[^>]*>([\s\S]*)<\/script>/);
  assert.ok(m, 'balise <script> introuvable');
  return m[1];
}

const NOW = Math.floor(Date.now() / 1000);
const baseConfig = {
  cookieName: 'sbcookies', legacyCookie: true, expiryDays: 180, policyVersion: 1,
  gcm: { enabled: true, waitForUpdate: 500, adsRedaction: true, urlPassthrough: false, types: ['ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage', 'functionality_storage', 'personalization_storage', 'security_storage'] },
  finalities: [
    { id: 1, technical: true, gcm: ['functionality_storage', 'security_storage'] },
    { id: 3, technical: false, gcm: ['analytics_storage'] },
    { id: 4, technical: false, gcm: ['ad_storage', 'ad_user_data', 'ad_personalization'] }
  ]
};

function run(config, cookie) {
  const window = {};
  const document = { cookie };
  vm.runInNewContext(renderScript(config), { window, document, Date, Math, JSON, decodeURIComponent, Object });
  // gtag() pousse l'objet « arguments » : on le convertit en tableau pour comparer.
  return window.dataLayer.map((a) => Array.from(a));
}

/** Sans choix valide : un « update » n'accorde que les types des finalités techniques (comme Cookies Plus). */
function assertTechnicalOnly(dl) {
  assert.strictEqual(dl.length, 4);
  assert.deepStrictEqual(dl[3].slice(0, 2), ['consent', 'update']);
  assert.strictEqual(dl[3][2].functionality_storage, 'granted');
  assert.strictEqual(dl[3][2].security_storage, 'granted');
  assert.strictEqual(dl[3][2].analytics_storage, 'denied');
  assert.strictEqual(dl[3][2].ad_storage, 'denied');
  assert.strictEqual(dl[3][2].ad_user_data, 'denied');
  assert.strictEqual(dl[3][2].ad_personalization, 'denied');
}

test('sans cookie : défaut refusé, puis update immédiat des seuls types techniques', () => {
  const dl = run(baseConfig, '');
  assert.strictEqual(dl[0][0], 'consent');
  assert.strictEqual(dl[0][1], 'default');
  assert.strictEqual(dl[0][2].ad_storage, 'denied');
  assert.strictEqual(dl[0][2].security_storage, 'denied');
  assert.strictEqual(dl[0][2].wait_for_update, 500);
  assert.deepStrictEqual(dl[1], ['set', 'ads_data_redaction', true]);
  assert.deepStrictEqual(dl[2], ['set', 'url_passthrough', false]);
  assertTechnicalOnly(dl);
});

test('cookie sbcookies valide : mise à jour immédiate', () => {
  const value = encodeURIComponent(JSON.stringify({ v: 1, ts: NOW - 10, id: 'a'.repeat(40), c: { 1: 1, 3: 1, 4: 0 } }));
  const dl = run(baseConfig, 'x=1; sbcookies=' + value);
  const upd = dl[3];
  assert.strictEqual(upd[1], 'update');
  assert.strictEqual(upd[2].analytics_storage, 'granted');
  assert.strictEqual(upd[2].functionality_storage, 'granted');
  assert.strictEqual(upd[2].ad_storage, 'denied');
});

test('cookie périmé ou ancienne version : traité comme absent (techniques seulement)', () => {
  const old = encodeURIComponent(JSON.stringify({ v: 1, ts: NOW - 200 * 86400, c: { 3: 1 } }));
  assertTechnicalOnly(run(baseConfig, 'sbcookies=' + old));
  const v1 = encodeURIComponent(JSON.stringify({ v: 1, ts: NOW, c: { 3: 1 } }));
  assertTechnicalOnly(run({ ...baseConfig, policyVersion: 2 }, 'sbcookies=' + v1));
});

test('cookie hérité cookiesplus : repris si une finalité non technique est connue', () => {
  const legacy = encodeURIComponent(JSON.stringify({ consents: { 'cookiesplus-finality-1': 'on', 'cookiesplus-finality-3': 'off', 'cookiesplus-finality-4': 'on' } }));
  const dl = run(baseConfig, 'cookiesplus=' + legacy);
  const upd = dl[3];
  assert.strictEqual(upd[2].ad_storage, 'granted');
  assert.strictEqual(upd[2].analytics_storage, 'denied');
});

test('cookie hérité avec seulement la finalité technique : traité comme absent (techniques seulement)', () => {
  const legacy = encodeURIComponent(JSON.stringify({ gtm_consent_mode: {}, consents: { 'cookiesplus-finality-1': 'on' } }));
  assertTechnicalOnly(run(baseConfig, 'cookiesplus=' + legacy));
});

test('cookie hérité lu même si legacyCookie (écriture) est désactivé', () => {
  const legacy = encodeURIComponent(JSON.stringify({ consents: { 'cookiesplus-finality-3': 'on' } }));
  const dl = run({ ...baseConfig, legacyCookie: false }, 'cookiesplus=' + legacy);
  assert.strictEqual(dl[3][2].analytics_storage, 'granted');
});

test('cookie sbcookies périmé : le cookie hérité ne le remplace pas', () => {
  const old = encodeURIComponent(JSON.stringify({ v: 1, ts: NOW - 400 * 86400, c: { 3: 0 } }));
  const legacy = encodeURIComponent(JSON.stringify({ consents: { 'cookiesplus-finality-3': 'on' } }));
  assertTechnicalOnly(run(baseConfig, 'sbcookies=' + old + '; cookiesplus=' + legacy));
});

test('Consent Mode désactivé : seul gtag est défini, aucune commande', () => {
  const window = {};
  vm.runInNewContext(renderScript({ ...baseConfig, gcm: { enabled: false } }), { window, document: { cookie: '' }, Date, Math, JSON, decodeURIComponent, Object });
  assert.strictEqual(typeof window.gtag, 'function');
  assert.strictEqual(window.dataLayer.length, 0);
});

test('valeur de cookie corrompue : sans effet', () => {
  assertTechnicalOnly(run(baseConfig, 'sbcookies=%E0%A4%A; cookiesplus={'));
});
