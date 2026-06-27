/**
 * SOILIQ Image Capture Flow
 * Shared capture → preview → analyse → results workflow for soil and crop.
 */

import { captureImage, compressImage, toBase64 } from '../camera.js';
import { analyseImage } from '../api.js';
import { isOnline } from '../offline.js';
import { queueForSync } from '../sync.js';
import { saveScanResult, addActivity } from '../storage.js';
import { showToast, escapeHtml } from '../ui.js';
import { t } from '../language.js';
import { getLanguage } from '../language.js';

/** @type {object|null} Current captured image blob */
let currentBlob = null;

/** @type {string|null} Preview object URL */
let previewUrl = null;

/**
 * Initialize an analysis page with type-specific config.
 */
export function initAnalysisPage(config) {
  const main = document.getElementById('main-content');
  if (!main) return;

  currentBlob = null;
  if (previewUrl) {
    URL.revokeObjectURL(previewUrl);
    previewUrl = null;
  }

  main.innerHTML = renderCaptureView(config);
  bindCaptureEvents(config);
}

/**
 * Render the initial capture/upload view.
 */
function renderCaptureView(config) {
  const extraFields = config.extraFields ? config.extraFields() : '';

  return `
    <div class="analysis-page page-enter">
      <div class="analysis-header">
        <div class="analysis-header__icon">${config.icon}</div>
        <h1 class="analysis-header__title">${escapeHtml(t(config.titleKey))}</h1>
        <p class="analysis-header__desc">${escapeHtml(t(config.descKey))}</p>
      </div>

      ${extraFields}

      <div class="capture-zone" id="capture-zone" role="button" tabindex="0" aria-label="${escapeHtml(t(config.uploadKey))}">
        <div class="capture-zone__icon">📷</div>
        <span class="capture-zone__text">${escapeHtml(t(config.uploadKey))}</span>
        <span class="capture-zone__hint">${escapeHtml(t('analysis.tap_or_upload'))}</span>
      </div>

      <div class="capture-actions">
        <button class="btn btn-primary ripple-container" id="btn-camera">
          📷 ${escapeHtml(t('analysis.take_photo'))}
        </button>
        <button class="btn btn-secondary ripple-container" id="btn-upload">
          🖼️ ${escapeHtml(t('analysis.upload_photo'))}
        </button>
      </div>
    </div>
  `;
}

/**
 * Bind capture zone and button events.
 */
function bindCaptureEvents(config) {
  document.getElementById('capture-zone')?.addEventListener('click', () => handleCapture(true, config));
  document.getElementById('capture-zone')?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      handleCapture(true, config);
    }
  });
  document.getElementById('btn-camera')?.addEventListener('click', (e) => {
    e.stopPropagation();
    handleCapture(true, config);
  });
  document.getElementById('btn-upload')?.addEventListener('click', (e) => {
    e.stopPropagation();
    handleCapture(false, config);
  });
}

/**
 * Capture or pick an image, compress, and show preview.
 */
async function handleCapture(useCamera, config) {
  try {
    const file = await captureImage(useCamera);
    if (!file) return;

    showToast(t('analysis.compressing'), 'info', 2000);
    currentBlob = await compressImage(file);

    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = URL.createObjectURL(currentBlob);

    showPreview(config);
  } catch {
    showToast(t('common.error'), 'error');
  }
}

/**
 * Show image preview with retake and submit options.
 */
