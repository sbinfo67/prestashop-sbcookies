// Vérifications navigateur de sbcookies sur les maquettes (Classic, Hummingbird, barre, mobile).
// Usage : node build-mock.mjs && python3 -m http.server 8765 -d . & node run.mjs   (BASE=http://127.0.0.1:8765)
// Navigateur : playwright-core du banc sbcaptcha (lecture seule) + Chrome système, aucun téléchargement.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const PW = process.env.PLAYWRIGHT_CORE || (() => { throw new Error('Définir PLAYWRIGHT_CORE (chemin de playwright-core/index.mjs)'); })();
const { chromium } = await import(pathToFileURL(PW).href);
const BASE = process.env.BASE || 'http://127.0.0.1:8765';
const CAP = path.join(HERE, 'captures');
fs.mkdirSync(CAP, { recursive: true });

let pass = 0;
const fails = [];
function check(name, ok, detail = '') {
  if (ok) pass++; else fails.push(name + (detail ? ' -> ' + detail : ''));
  console.log((ok ? '  OK  ' : ' FAIL ') + name + (!ok && detail ? '  [' + detail + ']' : ''));
}
const eq = (name, a, b) => check(name, JSON.stringify(a) === JSON.stringify(b), `obtenu ${JSON.stringify(a)}, attendu ${JSON.stringify(b)}`);

const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: true, args: ['--no-sandbox'] });

async function newPage({ width = 1280, height = 800, cookies = [], reducedMotion } = {}) {
  const ctx = await browser.newContext({ viewport: { width, height }, reducedMotion: reducedMotion || 'no-preference' });
  if (cookies.length) await ctx.addCookies(cookies.map((c) => ({ url: BASE, ...c })));
  const page = await ctx.newPage();
  const errors = [];
  const beacons = [];
  page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) errors.push(m.type() + ': ' + m.text()); });
  page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
  page.on('requestfailed', (r) => errors.push('requestfailed: ' + r.url()));
  page.on('response', (r) => { if (r.status() >= 400) errors.push(`http ${r.status()}: ${r.url()}`); });
  await page.route('**/module/sbcookies/consent', (route) => {
    beacons.push(Object.fromEntries(new URLSearchParams(route.request().postData() || '')));
    route.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true}' });
  });
  await page.addInitScript(() => {
    window.__cls = 0;
    try { new PerformanceObserver((l) => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__cls += e.value; }).observe({ type: 'layout-shift', buffered: true }); } catch (e) { /* ok */ }
    window.__changes = [];
    window.addEventListener('sbcookies:change', (e) => window.__changes.push(e.detail));
  });
  return { page, ctx, errors, beacons };
}

const cookieMap = async (ctx) => Object.fromEntries((await ctx.cookies()).map((c) => [c.name, decodeURIComponent(c.value)]));
const visible = (page, sel) => page.locator(sel).first().isVisible();
const box = async (page, sel) => page.locator(sel).first().boundingBox();
const dl = (page) => page.evaluate(() => JSON.parse(JSON.stringify(window.dataLayer.map((x) => (x && x.length !== undefined && typeof x !== 'string' ? Array.from(x) : x)))));

