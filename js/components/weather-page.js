/**
 * SOILIQ Weather Page Component
 * Full weather dashboard with forecast and farming advice.
 */

import { fetchWeather, getCachedWeather } from '../weather.js';
import { getCoordinates } from '../geo.js';
import { weatherEmoji, escapeHtml, showToast, renderSkeleton } from '../ui.js';
import { t } from '../language.js';
import { addActivity } from '../storage.js';

/**
 * Render the weather page.
 */
export async function renderWeatherPage(profile) {
  const main = document.getElementById('main-content');
  if (!main) return;

  main.innerHTML = `
    <div class="weather-page page-enter">
      <div class="page-toolbar">
        <h1 class="page-toolbar__title">⛅ ${escapeHtml(t('weather_page.title'))}</h1>
        <button class="btn btn-sm btn-ghost ripple-container" id="weather-refresh" aria-label="${escapeHtml(t('weather_page.refresh'))}">
          🔄
        </button>
      </div>
      <div id="weather-content">${renderSkeleton(3)}</div>
    </div>
  `;

  document.getElementById('weather-refresh')?.addEventListener('click', () => loadWeather(profile, true));

  await loadWeather(profile, false);
}

/**
 * Fetch and render weather data.
 */
async function loadWeather(profile, forceRefresh) {
  const container = document.getElementById('weather-content');
  if (!container) return;

  if (forceRefresh) {
    container.innerHTML = `<div class="analysing-state"><div class="spinner spinner-lg"></div></div>`;
  }

  try {
    let data;
    if (forceRefresh) {
      const coords = await getCoordinates();
      const { getWeather } = await import('../api.js');
      const response = await getWeather(coords.lat, coords.lon);
      data = { ...response.weather, coordinates: response.coordinates };
      const { put } = await import('../storage.js');
      await put('cache', { key: 'weather_current', data, timestamp: Date.now() });
    } else {
      data = await fetchWeather();
    }

    await addActivity('weather_check', t('activity.weather_check'));
    container.innerHTML = renderWeatherContent(data, profile);
  } catch {
    const cached = await getCachedWeather();
    if (cached) {
      container.innerHTML = renderWeatherContent(cached, profile);
      showToast(t('weather_page.using_cached'), 'warning');
    } else {
      container.innerHTML = `
        <div class="empty-state">
          <span class="empty-state__icon">⛅</span>
          <p class="empty-state__title">${escapeHtml(t('common.error'))}</p>
          <button class="btn btn-primary" id="weather-retry">${escapeHtml(t('common.retry'))}</button>
        </div>
      `;
      document.getElementById('weather-retry')?.addEventListener('click', () => loadWeather(profile, true));
    }
  }
}

/**
 * Render full weather content HTML.
 */
function renderWeatherContent(data, profile) {
  const emoji = weatherEmoji(data.conditions, data.icon);
  const location = profile?.district
    ? `${profile.district}, ${profile.region || 'Ghana'}`
    : (profile?.region || 'Ghana');
  const tips = data.advice_tips ?? buildClientTips(data);

  return `
    ${data.mock ? `<div style="text-align:center"><span class="mock-badge">ℹ️ ${escapeHtml(t('weather_page.demo_data'))}</span></div>` : ''}

    <div class="weather-hero">
      <div class="weather-hero__location">📍 ${escapeHtml(location)}</div>
      <div class="weather-hero__icon">${emoji}</div>
      <div class="weather-hero__temp">${data.temperature ?? '--'}°C</div>
      <div class="weather-hero__feels">${escapeHtml(t('weather_page.feels_like'))} ${data.feels_like ?? data.temperature}°C</div>
      <div class="weather-hero__condition">${escapeHtml(data.conditions ?? '')}</div>
    </div>

    <div class="weather-stats">
      <div class="weather-stat">
        <div class="weather-stat__icon">🌧️</div>
        <div class="weather-stat__value">${data.rain_chance ?? 0}%</div>
        <div class="weather-stat__label">${escapeHtml(t('home.rain_chance'))}</div>
      </div>
      <div class="weather-stat">
        <div class="weather-stat__icon">💧</div>
        <div class="weather-stat__value">${data.humidity ?? 0}%</div>
        <div class="weather-stat__label">${escapeHtml(t('home.humidity'))}</div>
      </div>
      <div class="weather-stat">
        <div class="weather-stat__icon">🌬️</div>
        <div class="weather-stat__value">${data.wind_speed ?? 0}</div>
        <div class="weather-stat__label">${escapeHtml(t('home.wind'))} (m/s)</div>
      </div>
      <div class="weather-stat">
        <div class="weather-stat__icon">🌡️</div>
        <div class="weather-stat__value">${data.feels_like ?? data.temperature}°</div>
        <div class="weather-stat__label">${escapeHtml(t('weather_page.feels_like'))}</div>
      </div>
    </div>

    <div class="card">
      <div class="section-header">
        <h3 class="section-header__title">${escapeHtml(t('weather_page.forecast'))}</h3>
      </div>
      <div class="forecast-list">
        ${(data.forecast ?? []).map(item => `
          <div class="forecast-item">
            <span class="forecast-item__time">${escapeHtml(item.time)}</span>
            <span class="forecast-item__icon">${weatherEmoji(item.conditions, item.icon)}</span>
            <span class="forecast-item__temp">${item.temperature}°</span>
            <span class="forecast-item__condition">${escapeHtml(item.conditions)}</span>
            <span class="forecast-item__rain">${item.rain_chance}% 🌧️</span>
          </div>
        `).join('')}
      </div>
    </div>

    <div class="card">
      <div class="section-header">
        <h3 class="section-header__title">${escapeHtml(t('weather_page.farming_advice'))}</h3>
      </div>
      <div class="advice-list">
        ${tips.map(tip => `
          <div class="advice-tip advice-tip--${tip.type || 'planting'}">
            <span class="advice-tip__icon">${tip.icon}</span>
            <span class="advice-tip__text">${escapeHtml(tip.text)}</span>
          </div>
        `).join('')}
      </div>
    </div>
  `;
}

/**
 * Build advice tips client-side when API omits them.
 */
function buildClientTips(data) {
  const tips = [];
  if (data.farming_advice) {
    tips.push({ type: 'planting', icon: '🌱', text: data.farming_advice });
  }
  return tips;
}