function showPreview(config) {
  const main = document.getElementById('main-content');
  if (!main || !previewUrl) return;

  main.innerHTML = `
    <div class="analysis-page page-enter">
      <div class="analysis-header">
        <h1 class="analysis-header__title">${escapeHtml(t('analysis.preview_title'))}</h1>
        <p class="analysis-header__desc">${escapeHtml(t('analysis.preview_desc'))}</p>
      </div>

      <div class="preview-container">
        <img src="${previewUrl}" alt="${escapeHtml(t('analysis.preview_alt'))}" />
      </div>

      <div class="preview-actions">
        <button class="btn btn-secondary ripple-container" id="btn-retake">
          ↩️ ${escapeHtml(t('analysis.retake'))}
        </button>
        <button class="btn btn-primary ripple-container" id="btn-submit">
          ✅ ${escapeHtml(t('analysis.submit'))}
        </button>
      </div>
    </div>
  `;

  document.getElementById('btn-retake')?.addEventListener('click', () => initAnalysisPage(config));
  document.getElementById('btn-submit')?.addEventListener('click', () => submitAnalysis(config));
}

/**
 * Submit image for AI analysis.
 */
async function submitAnalysis(config) {
  if (!currentBlob) return;

  showAnalysing(config);

  const base64 = await toBase64(currentBlob);
  const mime = currentBlob.type || 'image/jpeg';
  const language = getLanguage();
  const cropName = document.getElementById('crop-name')?.value || null;

  const payload = { image: base64, mime, language };
  if (cropName) payload.crop_name = cropName;

  try {
    if (!isOnline()) {
      await queueForSync(config.type, payload);
      showToast(t('analysis.queued_offline'), 'warning', 5000);
      initAnalysisPage(config);
      return;
    }

    const result = await analyseImage(config.type, payload);

    if (result.success) {
      await saveScanResult(config.type, result.analysis, result.mock);
      await addActivity(
        config.type === 'soil' ? 'soil_scan' : 'crop_scan',
        t(config.type === 'soil' ? 'activity.soil_scan' : 'activity.crop_scan'),
        { scan_id: result.scan_id }
      );
      if (result.provider === 'snwolley') {
        showToast(t('analysis.snwolley_vision') || 'Analysis powered by Snwolley Vision', 'success', 3000);
      }
      showResults(config, result.analysis, result.mock);
    } else {
      throw new Error(result.error || t('common.error'));
    }
  } catch (err) {
    showError(config, err.message);
  }
}

/**
 * Show analysing progress state with animated steps.
 */
function showAnalysing(config) {
  const main = document.getElementById('main-content');
  if (!main) return;

  const steps = [
    t('analysis.step_uploading'),
    t('analysis.step_analyzing'),
    t('analysis.step_generating'),
  ];

  main.innerHTML = `
    <div class="analysis-page page-enter">
      <div class="analysing-state">
        <div class="spinner spinner-lg"></div>
        <h2 class="analysing-state__title">${escapeHtml(t('analysis.analysing'))}</h2>
        <p class="analysing-state__desc">${escapeHtml(t(config.analysingDescKey))}</p>
        <div class="analysing-steps" id="analysing-steps">
          ${steps.map((step, i) => `
            <div class="analysing-step ${i === 0 ? 'analysing-step--active' : ''}" data-step="${i}">
              <span class="analysing-step__dot"></span>
              ${escapeHtml(step)}
            </div>
          `).join('')}
        </div>
        <div class="progress-bar progress-bar--indeterminate" style="width:100%;max-width:280px">
          <div class="progress-bar__fill"></div>
        </div>
      </div>
    </div>
  `;

  let step = 0;
  const interval = setInterval(() => {
    step++;
    if (step >= steps.length) {
      clearInterval(interval);
      return;
    }
    document.querySelectorAll('.analysing-step').forEach((el, i) => {
      el.classList.remove('analysing-step--active', 'analysing-step--done');
      if (i < step) el.classList.add('analysing-step--done');
      else if (i === step) el.classList.add('analysing-step--active');
    });
  }, 1800);
}

/**
 * Show error state with retry option.
 */
