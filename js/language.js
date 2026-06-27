/**
 * SOILIQ Language Module
 * Loads translations and applies them to the UI.
 */

import { saveSetting, loadSetting } from './storage.js';
import { assetUrl } from './base.js';

const LANG_FILES = {
  en: 'api/lang/en.json',
  twi: 'api/lang/twi.json',
  dagbani: 'api/lang/dagbani.json',
};

let currentLang = 'en';
let translations = {};

/**
 * Initialize language system with stored or default preference.
 */
export async function initLanguage() {
  currentLang = await loadSetting('language', 'en');
  await loadTranslations(currentLang);
  applyTranslations();
  return currentLang;
}

/**
 * Fetch and cache translation file for a language.
 */
export async function loadTranslations(lang) {
  const url = assetUrl(LANG_FILES[lang] || LANG_FILES.en);
  try {
    const response = await fetch(url);
    translations = await response.json();
    currentLang = lang;
  } catch {
    if (lang !== 'en') {
      await loadTranslations('en');
    }
  }
  return translations;
}

/**
 * Get a nested translation key (dot notation).
 */
export function t(key, fallback = '') {
  const keys = key.split('.');
  let value = translations;

  for (const k of keys) {
    if (!value || typeof value !== 'object' || !(k in value)) {
      return fallback || key;
    }
    value = value[k];
  }

  return typeof value === 'string' ? value : fallback || key;
}

/**
 * Switch language and persist preference.
 */
export async function setLanguage(lang) {
  if (!LANG_FILES[lang]) return;
  await loadTranslations(lang);
  await saveSetting('language', lang);
  applyTranslations();
  document.documentElement.lang = lang === 'twi' ? 'ak' : lang === 'dagbani' ? 'dag' : 'en';
  window.dispatchEvent(new CustomEvent('languagechange', { detail: { lang } }));
}

/**
 * Get current language code.
 */
export function getLanguage() {
  return currentLang;
}

/**
 * Apply translations to all elements with data-i18n attribute.
 */
export function applyTranslations() {
  document.querySelectorAll('[data-i18n]').forEach(el => {
    const key = el.getAttribute('data-i18n');
    const text = t(key);
    if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
      el.placeholder = text;
    } else {
      el.textContent = text;
    }
  });

  document.querySelectorAll('[data-i18n-placeholder]').forEach(el => {
    el.placeholder = t(el.getAttribute('data-i18n-placeholder'));
  });
}

/**
 * Get time-based greeting key.
 */
export function getGreetingKey() {
  const hour = new Date().getHours();
  if (hour < 12) return 'home.greeting_morning';
  if (hour < 17) return 'home.greeting_afternoon';
  return 'home.greeting_evening';
}
