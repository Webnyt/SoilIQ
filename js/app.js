/**
 * SOILIQ Application Entry Point
 */

import { initLanguage, setLanguage, getLanguage, t, applyTranslations, getGreetingKey } from './language.js';
import { initApi, getMe } from './api.js';
import { initRouter, registerRoute, navigate, getCurrentPath } from './router.js';
import { initOffline, initInstallPrompt } from './offline.js';
import { initRipples, initTheme, setLoading, showToast } from './ui.js';
import { fetchWeather } from './weather.js';
import { saveProfile, loadProfile, addActivity } from './storage.js';
import { initSyncStatus } from './components/sync-status.js';
import { renderHome, refreshHome } from './components/home.js';
import { renderSoilPage } from './components/soil.js';
import { renderDoctorPage } from './components/doctor.js';
import { renderWeatherPage } from './components/weather-page.js';
import { renderPestsPage } from './components/pests.js';
import { renderCalendarPage } from './components/calendar.js';
import { renderChatPage, leaveChatPage } from './components/chat-page.js';
import { initChatForUser } from './chat.js';
import { renderProfilePage } from './components/profile.js';
import { renderAuthPage, checkAuth } from './components/auth-page.js';
import { renderAdminPage } from './components/admin-page.js';

/** @type {object|null} */
let profile = null;

/** @type {object|null} */
let weather = null;

async function init() {
  setLoading(true);

  try {
    initTheme();
    initRipples();
    await initLanguage();
    await initApi();
    await initOffline();
    initInstallPrompt();
    initLanguageSwitcher();
    initNavigation();
    initProfileButton();

    profile = await checkAuth();
    if (!profile) {
      const cached = await loadProfile();
      if (cached?.email) {
        profile = await checkAuth();
      }
    }

    if (!profile) {
      registerRoute('/login', () => renderAuthPage(() => window.location.reload()));
      initRouter(() => renderAuthPage(() => window.location.reload()));
      setLoading(false);
      return;
    }

    await bootstrapApp(profile);
  } catch (err) {
    console.error('SOILIQ init error:', err);
    showToast(t('common.error', 'Something went wrong'), 'error');
  } finally {
    setLoading(false);
  }
}

/**
 * Bootstrap main app after authentication.
 */
async function bootstrapApp(user) {
  profile = user;
  initChatForUser(user.id);
  await saveProfile(profile);

  try {
    weather = await fetchWeather();
    await addActivity('weather_check', t('activity.weather_check'));
  } catch {
    weather = {
      temperature: 28,
      conditions: 'Partly cloudy',
      humidity: 72,
      wind_speed: 3.5,
      rain_chance: 35,
      farming_advice: 'Good conditions for field work today.',
    };
  }

  initSyncStatus();

  registerRoute('/', renderHomePage);
  registerRoute('/soil', () => { leaveChatPage(); renderSoilPage(); applyTranslations(); });
  registerRoute('/doctor', () => { leaveChatPage(); renderDoctorPage(); applyTranslations(); });
  registerRoute('/weather', () => { leaveChatPage(); renderWeatherPage(profile); applyTranslations(); });
  registerRoute('/pests', () => { leaveChatPage(); renderPestsPage(profile); applyTranslations(); });
  registerRoute('/calendar', () => { leaveChatPage(); renderCalendarPage(profile); applyTranslations(); });
  registerRoute('/chat', () => { renderChatPage(profile); applyTranslations(); });
  registerRoute('/profile', () => { leaveChatPage(); renderProfilePage(profile, onProfileUpdate, onLogout); applyTranslations(); });

  if (profile.is_admin) {
    registerRoute('/admin', () => { leaveChatPage(); renderAdminPage(); applyTranslations(); });
  }

  initRouter(renderHomePage);

  window.addEventListener('languagechange', async () => {
    applyTranslations();
    updateFarmerName();
    await rerenderCurrentRoute();
  });

  document.getElementById('fab')?.addEventListener('click', () => navigate('/chat'));
  applyTranslations();
  updateFarmerName();
}

function onProfileUpdate(updated) {
  profile = updated;
  if (updated.language && updated.language !== getLanguage()) {
    document.querySelectorAll('.lang-switcher__btn').forEach(btn => {
      btn.classList.toggle('lang-switcher__btn--active', btn.getAttribute('data-lang') === updated.language);
    });
  }
}

async function onLogout() {
  const { logout } = await import('./api.js');
  await logout();
  profile = null;
  window.location.reload();
}

async function rerenderCurrentRoute() {
  const path = getCurrentPath();
  const routes = {
    '/': () => refreshHome(profile, weather),
    '/weather': () => renderWeatherPage(profile),
    '/pests': () => renderPestsPage(profile),
    '/calendar': () => renderCalendarPage(profile),
    '/chat': () => renderChatPage(profile),
    '/profile': () => renderProfilePage(profile, onProfileUpdate, onLogout),
    '/admin': () => renderAdminPage(),
  };
  if (routes[path]) await routes[path]();
}

async function renderHomePage() {
  leaveChatPage();
  await renderHome(profile, weather);
  applyTranslations();
}

function initNavigation() {
  document.querySelectorAll('.nav-item[data-route]').forEach(item => {
    item.addEventListener('click', () => navigate(item.getAttribute('data-route')));
  });
}

function initProfileButton() {
  document.getElementById('profile-btn')?.addEventListener('click', () => navigate('/profile'));
}

function initLanguageSwitcher() {
  document.querySelectorAll('.lang-switcher__btn').forEach(btn => {
    btn.addEventListener('click', async () => {
      const lang = btn.getAttribute('data-lang');
      document.querySelectorAll('.lang-switcher__btn').forEach(b =>
        b.classList.toggle('lang-switcher__btn--active', b === btn)
      );
      await setLanguage(lang);
      if (profile) {
        profile.language = lang;
        await saveProfile(profile);
      }
    });
    if (btn.getAttribute('data-lang') === getLanguage()) {
      btn.classList.add('lang-switcher__btn--active');
    }
  });
}

function updateFarmerName() {
  const greetingEl = document.querySelector('.hero-greeting');
  if (greetingEl && profile?.name) {
    greetingEl.textContent = `${t(getGreetingKey())},`;
  }
}

document.addEventListener('DOMContentLoaded', init);