function showError(config, message) {
  const main = document.getElementById('main-content');
  if (!main) return;

  main.innerHTML = `
    <div class="analysis-page page-enter">
      <div class="empty-state">
        <span class="empty-state__icon">⚠️</span>
        <p class="empty-state__title">${escapeHtml(t('common.error'))}</p>
        <p class="empty-state__desc">${escapeHtml(message)}</p>
        <button class="btn btn-primary" id="btn-retry">${escapeHtml(t('common.retry'))}</button>
      </div>
    </div>
  `;

  document.getElementById('btn-retry')?.addEventListener('click', () => initAnalysisPage(config));
}

/**
 * Show analysis results using type-specific renderer.
 */
function showResults(config, analysis, isMock = false) {
  const main = document.getElementById('main-content');
  if (!main) return;

  main.innerHTML = config.renderResults(analysis, isMock);
  config.bindResultsEvents?.();
  animateResults();
}

/**
 * Animate score rings and metric bars on results display.
 */
function animateResults() {
  requestAnimationFrame(() => {
    document.querySelectorAll('.score-ring__fill').forEach(el => {
      const offset = el.getAttribute('data-offset');
      if (offset) el.style.strokeDashoffset = offset;
    });

    document.querySelectorAll('[data-width]').forEach(el => {
      setTimeout(() => { el.style.width = el.getAttribute('data-width') + '%'; }, 100);
    });

    document.querySelectorAll('[data-height]').forEach(el => {
      setTimeout(() => { el.style.height = el.getAttribute('data-height') + '%'; }, 100);
    });
  });
}

/**
 * Build SVG score ring for health/confidence display.
 */
export function buildScoreRing(score, label, size = 140) {
  const radius = (size - 20) / 2;
  const circumference = 2 * Math.PI * radius;
  const offset = circumference - (score / 100) * circumference;

  return `
    <div class="score-ring" style="width:${size}px;height:${size}px">
      <svg viewBox="0 0 ${size} ${size}">
        <defs>
          <linearGradient id="scoreGradient" x1="0%" y1="0%" x2="100%" y2="0%">
            <stop offset="0%" stop-color="#40916C"/>
            <stop offset="100%" stop-color="#52B788"/>
          </linearGradient>
        </defs>
        <circle class="score-ring__bg" cx="${size/2}" cy="${size/2}" r="${radius}"/>
        <circle class="score-ring__fill" cx="${size/2}" cy="${size/2}" r="${radius}"
          stroke-dasharray="${circumference}"
          stroke-dashoffset="${circumference}"
          data-offset="${offset}"/>
      </svg>
      <div class="score-ring__value">
        <span class="score-ring__number">${score}</span>
        <span class="score-ring__label">${escapeHtml(label)}</span>
      </div>
    </div>
  `;
}

/**
 * Build a horizontal metric bar.
 */
export function buildMetricBar(label, value, max = 100, variant = '') {
  const pct = Math.min(100, Math.round((value / max) * 100));
  return `
    <div class="metric-item">
      <div class="metric-item__header">
        <span class="metric-item__label">${escapeHtml(label)}</span>
        <span class="metric-item__value">${value}${max === 100 ? '%' : ''}</span>
      </div>
      <div class="metric-bar">
        <div class="metric-bar__fill ${variant ? 'metric-bar__fill--' + variant : ''}"
          style="width:0" data-width="${pct}"></div>
      </div>
    </div>
  `;
}

/**
 * Build standard results action buttons.
 */
export function buildResultsActions(onNewScan) {
  setTimeout(() => {
    document.getElementById('btn-new-scan')?.addEventListener('click', onNewScan);
    document.getElementById('btn-back-home')?.addEventListener('click', () => {
      window.location.hash = '/';
    });
  }, 0);

  return `
    <div class="results-actions">
      <button class="btn btn-secondary ripple-container" id="btn-new-scan">
        📷 ${escapeHtml(t('analysis.scan_again'))}
      </button>
      <button class="btn btn-primary ripple-container" id="btn-back-home">
        🏠 ${escapeHtml(t('nav.home'))}
      </button>
    </div>
  `;
}
