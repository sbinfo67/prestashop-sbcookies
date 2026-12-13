/*! sbcookies (front) | AFL-3.0 | consentement RGPD + Google Consent Mode v2 | JS natif, sans dépendance */
(function (global) {
  'use strict';

  const GCM_TYPES = ['ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage',
    'functionality_storage', 'personalization_storage', 'security_storage'];
  const LEGACY_NAME = 'cookiesplus';
  const LEGACY_KEY = 'cookiesplus-finality-';
  const OPEN_SELECTOR = '[data-sbcookies-open],a[href="#sbcookies"],a[href="#cookiesplus-displaymodaladvanced"]';
  const HEX40 = /^[0-9a-f]{40}$/;

  /* ---------- Logique pure (testable sous Node) ---------- */

  function normalizeConfig(raw) {
    const c = Object.assign({}, raw || {});
    c.cookieName = c.cookieName || 'sbcookies';
    c.expiryDays = Number(c.expiryDays) > 0 ? Number(c.expiryDays) : 180;
    c.policyVersion = Number(c.policyVersion) > 0 ? Number(c.policyVersion) : 1;
    c.sameSite = ['Lax', 'Strict', 'None'].indexOf(c.sameSite) >= 0 ? c.sameSite : 'Lax';
    c.finalities = (Array.isArray(c.finalities) ? c.finalities : []).filter((f) => f && f.id != null).map((f) => ({
      id: Number(f.id), technical: !!f.technical, gcm: Array.isArray(f.gcm) ? f.gcm : []
    }));
    c.gcm = c.gcm || { enabled: false };
    c.nonModal = !!c.nonModal; // page de la politique des cookies : le bandeau ne doit pas masquer le texte à lire
    return c;
  }

  function parseJson(raw) {
    try {
      const v = JSON.parse(decodeURIComponent(raw));
      return v && typeof v === 'object' && !Array.isArray(v) ? v : null;
    } catch (e) { return null; }
  }

  /** Toutes les valeurs brutes d'un cookie portant ce nom (doublons possibles : hôte et domaine). */
  function getCookieValues(str, name) {
    const out = [];
    String(str || '').split(';').forEach((part) => {
      const i = part.indexOf('=');
      if (i > 0 && part.slice(0, i).trim() === name) out.push(part.slice(i + 1).trim());
    });
    return out;
  }

  const isOn = (v) => v === 1 || v === true || v === '1';

  /** Choix normalisés : une entrée booléenne par finalité active, les techniques toujours accordées. */
  function normalizeChoices(src, cfg) {
    const out = {};
    cfg.finalities.forEach((f) => { out[f.id] = f.technical || isOn((src || {})[f.id]); });
    return out;
  }

  /** Cookie principal -> {v, ts, id, choices} ou null (absent, corrompu, périmé, version trop ancienne). */
  function parseConsent(raw, cfg, now) {
    const o = parseJson(raw);
    if (!o || !o.c || typeof o.c !== 'object' || Array.isArray(o.c)) return null;
    const v = Number(o.v);
    const ts = Number(o.ts);
    if (!Number.isFinite(v) || !Number.isFinite(ts) || !HEX40.test(String(o.id))) return null;
    if (v < cfg.policyVersion) return null;
    if (ts > now + 86400 || now > ts + cfg.expiryDays * 86400) return null;
    return { v: v, ts: ts, id: o.id, choices: normalizeChoices(o.c, cfg) };
  }

  function serializeConsent(c, cfg) {
    const choices = {};
    cfg.finalities.forEach((f) => { choices[f.id] = c.choices[f.id] ? 1 : 0; });
    return encodeURIComponent(JSON.stringify({ v: c.v, ts: c.ts, id: c.id, c: choices }));
  }

  /** Cookie hérité « cookiesplus », relu par des modules tiers (consents["cookiesplus-finality-4"] === "on"). */
  function serializeLegacy(c, cfg) {
    const consents = {};
    cfg.finalities.forEach((f) => { consents[LEGACY_KEY + f.id] = c.choices[f.id] ? 'on' : 'off'; });
    const date = new Date(c.ts * 1000).toISOString().slice(0, 19).replace('T', ' ');
    return encodeURIComponent(JSON.stringify({ consents: consents, consent_date: date }));
  }

  /** Reprise de l'ancien cookie : seulement s'il tranche au moins une finalité active non technique. */
  function convertLegacy(raw, cfg, now, id) {
    const o = parseJson(raw);
    const cs = o && o.consents;
    if (!cs || typeof cs !== 'object' || Array.isArray(cs)) return null;
    const has = (f) => Object.prototype.hasOwnProperty.call(cs, LEGACY_KEY + f.id);
    if (!cfg.finalities.some((f) => !f.technical && has(f))) return null;
    const choices = {};
    cfg.finalities.forEach((f) => { choices[f.id] = f.technical || cs[LEGACY_KEY + f.id] === 'on'; });
    return { v: cfg.policyVersion, ts: now, id: id, choices: choices };
  }

  /** Objet du « consent update » Google Consent Mode v2. */
  function gcmUpdate(c, cfg) {
    const out = {};
    GCM_TYPES.forEach((t) => { out[t] = 'denied'; });
    cfg.finalities.forEach((f) => f.gcm.forEach((t) => { if (!(t in out)) out[t] = 'denied'; }));
    cfg.finalities.forEach((f) => {
      if (f.technical || c.choices[f.id]) f.gcm.forEach((t) => { out[t] = 'granted'; });
    });
    return out;
  }

  function grantedIds(c, cfg) {
    return cfg.finalities.filter((f) => f.technical || c.choices[f.id]).map((f) => f.id).sort((a, b) => a - b);
  }

  /** Chaîne pour document.cookie ; domaine ignoré s'il ne correspond pas à l'hôte (sinon le navigateur refuse tout). */
  function cookieString(name, value, maxAge, cfg, loc) {
    let s = name + '=' + value + '; path=/; max-age=' + maxAge + '; SameSite=' + cfg.sameSite;
    const d = String(cfg.domain || '').trim().replace(/^\./, '');
    const host = String((loc && loc.hostname) || '');
    if (d && (host === d || host.endsWith('.' + d))) s += '; domain=.' + d;
    if ((cfg.secure || cfg.sameSite === 'None') && loc && loc.protocol === 'https:') s += '; Secure';
    return s;
  }

  function luminance(hex) {
    const m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(hex).trim());
    if (!m) return null;
    let h = m[1];
    if (h.length === 3) h = h.replace(/./g, '$&$&');
    const ch = [0, 2, 4].map((i) => {
      const v = parseInt(h.substr(i, 2), 16) / 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
  }

  function contrast(a, b) {
    const la = luminance(a);
    const lb = luminance(b);
    if (la === null || lb === null) return null;
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
  }

  /** Texte lisible (AA = 4,5) : conserve la couleur choisie si suffisante, sinon noir ou blanc. */
  function readableText(bg, fg) {
    const r = contrast(bg, fg);
    if (r === null || r >= 4.5) return fg;
    return contrast(bg, '#000000') >= contrast(bg, '#ffffff') ? '#000000' : '#ffffff';
  }

  const core = {
    GCM_TYPES, normalizeConfig, getCookieValues, normalizeChoices, parseConsent, serializeConsent,
    serializeLegacy, convertLegacy, gcmUpdate, grantedIds, cookieString, contrast, readableText
  };
  if (typeof module === 'object' && module.exports) module.exports = core;
  if (typeof window === 'undefined' || global.sbcookies) return;

  /* ---------- Navigateur ---------- */

  const w = global;
  const doc = w.document;
  const cfg = normalizeConfig(w.sbcookiesConfig);
  const listeners = [];
  const inerted = [];
  let consent = null;
  let knownId = null;
  let root = null;
  let dlg = null;
  let layer = 1;
  let trigger = null;

  const nowSec = () => Math.floor(Date.now() / 1000);
  const $ = (sel) => (root ? root.querySelector(sel) : null);
  const $$ = (sel, ctx) => Array.from((ctx || root || doc).querySelectorAll(sel));
  const finality = (id) => cfg.finalities.find((f) => f.id === Number(id));

  function newId() {
    const a = new Uint8Array(20);
    try { w.crypto.getRandomValues(a); } catch (e) { for (let i = 0; i < 20; i++) a[i] = Math.floor(Math.random() * 256); }
    return Array.from(a, (b) => (b < 16 ? '0' : '') + b.toString(16)).join('');
  }

  function writeCookie(name, value) {
    try { doc.cookie = cookieString(name, value, cfg.expiryDays * 86400, cfg, w.location); } catch (e) { /* cookies bloqués */ }
  }

  function load() {
    const raws = getCookieValues(doc.cookie, cfg.cookieName);
    for (let i = 0; i < raws.length; i++) {
      const c = parseConsent(raws[i], cfg, nowSec());
      if (c) return c;
    }
    const old = raws.length ? parseJson(raws[0]) : null;
    knownId = old && HEX40.test(String(old.id)) ? old.id : null;
    if (raws.length) return null; // cookie périmé ou corrompu : on redemande, jamais de reprise silencieuse
    const legacy = getCookieValues(doc.cookie, LEGACY_NAME)[0];
    const c = legacy ? convertLegacy(legacy, cfg, nowSec(), newId()) : null;
    if (c) writeCookie(cfg.cookieName, serializeConsent(c, cfg)); // reprise : ni bandeau ni journal
    return c;
  }

  const copy = (c) => (c ? { v: c.v, ts: c.ts, id: c.id, choices: Object.assign({}, c.choices) } : null);

  function pushGoogle(c) {
    try {
      if (cfg.gcm.enabled) {
        w.dataLayer = w.dataLayer || [];
        if (typeof w.gtag !== 'function') w.gtag = function () { w.dataLayer.push(arguments); };
        w.gtag('consent', 'update', gcmUpdate(c, cfg));
      }
      (w.dataLayer = w.dataLayer || []).push({ event: 'sbcookies_consent_update', sbcookies_finalities: grantedIds(c, cfg).join(',') });
    } catch (e) { /* dataLayer inutilisable : sans conséquence */ }
  }

  function sendLog(c, action) {
    if (!cfg.logEnabled || !cfg.consentUrl) return;
    const choices = {};
    cfg.finalities.forEach((f) => { choices[f.id] = c.choices[f.id] ? 1 : 0; });
    const body = new URLSearchParams({
      token: cfg.token || '', consent_id: c.id, choices: JSON.stringify(choices), action: action, policy_version: String(c.v)
    });
    try {
      if (w.navigator.sendBeacon && w.navigator.sendBeacon(cfg.consentUrl, body)) return;
    } catch (e) { /* repli ci-dessous */ }
    try {
      w.fetch(cfg.consentUrl, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin' }).catch(() => {});
    } catch (e) { /* journal indisponible : sans conséquence */ }
  }

  /** Active les <script type="text/plain" data-sbcookies-finality="N"> dont la finalité est accordée. */
  function activateScripts() {
    $$('script[type="text/plain"][data-sbcookies-finality]', doc).forEach((s) => {
      if (!api.hasConsent(s.getAttribute('data-sbcookies-finality'))) return;
      const n = doc.createElement('script');
      Array.from(s.attributes).forEach((a) => {
        if (a.name !== 'type' && a.name !== 'data-sbcookies-finality') n.setAttribute(a.name, a.value);
      });
      n.text = s.textContent;
      if (s.src) n.async = false;
      s.parentNode.replaceChild(n, s);
    });
  }

  function commit(input, action) {
    consent = { v: cfg.policyVersion, ts: nowSec(), id: (consent && consent.id) || knownId || newId(), choices: normalizeChoices(input, cfg) };
    writeCookie(cfg.cookieName, serializeConsent(consent, cfg));
    if (cfg.legacyCookie) writeCookie(LEGACY_NAME, serializeLegacy(consent, cfg));
    pushGoogle(consent);
    try { w.dispatchEvent(new w.CustomEvent('sbcookies:change', { detail: copy(consent) })); } catch (e) { /* ignoré */ }
    listeners.slice().forEach((cb) => { try { cb(copy(consent)); } catch (e) { /* un abonné défaillant ne bloque pas les autres */ } });
    sendLog(consent, action);
    activateScripts();
    closeUi();
  }

  /* ---------- Interface ---------- */

  /** Disposition effective : « bar » (non modale) sur la page de la politique tant qu'aucun choix n'existe. */
  function syncLayout() {
    const base = root.getAttribute('data-sbc-base-layout') || 'modal';
    const eff = cfg.nonModal && !consent ? 'bar' : base;
    root.setAttribute('data-sbc-layout', eff);
    root.classList.toggle('sbc-layout-bar', eff === 'bar');
    root.classList.toggle('sbc-layout-modal', eff !== 'bar');
  }

  function modalNow() {
    return !!root && !root.hidden && (root.getAttribute('data-sbc-layout') !== 'bar' || layer === 2);
  }

  function setInert(on) {
    if (on) {
      Array.from(doc.body.children).forEach((el) => {
        if (el === root || el.inert || /^(SCRIPT|STYLE|LINK|NOSCRIPT)$/.test(el.tagName)) return;
        el.inert = true;
        inerted.push(el);
      });
    } else {
      while (inerted.length) inerted.pop().inert = false;
    }
  }

  function syncModal() {
    syncLayout();
    const modal = modalNow();
    dlg.setAttribute('aria-modal', modal ? 'true' : 'false');
    root.classList.toggle('sbc-modal', modal);
    const html = doc.documentElement;
    if (modal && !html.classList.contains('sbc-lock')) {
      html.style.setProperty('--sbc-sbw', Math.max(0, w.innerWidth - html.clientWidth) + 'px');
      html.classList.add('sbc-lock');
      setInert(true);
    } else if (!modal && html.classList.contains('sbc-lock')) {
      html.classList.remove('sbc-lock');
      html.style.removeProperty('--sbc-sbw');
      setInert(false);
    }
  }

  function focusables() {
    return $$('a[href],button,input,summary,[tabindex]', dlg).filter((el) =>
      !el.disabled && el.tabIndex >= 0 && !el.closest('[hidden]') && el.getClientRects().length > 0);
  }

  function setLayer(n) {
    layer = n;
    $$('[data-sbc-layer]').forEach((l) => { l.hidden = Number(l.getAttribute('data-sbc-layer')) !== n; });
    if (n === 2) {
      $$('input[data-sbc-finality]').forEach((i) => {
        const f = finality(i.getAttribute('data-sbc-finality'));
        i.checked = !!f && (f.technical || !!(consent && consent.choices[f.id]));
      });
    }
    $('.sbc-close').hidden = !(consent && n === 2);
    $('.sbc-back').hidden = !!consent || n !== 2;
    syncModal();
    const target = n === 1 ? $('[data-sbc-layer="1"] .sbc-btn') : $('[data-sbc-focus]');
    if (target) target.focus({ preventScroll: true });
  }

  function openUi(n, from) {
    if (!root) return;
    if (root.hidden) trigger = from || doc.activeElement;
    root.hidden = false;
    setLayer(n);
  }

  function closeUi() {
    if (!root || root.hidden) return;
    root.hidden = true;
    layer = 1;
    syncModal();
    if (trigger && trigger !== doc.body && trigger.isConnected && typeof trigger.focus === 'function') trigger.focus();
    trigger = null;
  }

  function collectChoices() {
    const o = {};
    $$('input[data-sbc-finality]').forEach((i) => { o[i.getAttribute('data-sbc-finality')] = i.checked; });
    return o;
  }

  function allChoices(on) {
    const o = {};
    cfg.finalities.forEach((f) => { o[f.id] = on; });
    return o;
  }

  function onKeydown(e) {
    if (!root || root.hidden) return;
    if (e.key === 'Escape') {
      if (consent) closeUi();
      else if (layer === 2) setLayer(1);
      else return;
      e.preventDefault();
    } else if (e.key === 'Tab' && modalNow()) {
      const list = focusables();
      if (!list.length) { e.preventDefault(); return; }
      const first = list[0];
      const last = list[list.length - 1];
      const a = doc.activeElement;
      if (e.shiftKey && (a === first || !dlg.contains(a))) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && (a === last || !dlg.contains(a))) { e.preventDefault(); first.focus(); }
    }
  }

  function onClick(e) {
    const opener = e.target.closest && e.target.closest(OPEN_SELECTOR);
    if (opener && !(root && root.contains(opener))) {
      e.preventDefault();
      openUi(2, opener);
      return;
    }
    if (!root || !root.contains(e.target)) return;
    const btn = e.target.closest('[data-sbc-action]');
    const act = btn && btn.getAttribute('data-sbc-action');
    if (act === 'accept') api.acceptAll();
    else if (act === 'reject') api.rejectAll();
    else if (act === 'custom') setLayer(2);
    else if (act === 'save') commit(collectChoices(), 'custom');
    else if (act === 'back') setLayer(1);
    else if (act === 'close') closeUi();
    else if (!btn && consent && e.target.classList.contains('sbc-overlay')) closeUi();
  }

  /** Garantit un contraste AA sur les couleurs saisies en back-office. */
  function fixContrast() {
    const cs = w.getComputedStyle(root);
    [['--sbc-bg', '--sbc-text'], ['--sbc-accept-bg', '--sbc-accept-text'], ['--sbc-reject-bg', '--sbc-reject-text'],
      ['--sbc-custom-bg', '--sbc-custom-text']].forEach((p) => {
      const fg = cs.getPropertyValue(p[1]).trim();
      const fixed = readableText(cs.getPropertyValue(p[0]).trim(), fg);
      if (fixed !== fg) root.style.setProperty(p[1], fixed);
    });
  }

  function initUi() {
    root = doc.getElementById('sbcookies-root');
    if (!root) return;
    dlg = $('.sbc-dialog');
    root.setAttribute('data-sbc-base-layout', root.getAttribute('data-sbc-layout') === 'bar' ? 'bar' : 'modal');
    if (root.parentNode !== doc.body) doc.body.appendChild(root); // hors de tout contexte d'empilement du thème
    fixContrast();
    doc.addEventListener('keydown', onKeydown);
    doc.addEventListener('focusin', (e) => {
      if (modalNow() && !dlg.contains(e.target)) { const f = focusables()[0]; if (f) f.focus(); }
    });
    if (/^#(sbcookies|cookiesplus-displaymodaladvanced)$/.test(w.location.hash)) openUi(2);
    else if (!consent) openUi(1);
  }

  /* ---------- API publique ---------- */

  const api = {
    hasConsent(id) {
      const f = finality(id);
      return !!f && (f.technical || !!(consent && consent.choices[f.id]));
    },
    getConsent: () => copy(consent),
    open() { openUi(2); },
    acceptAll() { commit(allChoices(true), 'accept_all'); },
    rejectAll() { commit(allChoices(false), 'reject_all'); },
    save(choices) { commit(choices, 'custom'); },
    onChange(cb) {
      if (typeof cb !== 'function') return () => {};
      listeners.push(cb);
      return () => { const i = listeners.indexOf(cb); if (i >= 0) listeners.splice(i, 1); };
    }
  };
  w.sbcookies = api;

  consent = load();
  doc.addEventListener('click', onClick);
  const start = () => { activateScripts(); initUi(); };
  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start); else start();
})(typeof window !== 'undefined' ? window : globalThis);
