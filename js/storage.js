/**
 * SOILIQ Storage Module
 * IndexedDB wrapper for offline data persistence and upload queue.
 */

const DB_NAME = 'soiliq_db';
const DB_VERSION = 3;

let dbInstance = null;

/**
 * Open or create the IndexedDB database.
 */
export function openDB() {
  if (dbInstance) return Promise.resolve(dbInstance);

  return new Promise((resolve, reject) => {
    const request = indexedDB.open(DB_NAME, DB_VERSION);

    request.onupgradeneeded = (event) => {
      const db = event.target.result;

      if (!db.objectStoreNames.contains('profile')) {
        db.createObjectStore('profile', { keyPath: 'id' });
      }
      if (!db.objectStoreNames.contains('settings')) {
        db.createObjectStore('settings', { keyPath: 'key' });
      }
      if (!db.objectStoreNames.contains('activity')) {
        const store = db.createObjectStore('activity', { keyPath: 'id', autoIncrement: true });
        store.createIndex('timestamp', 'timestamp');
      }
      if (!db.objectStoreNames.contains('upload_queue')) {
        db.createObjectStore('upload_queue', { keyPath: 'id', autoIncrement: true });
      }
      if (!db.objectStoreNames.contains('cache')) {
        db.createObjectStore('cache', { keyPath: 'key' });
      }
      if (!db.objectStoreNames.contains('chat_messages')) {
        const chatStore = db.createObjectStore('chat_messages', { keyPath: 'id', autoIncrement: true });
        chatStore.createIndex('timestamp', 'timestamp');
      }
      if (!db.objectStoreNames.contains('scan_history')) {
        const scanStore = db.createObjectStore('scan_history', { keyPath: 'id', autoIncrement: true });
        scanStore.createIndex('type', 'type');
        scanStore.createIndex('timestamp', 'timestamp');
      }
    };

    request.onsuccess = (event) => {
      dbInstance = event.target.result;
      resolve(dbInstance);
    };

    request.onerror = () => reject(request.error);
  });
}

/**
 * Generic get from an object store.
 */
export async function get(storeName, key) {
  const db = await openDB();
  return new Promise((resolve, reject) => {
    const tx = db.transaction(storeName, 'readonly');
    const request = tx.objectStore(storeName).get(key);
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

/**
 * Generic put into an object store.
 */
export async function put(storeName, value) {
  const db = await openDB();
  return new Promise((resolve, reject) => {
    const tx = db.transaction(storeName, 'readwrite');
    const request = tx.objectStore(storeName).put(value);
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

/**
 * Get all records from a store, optionally limited.
 */
export async function getAll(storeName, limit = 50) {
  const db = await openDB();
  return new Promise((resolve, reject) => {
    const tx = db.transaction(storeName, 'readonly');
    const store = tx.objectStore(storeName);
    const request = store.getAll(null, limit);
    request.onsuccess = () => resolve(request.result || []);
    request.onerror = () => reject(request.error);
  });
}

/**
 * Save user profile to IndexedDB.
 */
export async function saveProfile(profile) {
  return put('profile', { id: 'current', ...profile });
}

/**
 * Load user profile from IndexedDB.
 */
export async function loadProfile() {
  return get('profile', 'current');
}

/**
 * Save a setting key-value pair.
 */
export async function saveSetting(key, value) {
  return put('settings', { key, value });
}

/**
 * Load a setting by key with fallback.
 */
export async function loadSetting(key, fallback = null) {
  const result = await get('settings', key);
  return result ? result.value : fallback;
}

/**
 * Add an activity log entry.
 */
export async function addActivity(type, title, metadata = {}) {
  return put('activity', {
    type,
    title,
    metadata,
    timestamp: Date.now(),
  });
}

/**
 * Get recent activity entries sorted by timestamp.
 */
export async function getRecentActivity(limit = 5) {
  const items = await getAll('activity', limit);
  return items.sort((a, b) => b.timestamp - a.timestamp).slice(0, limit);
}

/**
 * Add item to offline upload queue with retry metadata.
 */
export async function queueUpload(type, data) {
  return put('upload_queue', {
    type,
    data,
    status: 'pending',
    retryCount: 0,
    nextRetryAt: null,
    lastError: null,
    createdAt: Date.now(),
  });
}

/**
 * Get pending uploads from queue.
 */
export async function getPendingUploads() {
  const items = await getAll('upload_queue');
  return items.filter(item => item.status === 'pending');
}

/**
 * Mark an upload queue item as synced or failed.
 */
export async function updateUploadStatus(id, status) {
  const item = await get('upload_queue', id);
  if (item) {
    item.status = status;
    item.syncedAt = Date.now();
    await put('upload_queue', item);
  }
}

/**
 * Get failed uploads from queue.
 */
export async function getFailedUploads() {
  const items = await getAll('upload_queue');
  return items.filter(item => item.status === 'failed');
}

/**
 * Get sync queue statistics.
 */
export async function getSyncStats() {
  const items = await getAll('upload_queue');
  return {
    pending: items.filter(i => i.status === 'pending').length,
    failed: items.filter(i => i.status === 'failed').length,
    synced: items.filter(i => i.status === 'synced').length,
    total: items.length,
  };
}

/**
 * Increment retry count with exponential backoff.
 */
export async function incrementRetry(id, errorMsg = '') {
  const item = await get('upload_queue', id);
  if (!item) return MAX_RETRIES;

  item.retryCount = (item.retryCount ?? 0) + 1;
  item.lastError = errorMsg;
  item.nextRetryAt = Date.now() + 5000 * Math.pow(2, item.retryCount);
  await put('upload_queue', item);
  return item.retryCount;
}

const MAX_RETRIES = 3;

/**
 * Get scheduled notifications that are due.
 */
export async function getDueScheduledNotifications() {
  const all = await loadSetting('scheduled_notifications', []);
  const now = Date.now();
  return all.filter(n => !n.sent && n.triggerAt <= now);
}

/**
 * Mark a scheduled notification as sent.
 */
export async function markScheduledSent(id) {
  const all = await loadSetting('scheduled_notifications', []);
  const updated = all.map(n => n.id === id ? { ...n, sent: true } : n);
  await saveSetting('scheduled_notifications', updated);
}

/**
 * Save analysis result to local scan history.
 */
export async function saveScanResult(type, analysis, isMock = false) {
  return put('scan_history', {
    type,
    analysis,
    isMock,
    timestamp: Date.now(),
  });
}

/**
 * Get scan history, optionally filtered by type.
 */
export async function getScanHistory(type = null, limit = 10) {
  const items = await getAll('scan_history', 100);
  const sorted = items.sort((a, b) => b.timestamp - a.timestamp);
  if (type) return sorted.filter(i => i.type === type).slice(0, limit);
  return sorted.slice(0, limit);
}