async function scenario(name, file, { width = 1280, height = 800, shot } = {}) {
  console.log(`\n== ${name} (${width}x${height})`);
  const { page, ctx, errors, beacons } = await newPage({ width, height });
  await page.goto(`${BASE}/${file}`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');

  // Affichage, sémantique
  check('bandeau visible', await visible(page, '.sbc-dialog'));
  const sem = await page.evaluate(() => {
    const d = document.querySelector('.sbc-dialog');
    return { role: d.getAttribute('role'), modal: d.getAttribute('aria-modal'), lab: document.getElementById(d.getAttribute('aria-labelledby'))?.textContent, parent: document.getElementById('sbcookies-root').parentNode === document.body };
  });
  eq('role=dialog, aria-labelledby, racine sous body', sem, { role: 'dialog', modal: 'true', lab: 'Gestion des cookies', parent: true });
  const ov = await page.evaluate(() => { const o = document.querySelector('.sbc-overlay'); const r = o.getBoundingClientRect(); return { d: getComputedStyle(o).display, w: r.width, h: r.height, bg: getComputedStyle(o).backgroundColor, z: getComputedStyle(document.getElementById('sbcookies-root')).zIndex }; });
  check('overlay plein écran, opacité 0.5', ov.d === 'block' && ov.w === width && ov.h === height && ov.bg === 'rgba(0, 0, 0, 0.5)', JSON.stringify(ov));
  eq('z-index', ov.z, '2147483000');

  // Boutons de même taille
  const btns = await page.$$eval('[data-sbc-layer="1"] .sbc-btn', (els) => els.map((e) => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return { w: Math.round(r.width), h: Math.round(r.height), fw: s.fontWeight, fs: s.fontSize, br: s.borderTopWidth, label: e.textContent.trim() }; }));
  eq('3 boutons : libellés', btns.map((b) => b.label), ['Tout accepter', 'Tout refuser', 'Personnaliser']);
  check('3 boutons : même hauteur, même graisse, même corps, même bordure, hauteur >= 44',
    new Set(btns.map((b) => b.h)).size === 1 && new Set(btns.map((b) => b.fw + b.fs + b.br)).size === 1 && btns[0].h >= 44, JSON.stringify(btns));
  if (width >= 576) check('3 boutons : même largeur (desktop)', Math.max(...btns.map((b) => b.w)) - Math.min(...btns.map((b) => b.w)) <= 1, JSON.stringify(btns));
  else check('boutons empilés pleine largeur (mobile)', new Set(btns.map((b) => b.w)).size === 1);
  const colors = await page.$$eval('[data-sbc-layer="1"] .sbc-btn', (els) => els.map((e) => { const s = getComputedStyle(e); return [s.backgroundColor, s.color]; }));
  console.log('     couleurs boutons (bg,texte) après correction AA :', JSON.stringify(colors));
  eq('focus initial sur le premier bouton', await page.evaluate(() => document.activeElement.textContent.trim()), 'Tout accepter');

  // Pas de défilement du body, pas de décalage
  const lock = await page.evaluate(() => getComputedStyle(document.documentElement).overflow);
  eq('html overflow hidden (scroll lock)', lock, 'hidden');
  await page.mouse.move(width / 2, height / 2); await page.mouse.wheel(0, 600); await page.waitForTimeout(150);
  eq('scrollY inchangé après molette', await page.evaluate(() => window.scrollY), 0);
  const inert = await page.evaluate(() => Array.from(document.body.children).filter((e) => e.inert).length);
  check('contenu de la page rendu inerte derrière la modale', inert >= 1, String(inert));

  // dataLayer : default posé par le head, pas d'update avant choix
  let layer = await dl(page);
  check('dataLayer : consent default (7 types denied) présent', layer.some((e) => e[0] === 'consent' && e[1] === 'default' && e[2].ad_storage === 'denied' && e[2].wait_for_update === 500));
  check('dataLayer : pas d\'update avant le choix', !layer.some((e) => e[0] === 'consent' && e[1] === 'update'));
  if (shot) await page.screenshot({ path: path.join(CAP, `${shot}-1.png`) });

  // Piège du focus
  const seen = [];
  for (let i = 0; i < 9; i++) { await page.keyboard.press('Tab'); seen.push(await page.evaluate(() => !!document.activeElement.closest('.sbc-dialog'))); }
  check('Tab : le focus reste dans la boîte (9 pressions)', seen.every(Boolean));
  const seenBack = [];
  for (let i = 0; i < 9; i++) { await page.keyboard.press('Shift+Tab'); seenBack.push(await page.evaluate(() => !!document.activeElement.closest('.sbc-dialog'))); }
  check('Maj+Tab : le focus reste dans la boîte', seenBack.every(Boolean));
  await page.keyboard.press('Escape');
  check('Échap sans consentement : la boîte reste ouverte', await visible(page, '.sbc-dialog'));

  // 2e couche
  await page.getByRole('button', { name: 'Personnaliser' }).click();
  check('2e couche visible, 1re masquée', (await visible(page, '[data-sbc-layer="2"]')) && !(await visible(page, '[data-sbc-layer="1"]')));
  const sw = await page.$$eval('input[data-sbc-finality]', (els) => els.map((e) => ({ id: e.dataset.sbcFinality, checked: e.checked, disabled: e.disabled, role: e.getAttribute('role') })));
  eq('interrupteurs : technique coché+désactivé, autres décochés', sw, [{ id: '1', checked: true, disabled: true, role: 'switch' }, { id: '3', checked: false, disabled: false, role: 'switch' }, { id: '4', checked: false, disabled: false, role: 'switch' }]);
  const hit = await page.$$eval('.sbc-sw', (els) => els.map((e) => { const r = e.getBoundingClientRect(); return [r.width, r.height]; }));
  check('cibles des interrupteurs >= 44 px', hit.every(([w, h]) => w >= 44 && h >= 44), JSON.stringify(hit));
  check('Retour visible (pas de consentement)', await visible(page, '.sbc-back'));
  check('croix de fermeture masquée (pas de consentement)', !(await visible(page, '.sbc-close')));
  await page.locator('.sbc-fin[data-x], .sbc-fin').nth(1).locator('summary').click();
  await page.locator('.sbc-fin').nth(2).locator('summary').click();
  check('détails dépliés avec liste des cookies', (await page.locator('.sbc-fin').nth(1).locator('.sbc-cookie').count()) === 2);
  check('lien fournisseur javascript: non rendu en lien', (await page.locator('.sbc-fin').nth(2).locator('a[href^="javascript"]').count()) === 0 && (await page.locator('.sbc-fin').nth(1).locator('a[href^="https://policies"]').count()) === 2);
  if (shot) await page.screenshot({ path: path.join(CAP, `${shot}-2.png`) });
  const sc = await page.evaluate(() => { const d = document.querySelector('.sbc-dialog'); const a = document.querySelector('[data-sbc-layer="2"] .sbc-actions').getBoundingClientRect(); return { h: d.getBoundingClientRect().height, vh: innerHeight, actionsBottom: a.bottom, overflowX: document.documentElement.scrollWidth > innerWidth }; });
  check('boîte <= 90 % de la hauteur et boutons d\'action toujours visibles', sc.h <= sc.vh * 0.9 + 1 && sc.actionsBottom <= sc.vh, JSON.stringify(sc));
  check('pas de débordement horizontal', !sc.overflowX);
  const btns2 = await page.$$eval('[data-sbc-layer="2"] .sbc-btn', (els) => els.map((e) => Math.round(e.getBoundingClientRect().height) + 'x' + getComputedStyle(e).fontWeight));
  check('2e couche : 3 boutons même hauteur et même graisse', new Set(btns2).size === 1, JSON.stringify(btns2));
  await page.keyboard.press('Escape');
  check('Échap en 2e couche sans consentement : retour à la 1re couche', await visible(page, '[data-sbc-layer="1"]') && !(await visible(page, '[data-sbc-layer="2"]')));
  await page.getByRole('button', { name: 'Personnaliser' }).click();

  // Enregistrer : statistiques seulement
  await page.locator('label[for="sbc-f-3"]').click();
  check('interrupteur statistiques coché par clic sur le libellé', await page.locator('#sbc-f-3').isChecked());
  await page.getByRole('button', { name: 'Enregistrer mes choix' }).click();
  await page.waitForTimeout(200);
  check('boîte fermée, scroll déverrouillé, page ré-activée',
    !(await visible(page, '.sbc-dialog')) && (await page.evaluate(() => getComputedStyle(document.documentElement).overflow)) !== 'hidden' && (await page.evaluate(() => document.querySelectorAll('[inert]').length)) === 0);
  const ck = await cookieMap(ctx);
  const main = JSON.parse(ck.sbcookies || 'null');
  check('cookie sbcookies : {v,ts,id,c} au format exact', main && Object.keys(main).join() === 'v,ts,id,c' && main.v === 1 && /^\d{10}$/.test(String(main.ts)) && /^[0-9a-f]{40}$/.test(main.id) && JSON.stringify(main.c) === '{"1":1,"3":1,"4":0}', ck.sbcookies);
  const leg = JSON.parse(ck.cookiesplus || 'null');
  check('cookie hérité cookiesplus : consents on/off + consent_date', leg && JSON.stringify(leg.consents) === '{"cookiesplus-finality-1":"on","cookiesplus-finality-3":"on","cookiesplus-finality-4":"off"}' && /^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(leg.consent_date), ck.cookiesplus);
  const raw = (await ctx.cookies()).find((c) => c.name === 'sbcookies');
  check('attributs du cookie : path=/, SameSite=Lax, durée 180 j', raw.path === '/' && raw.sameSite === 'Lax' && Math.abs(raw.expires - (Date.now() / 1000 + 180 * 86400)) < 120, JSON.stringify(raw));
  layer = await dl(page);
  const upd = layer.filter((e) => e[0] === 'consent' && e[1] === 'update');
  eq('dataLayer : un seul consent update', upd.length, 1);
  eq('consent update : analytics+technique granted, ads denied', upd[0] && upd[0][2], { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted', functionality_storage: 'granted', personalization_storage: 'granted', security_storage: 'granted' });
  check('dataLayer : événement sbcookies_consent_update "1,3"', layer.some((e) => e.event === 'sbcookies_consent_update' && e.sbcookies_finalities === '1,3'));
  const ch = await page.evaluate(() => window.__changes);
  check('événement sbcookies:change (une fois, detail correct)', ch.length === 1 && ch[0].choices['3'] === true && ch[0].choices['4'] === false && ch[0].id === main.id, JSON.stringify(ch));
  await page.waitForTimeout(150);
  check('journal : POST (beacon) avec token, consent_id, choices, action, policy_version',
    beacons.length === 1 && beacons[0].token === 'jeton-test' && beacons[0].consent_id === main.id && beacons[0].choices === '{"1":1,"3":1,"4":0}' && beacons[0].action === 'custom' && beacons[0].policy_version === '1', JSON.stringify(beacons));
  const flags = await page.evaluate(() => ({ tech: document.body.dataset.jsTech, stats: document.body.dataset.jsStats, mkt: document.body.dataset.jsMkt, apiS: window.sbcookies.hasConsent(3), apiM: window.sbcookies.hasConsent(4), apiT: window.sbcookies.hasConsent(1), apiX: window.sbcookies.hasConsent(99) }));
  eq('scripts différés : 1 et 3 activés, 4 non ; hasConsent', flags, { tech: '1', stats: '1', mkt: undefined, apiS: true, apiM: false, apiT: true, apiX: false });

  // Réouverture : lien hérité (focus rendu), prérempli, puis bouton data-sbcookies-open
  await page.locator('#cms-link').focus();
  await page.locator('#cms-link').click();
  check('réouverture par href="#cookiesplus-displaymodaladvanced" -> 2e couche directe', await visible(page, '[data-sbc-layer="2"]') && !(await visible(page, '[data-sbc-layer="1"]')));
  eq('cases préremplies avec le consentement', await page.$$eval('input[data-sbc-finality]', (e) => e.map((i) => i.checked)), [true, true, false]);
  check('croix visible et Retour masqué (consentement existant)', (await visible(page, '.sbc-close')) && !(await visible(page, '.sbc-back')));
  await page.keyboard.press('Escape');
  check('Échap avec consentement : fermeture', !(await visible(page, '.sbc-dialog')));
  eq('focus rendu au lien déclencheur', await page.evaluate(() => document.activeElement.id), 'cms-link');
  await page.locator('#open-btn').click();
  check('réouverture par [data-sbcookies-open]', await visible(page, '[data-sbc-layer="2"]'));
  await page.locator('label[for="sbc-f-4"]').click();
  await page.getByRole('button', { name: 'Enregistrer mes choix' }).click();
  await page.waitForTimeout(150);
  eq('script marketing activé après changement, sans rechargement', await page.evaluate(() => document.body.dataset.jsMkt), '1');
  const m2 = JSON.parse((await cookieMap(ctx)).sbcookies);
  check('même identifiant de consentement conservé', m2.id === main.id && JSON.stringify(m2.c) === '{"1":1,"3":1,"4":1}');
  layer = await dl(page);
  const upd2 = layer.filter((e) => e[0] === 'consent' && e[1] === 'update');
  check('2e update : ad_* granted', upd2.length === 2 && upd2[1][2].ad_storage === 'granted' && upd2[1][2].ad_user_data === 'granted' && upd2[1][2].ad_personalization === 'granted');

  // Rechargement : plus de bandeau, update posé par le head
  await page.reload();
  await page.waitForTimeout(300);
  check('rechargement : bandeau absent', !(await visible(page, '.sbc-dialog')) && await page.evaluate(() => document.getElementById('sbcookies-root').hidden));
  layer = await dl(page);
  check('rechargement : update posé par le head (ad_storage granted)', layer.some((e) => e[1] === 'update' && e[2].ad_storage === 'granted'));
  eq('rechargement : scripts 3 et 4 activés au chargement', await page.evaluate(() => [document.body.dataset.jsStats, document.body.dataset.jsMkt]), ['1', '1']);

  // API
  await page.evaluate(() => window.sbcookies.rejectAll());
  const rej = JSON.parse((await cookieMap(ctx)).sbcookies);
  eq('API rejectAll : c = {1:1,3:0,4:0}', rej.c, { 1: 1, 3: 0, 4: 0 });
  await page.evaluate(() => window.sbcookies.acceptAll());
  eq('API getConsent après acceptAll', await page.evaluate(() => window.sbcookies.getConsent().choices), { 1: true, 3: true, 4: true });
  await page.waitForTimeout(150);
  eq('journal : actions envoyées', beacons.map((b) => b.action), ['custom', 'custom', 'reject_all', 'accept_all']);
  eq('layout shift cumulé', Math.round((await page.evaluate(() => window.__cls)) * 1000) / 1000, 0);
  eq('aucune erreur ni avertissement console, aucune requête en échec', errors, []);
  await ctx.close();
}

await scenario('Classic (Bootstrap 4)', 'mock-classic.html', { shot: 'classic' });
await scenario('Hummingbird (Bootstrap 5)', 'mock-hummingbird.html', { shot: 'hummingbird' });
await scenario('Mobile 375 px (Classic)', 'mock-classic.html', { width: 375, height: 667, shot: 'mobile-classic' });
await scenario('Mobile 375 px (Hummingbird)', 'mock-hummingbird.html', { width: 375, height: 667, shot: 'mobile-hummingbird' });

// Barre
{
  console.log('\n== Barre (Classic)');
  const { page, ctx, errors } = await newPage();
  await page.goto(`${BASE}/mock-classic-bar.html`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');
  await page.waitForTimeout(400);
  const r = await page.evaluate(() => { const d = document.querySelector('.sbc-dialog').getBoundingClientRect(); return { w: d.width, bottom: d.bottom, vw: innerWidth, vh: innerHeight, modal: document.querySelector('.sbc-dialog').getAttribute('aria-modal'), lock: document.documentElement.classList.contains('sbc-lock'), ov: getComputedStyle(document.querySelector('.sbc-overlay')).display }; });
  check('barre : pleine largeur, collée en bas, non modale (couche 1)', r.w === r.vw && Math.round(r.bottom) === r.vh && r.modal === 'false' && !r.lock && r.ov === 'none', JSON.stringify(r));
  await page.screenshot({ path: path.join(CAP, 'barre-1.png') });
  await page.getByRole('button', { name: 'Personnaliser' }).click();
  const r2 = await page.evaluate(() => ({ modal: document.querySelector('.sbc-dialog').getAttribute('aria-modal'), lock: document.documentElement.classList.contains('sbc-lock') }));
  eq('barre : la 2e couche devient modale (verrou)', r2, { modal: 'true', lock: true });
  await page.screenshot({ path: path.join(CAP, 'barre-2.png') });
  await page.getByRole('button', { name: 'Tout refuser' }).click();
  eq('barre : cookie après refus', JSON.parse((await cookieMap(ctx)).sbcookies).c, { 1: 1, 3: 0, 4: 0 });
  eq('barre : erreurs console', errors, []);
  await ctx.close();
}

// Page de la politique (nonModal) : bandeau en barre non modale tant qu'aucun choix n'existe, disposition d'origine ensuite
{
  console.log('\n== Page de la politique : nonModal (Classic, disposition modale configurée)');
  const { page, ctx, errors } = await newPage();
  await page.addInitScript(() => {
    let v;
    Object.defineProperty(window, 'sbcookiesConfig', { configurable: true, get: () => v, set: (x) => { v = Object.assign({}, x, { nonModal: true }); } });
  });
  await page.goto(`${BASE}/mock-classic.html`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');
  await page.waitForTimeout(400);
  const r = await page.evaluate(() => { const d = document.querySelector('.sbc-dialog').getBoundingClientRect(); const root = document.getElementById('sbcookies-root'); return { w: d.width, bottom: d.bottom, vw: innerWidth, vh: innerHeight, modal: document.querySelector('.sbc-dialog').getAttribute('aria-modal'), lock: document.documentElement.classList.contains('sbc-lock'), ov: getComputedStyle(document.querySelector('.sbc-overlay')).display, inert: Array.from(document.body.children).filter((e) => e.inert).length, layout: root.getAttribute('data-sbc-layout') }; });
  check('nonModal : barre pleine largeur, non modale, sans overlay, sans inert ni verrou', r.w === r.vw && Math.round(r.bottom) === r.vh && r.modal === 'false' && !r.lock && r.ov === 'none' && r.inert === 0 && r.layout === 'bar', JSON.stringify(r));
  await page.screenshot({ path: path.join(CAP, 'nonmodal-1.png') });
  const outside = await page.evaluate(() => { const b = document.querySelector('body > *:not(#sbcookies-root):not(script)'); b.setAttribute('tabindex', '-1'); b.focus(); return document.activeElement === b; });
  check('nonModal : le focus peut quitter le bandeau (pas de piège)', outside);
  await page.getByRole('button', { name: 'Tout refuser' }).click();
  eq('nonModal : cookie après refus', JSON.parse((await cookieMap(ctx)).sbcookies).c, { 1: 1, 3: 0, 4: 0 });
  await page.evaluate(() => window.sbcookies.open());
  const r2 = await page.evaluate(() => ({ layout: document.getElementById('sbcookies-root').getAttribute('data-sbc-layout'), modal: document.querySelector('.sbc-dialog').getAttribute('aria-modal') }));
  eq('nonModal : réouverture avec un choix = disposition configurée (modale)', r2, { layout: 'modal', modal: 'true' });
  eq('nonModal : erreurs console', errors, []);
  await ctx.close();
}

// CSS personnalisé : injection </style> neutralisée
{
  console.log('\n== CSS personnalisé');
  const { page, ctx, errors } = await newPage();
  await page.goto(`${BASE}/mock-classic-css.html`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');
  eq('CSS perso appliqué, pas de <script> injecté', await page.evaluate(() => [getComputedStyle(document.querySelector('.sbc-title')).letterSpacing, !!document.querySelector('#sbcookies-root script')]), ['2px', false]);
  eq('erreurs console', errors, []);
  await ctx.close();
}

// Reprise du cookie hérité et robustesse
async function withCookies(label, cookies, expectBanner, extra) {
  console.log('\n== ' + label);
  const { page, ctx, errors, beacons } = await newPage({ cookies });
  await page.goto(`${BASE}/mock-classic.html`);
  await page.waitForTimeout(500);
  const shown = await visible(page, '.sbc-dialog');
  check(`bandeau ${expectBanner ? 'affiché' : 'non affiché'}`, shown === expectBanner);
  if (extra) await extra({ page, ctx, beacons });
  eq('erreurs console', errors, []);
  await ctx.close();
}
const legacy = (o) => ({ name: 'cookiesplus', value: encodeURIComponent(JSON.stringify(o)) });
await withCookies('Reprise cookiesplus (3 off, 4 on) -> pas de bandeau, sbcookies créé, pas de journal',
  [legacy({ consents: { 'cookiesplus-finality-1': 'on', 'cookiesplus-finality-3': 'off', 'cookiesplus-finality-4': 'on' }, consent_date: '2026-01-02 03:04:05' })], false,
  async ({ page, ctx, beacons }) => {
    const m = JSON.parse((await cookieMap(ctx)).sbcookies);
    check('sbcookies créé avec c = {1:1,3:0,4:1}, v=1', m.v === 1 && JSON.stringify(m.c) === '{"1":1,"3":0,"4":1}' && /^[0-9a-f]{40}$/.test(m.id), JSON.stringify(m));
    eq('hasConsent(4) vrai, hasConsent(3) faux', await page.evaluate(() => [window.sbcookies.hasConsent(4), window.sbcookies.hasConsent(3)]), [true, false]);
    eq('aucun envoi au journal', beacons, []);
    eq('script marketing activé', await page.evaluate(() => [document.body.dataset.jsStats, document.body.dataset.jsMkt]), [undefined, '1']);
  });
await withCookies('cookiesplus avec seulement la finalité 1 (cas réel) -> bandeau', [legacy({ gtm_consent_mode: {}, muet_consent_mode: [], consents: { 'cookiesplus-finality-1': 'on' } })], true);
await withCookies('cookiesplus illisible -> bandeau', [{ name: 'cookiesplus', value: '%E0%A4%A' }], true);
await withCookies('sbcookies corrompu -> bandeau', [{ name: 'sbcookies', value: 'n%27importe%20quoi' }, legacy({ consents: { 'cookiesplus-finality-4': 'on' } })], true);
await withCookies('sbcookies de version ancienne (v=0) -> bandeau', [{ name: 'sbcookies', value: encodeURIComponent(JSON.stringify({ v: 0, ts: Math.floor(Date.now() / 1000), id: 'a'.repeat(40), c: { 1: 1, 3: 1, 4: 1 } })) }], true);
await withCookies('sbcookies périmé -> bandeau', [{ name: 'sbcookies', value: encodeURIComponent(JSON.stringify({ v: 1, ts: 1000, id: 'a'.repeat(40), c: { 1: 1, 3: 1, 4: 1 } })) }], true);
await withCookies('sbcookies valide -> pas de bandeau', [{ name: 'sbcookies', value: encodeURIComponent(JSON.stringify({ v: 1, ts: Math.floor(Date.now() / 1000), id: 'b'.repeat(40), c: { 1: 1, 3: 0, 4: 1 } })) }], false);

// Ouverture directe par l'ancre de l'URL
{
  console.log('\n== Ancre #sbcookies dans l\'URL, consentement existant');
  const { page, ctx, errors } = await newPage({ cookies: [{ name: 'sbcookies', value: encodeURIComponent(JSON.stringify({ v: 1, ts: Math.floor(Date.now() / 1000), id: 'c'.repeat(40), c: { 1: 1, 3: 0, 4: 1 } })) }] });
  await page.goto(`${BASE}/mock-classic.html#sbcookies`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');
  check('2e couche ouverte directement, cases préremplies', (await visible(page, '[data-sbc-layer="2"]')) && JSON.stringify(await page.$$eval('input[data-sbc-finality]', (e) => e.map((i) => i.checked))) === '[true,false,true]');
  eq('erreurs console', errors, []);
  await ctx.close();
}

// Sans gtag ni dataLayer, sans consentUrl
{
  console.log('\n== Robustesse : ni gtag, ni dataLayer, journal désactivé');
  const { page, ctx, errors, beacons } = await newPage();
  await page.route('**/mock-classic.html', async (route) => {
    const r = await route.fetch();
    let body = await r.text();
    body = body.replace(/<script>\nwindow\.dataLayer[\s\S]*?window\.sbcookiesConfig = (\{.*\});[\s\S]*?<\/script>/, (m, cfg) => `<script>window.sbcookiesConfig = ${cfg.replace('"logEnabled":true', '"logEnabled":false')};</script>`);
    route.fulfill({ response: r, body });
  });
  await page.goto(`${BASE}/mock-classic.html`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');
  check('dataLayer et gtag absents au départ', await page.evaluate(() => typeof window.dataLayer === 'undefined' && typeof window.gtag === 'undefined'));
  await page.getByRole('button', { name: 'Tout accepter' }).click();
  await page.waitForTimeout(150);
  const st = await page.evaluate(() => ({ dl: window.dataLayer.length, ev: window.dataLayer.some((e) => e.event === 'sbcookies_consent_update'), g: typeof window.gtag }));
  eq('dataLayer et gtag créés au besoin', st, { dl: 2, ev: true, g: 'function' });
  eq('aucun envoi (logEnabled=false)', beacons, []);
  eq('erreurs console', errors, []);
  await ctx.close();
}

// Mouvement réduit
{
  console.log('\n== prefers-reduced-motion');
  const { page, ctx } = await newPage({ reducedMotion: 'reduce' });
  await page.goto(`${BASE}/mock-classic.html`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');
  eq('animation désactivée', await page.evaluate(() => getComputedStyle(document.querySelector('.sbc-dialog')).animationName), 'none');
  await ctx.close();
}
{
  const { page, ctx } = await newPage();
  await page.goto(`${BASE}/mock-classic.html`);
  await page.waitForSelector('#sbcookies-root:not([hidden])');
  check('sans réduction de mouvement : animation active', (await page.evaluate(() => getComputedStyle(document.querySelector('.sbc-dialog')).animationName)) === 'sbc-in');
  await ctx.close();
}

await browser.close();
console.log(`\nRésultat navigateur : ${pass} contrôles réussis, ${fails.length} échec(s).`);
if (fails.length) { console.log(fails.map((f) => ' - ' + f).join('\n')); process.exit(1); }
