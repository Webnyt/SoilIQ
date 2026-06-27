/**
 * SOILIQ Admin Dashboard
 */

import { getAdminStats } from '../api.js';
import { escapeHtml, showToast, renderSkeleton } from '../ui.js';
import { t } from '../language.js';
import { navigate } from '../router.js';

/**
 * Render admin dashboard (admin users only).
 */
export async function renderAdminPage() {
  const main = document.getElementById('main-content');
  if (!main) return;

  main.innerHTML = `
    <div class="admin-page page-enter">
      <div class="page-toolbar">
        <button class="btn btn-sm btn-ghost" id="admin-back">← ${escapeHtml(t('common.back'))}</button>
        <h1 class="page-toolbar__title">📊 ${escapeHtml(t('admin.title'))}</h1>
      </div>
      <div id="admin-content">${renderSkeleton(4)}</div>
    </div>
  `;

  document.getElementById('admin-back')?.addEventListener('click', () => navigate('/profile'));

  try {
    const { stats } = await getAdminStats();
    if (!stats) {
      throw new Error(t('admin.access_denied'));
    }
    renderAdminContent(stats);
  } catch (err) {
    document.getElementById('admin-content').innerHTML = `
      <div class="empty-state">
        <p>${escapeHtml(err.message || t('common.error'))}</p>
      </div>
    `;
    showToast(t('admin.access_denied'), 'error');
  }
}

function renderAdminContent(stats) {
  const el = document.getElementById('admin-content');
  if (!el) return;

  const totals = stats.totals || {};
  const usersOverview = stats.users_overview || {};

  el.innerHTML = `
    <div class="admin-stats">
      ${statCard('👥', t('admin.total_users'), totals.users)}
      ${statCard('🌾', t('admin.farmers'), totals.farmers)}
      ${statCard('🌍', t('admin.soil_scans'), totals.soil_scans)}
      ${statCard('🌿', t('admin.crop_scans'), totals.crop_scans)}
    </div>

    <div class="admin-charts-grid">
      <section class="admin-section card admin-chart-card">
        <h2>${escapeHtml(t('admin.users_overview'))}</h2>
        ${renderUsersOverview(usersOverview, totals.users)}
      </section>

      <section class="admin-section card admin-chart-card">
        <h2>${escapeHtml(t('admin.top_pests'))}</h2>
        ${renderBarChart(stats.top_pests || [], 'pest')}
      </section>

      <section class="admin-section card admin-chart-card">
        <h2>${escapeHtml(t('admin.top_diseases'))}</h2>
        ${renderBarChart(stats.top_diseases || [], 'disease')}
      </section>

      <section class="admin-section card admin-chart-card">
        <h2>${escapeHtml(t('admin.top_soil'))}</h2>
        ${renderSoilChart(stats.top_soil_types || [])}
      </section>
    </div>

    <section class="admin-section card">
      <h2>${escapeHtml(t('admin.recent_users'))}</h2>
      ${renderUsersTable(stats.recent_users || [])}
    </section>

    <section class="admin-section card">
      <h2>${escapeHtml(t('admin.recent_soil'))}</h2>
      ${renderScanList(stats.recent_soil || [], 'soil')}
    </section>

    <section class="admin-section card">
      <h2>${escapeHtml(t('admin.recent_crop'))}</h2>
      ${renderScanList(stats.recent_crop || [], 'crop')}
    </section>
  `;
}

function statCard(icon, label, value) {
  return `
    <div class="admin-stat card">
      <span class="admin-stat__icon">${icon}</span>
      <div class="admin-stat__value">${value ?? 0}</div>
      <div class="admin-stat__label">${escapeHtml(label)}</div>
    </div>
  `;
}

function renderUsersOverview(overview, totalUsers) {
  const farmers = overview.farmers ?? 0;
  const admins = overview.admins ?? 0;
  const total = totalUsers || farmers + admins || 1;
  const farmerPct = Math.round((farmers / total) * 100);
  const adminPct = Math.max(0, 100 - farmerPct);
  const registrations = overview.registrations || [];

  return `
    <div class="admin-user-split">
      <div class="admin-user-split__bar">
        <div class="admin-user-split__farmers" style="width:${farmerPct}%"></div>
        <div class="admin-user-split__admins" style="width:${adminPct}%"></div>
      </div>
      <div class="admin-user-split__legend">
        <span><i class="admin-dot admin-dot--farmers"></i> ${escapeHtml(t('admin.farmers'))} (${farmers})</span>
        <span><i class="admin-dot admin-dot--admins"></i> ${escapeHtml(t('admin.admins'))} (${admins})</span>
      </div>
    </div>
    <div class="admin-subtitle">${escapeHtml(t('admin.registrations_trend'))}</div>
    ${registrations.length
      ? renderBarChart(registrations.map(r => ({
          name: formatMonth(r.month),
          count: r.count,
        })), 'registration')
      : `<p class="admin-empty">${escapeHtml(t('admin.no_data'))}</p>`}
  `;
}

