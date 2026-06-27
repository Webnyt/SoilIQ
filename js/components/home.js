/**
 * SOILIQ Home Page Component
 */

import { t, getGreetingKey } from '../language.js';
import { weatherEmoji, timeAgo, renderSkeleton, escapeHtml } from '../ui.js';
import { getRecentActivity } from '../storage.js';
import { navigate } from '../router.js';

export async function renderHome(profile, weather) {
  const main = document.getElementById('main-content');
  if (!main) return;

  const greeting = t(getGreetingKey());
  const farmerName = profile?.name || 'Farmer';
  const advice = weather?.farming_advice || t('home.no_activity_desc');
  const emoji = weatherEmoji(weather?.conditions, weather?.icon);

  main.innerHTML = `
    <section class="hero-section page-enter" aria-label="Dashboard hero">
      <p class="hero-greeting">${escapeHtml(greeting)},</p>
      <h1 class="hero-name">${escapeHtml(farmerName)} 👋</h1>

      <div class="hero-weather" id="hero-weather">
        <span class="hero-weather__icon" aria-hidden="true">${emoji}</span>
        <div class="hero-weather__temp">${weather?.temperature ?? '--'}°</div>
        <div class="hero-weather__details">
          <div class="hero-weather__condition">${escapeHtml(weather?.conditions || 'Loading...')}</div>
          <div class="hero-weather__meta">
            <span>💧 ${weather?.humidity ?? '--'}% ${t('home.humidity')}</span>
            <span>🌬️ ${weather?.wind_speed ?? '--'} m/s ${t('home.wind')}</span>
            <span>🌧️ ${weather?.rain_chance ?? '--'}% ${t('home.rain_chance')}</span>
          </div>
        </div>
      </div>

      <div class="hero-advice">
        <div class="hero-advice__label">${t('home.farming_advice')}</div>
        <p>${escapeHtml(advice)}</p>
      </div>
    </section>

    <section class="quick-actions page-enter stagger-1" aria-label="Quick actions">
      <div class="section-header">
        <h2 class="section-header__title" data-i18n="home.quick_actions">${t('home.quick_actions')}</h2>
      </div>
      <div class="quick-actions__grid">
        ${renderActionCard('soil', '🌍', 'home.analyze_soil', 'home.analyze_soil_desc', '/soil', 'card-action__icon--soil')}
        ${renderActionCard('doctor', '🌿', 'home.plant_doctor', 'home.plant_doctor_desc', '/doctor', 'card-action__icon--plant')}
        ${renderActionCard('weather', '⛅', 'home.weather', 'home.weather_desc', '/weather', 'card-action__icon--weather')}
        ${renderActionCard('pests', '🐛', 'home.pest_alerts', 'home.pest_alerts_desc', '/pests', 'card-action__icon--pest')}
        ${renderActionCard('calendar', '📅', 'home.crop_calendar', 'home.crop_calendar_desc', '/calendar', 'card-action__icon--calendar')}
        ${renderActionCard('chat', '💬', 'home.ai_agronomist', 'home.ai_agronomist_desc', '/chat', 'card-action__icon--chat')}
        ${profile?.is_admin ? renderActionCard('admin', '📊', 'admin.title', 'admin.desc', '/admin', 'card-action__icon--admin') : ''}
      </div>
    </section>

    <section class="dashboard-section page-enter stagger-2" aria-label="Recent activity">
      <div class="section-header">
        <h2 class="section-header__title" data-i18n="home.recent_activity">${t('home.recent_activity')}</h2>
      </div>
      <div class="card" id="activity-list">
        ${renderSkeleton(2)}
      </div>
    </section>

    <section class="dashboard-section page-enter stagger-3" aria-label="Weather summary">
      <div class="section-header">
        <h2 class="section-header__title" data-i18n="home.weather_summary">${t('home.weather_summary')}</h2>
      </div>
      <div class="card weather-summary-card">
        <span class="weather-summary-card__icon" aria-hidden="true">${emoji}</span>
        <div class="weather-summary-card__info">
          <h4>${weather?.temperature ?? '--'}°C — ${escapeHtml(weather?.conditions || '')}</h4>
          <p>${escapeHtml(advice)}</p>
        </div>
      </div>
    </section>
  `;

  bindActionCards();
  await loadActivityList();
}

function renderActionCard(id, emoji, titleKey, descKey, route, iconClass) {
  return `
    <button class="card-action" data-route="${route}" aria-label="${t(titleKey)}">
      <div class="card-action__icon ${iconClass}" aria-hidden="true">${emoji}</div>
      <span class="card-action__title" data-i18n="${titleKey}">${t(titleKey)}</span>
      <span class="card-action__desc" data-i18n="${descKey}">${t(descKey)}</span>
    </button>
  `;
}

function bindActionCards() {
  document.querySelectorAll('.card-action[data-route]').forEach(card => {
    card.addEventListener('click', () => navigate(card.getAttribute('data-route')));
  });
}

async function loadActivityList() {
  const container = document.getElementById('activity-list');
  if (!container) return;

  try {
    const activities = await getRecentActivity(5);
    if (!activities.length) {
      container.innerHTML = `
        <div class="empty-state">
          <span class="empty-state__icon">🌾</span>
          <p class="empty-state__title" data-i18n="home.no_activity">${t('home.no_activity')}</p>
          <p class="empty-state__desc" data-i18n="home.no_activity_desc">${t('home.no_activity_desc')}</p>
        </div>
      `;
      return;
    }

    const icons = { soil_scan: '🌍', crop_scan: '🌿', weather_check: '⛅', chat_message: '💬', pest_check: '🐛', calendar_view: '📅' };
    container.innerHTML = activities.map(a => `
      <div class="activity-item">
        <div class="activity-item__icon">${icons[a.type] || '📋'}</div>
        <div class="activity-item__content">
          <div class="activity-item__title">${escapeHtml(a.title)}</div>
          <div class="activity-item__time">${timeAgo(a.timestamp)}</div>
        </div>
      </div>
    `).join('');
  } catch {
    container.innerHTML = `<div class="empty-state"><p>${escapeHtml(t('home.no_activity'))}</p></div>`;
  }
}

export async function refreshHome(profile, weather) {
  await renderHome(profile, weather);
}
