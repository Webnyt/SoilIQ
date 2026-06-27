/**
 * SOILIQ Plant Doctor Page
 * Crop disease and pest diagnosis with treatment recommendations.
 */

import { initAnalysisPage, buildScoreRing, buildResultsActions } from './image-capture.js';
import { escapeHtml } from '../ui.js';
import { t } from '../language.js';

const CROPS = ['Maize', 'Cassava', 'Tomato', 'Rice', 'Yam', 'Pepper', 'Cowpea', 'Other'];

/**
 * Render the plant doctor page.
 */
export function renderDoctorPage() {
  initAnalysisPage({
    type: 'crop',
    icon: '🌿',
    titleKey: 'doctor.title',
    descKey: 'doctor.desc',
    uploadKey: 'doctor.upload',
    analysingDescKey: 'doctor.analysing_desc',
    extraFields: renderCropSelector,
    renderResults: renderDoctorResults,
  });
}

/**
 * Render optional crop name selector before capture.
 */
function renderCropSelector() {
  const options = CROPS.map(c =>
    `<option value="${c.toLowerCase()}">${escapeHtml(c)}</option>`
  ).join('');

  return `
    <div class="crop-input-group">
      <label for="crop-name">${escapeHtml(t('doctor.crop_label'))}</label>
      <select id="crop-name" aria-label="${escapeHtml(t('doctor.crop_label'))}">
        <option value="">${escapeHtml(t('doctor.crop_auto'))}</option>
        ${options}
      </select>
    </div>
  `;
}

/**
 * Render plant doctor diagnosis results.
 */
function renderDoctorResults(analysis, isMock) {
  const confidence = analysis.confidence ?? 0;
  const severity = analysis.severity ?? 'low';
  const urgency = analysis.urgency ?? 'monitor';

  const urgencyLabels = {
    monitor: t('doctor.urgency_monitor'),
    treat_soon: t('doctor.urgency_treat'),
    urgent: t('doctor.urgency_urgent'),
  };

  const diseaseLabels = {
    disease: t('doctor.type_disease'),
    fungus: t('doctor.type_fungus'),
    pest: t('doctor.type_pest'),
    nutrient: t('doctor.type_nutrient'),
    healthy: t('doctor.type_healthy'),
    unknown: t('doctor.type_unknown'),
  };

  const issues = (analysis.issues ?? []).map(issue =>
    `<li>${escapeHtml(issue)}</li>`
  ).join('');

  const prevention = (analysis.prevention ?? []).map(p =>
    `<li>${escapeHtml(p)}</li>`
  ).join('');

  const warnings = (analysis.warnings ?? []).map(w =>
    `<div class="warning-item">⚠️ ${escapeHtml(w)}</div>`
  ).join('');

  return `
    <div class="results-page page-enter">
      ${isMock ? `<div style="text-align:center;margin-bottom:var(--space-3)"><span class="mock-badge">ℹ️ ${escapeHtml(t('analysis.demo_mode'))}</span></div>` : ''}

      <div class="results-hero">
        ${buildScoreRing(confidence, t('doctor.confidence'))}
        <h2 style="font-size:var(--font-size-xl);margin-bottom:var(--space-2)">
          ${escapeHtml(analysis.crop_identified ?? t('doctor.unknown_crop'))}
        </h2>
        <span class="severity-badge severity-badge--${severity}">
          ${severity === 'critical' ? '🚨' : severity === 'high' ? '⚠️' : 'ℹ️'}
          ${escapeHtml(t('doctor.severity'))}: ${escapeHtml(severity.toUpperCase())}
        </span>
      </div>

      <div class="card">
        <div class="section-header">
          <h3 class="section-header__title">${escapeHtml(t('doctor.diagnosis'))}</h3>
          <span class="badge">${escapeHtml(diseaseLabels[analysis.disease_type] ?? analysis.disease_type)}</span>
        </div>
        <p style="font-size:var(--font-size-base);line-height:var(--line-height-relaxed);color:var(--color-text)">
          ${escapeHtml(analysis.diagnosis ?? '')}
        </p>
        <p style="font-size:var(--font-size-sm);color:var(--color-text-muted);margin-top:var(--space-3)">
          ${escapeHtml(t('doctor.urgency'))}: <strong>${escapeHtml(urgencyLabels[urgency] ?? urgency)}</strong>
        </p>
      </div>

      ${issues ? `
        <div class="card">
          <div class="section-header">
            <h3 class="section-header__title">${escapeHtml(t('doctor.issues_found'))}</h3>
          </div>
          <ul class="issue-list">${issues}</ul>
        </div>
      ` : ''}

      <div class="card">
        <div class="section-header">
          <h3 class="section-header__title">${escapeHtml(t('doctor.treatment'))}</h3>
        </div>
        <div style="display:flex;flex-direction:column;gap:var(--space-3)">
          <div class="treatment-card treatment-card--organic">
            <div class="treatment-card__title">🌱 ${escapeHtml(t('doctor.organic_treatment'))}</div>
            <p class="treatment-card__body">${escapeHtml(analysis.organic_treatment ?? '—')}</p>
          </div>
          <div class="treatment-card treatment-card--chemical">
            <div class="treatment-card__title">🧪 ${escapeHtml(t('doctor.chemical_treatment'))}</div>
            <p class="treatment-card__body">${escapeHtml(analysis.chemical_treatment ?? '—')}</p>
          </div>
        </div>
      </div>

      ${prevention ? `
        <div class="card">
          <div class="section-header">
            <h3 class="section-header__title">${escapeHtml(t('doctor.prevention'))}</h3>
          </div>
          <ul class="issue-list">${prevention}</ul>
        </div>
      ` : ''}

      ${warnings ? `<div class="warning-list">${warnings}</div>` : ''}

      ${buildResultsActions(() => renderDoctorPage())}
    </div>
  `;
}
