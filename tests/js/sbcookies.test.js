'use strict';
// Logique pure de sbcookies.js : node --test tests/js/
const test = require('node:test');
const assert = require('node:assert/strict');
const core = require('../../sbcookies/views/js/sbcookies.js');

const NOW = 1800000000; // secondes
const ID = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678';
const CONFIG = {
  cookieName: 'sbcookies', legacyCookie: true, expiryDays: 180, policyVersion: 1, domain: '', secure: true, sameSite: 'Lax',
  gcm: { enabled: true },
  finalities: [
    { id: 1, technical: true, gcm: ['functionality_storage', 'personalization_storage', 'security_storage'] },
    { id: 3, technical: false, gcm: ['analytics_storage'] },
    { id: 4, technical: false, gcm: ['ad_storage', 'ad_user_data', 'ad_personalization'] }
  ]
};
const cfg = core.normalizeConfig(CONFIG);
const enc = (o) => encodeURIComponent(JSON.stringify(o));
const cookieOf = (o) => enc(Object.assign({ v: 1, ts: NOW - 100, id: ID, c: { 1: 1, 3: 0, 4: 1 } }, o));

test('normalizeConfig : valeurs par défaut et finalités nettoyées', () => {
  const c = core.normalizeConfig({ finalities: [{ id: '3', gcm: 'x' }, null, { technical: 1 }] });
  assert.equal(c.cookieName, 'sbcookies');
  assert.equal(c.expiryDays, 180);
  assert.equal(c.policyVersion, 1);
  assert.equal(c.sameSite, 'Lax');
  assert.deepEqual(c.finalities, [{ id: 3, technical: false, gcm: [] }]);
  assert.deepEqual(core.normalizeConfig(undefined).finalities, []);
  assert.equal(core.normalizeConfig({ sameSite: 'Bidon', expiryDays: -4, policyVersion: 'x' }).expiryDays, 180);
});

test('normalizeConfig : nonModal (page de la politique) vaut faux par défaut, vrai si demandé', () => {
  assert.equal(core.normalizeConfig({}).nonModal, false);
  assert.equal(core.normalizeConfig({ nonModal: true }).nonModal, true);
  assert.equal(core.normalizeConfig({ nonModal: 'x' }).nonModal, true);
  assert.equal(core.normalizeConfig({ nonModal: 0 }).nonModal, false);
});

test('getCookieValues : extrait toutes les occurrences, ignore les préfixes', () => {
  const s = 'a=1; sbcookies=X; other=2; sbcookies=Y; xsbcookies=Z; sbcookies2=W';
  assert.deepEqual(core.getCookieValues(s, 'sbcookies'), ['X', 'Y']);
  assert.deepEqual(core.getCookieValues('', 'sbcookies'), []);
  assert.deepEqual(core.getCookieValues(undefined, 'sbcookies'), []);
});

test('parseConsent : cookie valide', () => {
  const c = core.parseConsent(cookieOf(), cfg, NOW);
  assert.deepEqual(c, { v: 1, ts: NOW - 100, id: ID, choices: { 1: true, 3: false, 4: true } });
});

test('parseConsent : technique toujours accordé même si le cookie dit 0', () => {
  const c = core.parseConsent(cookieOf({ c: { 1: 0, 3: 1, 4: 0 } }), cfg, NOW);
  assert.deepEqual(c.choices, { 1: true, 3: true, 4: false });
});

test('parseConsent : finalité absente du cookie = refusée, finalité inconnue ignorée', () => {
  const c = core.parseConsent(cookieOf({ c: { 3: 1, 99: 1 } }), cfg, NOW);
  assert.deepEqual(c.choices, { 1: true, 3: true, 4: false });
});

test('parseConsent : rejette les cookies corrompus', () => {
  const bad = [
    '', 'n%27importe%20quoi', '%E0%A4%A', enc([]), enc(null), enc('texte'), enc({}),
    cookieOf({ c: null }), cookieOf({ c: [] }), cookieOf({ c: 'x' }),
    cookieOf({ id: 'trop-court' }), cookieOf({ id: ID.toUpperCase() }), cookieOf({ id: undefined }),
    cookieOf({ v: 'abc' }), cookieOf({ ts: 'abc' }), cookieOf({ ts: null }),
    '{"v":1,"ts":1,"id":"' + ID + '","c":{}}' // JSON non encodé : decodeURIComponent passe, mais ts périmé
  ];
  for (const raw of bad) assert.equal(core.parseConsent(raw, cfg, NOW), null, 'devrait être rejeté : ' + raw);
});

