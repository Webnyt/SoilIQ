/**
 * SOILIQ Pest Alerts Page Component
 * Displays pest risk assessments based on farm context and weather.
 */

import { getPestRisks } from '../api.js';
import { getCoordinates } from '../geo.js';
import { fetchWeather } from '../weather.js';
import { escapeHtml, showToast, renderSkeleton } from '../ui.js';
import { t, getLanguage } from '../language.js';
import { addActivity } from '../storage.js';

/**
 * Render the pest alerts page.
 */
export async function renderPestsPage(profile) {
  const main = document.getElementById('main-content');
  if (!main) return;

  main.innerHTML = `
    <div class="pests-page page-enter">
      <div class="analysis-header">
        <div class="analysis-header__icon">🐛</div>
        <h1 class="analysis-header__title">${escapeHtml(t('pests.title'))}</h1>
        <p class="analysis-header__desc">${escapeHtml(t('pests.desc'))}</p>
      </div>
      <div id="pests-content">${renderSkeleton(2)}</div>
    </div>
  `;

  await loadPestRisks(profile);
}

/**
 * Fetch and render pest risk data.
 */
async function loadPestRisks(profile) {
  const container = document.getElementById('pests-content');
  if (!container) return;

  try {
    const region = profile?.region || 'Ashanti';
    const crops = normalizeCrops(profile?.primary_crops);
    let weather;

    try {
      weather = await fetchWeather();
    } catch {
      weather = { humidity: 72, temperature: 28, rain_chance: 35 };
    }

    const coords = await getCoordinates();
    const response = await getPestRisks({
      region,
      crops: crops.join(','),
      humidity: weather.humidity,
      temperature: weather.temperature,
      rain_chance: weather.rain_chance,
      lat: coords.lat,
      lon: coords.lon,
    });

    await addActivity('pest_check', t('activity.pest_check'));
    container.innerHTML = renderPestContent(response.assessment, region, crops);
  } catch (err) {
    container.innerHTML = `
      <div class="empty-state">
        <span class="empty-state__icon">🐛</span>
        <p class="empty-state__title">${escapeHtml(t('common.error'))}</p>
        <p class="empty-state__desc">${escapeHtml(err.message)}</p>
        <button class="btn btn-primary" id="pests-retry">${escapeHtml(t('common.retry'))}</button>
      </div>
    `;
    document.getElementById('pests-retry')?.addEventListener('click', () => loadPestRisks(profile));
  }
}

/**
 * Normalize crop list from profile.
 */
function normalizeCrops(crops) {
  if (!crops) return ['maize'];
  if (Array.isArray(crops)) return crops.map(c => c.toLowerCase());
  return ['maize'];
}

/**
 * Render pest assessment content.
 */
function renderPestContent(assessment, region, crops) {
  const risks = assessment.risks ?? [];
  const highCount = assessment.high_count ?? 0;
  const lang = getLanguage();

  const seasonLabels = {
    major_rainy: t('pests.season_major'),
    minor_rainy: t('pests.season_minor'),
    dry: t('pests.season_dry'),
  };

  if (!risks.length) {
    return `
      <div class="pest-summary">
        <div class="pest-summary__card">
          <div class="pest-summary__number">0</div>
          <div class="pest-summary__label">${escapeHtml(t('pests.risks_found'))}</div>
        </div>
      </div>
      <div class="empty-state">
        <span class="empty-state__icon">✅</span>
        <p class="empty-state__title">${escapeHtml(t('pests.no_risks'))}</p>
        <p class="empty-state__desc">${escapeHtml(t('pests.no_risks_desc'))}</p>
      </div>
    `;
  }

  return `
    <div class="card" style="margin-bottom:var(--space-2)">
      <p style="font-size:var(--font-size-sm);color:var(--color-text-muted)">
        📍 ${escapeHtml(region)} · 🌾 ${escapeHtml(crops.join(', '))} · ${escapeHtml(seasonLabels[assessment.season] || assessment.season)}
      </p>
    </div>

    <div class="pest-summary">
      <div class="pest-summary__card">
        <div class="pest-summary__number">${risks.length}</div>
        <div class="pest-summary__label">${escapeHtml(t('pests.risks_found'))}</div>
      </div>
      <div class="pest-summary__card pest-summary__card--high">
        <div class="pest-summary__number">${highCount}</div>
        <div class="pest-summary__label">${escapeHtml(t('pests.high_risk'))}</div>
      </div>
    </div>

    ${risks.map(pest => {
      const name = lang === 'twi' && pest.name_twi ? pest.name_twi : pest.name;
      const levelLabel = t(`pests.level_${pest.risk_level}`) || pest.risk_level;

      return `
        <div class="pest-card pest-card--${pest.risk_level}">
          <div class="pest-card__header">
            <div>
              <div class="pest-card__name">🐛 ${escapeHtml(name)}</div>
              <div class="pest-card__score">${escapeHtml(t('pests.risk_score'))}: ${pest.score}/100</div>
            </div>
            <span class="severity-badge severity-badge--${pest.risk_level === 'high' ? 'high' : pest.risk_level === 'medium' ? 'medium' : 'low'}">
              ${escapeHtml(levelLabel)}
            </span>
          </div>
          <p class="pest-card__symptoms">${escapeHtml(pest.symptoms)}</p>
          <div class="pest-card__reasons">
            <div class="pest-card__reasons-title">${escapeHtml(t('pests.why_at_risk'))}</div>
            ${(pest.reasons ?? []).map(r => `<div class="pest-reason">${escapeHtml(r)}</div>`).join('')}
          </div>
          <div class="pest-card__reasons-title">${escapeHtml(t('pests.prevention'))}</div>
          <div class="pest-prevention">
            ${(pest.prevention ?? []).map(p => `<span class="tag">${escapeHtml(p)}</span>`).join('')}
          </div>
        </div>
      `;
    }).join('')}
  `;
}