function renderBarChart(items, variant = 'default') {
  if (!items.length) {
    return `<p class="admin-empty">${escapeHtml(t('admin.no_data'))}</p>`;
  }

  const max = Math.max(...items.map(i => i.count || 0), 1);

  return `
    <div class="admin-bar-chart admin-bar-chart--${variant}">
      ${items.map(item => {
        const pct = Math.max(8, Math.round(((item.count || 0) / max) * 100));
        return `
          <div class="admin-bar-row">
            <div class="admin-bar-row__label" title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</div>
            <div class="admin-bar-row__track">
              <div class="admin-bar-row__fill" style="width:${pct}%"></div>
            </div>
            <div class="admin-bar-row__value">${item.count ?? 0}</div>
          </div>
        `;
      }).join('')}
    </div>
  `;
}

function renderSoilChart(items) {
  if (!items.length) {
    return `<p class="admin-empty">${escapeHtml(t('admin.no_data'))}</p>`;
  }

  const max = Math.max(...items.map(i => i.count || 0), 1);

  return `
    <div class="admin-bar-chart admin-bar-chart--soil">
      ${items.map(item => {
        const pct = Math.max(8, Math.round(((item.count || 0) / max) * 100));
        const health = item.avg_health != null ? `${item.avg_health}/100` : '—';
        return `
          <div class="admin-bar-row">
            <div class="admin-bar-row__label" title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</div>
            <div class="admin-bar-row__track">
              <div class="admin-bar-row__fill" style="width:${pct}%"></div>
            </div>
            <div class="admin-bar-row__meta">
              <span class="admin-bar-row__value">${item.count ?? 0}</span>
              <span class="admin-bar-row__health">${escapeHtml(t('admin.avg_health'))}: ${health}</span>
            </div>
          </div>
        `;
      }).join('')}
    </div>
  `;
}

function renderUsersTable(users) {
  if (!users.length) {
    return `<p class="admin-empty">${escapeHtml(t('admin.no_data'))}</p>`;
  }
  return `
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead><tr><th>Name</th><th>Email</th><th>Region</th><th>Role</th><th>Joined</th></tr></thead>
        <tbody>
          ${users.map(u => `
            <tr>
              <td>${escapeHtml(u.name)}</td>
              <td>${escapeHtml(u.email || '—')}</td>
              <td>${escapeHtml(u.region || '—')}</td>
              <td><span class="admin-badge admin-badge--${u.role}">${escapeHtml(u.role)}</span></td>
              <td>${formatDate(u.created_at)}</td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>
  `;
}

function renderScanList(items, type) {
  if (!items.length) {
    return `<p class="admin-empty">${escapeHtml(t('admin.no_data'))}</p>`;
  }
  return items.map(item => {
    const title = type === 'soil'
      ? `${item.soil_type || 'Soil'} — score ${item.health_score ?? '—'}`
      : `${item.crop_name || 'Crop'} — ${item.diagnosis || '—'}`;
    return `
      <div class="admin-list-item">
        <div class="admin-list-item__title">${escapeHtml(title)}</div>
        <div class="admin-list-item__meta">${escapeHtml(item.farmer || '')} · ${formatDate(item.created_at)}</div>
      </div>
    `;
  }).join('');
}

function formatMonth(month) {
  if (!month) return '—';
  try {
    const [year, m] = month.split('-');
    const date = new Date(Number(year), Number(m) - 1, 1);
    return date.toLocaleDateString('en-GH', { month: 'short', year: 'numeric' });
  } catch {
    return month;
  }
}

function formatDate(d) {
  if (!d) return '—';
  try {
    return new Date(d).toLocaleDateString('en-GH', { month: 'short', day: 'numeric', year: 'numeric' });
  } catch {
    return d;
  }
}
