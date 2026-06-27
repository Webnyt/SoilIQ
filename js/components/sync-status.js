/**
 * SOILIQ Sync Status UI
 * Header badge showing pending offline queue items.
 */

import { getSyncStatus, syncAll, retryFailedItems } from '../sync.js';
import { escapeHtml } from '../ui.js';
import { t } from '../language.js';

/**
 * Initialize sync status indicator in header.
 */
export function initSyncStatus() {
  updateSyncBadge();

  window.addEventListener('queueupdated', updateSyncBadge);
  window.addEventListener('synccomplete', updateSyncBadge);
  window.addEventListener('online', () => {
    updateSyncBadge();
    syncAll(true);
  });

  document.getElementById('sync-status-btn')?.addEventListener('click', showSyncPanel);

  setInterval(updateSyncBadge, 30000);
}

/**
 * Update the sync badge count.
 */
export async function updateSyncBadge() {
  const badge = document.getElementById('sync-badge');
  const btn = document.getElementById('sync-status-btn');
  if (!badge) return;

  const status = await getSyncStatus();
  const total = status.pending + status.failed;

  badge.textContent = total > 0 ? String(total) : '';
  badge.style.display = total > 0 ? 'flex' : 'none';

  if (btn) {
    btn.title = total > 0
      ? t('sync.pending_count', `${total} pending sync`)
      : t('sync.all_synced', 'All synced');
  }
}

/**
 * Show sync panel with details and actions.
 */
async function showSyncPanel() {
  const status = await getSyncStatus();
  const existing = document.getElementById('sync-panel');
  if (existing) { existing.remove(); return; }

  const panel = document.createElement('div');
  panel.id = 'sync-panel';
  panel.className = 'sync-panel page-enter';
  panel.innerHTML = `
    <div class="sync-panel__header">
      <h3>${escapeHtml(t('sync.title'))}</h3>
      <button class="sync-panel__close" id="sync-panel-close" aria-label="Close">✕</button>
    </div>
    <div class="sync-panel__stats">
      <div class="sync-panel__stat">
        <span class="sync-panel__number">${status.pending}</span>
        <span class="sync-panel__label">${escapeHtml(t('sync.pending'))}</span>
      </div>
      <div class="sync-panel__stat">
        <span class="sync-panel__number">${status.failed}</span>
        <span class="sync-panel__label">${escapeHtml(t('sync.failed_label'))}</span>
      </div>
    </div>
    <p class="sync-panel__last">${escapeHtml(t('sync.last_sync'))}: ${formatLastSync(status.lastSync)}</p>
    <div class="sync-panel__actions">
      <button class="btn btn-primary btn-sm" id="sync-now-btn">${escapeHtml(t('sync.sync_now'))}</button>
      ${status.failed > 0 ? `<button class="btn btn-secondary btn-sm" id="sync-retry-btn">${escapeHtml(t('sync.retry_failed'))}</button>` : ''}
    </div>
  `;

  document.getElementById('app')?.appendChild(panel);

  document.getElementById('sync-panel-close')?.addEventListener('click', () => panel.remove());
  document.getElementById('sync-now-btn')?.addEventListener('click', async () => {
    await syncAll();
    panel.remove();
  });
  document.getElementById('sync-retry-btn')?.addEventListener('click', async () => {
    await retryFailedItems();
    panel.remove();
  });
}

/**
 * Format last sync timestamp.
 */
function formatLastSync(timestamp) {
  if (!timestamp) return t('sync.never');
  const diff = Date.now() - timestamp;
  if (diff < 60000) return t('sync.just_now');
  if (diff < 3600000) return `${Math.floor(diff / 60000)}m ago`;
  return new Date(timestamp).toLocaleString();
}
