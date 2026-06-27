/**
 * SOILIQ Crop Calendar Page Component
 * Planting and harvest windows with visual month timeline.
 */

import { getCropCalendar } from '../api.js';
import { escapeHtml, renderSkeleton } from '../ui.js';
import { t } from '../language.js';
import { addActivity } from '../storage.js';

const MONTH_LABELS = ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'];

/**
 * Render the crop calendar page.
 */
export async function renderCalendarPage(profile) {
  const main = document.getElementById('main-content');
  if (!main) return;

  main.innerHTML = `
    <div class="calendar-page page-enter">
      <div class="analysis-header">
        <div class="analysis-header__icon">📅</div>
        <h1 class="analysis-header__title">${escapeHtml(t('calendar.title'))}</h1>
        <p class="analysis-header__desc">${escapeHtml(t('calendar.desc'))}</p>
      </div>
      <div id="calendar-content">${renderSkeleton(2)}</div>
    </div>
  `;

  await loadCalendar(profile);
}

/**
 * Fetch and render crop calendar.
 */
async function loadCalendar(profile) {
  const container = document.getElementById('calendar-content');
  if (!container) return;

  try {
    const crops = normalizeCrops(profile?.primary_crops);
    const response = await getCropCalendar(crops.join(','));
    await addActivity('calendar_view', t('activity.calendar_view'));
    container.innerHTML = renderCalendarContent(response);
  } catch {
    container.innerHTML = `
      <div class="empty-state">
        <span class="empty-state__icon">📅</span>
        <p class="empty-state__title">${escapeHtml(t('common.error'))}</p>
        <button class="btn btn-primary" id="calendar-retry">${escapeHtml(t('common.retry'))}</button>
      </div>
    `;
    document.getElementById('calendar-retry')?.addEventListener('click', () => loadCalendar(profile));
  }
}

/**
 * Normalize crops from profile.
 */
function normalizeCrops(crops) {
  if (!crops || !crops.length) return null;
  if (Array.isArray(crops)) return crops.map(c => c.toLowerCase());
  return null;
}

/**
 * Render calendar content.
 */
function renderCalendarContent(data) {
  const seasonLabels = {
    major_rainy: t('calendar.season_major'),
    minor_rainy: t('calendar.season_minor'),
    dry: t('calendar.season_dry'),
  };

  const crops = data.crops ?? [];
  const currentMonth = data.current_month ?? new Date().getMonth() + 1;

  return `
    <div class="calendar-month-banner">
      <div class="calendar-month-banner__label">${escapeHtml(t('calendar.current_month'))}</div>
      <div class="calendar-month-banner__month">${escapeHtml(data.current_label)}</div>
      <div class="calendar-month-banner__season">${escapeHtml(seasonLabels[data.season] || data.season)}</div>
    </div>

    <div class="calendar-legend">
      <div class="calendar-legend__item">
        <span class="calendar-legend__swatch calendar-legend__swatch--plant"></span>
        ${escapeHtml(t('calendar.planting'))}
      </div>
      <div class="calendar-legend__item">
        <span class="calendar-legend__swatch calendar-legend__swatch--harvest"></span>
        ${escapeHtml(t('calendar.harvest'))}
      </div>
    </div>

    ${crops.map(crop => renderCropCard(crop, currentMonth)).join('')}
  `;
}

/**
 * Render a single crop calendar card with month timeline.
 */
function renderCropCard(crop, currentMonth) {
  const isActive = crop.current_status !== 'inactive';
  const statusClass = `calendar-crop__status--${crop.current_status}`;
  const statusLabel = crop.current_status === 'planting'
    ? t('calendar.status_planting')
    : crop.current_status === 'harvest'
      ? t('calendar.status_harvest')
      : t('calendar.status_inactive');

  const timeline = MONTH_LABELS.map((label, i) => {
    const month = i + 1;
    let classes = 'calendar-month-dot';
    if (crop.planting_months?.includes(month)) classes += ' calendar-month-dot--plant';
    if (crop.harvest_months?.includes(month)) classes += ' calendar-month-dot--harvest';
    if (month === currentMonth) classes += ' calendar-month-dot--current';
    return `<div class="${classes}" title="${label}">${label}</div>`;
  }).join('');

  return `
    <div class="calendar-crop ${isActive ? 'calendar-crop--active' : ''}">
      <div class="calendar-crop__header">
        <span class="calendar-crop__name">🌾 ${escapeHtml(crop.name)}</span>
        <span class="calendar-crop__status ${statusClass}">${escapeHtml(statusLabel)}</span>
      </div>
      <div class="calendar-timeline">${timeline}</div>
      <p style="font-size:var(--font-size-xs);color:var(--color-text-muted);margin-bottom:var(--space-3)">
        ${escapeHtml(t('calendar.plant_in'))}: ${escapeHtml((crop.planting_labels ?? []).join(', ') || '—')}
        · ${escapeHtml(t('calendar.harvest_in'))}: ${escapeHtml((crop.harvest_labels ?? []).join(', ') || '—')}
      </p>
      <p class="calendar-crop__notes">${escapeHtml(crop.notes)}</p>
      <p class="calendar-crop__duration">⏱ ${crop.duration_days} ${escapeHtml(t('calendar.days'))}</p>
    </div>
  `;
}