test('parseConsent : version de politique trop ancienne', () => {
  const c2 = core.normalizeConfig(Object.assign({}, CONFIG, { policyVersion: 2 }));
  assert.equal(core.parseConsent(cookieOf({ v: 1 }), c2, NOW), null);
  assert.ok(core.parseConsent(cookieOf({ v: 2 }), c2, NOW));
  assert.ok(core.parseConsent(cookieOf({ v: 3 }), c2, NOW));
});

test('parseConsent : expiration et dates aberrantes', () => {
  assert.ok(core.parseConsent(cookieOf({ ts: NOW - 179 * 86400 }), cfg, NOW));
  assert.equal(core.parseConsent(cookieOf({ ts: NOW - 181 * 86400 }), cfg, NOW), null);
  assert.ok(core.parseConsent(cookieOf({ ts: NOW + 3600 }), cfg, NOW), 'léger décalage d\'horloge toléré');
  assert.equal(core.parseConsent(cookieOf({ ts: NOW + 3 * 86400 }), cfg, NOW), null);
});

test('serializeConsent : format exact (ordre des clés, 1/0, encodé)', () => {
  const raw = core.serializeConsent({ v: 1, ts: NOW, id: ID, choices: { 1: true, 3: false, 4: true } }, cfg);
  assert.equal(decodeURIComponent(raw), `{"v":1,"ts":${NOW},"id":"${ID}","c":{"1":1,"3":0,"4":1}}`);
  assert.ok(!/[{}":,]/.test(raw), 'valeur encodée par encodeURIComponent');
});

test('aller-retour sérialisation / lecture', () => {
  const c = { v: 1, ts: NOW, id: ID, choices: { 1: true, 3: true, 4: false } };
  assert.deepEqual(core.parseConsent(core.serializeConsent(c, cfg), cfg, NOW + 5), c);
});

test('serializeLegacy : format lu par les modules tiers', () => {
  const raw = core.serializeLegacy({ v: 1, ts: Date.UTC(2026, 11, 13, 9, 8, 7) / 1000, id: ID, choices: { 1: true, 3: false, 4: true } }, cfg);
  const o = JSON.parse(decodeURIComponent(raw));
  assert.deepEqual(Object.keys(o), ['consents', 'consent_date']);
  assert.deepEqual(o.consents, { 'cookiesplus-finality-1': 'on', 'cookiesplus-finality-3': 'off', 'cookiesplus-finality-4': 'on' });
  assert.equal(o.consent_date, '2026-12-13 09:08:07');
  assert.equal(o.consents['cookiesplus-finality-4'] === 'on', true);
});

test('convertLegacy : on/off sur finalités non techniques -> consentement repris', () => {
  const raw = enc({ consents: { 'cookiesplus-finality-1': 'on', 'cookiesplus-finality-3': 'off', 'cookiesplus-finality-4': 'on' }, consent_date: '2026-01-01 00:00:00' });
  assert.deepEqual(core.convertLegacy(raw, cfg, NOW, ID), { v: 1, ts: NOW, id: ID, choices: { 1: true, 3: false, 4: true } });
});

test('convertLegacy : une seule finalité non technique tranchée suffit, le reste est refusé', () => {
  const raw = enc({ consents: { 'cookiesplus-finality-3': 'on' } });
  assert.deepEqual(core.convertLegacy(raw, cfg, NOW, ID).choices, { 1: true, 3: true, 4: false });
  const rawOff = enc({ consents: { 'cookiesplus-finality-4': 'off' } });
  assert.deepEqual(core.convertLegacy(rawOff, cfg, NOW, ID).choices, { 1: true, 3: false, 4: false });
});

test('convertLegacy : valeur autre que "on" = refus', () => {
  const raw = enc({ consents: { 'cookiesplus-finality-3': 'yes', 'cookiesplus-finality-4': true } });
  assert.deepEqual(core.convertLegacy(raw, cfg, NOW, ID).choices, { 1: true, 3: false, 4: false });
});

test('convertLegacy : cas réel (finalité 1 seule) et formes invalides -> null', () => {
  const real = enc({ gtm_consent_mode: { a: 1 }, muet_consent_mode: [], consents: { 'cookiesplus-finality-1': 'on' } });
  assert.equal(core.convertLegacy(real, cfg, NOW, ID), null);
  for (const raw of [enc({}), enc({ consents: null }), enc({ consents: [] }), enc({ consents: 'on' }), enc({ consents: { 'cookiesplus-finality-9': 'on' } }), enc(['x']), '%E0%A4%A', ''])
    assert.equal(core.convertLegacy(raw, cfg, NOW, ID), null, 'devrait être null : ' + raw);
});

test('convertLegacy : sans finalité active non technique, jamais de reprise', () => {
  const only = core.normalizeConfig({ finalities: [{ id: 1, technical: true }] });
  assert.equal(core.convertLegacy(enc({ consents: { 'cookiesplus-finality-1': 'on' } }), only, NOW, ID), null);
});

test('gcmUpdate : 7 types, techniques toujours granted', () => {
  const none = core.gcmUpdate({ choices: { 1: true, 3: false, 4: false } }, cfg);
  assert.deepEqual(none, {
    ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied',
    functionality_storage: 'granted', personalization_storage: 'granted', security_storage: 'granted'
  });
  assert.equal(Object.keys(none).length, 7);
});

test('gcmUpdate : statistiques seules, marketing seul, tout', () => {
  const stats = core.gcmUpdate({ choices: { 1: true, 3: true, 4: false } }, cfg);
  assert.equal(stats.analytics_storage, 'granted');
  assert.equal(stats.ad_storage, 'denied');
  const ads = core.gcmUpdate({ choices: { 1: true, 3: false, 4: true } }, cfg);
  assert.deepEqual([ads.ad_storage, ads.ad_user_data, ads.ad_personalization, ads.analytics_storage], ['granted', 'granted', 'granted', 'denied']);
  const all = core.gcmUpdate({ choices: { 1: true, 3: true, 4: true } }, cfg);
  assert.ok(Object.values(all).every((v) => v === 'granted'));
});

test('gcmUpdate : un type partagé est accordé si une finalité l\'accorde ; type inconnu refusé s\'il n\'est pas accordé', () => {
  const c = core.normalizeConfig({ finalities: [
    { id: 1, technical: true, gcm: [] },
    { id: 3, technical: false, gcm: ['analytics_storage', 'ad_storage'] },
    { id: 4, technical: false, gcm: ['ad_storage', 'custom_type'] }
  ] });
  const r = core.gcmUpdate({ choices: { 1: true, 3: false, 4: true } }, c);
  assert.equal(r.ad_storage, 'granted');
  assert.equal(r.analytics_storage, 'denied');
  assert.equal(r.custom_type, 'granted');
  assert.equal(core.gcmUpdate({ choices: { 1: true, 3: false, 4: false } }, c).custom_type, 'denied');
});

test('grantedIds : triés, techniques incluses', () => {
  assert.deepEqual(core.grantedIds({ choices: { 1: true, 3: true, 4: false } }, cfg), [1, 3]);
  assert.deepEqual(core.grantedIds({ choices: { 1: true, 3: false, 4: false } }, cfg).join(','), '1');
  assert.equal(core.grantedIds({ choices: { 1: true, 3: true, 4: true } }, cfg).join(','), '1,3,4');
});

test('cookieString : attributs, Secure seulement en https, domaine seulement s\'il correspond', () => {
  const https = { protocol: 'https:', hostname: 'www.produitsdelaruche.fr' };
  const http = { protocol: 'http:', hostname: 'localhost' };
  assert.equal(core.cookieString('sbcookies', 'V', 100, cfg, https), 'sbcookies=V; path=/; max-age=100; SameSite=Lax; Secure');
  assert.equal(core.cookieString('sbcookies', 'V', 100, cfg, http), 'sbcookies=V; path=/; max-age=100; SameSite=Lax');
  const withDomain = core.normalizeConfig(Object.assign({}, CONFIG, { domain: '.produitsdelaruche.fr' }));
  assert.match(core.cookieString('a', 'V', 1, withDomain, https), /; domain=\.produitsdelaruche\.fr/);
  assert.doesNotMatch(core.cookieString('a', 'V', 1, withDomain, http), /domain=/);
  assert.doesNotMatch(core.cookieString('a', 'V', 1, withDomain, { protocol: 'https:', hostname: 'evilproduitsdelaruche.fr' }), /domain=/);
  assert.match(core.cookieString('a', 'V', 1, withDomain, { protocol: 'https:', hostname: 'produitsdelaruche.fr' }), /domain=/);
});

test('contrast / readableText : AA (4,5) imposé sur les couleurs du back-office', () => {
  assert.equal(Math.round(core.contrast('#000000', '#ffffff')), 21);
  assert.ok(core.contrast('#20BF6B', '#FFFFFF') < 4.5, 'le vert par défaut avec du blanc échoue AA');
  assert.equal(core.readableText('#20BF6B', '#FFFFFF'), '#000000');
  assert.equal(core.readableText('#FFFFFF', '#1F2937'), '#1F2937', 'couleur suffisante conservée');
  assert.equal(core.readableText('#111111', '#222222'), '#ffffff');
  assert.equal(core.readableText('rouge', '#fff'), '#fff', 'valeur non hexadécimale : inchangée');
  assert.equal(core.contrast('#abc', '#aabbcc'), 1, 'forme courte #RGB');
});
