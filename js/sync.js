/**
 * SOILIQ Sync Engine
 * Unified offline queue processor with retry, backoff, and status tracking.
 */

import {
  getPendingUploads, updateUploadStatus, saveScanResult, addActivity,
  getFailedUploads, getSyncStats, incrementRetry, loadSetting, saveSetting,
  loadProfile,
} from './storage.js';
import { analyseImage, sendChatMessage, initApi } from './api.js';
import { appendMessage, loadChatHistory } from './chat.js';
import { showToast } from './ui.js';
import { t, getLanguage } from './language.js';

const MAX_RETRIES = 3;
const BASE_DELAY_MS = 5000;
let syncInProgress = false;
let swRegistration = null;

/**
 * Initialize sync engine with service worker registration reference.
 */
export function initSyncEngine(registration) {
  swRegistration = registration;
}

/**
 * Register Background Sync tag when supported.
 */
export async function registerBackgroundSync() {
  if (!swRegistration || !('sync' in swRegistration)) return false;
  try {
    await swRegistration.sync.register('soiliq-upload-sync');
    return true;
  } catch {
    return false;
  }
}

/**
 * Get current sync status for UI display.
 */
export async function getSyncStatus() {
  const stats = await getSyncStats();
  return {
    pending: stats.pending,
    failed: stats.failed,
    syncing: syncInProgress,
    lastSync: await loadSetting('last_sync_at', null),
  };
}

/**
 * Process all pending offline queues (analysis + chat).
 */
export async function syncAll(silent = false) {
  if (syncInProgress || !navigator.onLine) {
    return { synced: 0, failed: 0, skipped: true };
  }

  syncInProgress = true;
  window.dispatchEvent(new CustomEvent('syncstart'));

  let synced = 0;
  let failed = 0;

  try {
    await initApi();
    const profile = await loadProfile();

    const pending = await getPendingUploads();
    for (const item of pending) {
      if ((item.retryCount ?? 0) >= MAX_RETRIES) {
        await updateUploadStatus(item.id, 'failed');
        failed++;
        continue;
      }

      if (item.nextRetryAt && Date.now() < item.nextRetryAt) continue;

      try {
        if (item.type === 'chat') {
          await syncChatItem(item, profile);
        } else {
          await syncAnalysisItem(item);
        }
        await updateUploadStatus(item.id, 'synced');
        synced++;
      } catch (err) {
        const retries = await incrementRetry(item.id, err.message);
        if (retries >= MAX_RETRIES) {
          await updateUploadStatus(item.id, 'failed');
          failed++;
        }
      }
    }

    await saveSetting('last_sync_at', Date.now());

    if (synced > 0 && !silent) {
      showToast(t('sync.synced', `${synced} item(s) synced`), 'success');
    }
    if (failed > 0 && !silent) {
      showToast(t('sync.failed', `${failed} item(s) failed`), 'warning');
    }
  } finally {
    syncInProgress = false;
    window.dispatchEvent(new CustomEvent('synccomplete', { detail: { synced, failed } }));
  }

  return { synced, failed, skipped: false };
}

/**
 * Sync a single analysis queue item.
 */
async function syncAnalysisItem(item) {
  const result = await analyseImage(item.type, item.data);
  if (!result.success) throw new Error(result.error || 'Analysis failed');

  await saveScanResult(item.type, result.analysis, result.mock);
  await addActivity(
    item.type === 'soil' ? 'soil_scan' : 'crop_scan',
    t(item.type === 'soil' ? 'activity.soil_scan' : 'activity.crop_scan')
  );
}

/**
 * Sync a queued chat message.
 */
async function syncChatItem(item, profile) {
  const history = await loadChatHistory();
  const response = await sendChatMessage({
    message: item.data.message,
    language: item.data.language || getLanguage(),
    history: history
      .filter(m => m.content !== item.data.message || m.role !== 'user')
      .map(m => ({ role: m.role, content: m.content })),
    context: profile ? {
      name: profile.name,
      region: profile.region,
      district: profile.district,
      farm_size: profile.farm_size,
      primary_crops: profile.primary_crops,
    } : null,
  });

  if (!response.reply) {
    throw new Error(response.error || 'Chat sync failed');
  }

  await appendMessage('assistant', response.reply);
  await addActivity('chat_message', t('activity.chat_message'));
}

/**
 * Retry all failed queue items by resetting them to pending.
 */
export async function retryFailedItems() {
  const failed = await getFailedUploads();
  for (const item of failed) {
    item.status = 'pending';
    item.retryCount = 0;
    item.nextRetryAt = null;
    item.lastError = null;
    const { put } = await import('./storage.js');
    await put('upload_queue', item);
  }
  return syncAll();
}

/**
 * Compute exponential backoff delay.
 */
export function getBackoffDelay(retryCount) {
  return BASE_DELAY_MS * Math.pow(2, retryCount);
}

/**
 * Queue item with background sync registration.
 */
export async function queueForSync(type, data) {
  const { queueUpload } = await import('./storage.js');
  const id = await queueUpload(type, data);
  await registerBackgroundSync();
  window.dispatchEvent(new CustomEvent('queueupdated'));
  return id;
}
