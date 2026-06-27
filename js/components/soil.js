/**
 * SOILIQ Soil Analysis Page
 * Full soil analysis flow with results charts and recommendations.
 */

import { initAnalysisPage, buildScoreRing, buildMetricBar, buildResultsActions } from './image-capture.js';
import { escapeHtml } from '../ui.js';
import { t } from '../language.js';

/**
 * Render the soil analysis page.
 */
export function renderSoilPage() {
  initAnalysisPage({
    type: 'soil',
    icon: '🌍',
    titleKey: 'soil.title',
    descKey: 'soil.desc',
    uploadKey: 'soil.upload',
    analysingDescKey: 'soil.analysing_desc',
    renderResults: renderSoilResults,
  });
}

/**
 * Render soil analysis results with charts and recommendations.
 */
function renderSoilResults(analysis, isMock) {
  const score = analysis.health_score ?? 0;
  const confidence = analysis.confidence ?? 0;
  const npk = analysis.npk ?? { n: 60, p: 40, k: 55 };
  const maxNpk = Math.max(npk.n, npk.p, npk.k, 1);

  const moistureVariant = analysis.moisture_pct < 30 ? 'warning' : '';
  const organicVariant = (analysis.organic_matter_pct ?? 0) < 2 ? 'danger' : '';

  const crops = (analysis.recommended_crops ?? []).map(c =>
    `<span class="tag tag--crop">${escapeHtml(c)}</span>`
  ).join('');

  const deficiencies = (analysis.deficiencies ?? []).map(d =>
    `<span class="tag tag--warning">${escapeHtml(d)}</span>`
  ).join('');

  const suggestions = (analysis.organic_suggestions ?? []).map(s =>
    `<li>${escapeHtml(s)}</li>`
  ).join('');

  const warnings = (analysis.warnings ?? []).map(w =>
    `<div class="warning-item">⚠️ ${escapeHtml(w)}</div>`
  ).join('');

  return `
    <div class="results-page page-enter">
      ${isMock ? `<div style="text-align:center;margin-bottom:var(--space-3)"><span class="mock-badge">ℹ️ ${escapeHtml(t('analysis.demo_mode'))}</span></div>` : ''}

      <div class="results-hero">
        ${buildScoreRing(score, t('soil.health_score'))}
        <p style="font-size:var(--font-size-sm);color:var(--color-text-muted)">
          ${escapeHtml(t('soil.confidence'))}: ${confidence}%
        </p>
      </div>

      <div class="card">
        <div class="section-header">
          <h3 class="section-header__title">${escapeHtml(t('soil.properties'))}</h3>
        </div>
        <div class="info-grid">
          <div class="info-cell">
            <div class="info-cell__label">${escapeHtml(t('soil.soil_type'))}</div>
            <div class="info-cell__value">${escapeHtml(analysis.soil_type ?? '—')}</div>
          </div>
          <div class="info-cell">
            <div class="info-cell__label">${escapeHtml(t('soil.texture'))}</div>
            <div class="info-cell__value">${escapeHtml(analysis.texture ?? '—')}</div>
          </div>
          <div class="info-cell">
            <div class="info-cell__label">${escapeHtml(t('soil.color'))}</div>
            <div class="info-cell__value">${escapeHtml(analysis.color ?? '—')}</div>
          </div>
          <div class="info-cell">
            <div class="info-cell__label">${escapeHtml(t('soil.drainage'))}</div>
            <div class="info-cell__value">${escapeHtml(analysis.drainage ?? '—')}</div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="section-header">
          <h3 class="section-header__title">${escapeHtml(t('soil.moisture_retention'))}</h3>
        </div>
        <div class="metric-grid">
          ${buildMetricBar(t('soil.moisture'), analysis.moisture_pct ?? 0, 100, moistureVariant)}
          ${buildMetricBar(t('soil.organic_matter'), analysis.organic_matter_pct ?? 0, 10, organicVariant)}
          ${buildMetricBar(t('soil.water_retention'), analysis.water_retention === 'high' ? 80 : analysis.water_retention === 'low' ? 30 : 55)}
        </div>
      </div>

      <div class="card">
        <div class="section-header">
          <h3 class="section-header__title">${escapeHtml(t('soil.npk_recommendation'))}</h3>
        </div>
        <p style="font-size:var(--font-size-sm);color:var(--color-text-muted);margin-bottom:var(--space-4)">
          ${escapeHtml(analysis.npk_ratio ?? '')} — ${escapeHtml(analysis.fertilizer ?? '')}
        </p>
        <div class="npk-chart">
          <div class="npk-bar">
            <div class="npk-bar__column npk-bar__column--n" style="height:0" data-height="${Math.round(npk.n / maxNpk * 100)}"></div>
            <span class="npk-bar__label">N</span>
            <span class="npk-bar__pct">${npk.n}%</span>
          </div>
          <div class="npk-bar">
            <div class="npk-bar__column npk-bar__column--p" style="height:0" data-height="${Math.round(npk.p / maxNpk * 100)}"></div>
            <span class="npk-bar__label">P</span>
            <span class="npk-bar__pct">${npk.p}%</span>
          </div>
          <div class="npk-bar">
            <div class="npk-bar__column npk-bar__column--k" style="height:0" data-height="${Math.round(npk.k / maxNpk * 100)}"></div>
            <span class="npk-bar__label">K</span>
            <span class="npk-bar__pct">${npk.k}%</span>
          </div>
        </div>
      </div>

      ${deficiencies ? `
        <div class="card">
          <div class="section-header">
            <h3 class="section-header__title">${escapeHtml(t('soil.deficiencies'))}</h3>
          </div>
          <div class="tag-list">${deficiencies}</div>
        </div>
      ` : ''}

      ${crops ? `
        <div class="card">
          <div class="section-header">
            <h3 class="section-header__title">${escapeHtml(t('soil.suggested_crops'))}</h3>
          </div>
          <div class="tag-list">${crops}</div>
        </div>
      ` : ''}

      ${suggestions ? `
        <div class="card">
          <div class="section-header">
            <h3 class="section-header__title">${escapeHtml(t('soil.organic_tips'))}</h3>
          </div>
          <ul class="issue-list">${suggestions}</ul>
        </div>
      ` : ''}

      ${warnings ? `
        <div class="warning-list">${warnings}</div>
      ` : ''}

      ${buildResultsActions(() => renderSoilPage())}
    </div>
  `;
}
